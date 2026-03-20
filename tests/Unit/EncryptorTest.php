<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Exceptions\DecryptionFailedException;
use CalmBackup\Backup\Services\Encryptor;
use PHPUnit\Framework\TestCase;

class EncryptorTest extends TestCase
{
    private string $tmpDir;
    private string $key;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/calmbackup-enc-' . uniqid();
        mkdir($this->tmpDir, 0755, true);
        $this->key = bin2hex(random_bytes(32));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*'));
        rmdir($this->tmpDir);
    }

    public function test_encrypt_creates_encrypted_file(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'Hello, World!');

        $encryptor = new Encryptor($this->key);
        $output = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');

        $this->assertFileExists($output);
        $this->assertNotEquals('Hello, World!', file_get_contents($output));
    }

    public function test_encrypted_file_has_correct_header(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'test data');

        $encryptor = new Encryptor($this->key);
        $output = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');

        $data = file_get_contents($output);
        // Version bytes: 0x01 0x00
        $this->assertEquals(0x01, ord($data[0]));
        $this->assertEquals(0x00, ord($data[1]));
        // Total header: 2 (version) + 12 (IV) + 16 (tag) = 30 bytes minimum
        $this->assertGreaterThan(30, strlen($data));
    }

    public function test_decrypt_recovers_original_data(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        $originalContent = random_bytes(1024);
        file_put_contents($input, $originalContent);

        $encryptor = new Encryptor($this->key);
        $encrypted = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');
        $decrypted = $encryptor->decrypt($encrypted, $this->tmpDir . '/decrypted.tar.gz');

        $this->assertFileExists($decrypted);
        $this->assertEquals($originalContent, file_get_contents($decrypted));
    }

    public function test_decrypt_with_wrong_key_throws(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'secret data');

        $encryptor = new Encryptor($this->key);
        $encrypted = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');

        $wrongKey = bin2hex(random_bytes(32));
        $wrongEncryptor = new Encryptor($wrongKey);

        $this->expectException(DecryptionFailedException::class);
        $wrongEncryptor->decrypt($encrypted, $this->tmpDir . '/decrypted.tar.gz');
    }

    public function test_each_encryption_produces_different_output(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'same data');

        $encryptor = new Encryptor($this->key);
        $enc1 = $encryptor->encrypt($input, $this->tmpDir . '/enc1.tar.gz.enc');
        $enc2 = $encryptor->encrypt($input, $this->tmpDir . '/enc2.tar.gz.enc');

        // Different IV means different ciphertext
        $this->assertNotEquals(file_get_contents($enc1), file_get_contents($enc2));
    }

    public function test_verify_key_returns_true_for_correct_key(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'verify me');

        $encryptor = new Encryptor($this->key);
        $encrypted = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');

        $this->assertTrue($encryptor->verifyKey($encrypted));
    }

    public function test_verify_key_returns_false_for_wrong_key(): void
    {
        $input = $this->tmpDir . '/test.tar.gz';
        file_put_contents($input, 'verify me');

        $encryptor = new Encryptor($this->key);
        $encrypted = $encryptor->encrypt($input, $this->tmpDir . '/test.tar.gz.enc');

        $wrongEncryptor = new Encryptor(bin2hex(random_bytes(32)));
        $this->assertFalse($wrongEncryptor->verifyKey($encrypted));
    }
}
