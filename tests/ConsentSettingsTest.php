<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/helpers/RepairTestCase.php');
use APP\plugins\generic\deiaSurvey\tests\helpers\RepairTestCase;
use Illuminate\Database\Schema\Blueprint;

use APP\plugins\generic\deiaSurvey\classes\ConsentSettings;
use UnexpectedValueException;

class ConsentSettingsTest extends RepairTestCase
{
    public function testReconcilesByUserLocaleAndContextOnlyOnce(): void
    {
        $db = $this->fixtureDatabase();
        $this->createFixtureTable('user_settings', function (Blueprint $table) {
            $table->integer('user_id');
            $table->string('locale', 14);
            $table->string('setting_name', 64);
            $table->text('setting_value');
            $table->unique(['user_id', 'locale', 'setting_name']);
        });
        $legacy = '[{"contextId":1,"consentOption":true},{"contextId":2,"consentOption":true}]';
        $current = '{"contextId":1,"consentOption":false}';
        foreach ([[1, '', ConsentSettings::LEGACY, $legacy], [1, '', ConsentSettings::CURRENT, $current],
            [1, 'es', ConsentSettings::LEGACY, $legacy], [2, '', ConsentSettings::LEGACY, $current]] as $row) {
            $db->table('user_settings')->insert(array_combine(
                ['user_id', 'locale', 'setting_name', 'setting_value'],
                $row
            ));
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
