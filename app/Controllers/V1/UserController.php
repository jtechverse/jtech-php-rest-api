<?php

declare(strict_types=1);

namespace App\Controllers\V1;

use App\Models\User;
use Jtech\Http\Request;
use Jtech\Http\Response;
use Jtech\Http\Validator;
use Throwable;

/**
 * Contoh CRUD resource. Semua route di controller ini dilindungi
 * middleware `auth`; destroy khusus role admin (lihat routes/api.php).
 */
class UserController
{
    public function index(Request $request): Response
    {
        $perPage = max(1, (int) $request->input('per_page', 15));
        $page = max(1, (int) $request->input('page', 1));

        return Response::paginateResponse(
            User::query()->orderBy('created_at', 'DESC')->paginate($perPage, $page),
        );
    }

    public function show(User $user): Response
    {
        return Response::success($user->toArray());
    }

    public function store(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|string|unique:main.users,email',
            'password' => 'required|string|min:8',
        ]);
        if ($validator->fails()) {
            return Response::error('Validasi gagal.', 422, $validator->errors());
        }

        if (!filter_var((string) $request->input('email'), FILTER_VALIDATE_EMAIL)) {
            return Response::error('Validasi gagal.', 422, [
                'email' => ['Format email tidak valid.'],
            ]);
        }

        $isAdmin = ($request->user()?->role ?? null) === 'admin';
        $role = ($isAdmin && in_array($request->input('role'), ['admin', 'user'], true))
            ? $request->input('role')
            : 'user';

        $user = User::create([
            'name' => trim((string) $request->input('name')),
            'username' => $request->input('username') ? trim((string) $request->input('username')) : null,
            'email' => strtolower(trim((string) $request->input('email'))),
            'password' => password_hash((string) $request->input('password'), PASSWORD_DEFAULT),
            'role' => $role,
            'is_active' => true,
        ]);

        return Response::created($user->toArray(), 'User berhasil dibuat');
    }

    public function update(Request $request, User $user): Response
    {
        $data = [];

        if ($request->filled('name')) {
            $data['name'] = trim((string) $request->input('name'));
        }

        if ($request->filled('email')) {
            $email = strtolower(trim((string) $request->input('email')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return Response::error('Validasi gagal.', 422, [
                    'email' => ['Format email tidak valid.'],
                ]);
            }
            $data['email'] = $email;
        }

        if ($request->filled('username')) {
            $data['username'] = trim((string) $request->input('username'));
        }

        if ($request->filled('password')) {
            if (strlen((string) $request->input('password')) < 8) {
                return Response::error('Validasi gagal.', 422, [
                    'password' => ['Password minimal 8 karakter.'],
                ]);
            }
            $data['password'] = password_hash((string) $request->input('password'), PASSWORD_DEFAULT);
        }

        // Hanya admin yang boleh mengubah role/status aktif — input dari
        // user biasa diabaikan supaya tidak bisa eskalasi hak akses sendiri.
        if (($request->user()?->role ?? null) === 'admin') {
            if (in_array($request->input('role'), ['admin', 'user'], true)) {
                $data['role'] = $request->input('role');
            }
            if ($request->has('is_active')) {
                $data['is_active'] = (bool) $request->input('is_active');
            }
        }

        try {
            $user->update($data);
        } catch (Throwable $e) {
            if ((string) $e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'UNIQUE')) {
                return Response::error('Email atau username sudah dipakai.', 422, [
                    'email' => ['Email atau username sudah dipakai.'],
                ]);
            }
            throw $e;
        }

        return Response::success($user->toArray(), 'User berhasil diperbarui');
    }

    public function destroy(Request $request, User $user): Response
    {
        if ($request->user()?->id === $user->id) {
            return Response::error('Anda tidak dapat menghapus akun sendiri.', 422);
        }

        $user->delete();

        return Response::success(null, 'User berhasil dihapus');
    }
}
