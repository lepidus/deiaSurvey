<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use Illuminate\Database\Connection;
use UnexpectedValueException;

class ConsentSettings
{
    public const CURRENT = 'deiaDataConsent';
    public const LEGACY = 'demographicDataConsent';

    public static function merge(string ...$values): array
    {
        $contexts = [];
        foreach ($values as $value) {
            $entries = json_decode($value, true);
            if (!is_array($entries) || !$entries) {
                throw new UnexpectedValueException('DEIA Survey - Invalid consent data');
            }
            if (isset($entries['contextId'])) {
                $entries = [$entries];
            }
            foreach ($entries as $entry) {
                if (!isset($entry['contextId'], $entry['consentOption'])
                    || !ctype_digit((string) $entry['contextId'])
                    || !in_array($entry['consentOption'], [true, false, 1, 0, '1', '0'], true)) {
                    throw new UnexpectedValueException('DEIA Survey - Invalid consent entry');
                }
                // Current decisions take precedence over legacy ones, including refusals.
                $contexts[(int) $entry['contextId']] = $entry;
            }
        }
        return array_values($contexts);
    }

    /** Rows are ordered legacy first, so current decisions win within each locale. */
    public static function resolve(iterable $rows): array
    {
        $locales = [];
        foreach ($rows as $row) {
            $locales[$row->locale][] = $row->setting_value;
        }

        $contexts = [];
        foreach ($locales as $values) {
            foreach (self::merge(...$values) as $entry) {
                // Across locales there is no timestamp to establish which decision was last.
                $id = (int) $entry['contextId'];
                if (!isset($contexts[$id]) || !$entry['consentOption']) {
                    $contexts[$id] = $entry;
                }
            }
        }
        return array_values($contexts);
    }

    public static function migrate(Connection $db): void
    {
        $db->transaction(function () use ($db) {
            $legacy = $db->table('user_settings')->where('setting_name', self::LEGACY);
            foreach ($legacy->lockForUpdate()->get() as $row) {
                $key = ['user_id' => $row->user_id, 'locale' => $row->locale];
                $old = (clone $legacy)->where($key);
                $current = $db->table('user_settings')->where($key)->where('setting_name', self::CURRENT);
                $existing = $current->lockForUpdate()->first();
                if (!$existing) {
                    $old->update(['setting_name' => self::CURRENT]);
                    continue;
                }

                $merged = self::merge($row->setting_value, $existing->setting_value);
                $current->update(['setting_value' => json_encode($merged)]);
                $old->delete();
            }
        });
    }
}
