<?php

namespace APP\plugins\generic\deiaSurvey\classes\migrations;

use APP\plugins\generic\deiaSurvey\classes\DataEncryption;
use Exception;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use PKP\config\Config;

class ResponseEncryptionRepair
{
    public function run(Connection $db): int
    {
        $encryption = new DataEncryption();
        $failed = 0;
        $db->table('deia_response_settings')
            ->whereIn('setting_name', ['responseValue', 'optionsInputValue'])
            ->whereNotNull('setting_value')
            ->chunkById(500, function ($rows) use ($db, $encryption, &$failed) {
                foreach ($rows as $row) {
                    $value = $row->setting_value;
                    if ($value === '' || $encryption->textIsEncrypted($value)) {
                        continue;
                    }

                    try {
                        $plaintext = $this->recoverPlaintext($value);
                        $encrypted = $encryption->encryptString($plaintext);
                        if ($encryption->decryptString($encrypted) !== $plaintext) {
                            throw new Exception('DEIA Survey - Encryption verification failed');
                        }
                    } catch (Exception $exception) {
                        ++$failed;
                        continue;
                    }

                    $updated = $db->table('deia_response_settings')
                        ->where('deia_response_setting_id', $row->deia_response_setting_id)
                        ->where('setting_value', $value)
                        ->update(['setting_value' => $encrypted]);
                    if (!$updated) {
                        ++$failed;
                    }
                }
            }, 'deia_response_setting_id');

        if ($failed) {
            error_log("DEIA Survey - {$failed} response settings could not be converted. "
                . 'Original values preserved. Check the encryption keys and retry the migration.');
        }
        return $failed;
    }

    private function recoverPlaintext(string $value): string
    {
        if (strncmp($value, 'base64:', 7) === 0) {
            return $this->decryptLegacyString($value);
        }

        // A Laravel payload encrypted with a different key must never be encrypted again.
        $decoded = base64_decode($value, true);
        if (strncmp($value, 'eyJpdiI6', 8) === 0 || ($decoded !== false && is_array(json_decode($decoded, true)))) {
            throw new Exception('DEIA Survey - Unreadable encryption envelope');
        }

        return $value;
    }

    private function decryptLegacyString(string $encryptedText): string
    {
        $encrypter = new Encrypter($this->getLegacySecretFromConfig(), 'aes-256-cbc');
        $encryptedText = substr($encryptedText, 7);
        $payload = base64_decode($encryptedText, true);
        if ($payload === false) {
            throw new Exception('DEIA Survey - Invalid legacy payload');
        }

        $serialized = $encrypter->decryptString($payload);

        // Earlier versions encrypted the PHP serialization of the plaintext string.
        $plainText = strncmp($serialized, 's:', 2) === 0
            ? @unserialize($serialized, ['allowed_classes' => false])
            : null;
        if (!is_string($plainText)) {
            throw new Exception('DEIA Survey - Invalid encrypted string format');
        }
        return $plainText;
    }

    private function getLegacySecretFromConfig(): string
    {
        $secret = Config::getVar('security', 'api_key_secret');
        if (!is_string($secret) || $secret === '') {
            throw new Exception('DEIA Survey - The legacy encryption secret is not configured');
        }

        return hash('sha256', $secret, true);
    }
}
