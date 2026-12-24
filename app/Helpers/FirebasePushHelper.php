<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Firebase\JWT\JWT;

class FirebasePushHelper
{
    protected function credentials(): array
    {
        return json_decode(file_get_contents(storage_path('app/firebase/service-account.json')), true);
    }

    protected function accessToken(array $cred): string
    {
        if ($token = Cache::get('fcm_access_token')) {
            return $token;
        }

        $now = time();
        $jwt = JWT::encode([
            'iss'   => $cred['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ], $cred['private_key'], 'RS256');

        $token = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ])->throw()->json('access_token');

        Cache::put('fcm_access_token', $token, 3500);

        return $token;
    }

    public function send(?string $deviceToken, string $title, string $body, array $data = []): bool
    {
        if (! $deviceToken) {
            return false;
        }

        try {
            $cred = $this->credentials();

            $message = [
                'token'        => $deviceToken,
                'notification' => ['title' => $title, 'body' => $body],
            ];

            if ($data) {
                $message['data'] = array_map('strval', $data);
            }

            $response = Http::withToken($this->accessToken($cred))
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$cred['project_id']}/messages:send", [
                    'message' => $message,
                ]);

            if ($response->failed()) {
                // Log::warning('FCM push failed: ' . $response->body());
            }

            return $response->successful();
        } catch (\Throwable $e) {
            // Log::warning('FCM push error: ' . $e->getMessage());
            return false;
        }
    }
}
