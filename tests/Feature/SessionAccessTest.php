<?php

namespace Tests\Feature;

use League\OAuth2\Client\Token\AccessToken;
use Tests\TestCase;

class SessionAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    }

    private function loginAs(string $email): self
    {
        return $this->withSession(['accessToken' => new AccessToken([
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'expires_in' => 3600,
            'user' => ['id' => 1, 'email' => $email],
        ])]);
    }

    public static function originProvider(): array
    {
        return [
            'tools' => ['https://tools.algolia.com', true],
            'tools-private' => ['https://tools-private.algolia.com', true],
            'unrelated site' => ['https://example.com', false],
            'lookalike suffix' => ['https://tools.algolia.com.example.com', false],
            'plain http' => ['http://tools.algolia.com', false],
            'null origin' => ['null', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('originProvider')]
    public function testAllowedOrigins(string $origin, bool $allowed): void
    {
        $preflight = $this->call('OPTIONS', '/user/info', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $actual = $this->loginAs('someone@algolia.com')->get('/user/info', ['Origin' => $origin]);

        foreach ([$preflight, $actual] as $response) {
            $this->assertSame($allowed ? $origin : null, $response->headers->get('Access-Control-Allow-Origin'));
        }
    }

    public function testSessionCookieIsSameSiteLax(): void
    {
        $response = $this->loginAs('someone@algolia.com')->get('/user/info');

        $this->assertSame('lax', $response->getCookie(config('session.cookie'), false)->getSameSite());
    }

    public function testUserInfoOmitsTokens(): void
    {
        $response = $this->loginAs('someone@algolia.com')->get('/user/info');

        $response->assertOk()->assertJsonPath('user.email', 'someone@algolia.com');
        $response->assertJsonMissingPath('access_token')->assertJsonMissingPath('refresh_token');
        $this->assertStringNotContainsString('test-access-token', $response->getContent());
    }

    public static function employeeRouteProvider(): array
    {
        return ['user info' => ['/user/info'], 'signature' => ['/signature/APPID']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('employeeRouteProvider')]
    public function testEmployeeRoutes(string $path): void
    {
        $this->loginAs('someone@example.com')->get($path)->assertForbidden();
        $this->loginAs('someone@algolia.com')->get($path)->assertOk();
    }

    public function testSignatureIsComputedPerApp(): void
    {
        $_ENV['ENGINE_SIGNATURE'] = 'test-secret';

        try {
            $userInfo = $this->loginAs('someone@algolia.com')->get('/user/info');
            $signature = $this->loginAs('someone@algolia.com')->get('/signature/APPID');
        } finally {
            unset($_ENV['ENGINE_SIGNATURE']);
        }

        $userInfo->assertOk()->assertJsonMissingPath('signature');
        $this->assertStringNotContainsString('test-secret', $userInfo->getContent());
        $signature->assertOk()->assertExactJson(['signature' => hash('sha256', 'APPID127.0.0.1test-secret')]);
    }

    public function testSignatureIsNullWhenNotConfigured(): void
    {
        $this->loginAs('someone@algolia.com')->get('/signature/APPID')->assertOk()->assertExactJson(['signature' => null]);
    }
}
