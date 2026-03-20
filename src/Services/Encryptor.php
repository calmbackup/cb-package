<?php

namespace CalmBackup\Backup\Services;

use CalmBackup\Backup\Exceptions\DecryptionFailedException;

class Encryptor
{
    private const VERSION = "\x01\x00";
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;
    private const CIPHER = 'aes-256-gcm';

    private string $derivedKey;

    public function __construct(string $key)
    {
        $this->derivedKey = hash('sha256', $key, true);
    }

    public function encrypt(string $inputPath, string $outputPath): string
    {
        $data = file_get_contents($inputPath);
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $data,
            self::CIPHER,
            $this->derivedKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        file_put_contents($outputPath, self::VERSION . $iv . $tag . $ciphertext);

        return $outputPath;
    }

    public function decrypt(string $inputPath, string $outputPath): string
    {
        $data = file_get_contents($inputPath);

        $version = substr($data, 0, 2);
        $iv = substr($data, 2, self::IV_LENGTH);
        $tag = substr($data, 2 + self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($data, 2 + self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->derivedKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );

        if ($plaintext === false) {
            throw new DecryptionFailedException();
        }

        file_put_contents($outputPath, $plaintext);

        return $outputPath;
    }

    public function verifyKey(string $encryptedPath): bool
    {
        try {
            $data = file_get_contents($encryptedPath);
            $iv = substr($data, 2, self::IV_LENGTH);
            $tag = substr($data, 2 + self::IV_LENGTH, self::TAG_LENGTH);
            $ciphertext = substr($data, 2 + self::IV_LENGTH + self::TAG_LENGTH);

            $result = openssl_decrypt(
                $ciphertext,
                self::CIPHER,
                $this->derivedKey,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
            );

            return $result !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
