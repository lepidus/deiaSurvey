<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/../autoload.php');

use APP\plugins\generic\deiaSurvey\classes\ConsentSettings;
use Illuminate\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class ConsentSettingsTest extends TestCase
{
    public function testReconcilesByUserLocaleAndContextOnlyOnce(): void
    {
        $db = new SQLiteConnection(new PDO('sqlite::memory:'));
        $db->statement('CREATE TABLE user_settings (user_id INTEGER, locale TEXT, setting_name TEXT,
            setting_value TEXT, UNIQUE (user_id, locale, setting_name))');
        $legacy = '[{"contextId":1,"consentOption":true},{"contextId":2,"consentOption":true}]';
        $current = '{"contextId":1,"consentOption":false}';
        foreach ([[1, '', ConsentSettings::LEGACY, $legacy], [1, '', ConsentSettings::CURRENT, $current],
            [1, 'es', ConsentSettings::LEGACY, $legacy], [2, '', ConsentSettings::LEGACY, $current]] as $row) {
            $db->insert('INSERT INTO user_settings VALUES (?, ?, ?, ?)', $row);
        }

        ConsentSettings::migrate($db);
        ConsentSettings::migrate($db);
        $settings = $db->table('user_settings')->where('setting_name', ConsentSettings::CURRENT);
        self::assertSame(3, $settings->count());
        $merged = $settings->where('user_id', 1)->where('locale', '')->value('setting_value');
        self::assertSame([1 => false, 2 => true], array_column(json_decode($merged, true), 'consentOption', 'contextId'));
        self::assertSame(3, $db->table('user_settings')->count());
    }

    public function testDoesNotSilentlyDiscardInvalidData(): void
    {
        $this->expectException(UnexpectedValueException::class);
        ConsentSettings::merge('invalid', '{"contextId":1,"consentOption":false}');
    }
}
