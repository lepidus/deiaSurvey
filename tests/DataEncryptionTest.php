<?php

namespace APP\plugins\generic\deiaSurvey\tests;

use APP\plugins\generic\deiaSurvey\classes\DataEncryption;
use Illuminate\Encryption\Encrypter;
use PKP\config\Config;
use PKP\tests\PKPTestCase;

class DataEncryptionTest extends PKPTestCase
{
    public function testReadsOnlyStringEnvelopesFromEarlierVersions(): void
    {
        $key = hash('sha256', Config::getVar('security', 'api_key_secret'), true);
        $legacy = new Encrypter($key, 'aes-256-cbc');
        $encryption = new DataEncryption();
        $expected = serialize(['en' => 'Example']);
        $valid = 'base64:' . base64_encode($legacy->encrypt($expected));
        $invalid = 'base64:' . base64_encode($legacy->encrypt(42));

        self::assertSame($expected, $encryption->decryptString($valid));
        self::assertFalse($encryption->textIsEncrypted($invalid));
    }
}
