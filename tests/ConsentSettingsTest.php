<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/helpers/RepairTestCase.php');
use APP\plugins\generic\deiaSurvey\tests\helpers\RepairTestCase;
use Illuminate\Database\Schema\Blueprint;
use APP\plugins\generic\deiaSurvey\classes\ConsentSettings;
use APP\plugins\generic\deiaSurvey\classes\DeiaDataDAO;
use Illuminate\Database\Connection;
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

    private function consentDao(): DeiaDataDAO
    {
        $db = $this->fixtureDatabase();
        $this->createFixtureTable('user_settings', function (Blueprint $table) {
            $table->increments('user_setting_id');
            $table->integer('user_id');
            $table->string('locale', 14)->default('');
            $table->string('setting_name', 64);
            $table->string('setting_type')->nullable();
            $table->text('setting_value');
            $table->unique(['user_id', 'locale', 'setting_name']);
        });
        foreach ([
            [1, '', ConsentSettings::CURRENT, [[1, true]]],
            [1, 'es', ConsentSettings::LEGACY, [[1, true], [2, true]]],
            [1, 'es', ConsentSettings::CURRENT, [[1, false]]],
            [2, '', ConsentSettings::LEGACY, [[1, true]]],
        ] as [$user, $locale, $name, $entries]) {
            $db->table('user_settings')->insert([
                'user_id' => $user,
                'locale' => $locale,
                'setting_name' => $name,
                'setting_value' => json_encode(array_map(function ($entry) {
                    return ['contextId' => $entry[0], 'consentOption' => $entry[1]];
                }, $entries)),
            ]);
        }

        return new class ($db) extends DeiaDataDAO {
            private Connection $fixture;

            public function __construct(Connection $db)
            {
                $this->fixture = $db;
            }

            protected function consentConnection(): Connection
            {
                return $this->fixture;
            }
        };
    }

    public function testConsentAcrossLocalesAndExplicitChanges(): void
    {
        $dao = $this->consentDao();
        self::assertFalse($dao->getDeiaConsentOption(1, 1));
        self::assertTrue($dao->getDeiaConsentOption(2, 1));
        self::assertNull($dao->getDeiaConsentOption(3, 1));
        $dao->updateDeiaConsent(1, 1, true);
        self::assertTrue($dao->getDeiaConsentOption(1, 1));
        $dao->updateDeiaConsent(2, 1, false);
        self::assertFalse($dao->getDeiaConsentOption(2, 1));
        self::assertTrue($dao->getDeiaConsentOption(1, 1));
        self::assertTrue($dao->getDeiaConsentOption(1, 2));
        $dao->updateDeiaConsent(3, 1, true);
        self::assertTrue($dao->getDeiaConsentOption(3, 1));
        self::assertFalse($dao->getDeiaConsentOption(2, 1));
        $dao->updateDeiaConsent(3, 3, false);
        self::assertFalse($dao->getDeiaConsentOption(3, 3));
    }

    public function testStatsCountEachUserOnceWithTheEffectiveDecision(): void
    {
        $dao = $this->consentDao();
        self::assertSame(['consentCount' => 1, 'noConsentCount' => 1], $dao->getConsentStatsByContext(1));
        self::assertSame(['consentCount' => 1, 'noConsentCount' => 0], $dao->getConsentStatsByContext(2));
        self::assertSame(['consentCount' => 0, 'noConsentCount' => 0], $dao->getConsentStatsByContext(3));

        $dao->updateDeiaConsent(1, 1, false);
        self::assertSame(['consentCount' => 1, 'noConsentCount' => 1], $dao->getConsentStatsByContext(1));
        $dao->updateDeiaConsent(1, 1, true);
        self::assertSame(['consentCount' => 2, 'noConsentCount' => 0], $dao->getConsentStatsByContext(1));
    }
}
