<?php

namespace App\Support\Auth;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User;

/**
 * Provider Socialite untuk SSO Akun Pabalu (Laravel Passport di pabalu.id).
 *
 * Endpoint yang dipakai: {url}/oauth/authorize, {url}/oauth/token, dan {url}{user_path}
 * (bawaan /api/user, dilindungi auth:api) yang mengembalikan id, name, email & email_verified_at.
 */
class PabaluSsoProvider extends AbstractProvider
{
    protected $scopeSeparator = ' ';

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.pabalu_sso.url'), '/');
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->baseUrl().'/oauth/authorize', $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->baseUrl().'/oauth/token';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get($this->baseUrl().config('services.pabalu_sso.user_path'), [
            RequestOptions::HEADERS => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => (string) ($user['id'] ?? $user['sub'] ?? ''),
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
        ]);
    }
}
