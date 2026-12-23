<?php

namespace App\Push;

use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FirebaseCloudMessaging
{
    /**
     * @param  array<string, string>  $data
     */
    public function send(Device $device, string $title, string $body, array $data): void
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            return;
        }

        $response = Http::connectTimeout(3)
            ->timeout(10)
            ->withToken($this->accessToken($credentials))
            ->post('https://fcm.googleapis.com/v1/projects/'.$credentials['project_id'].'/messages:send', [
                'message' => [
                    'token' => $device->fcm_token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => $data,
                    'android' => [
                        'priority' => 'high',
                    ],
                    'apns' => [
                        'payload' => [
                            'aps' => [
                                'sound' => 'default',
                            ],
                        ],
                    ],
                ],
            ]);

        if ($response->successful()) {
            return;
        }

        $status = $response->json('error.status');

        if (in_array($status, ['NOT_FOUND', 'UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            $device->delete();

            return;
        }

        Log::warning('FCM send failed.', [
            'device_id' => $device->id,
            'status' => $response->status(),
        ]);
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    private function credentials(): ?array
    {
        $path = config('services.firebase.credentials');

        if (! is_string($path) || $path === '') {
            return null;
        }

        if (! is_file($path)) {
            $path = base_path($path);
        }

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            return null;
        }

        $projectId = $decoded['project_id'] ?? null;
        $email = $decoded['client_email'] ?? null;
        $key = $decoded['private_key'] ?? null;

        if (! is_string($projectId) || ! is_string($email) || ! is_string($key)) {
            return null;
        }

        return [
            'project_id' => $projectId,
            'client_email' => $email,
            'private_key' => $key,
        ];
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    private function accessToken(array $credentials): string
    {
        $cached = Cache::get('firebase.access_token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $jwt = $this->jwt($credentials, $now);

        $response = Http::connectTimeout(3)
            ->timeout(10)
            ->asForm()
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])
            ->throw();

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Firebase access token was missing.');
        }

        Cache::put('firebase.access_token', $token, 3000);

        return $token;
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    private function jwt(array $credentials, int $now): string
    {
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claim = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $unsigned = $header.'.'.$claim;
        $signature = '';
        $signed = openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

        if ($signed !== true) {
            throw new RuntimeException('Firebase credential could not be signed.');
        }

        return $unsigned.'.'.$this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
