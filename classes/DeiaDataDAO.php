<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use Illuminate\Database\Connection;
use Illuminate\Database\Capsule\Manager as Capsule;

class DeiaDataDAO extends \DAO
{
    protected function consentConnection(): Connection
    {
        return Capsule::connection();
    }

    private function consentRows()
    {
        return $this->consentConnection()->table('user_settings')
            ->whereIn('setting_name', [ConsentSettings::CURRENT, ConsentSettings::LEGACY])
            ->orderByRaw('CASE WHEN setting_name = ? THEN 1 ELSE 0 END', [ConsentSettings::CURRENT])
            ->orderByDesc('locale');
    }

    public function getConsentSetting(int $userId): ?array
    {
        $settings = $this->consentRows()->where('user_id', $userId)->get();
        if ($settings->isEmpty()) {
            return null;
        }

        $setting = $settings->last();
        return [
            'name' => $setting->setting_name,
            'locale' => $setting->locale,
            'value' => ConsentSettings::resolve($settings),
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
        $db = $this->consentConnection();
        $db->transaction(function () use ($db, $contextId, $userId, $consentOption) {
            $rows = $this->consentRows()->where('user_id', $userId)->lockForUpdate()->get();
            $decision = json_encode([['contextId' => $contextId, 'consentOption' => $consentOption]]);
            if ($rows->isEmpty()) {
                $db->table('user_settings')->insert([
                    'user_id' => $userId,
                    'setting_name' => ConsentSettings::CURRENT,
                    'setting_value' => $decision,
                    'setting_type' => 'object',
                ]);
                return;
            }

            // Replace every copy of this decision so an older refusal cannot override a new choice.
            $matches = $rows->filter(function ($row) use ($contextId) {
                $entries = ConsentSettings::merge($row->setting_value);
                return in_array($contextId, array_column($entries, 'contextId'));
            });
            $targets = $matches->isEmpty() ? [$rows->last()] : $matches;
            foreach ($targets as $row) {
                $db->table('user_settings')
                    ->where('user_id', $userId)
                    ->where('setting_name', $row->setting_name)
                    ->where('locale', $row->locale)
                    ->update(['setting_value' => json_encode(ConsentSettings::merge($row->setting_value, $decision))]);
            }
        });
    }

    public function thereIsUserWithSetting(string $value, string $type): bool
    {
        if ($type == 'email') {
            $countUsers = Capsule::table('users')
                ->where('email', '=', $value)
                ->count();
        } elseif ($type == 'orcid') {
            $countUsers = Capsule::table('user_settings')
                ->where('setting_name', 'orcid')
                ->where('setting_value', $value)
                ->count();
        }

        return $countUsers > 0;
    }

    public function getConsentStatsByContext(int $contextId): array
    {
        $results = $this->consentConnection()->table('user_settings')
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
