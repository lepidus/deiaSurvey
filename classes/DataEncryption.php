<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use Illuminate\Encryption\Encrypter;
use Exception;

class DataEncryption
{
    private const ENCRYPTION_CIPHER = 'AES-256-CBC';
    private const BASE64_PREFIX = 'base64:';

    public function secretConfigExists(): bool
    {
        try {
            $this->getSecretFromConfig();
        } catch (Exception $e) {
            return false;
        }
        return true;
    }

    private function getSecretFromConfig(): string
    {
        $secret = \Config::getVar('security', 'api_key_secret');
        if (!is_string($secret) || $secret === '') {
            throw new Exception("DEIA Survey - A secret must be set in the config file ('api_key_secret') so that keys can be encrypted and decrypted");
        }

        return $this->normalizeSecret($secret);
    }

    private function normalizeSecret(string $secret): string
    {
        return hash('sha256', $secret, true);
    }

    public function textIsEncrypted(string $text): bool
    {
        if (strncmp($text, self::BASE64_PREFIX, strlen(self::BASE64_PREFIX)) !== 0) {
            return false;
        }

        try {
            $this->decryptString($text);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function encryptString(string $plainText): string
    {
        $secret = $this->getSecretFromConfig();
        $encrypter = new Encrypter($secret, self::ENCRYPTION_CIPHER);

        try {
            $encryptedString = $encrypter->encrypt($plainText);
        } catch (Exception $e) {
            throw new Exception("DEIA Survey - Failed to encrypt string");
        }

        return self::BASE64_PREFIX . base64_encode($encryptedString);
    }

    public function decryptString(string $encryptedText): string
    {
        $secret = $this->getSecretFromConfig();
        $encrypter = new Encrypter($secret, self::ENCRYPTION_CIPHER);

        $encryptedText = str_replace(self::BASE64_PREFIX, '', $encryptedText);
        $payload = base64_decode($encryptedText);

        try {
            $serialized = $encrypter->decryptString($payload);
        } catch (Exception $e) {
            throw new Exception("DEIA Survey - Failed to decrypt string");
        }

        // Earlier versions encrypted the PHP serialization of the plaintext string.
        $plainText = strncmp($serialized, 's:', 2) === 0
            ? @unserialize($serialized, ['allowed_classes' => false])
            : null;
        if (!is_string($plainText)) {
            throw new Exception('DEIA Survey - Invalid encrypted string format');
        }
        return $plainText;
    }
}
