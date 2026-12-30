# Jtech PHP REST API

Scaffold aplikasi **REST API full** berbasis framework PHP custom **Jtech**
(router, ORM, migrasi, middleware, auth — tanpa Laravel/Symfony).

Repo ini adalah **aplikasi contohnya** (yang dibuat/di-clone pengguna).
Core engine-nya adalah package terpisah
[`jauhar/jtech`](https://github.com/jauhar-software/jtech-php) yang
di-install lewat Composer ke `vendor/`:

```bash
composer require jauhar/jtech:^1.0
```

Folder `package/` di checkout lokal **bukan** bagian repo ini (di-ignore
git) — itu checkout terpisah untuk mengembangkan core engine-nya.

## Fitur scaffold ini

- Bootstrap ala gateway referensi: `public/index.php` → `.env` → `Application`
  → `routes/api.php`, envelope JSON `{success, message, data}`.
- Auth contoh gaya gateway (tanpa modul billing/SPK/dll):
  `POST /auth/register`, `POST /auth/login`, `GET /auth/me`,
  `POST|DELETE /auth/logout` — Bearer token backed-by-DB, throttle login/register.
- Contoh CRUD resource `users` lengkap dengan route model binding,
  pagination, validasi, dan demo middleware `role:admin` pada destroy.
- Migrasi ULID (`users`, `api_tokens`, `rate_limits`), seeder admin,
  generator CLI (`make:controller`, `make:model`, `make:migration`, `make:seeder`).

## Syarat

- PHP ≥ 8.2 dengan ekstensi PDO (MySQL atau SQLite untukdevelopment/testing)
- Composer 2

## Mulai

```bash
git clone https://github.com/jtechverse/jtech-php-rest-api.git
cd jtech-php-rest-api
composer install
cp .env.example .env        # sesuaikan DB_* dengan punyamu
php jtech key:generate      # mengisi APP_KEY
php jtech migrate           # buat tabel users, api_tokens, rate_limits
php jtech db:seed           # opsional: user admin@example.com / password
php jtech serve             # http://127.0.0.1:8000
```

Untuk SQLite tinggal set di `.env`:

```dotenv
DB_DRIVER=sqlite
DB_DATABASE=database/database.sqlite
```

## Coba API-nya

```bash
# daftar
curl -X POST http://127.0.0.1:8000/api/v1/auth/register \
  -H 'Content-Type: application/json' \
  -d '{"name":"Budi","email":"budi@example.com","password":"rahasia123"}'

# respons: 201 { success, message, data: { user, access_token, token_type } }

# pakai token (ganti TOKEN dengan access_token di atas)
curl http://127.0.0.1:8000/api/v1/auth/me -H "Authorization: Bearer TOKEN"
curl http://127.0.0.1:8000/api/v1/users -H "Authorization: Bearer TOKEN"
curl -X POST http://127.0.0.1:8000/api/v1/auth/logout -H "Authorization: Bearer TOKEN"
```

Token berlaku 30 hari, satu token aktif per user (login baru mengganti token
lama), dan mati saat logout. Password disimpan dengan `password_hash`
(PASSWORD_DEFAULT). Role user baru selalu `user` — tidak bisa dipilih client
saat register; hanya admin yang bisa mengubah role lewat CRUD users.

## Endpoint

| Method | URI | Auth | Keterangan |
|---|---|---|---|
| GET | `/` | publik | status server + nama/versi |
| GET | `/api/v1/health` | publik | health check |
| POST | `/api/v1/auth/register` | publik, throttle 5/mnt | daftar user, langsung dapat token |
| POST | `/api/v1/auth/login` | publik, throttle 5/mnt | login email+password, dapat token |
| GET | `/api/v1/auth/me` | Bearer | profil user login |
| POST, DELETE | `/api/v1/auth/logout` | Bearer | matikan token aktif |
| GET | `/api/v1/users?page=&per_page=` | Bearer | daftar user (paginate) |
| POST | `/api/v1/users` | Bearer | buat user |
| GET | `/api/v1/users/{user}` | Bearer | detail user (model binding) |
| PUT, PATCH | `/api/v1/users/{user}` | Bearer | ubah user |
| DELETE | `/api/v1/users/{user}` | Bearer + role admin | hapus user (tidak bisa hapus diri sendiri) |

## Struktur folder

```
app/
  Controllers/V1/     AuthController, UserController (tipis: validasi + Response)
  Models/             User, ApiToken (ULID, koneksi 'main')
services/             AuthService (logika auth; pola service dari gateway referensi)
routes/api.php        semua route + daftar endpoint di komentar header
config/               db_connection.php (web, koneksi 'main'), database.php (migrator), app.php
database/
  migrations/         users, api_tokens, rate_limits
  seeders/            DatabaseSeeder (admin bawaan)
bootstrap/app.php     (new Application)->create(...)->run()
public/index.php      entry web
jtech                 CLI: serve, migrate, rollback, status, fresh,
                      route:list, env:check, key:generate, log:tail/clear,
                      cache:clear, make:* , db:seed
tests/                feature test HTTP end-to-end (SQLite sementara)
```

Alias middleware bawaan dari core: `auth`, `throttle` (alias lama `throtle`
juga diterima), `role:admin`, plus CORS & validation-exception global.

## Perintah CLI

```bash
php jtech serve [--port=8000]
php jtech migrate | status | rollback | fresh
php jtech route:list
php jtech make:controller NamaController [--api] [--model=Model]
php jtech make:model Nama [-m]
php jtech make:migration nama_migrasi
php jtech make:seeder Nama
php jtech db:seed [--class=NamaSeeder]
php jtech key:generate | env:check | log:tail | cache:clear
```

## Jadwal (Schedule)

Tugas berkala didefinisikan di `app/Schedule/schedule.php` memakai
`Jtech\Schedule\Scheduler` dari core engine (callable PHP atau command CLI,
helper `everyMinutes()`, `hourlyAt()`, `dailyAt('03:00')`, `weeklyOn()`,
`monthlyOn()`, `weekdays()`, atau ekspresi cron langsung).

```bash
php jtech schedule:list          # daftar event + cron + status due
php jtech schedule:run           # jalankan event yang due sekarang
php jtech schedule:run --force   # paksa semua event (abaikan dedupe per menit)
```

Contoh bawaan: `tokens:prune-expired` (hapus Bearer token kedaluwarsa,
tiap hari 03:00), `rate-limits:prune` (tiap jam menit :15), dan
`cache:clear-expired` (command `cache:clear`, tiap hari 04:00).

Di production, panggil `schedule:run` **tiap menit** lewat cron sistem —
dedupe per menit di core mencegah eksekusi ganda bila pemanggilan tumpang-tindih:

```cron
* * * * * cd /path/ke/project && php jtech schedule:run >> /dev/null 2>&1
```

Di Windows (Laragon/XAMPP), buat Task Scheduler yang menjalankan
`php jtech schedule:run` tiap menit dengan working directory folder project.

## Test & CI

```bash
composer test    # vendor/bin/phpunit
```

Feature test menjalankan migrasi ke SQLite sementara dan menyalakan server
`php -S` sungguhan — tidak butuh MySQL. CI (GitHub Actions) menjalankan
lint + test yang sama di PHP 8.2/8.3/8.4 untuk setiap push & PR.

## Keamanan singkat

- `.env` tidak pernah di-commit (`.env.example` hanya placeholder).
- Password: `password_hash`/`password_verify`. Token Bearer: HMAC dengan
  secret server + hash SHA-256 tersimpan di DB; token tidak bisa dipalsukan
  hanya dengan mengetahui user_id.
- Register tidak menerima `role` dari client; update role/`is_active`
  hanya untuk admin.
- Rate limit login/register 5/menit per IP. Driver default `file`;
  `RATE_LIMIT_DRIVER=database` memakai tabel `rate_limits` (MySQL/SQLite).
