<?php

namespace CalmBackup\Backup\Tests\Unit;

use CalmBackup\Backup\Exceptions\AuthenticationException;
use CalmBackup\Backup\Services\ApiClient;
use PHPUnit\Framework\TestCase;

class ApiClientTest extends TestCase
{
    public function test_builds_correct_headers(): void
    {
        $client = new ApiClient('ak_live_test', 'https://api.example.com', '1.0.0');

        // Access internals via reflection to test header building
        $reflection = new \ReflectionMethod($client, 'buildHeaders');
        $headers = $reflection->invoke($client);

        $this->assertContains('Authorization: Bearer ak_live_test', $headers);
        $this->assertContains('X-Backup-Version: 1.0.0', $headers);
        $this->assertContains('Content-Type: application/json', $headers);
    }

    public function test_builds_correct_url(): void
    {
        $client = new ApiClient('ak_live_test', 'https://api.example.com/api/v1', '1.0.0');

        $reflection = new \ReflectionMethod($client, 'buildUrl');
        $url = $reflection->invoke($client, '/backups');

        $this->assertEquals('https://api.example.com/api/v1/backups', $url);
    }

    public function test_handles_401_as_authentication_exception(): void
    {
        $client = $this->getMockBuilder(ApiClient::class)
            ->setConstructorArgs(['ak_live_test', 'https://api.example.com', '1.0.0'])
            ->onlyMethods(['executeCurl'])
            ->getMock();

        $client->method('executeCurl')->willReturn([
            'status' => 401,
            'body' => json_encode(['error' => 'Invalid API key']),
        ]);

        $this->expectException(AuthenticationException::class);
        $client->getAccount();
    }
}
