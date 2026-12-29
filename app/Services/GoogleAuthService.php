<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleAuthService
{
    public function getClientId(): string
    {
        return trim((string) config('services.google.client_id', ''));
    }

    public function isEnabled(): bool
    {
        return $this->getClientId() !== '';
    }

    /**
     * Verify a Google Identity Services ID token against Google's official tokeninfo API.
     *
     * @return array{google_id: string, email: string, name: string, avatar_url: string|null}
     */
    public function verifyIdToken(string $credential): array
    {
        $clientId = $this->getClientId();
        if ($clientId === '') {
            throw new RuntimeException(
                'Integrasi Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID di file .env terlebih dahulu.',
                503
            );
        }

        $endpoint = (string) config('services.google.tokeninfo_endpoint', 'https://oauth2.googleapis.com/tokeninfo');
        $timeout = max(2, (int) config('services.google.timeout', 10));

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'BandungSiaga/1.0'])
                ->get($endpoint, ['id_token' => $credential]);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Layanan verifikasi Google tidak dapat dihubungi saat ini.',
                503,
                $exception
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException('Token autentikasi Google tidak valid atau telah kedaluwarsa.', 401);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('Respons verifikasi Google tidak valid.', 401);
        }

        $aud = (string) ($payload['aud'] ?? '');
        if (! hash_equals($clientId, $aud)) {
            throw new RuntimeException('Token Google tidak diterbitkan untuk aplikasi ini.', 401);
        }

        if (isset($payload['iss']) && ! in_array((string) $payload['iss'], ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new RuntimeException('Penerbit token Google tidak valid.', 401);
        }

        $expiresAt = isset($payload['exp']) && is_numeric($payload['exp']) ? (int) $payload['exp'] : 0;
        if ($expiresAt <= time()) {
            throw new RuntimeException('Sesi token Google sudah kedaluwarsa. Silakan coba lagi.', 401);
        }

        $googleId = trim((string) ($payload['sub'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($googleId === '' || $email === '' || ! $emailVerified) {
            throw new RuntimeException('Akun Google belum memiliki email terverifikasi.', 403);
        }

        $rawName = trim((string) ($payload['name'] ?? ''));
        $name = $rawName !== '' ? mb_substr($rawName, 0, 120) : explode('@', $email)[0];

        $picture = trim((string) ($payload['picture'] ?? ''));
        $avatarUrl = str_starts_with($picture, 'https://') ? mb_substr($picture, 0, 500) : null;

        return [
            'google_id' => $googleId,
            'email' => $email,
            'name' => $name,
            'avatar_url' => $avatarUrl,
        ];
    }
}
