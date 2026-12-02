<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(dirname(__DIR__) . '/autoload.php');

use APP\plugins\generic\deiaSurvey\classes\DataEncryption;
use Illuminate\Encryption\Encrypter;

import('lib.pkp.tests.PKPTestCase');

class DataEncryptionTest extends \PKPTestCase
{
    public function testTextWithoutEncryptionPrefixIsNotEncrypted(): void
    {
        $encryption = new DataEncryption();

        $this->assertFalse($encryption->textIsEncrypted('plain text'));
        $this->assertFalse($encryption->textIsEncrypted('base'));
        $this->assertFalse($encryption->textIsEncrypted(''));
        $this->assertFalse($encryption->textIsEncrypted('base64:not-valid-encrypted-data'));
    }

    public function testRecognizesEncryptedText(): void
    {
        $encryption = new DataEncryption();
        $encryptedText = $encryption->encryptString('sensitive response');

        $this->assertTrue($encryption->textIsEncrypted($encryptedText));
        $this->assertSame('sensitive response', $encryption->decryptString($encryptedText));
    }

    public function testReadsOnlyStringEnvelopesFromEarlierVersions(): void
    {
        $key = hash('sha256', \Config::getVar('security', 'api_key_secret'), true);
        $legacy = new Encrypter($key, 'AES-256-CBC');
        $encryption = new DataEncryption();
        $expected = serialize(['en' => 'Example']);
        $valid = 'base64:' . base64_encode($legacy->encrypt($expected));
        $invalid = 'base64:' . base64_encode($legacy->encrypt(42));

        self::assertSame($expected, $encryption->decryptString($valid));
        self::assertFalse($encryption->textIsEncrypted($invalid));
    }
}
