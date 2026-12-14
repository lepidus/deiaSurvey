<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use PKP\db\DAO;
use Illuminate\Support\Facades\DB;

class DeiaDataDAO extends DAO
{
    public function getConsentSetting(int $userId): ?array
    {
        $settings = DB::table('user_settings')
            ->where('user_id', '=', $userId)
            ->whereIn('setting_name', [ConsentSettings::CURRENT, ConsentSettings::LEGACY])
            ->orderByRaw('CASE WHEN setting_name = ? THEN 1 ELSE 0 END', [ConsentSettings::CURRENT])
            ->orderByDesc('locale')
            ->get();
        if ($settings->isEmpty()) {
            return null;
        }

        $setting = $settings->last();
        $values = $settings->where('locale', $setting->locale)->pluck('setting_value')->all();
        return [
            'id' => $setting->user_setting_id,
            'value' => ConsentSettings::merge(...$values),
        ];
    }

    public function userHasDeiaConsent(int $userId): bool
    {
        return $this->getConsentSetting($userId) !== null;
    }

    public function getDeiaConsentOption(int $contextId, int $userId): ?bool
    {
        $setting = $this->getConsentSetting($userId);

        if (is_null($setting)) {
            return null;
        }

        foreach ($setting['value'] as $contextConsent) {
            if ($contextConsent['contextId'] == $contextId) {
                return $contextConsent['consentOption'];
            }
        }

        return null;
    }

    public function updateDeiaConsent(int $contextId, int $userId, bool $consentOption)
    {
        $consentSetting = $this->getConsentSetting($userId);

        if (is_null($consentSetting)) {
            $settingValue = json_encode([['contextId' => $contextId, 'consentOption' => $consentOption]]);
            DB::table('user_settings')->insert([
                'user_id' => $userId,
                'setting_name' => 'deiaDataConsent',
                'setting_value' => $settingValue
            ]);

            return;
        }

        $settingValue = $consentSetting['value'];
        $contextIsPresent = false;
        foreach ($settingValue as $key => $contextConsent) {
            if ($contextConsent['contextId'] == $contextId) {
                $settingValue[$key]['consentOption'] = $consentOption;
                $contextIsPresent = true;
                break;
            }
        }

        if (!$contextIsPresent) {
            $settingValue[] = ['contextId' => $contextId, 'consentOption' => $consentOption];
        }

        DB::table('user_settings')
            ->where('user_setting_id', $consentSetting['id'])
            ->update([
                'setting_value' => $settingValue
            ]);
    }

    public function thereIsUserWithSetting(string $value, string $type): bool
    {
        if ($type == 'email') {
            $countUsers = DB::table('users')
                ->where('email', '=', $value)
                ->count();
        } elseif ($type == 'orcid') {
            $countUsers = DB::table('user_settings')
                ->where('setting_name', 'orcid')
                ->where('setting_value', $value)
                ->count();
        }

        return $countUsers > 0;
    }

    public function getConsentStatsByContext(int $contextId): array
    {
        $results = DB::table('user_settings')
            ->where('setting_name', '=', 'deiaDataConsent')
            ->get();

        $consentCount = 0;
        $noConsentCount = 0;

        foreach ($results as $result) {
            $setting = get_object_vars($result);
            $settingValue = json_decode($setting['setting_value'], true);

            // Handles wrong data structure used in previous versions
            if (array_key_exists('contextId', $settingValue)) {
                $settingValue = [$settingValue];
            }

            foreach ($settingValue as $contextConsent) {
                if ($contextConsent['contextId'] == $contextId) {
                    if ($contextConsent['consentOption']) {
                        $consentCount++;
                    } else {
                        $noConsentCount++;
                    }
                    break;
                }
            }
        }

        return [
            'consentCount' => $consentCount,
            'noConsentCount' => $noConsentCount
        ];
    }
}
