<?php

declare(strict_types=1);

namespace App\Controllers\V1;

use InvalidArgumentException;
use Jtech\Http\Request;
use Jtech\Http\Response;
use Jtech\Http\Validator;
use Services\AuthService;

class AuthController
{
    public function __construct(
        private readonly AuthService $authService = new AuthService(),
    ) {
    }

    public function register(Request $request): Response
    {
        $rules = [
            'name' => 'required|string',
            'email' => 'required|string|unique:main.users,email',
            'password' => 'required|string|min:8',
        ];
        $username = $request->input('username');
        if ($username !== null && trim((string) $username) !== '') {
            $rules['username'] = 'string|unique:main.users,username';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return Response::error('Validasi gagal.', 422, $validator->errors());
        }

        $email = trim((string) $request->input('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::error('Validasi gagal.', 422, [
                'email' => ['Format email tidak valid.'],
            ]);
        }

        try {
            $result = $this->authService->register([
                'name' => (string) $request->input('name'),
                'email' => $email,
                'password' => (string) $request->input('password'),
                'username' => $username !== null ? (string) $username : null,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage(), 422, ['email' => [$e->getMessage()]]);
        }

        return Response::created([
            'user' => $result['user']->toArray(),
            'access_token' => $result['token'],
            'token_type' => 'Bearer',
        ], 'Pendaftaran user berhasil');
    }

    public function login(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string',
            'password' => 'required|string',
        ]);
        if ($validator->fails()) {
            return Response::error('Validasi gagal.', 422, $validator->errors());
        }

        try {
            $result = $this->authService->login(
                (string) $request->input('email'),
                (string) $request->input('password'),
            );
        } catch (InvalidArgumentException $e) {
            // Pesan kredensial/nonaktif dari service tidak membocorkan
            // apakah email terdaftar atau tidak untuk kasus kredensial.
            return Response::error($e->getMessage(), 401);
        }

        return Response::success([
            'user' => $result['user']->toArray(),
            'access_token' => $result['token'],
            'token_type' => 'Bearer',
        ], 'Login berhasil');
    }

    public function me(Request $request): Response
    {
        return Response::success($request->user()->toArray());
    }

    public function logout(Request $request): Response
    {
        $this->authService->logout($request->user());

        return Response::success(null, 'Anda berhasil logout');
    }
}
