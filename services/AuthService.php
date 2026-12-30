<?php

declare(strict_types=1);

namespace Services;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\Carbon;
use InvalidArgumentException;
use Jtech\Auth\Bearer;
use Throwable;

/**
 * Logika auth aplikasi starter: register, login, logout, dan data profil.
 *
 * Pola mengikuti AuthController gateway referensi, dengan penyesuaian:
 * - login memakai email (bukan username),
 * - role TIDAK diterima dari client saat register (selalu 'user'),
 *   berbeda dengan gateway yang menerima role dari request,
 * - kredensial salah selalu berbalas pesan yang sama (anti user-enumeration).
 */
class AuthService
{
    private const TOKEN_TTL_DAYS = 30;

    /**
     * @param  array{name: string, email: string, password: string, username?: string|null}  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data): array
    {
        $email = strtolower(trim($data['email']));
        $username = isset($data['username']) && trim((string) $data['username']) !== ''
            ? trim((string) $data['username'])
            : null;

        try {
            $user = User::create([
                'name' => trim($data['name']),
                'username' => $username,
                'email' => $email,
                'password' => password_hash($data['password'], PASSWORD_DEFAULT),
                'role' => 'user',
                'is_active' => true,
            ]);
        } catch (Throwable $e) {
            if ((string) $e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'UNIQUE')) {
                throw new InvalidArgumentException('Email atau username sudah dipakai.');
            }
            throw $e;
        }

        return [
            'user' => $user,
            'token' => $this->issueToken($user),
        ];
    }

    /**
     * @return array{user: User, token: string}
     */
    public function login(string $email, string $password): array
    {
        $user = User::where('email', strtolower(trim($email)))->first();

        if (!$user || !password_verify($password, (string) $user->password)) {
            throw new InvalidArgumentException('Kredensial tidak sah.');
        }

        if (!$user->isActive()) {
            throw new InvalidArgumentException('Akun anda nonaktif.');
        }

        return [
            'user' => $user,
            'token' => $this->issueToken($user),
        ];
    }

    public function logout(User $user): void
    {
        $token = ApiToken::where('user_id', $user->id)->first();
        $token?->force_delete();
    }

    private function issueToken(User $user): string
    {
        $token = Bearer::make($user);

        ApiToken::updateOrCreate(
            ['user_id' => $user->id],
            [
                'token' => hash('sha256', $token),
                'expires_at' => Carbon::now()->addDays(self::TOKEN_TTL_DAYS),
                'last_used_at' => null,
            ],
        );

        return $token;
    }
}
