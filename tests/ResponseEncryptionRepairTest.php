<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/helpers/RepairTestCase.php');
use APP\plugins\generic\deiaSurvey\tests\helpers\RepairTestCase;
use Illuminate\Database\Schema\Blueprint;

use Config;
use APP\plugins\generic\deiaSurvey\classes\DataEncryption;
use APP\plugins\generic\deiaSurvey\classes\migrations\ResponseEncryptionRepair;
use Illuminate\Encryption\Encrypter;

class ResponseEncryptionRepairTest extends RepairTestCase
{
    public function testRetriesLegacyResponsesWithoutChangingUnreadableOrCurrentCiphertext(): void
    {
        $config = &Config::getData();
        $original = $config;
        try {
            $config['security']['api_key_secret'] = 'fixture';
            $db = $this->fixtureDatabase();
            $this->createFixtureTable('deia_response_settings', function (Blueprint $table) {
                $table->increments('deia_response_setting_id');
                $table->string('setting_name');
                $table->text('setting_value');
            });
            $encryption = new DataEncryption();
            $repair = new ResponseEncryptionRepair();
            $legacy = new Encrypter(hash('sha256', 'fixture', true), 'AES-256-CBC');
            $plain = serialize([1, 2]);
            $old = 'base64:' . base64_encode($legacy->encrypt($plain));
            $current = $encryption->encryptString($plain);
            $other = (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString($plain);
            $table = $db->table('deia_response_settings');
            foreach ([$old, $current, $other, 'base64:invalid', 'eyJpdiI6broken'] as $value) {
                $table->insert(['setting_name' => 'responseValue', 'setting_value' => $value]);
            }
            $values = function () use ($table) {
                return (clone $table)->orderBy('deia_response_setting_id')->pluck('setting_value')->all();
            };

            $before = $values();
            foreach (['', 'wrong-key'] as $secret) {
                $config['security']['api_key_secret'] = $secret;
                self::assertGreaterThanOrEqual(3, $repair->run($db));
                self::assertSame($before, $values());
            }

            $config['security']['api_key_secret'] = 'fixture';
            $table->insert(['setting_name' => 'responseValue', 'setting_value' => $plain]);
            $table->insert(['setting_name' => 'optionsInputValue', 'setting_value' => serialize([1 => 'text'])]);
            self::assertSame(3, $repair->run($db));
            $after = $values();
            self::assertSame($plain, $encryption->decryptString($after[0]));
            self::assertSame([$current, $other, 'base64:invalid', 'eyJpdiI6broken'], array_slice($after, 1, 4));
            self::assertSame($plain, $encryption->decryptString($after[5]));
            self::assertSame(serialize([1 => 'text']), $encryption->decryptString($after[6]));
            self::assertSame(3, $repair->run($db));
            self::assertSame($after, $values());
        } finally {
            $config = $original;
        }
    }
}
