<?php

namespace App\Notifications\Channels;

use App\Models\DeviceToken;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm') || ! method_exists($notifiable, 'deviceTokens')) {
            return;
        }

        $tokens = $notifiable->deviceTokens()->active()->get();
        if ($tokens->isEmpty()) {
            return;
        }

        $payload = $notification->toFcm($notifiable);

        if (! config('services.fcm.enabled', false)) {
            Log::channel('notifications')->debug('FCM disabled; skipping HTTP push.', [
                'user_id' => $notifiable->id ?? null,
                'token_count' => $tokens->count(),
                'event_type' => $payload['data']['event_type'] ?? null,
            ]);

            return;
        }

        $projectId = (string) config('services.fcm.project_id', '');
        if ($projectId === '') {
            Log::channel('notifications')->warning('FCM enabled but FCM_PROJECT_ID is not configured.');

            return;
        }

        $accessToken = $this->resolveAccessToken();
        if ($accessToken === null) {
            Log::channel('notifications')->warning('Unable to obtain FCM OAuth access token from configured credentials.');

            return;
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        foreach ($tokens as $deviceToken) {
            $this->dispatchToSingleToken($endpoint, $accessToken, $deviceToken, $payload);
        }
    }

    /**
     * @param  array{title: string, body: string, data?: array<string, string>}  $payload
     */
    private function dispatchToSingleToken(
        string $endpoint,
        string $accessToken,
        DeviceToken $deviceToken,
        array $payload
    ): void {
        try {
            $response = Http::withToken($accessToken)
                ->timeout(8)
                ->post($endpoint, [
                    'message' => [
                        'token' => $deviceToken->token,
                        'notification' => [
                            'title' => $payload['title'],
                            'body' => $payload['body'],
                        ],
                        'data' => $payload['data'] ?? [],
                    ],
                ]);

            if ($response->successful()) {
                $deviceToken->update(['last_used_at' => now(config('app.timezone', 'Asia/Colombo'))]);

                return;
            }

            $body = $response->json() ?? [];
            $errorStatus = (string) ($body['error']['status'] ?? '');
            $fcmErrorCode = (string) ($body['error']['details'][0]['errorCode'] ?? '');

            $isInvalidToken = in_array($response->status(), [400, 404], true)
                && (in_array($fcmErrorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'SENDER_ID_MISMATCH'], true)
                    || in_array($errorStatus, ['NOT_FOUND', 'INVALID_ARGUMENT'], true));

            if ($isInvalidToken) {
                $deviceToken->update([
                    'is_active' => false,
                    'invalidated_at' => now(config('app.timezone', 'Asia/Colombo')),
                    'invalidation_reason' => $fcmErrorCode ?: $errorStatus ?: 'HTTP_'.$response->status(),
                ]);

                Log::channel('notifications')->info('Invalidated stale FCM device token.', [
                    'device_token_id' => $deviceToken->id,
                    'reason' => $fcmErrorCode ?: $errorStatus,
                ]);
            } else {
                Log::channel('notifications')->warning('FCM dispatch failed.', [
                    'device_token_id' => $deviceToken->id,
                    'status' => $response->status(),
                ]);
            }
        } catch (Throwable $e) {
            Log::channel('notifications')->error('FCM transport error.', [
                'device_token_id' => $deviceToken->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveAccessToken(): ?string
    {
        $credentialsPath = (string) config('services.fcm.credentials_path', '');
        if ($credentialsPath === '' || ! is_file($credentialsPath)) {
            return null;
        }

        $cacheKey = 'fcm_oauth_token_'.md5($credentialsPath);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($credentialsPath): ?string {
            $json = json_decode((string) file_get_contents($credentialsPath), true);
            if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
                return null;
            }

            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $json['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $json['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = "{$header}.{$claims}";
            $signature = '';
            $signed = @openssl_sign($signingInput, $signature, (string) $json['private_key'], OPENSSL_ALGO_SHA256);

            if (! $signed) {
                return null;
            }

            $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

            $tokenResponse = Http::asForm()->timeout(8)->post(
                (string) ($json['token_uri'] ?? 'https://oauth2.googleapis.com/token'),
                [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]
            );

            if (! $tokenResponse->successful()) {
                return null;
            }

            return $tokenResponse->json('access_token');
        });
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
