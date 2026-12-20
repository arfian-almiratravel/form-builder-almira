# Handoff T00-BE-SCAFFOLD — Fondasi proyek

## Status

completed

## Ringkasan

- Scaffold Laravel 13 (`laravel/framework` v13.48.0) + official Laravel React starter kit (Inertia 3 + React 19 + TypeScript + Tailwind 4 + shadcn/ui + Fortify) berada di root `D:\form-haji`. Scaffold diambil dari `laravel/react-starter-kit` branch `main` commit `528c23be248f19a316048a1f8fbe3f74d6c73807` di folder sementara lalu disalin tanpa menimpa `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/**`, `.opencode/**`.
- Auth internal: registrasi publik dihapus (`GET/POST /register` → 404), verifikasi email tidak diwajibkan, hapus akun sendiri dihapus, 2FA/passkey/password-confirmation dinonaktifkan dari starter kit (hanya login/logout/reset-password/profil/ubah password dipertahankan), role `admin`/`cs` + `is_active`, middleware `EnsureUserIsActive`, login menolak akun nonaktif dengan pesan persis `Akun Anda dinonaktifkan. Hubungi Admin.`.
- Shared props Inertia `auth.user {id,name,email,role}`, `auth.can {manageForms,manageUsers,deleteSubmissions}`, `flash {success,error,info}`; root `/` redirect auth→`/forms`, guest→`/login`; stub route `forms.index`, `submissions.index`, `admin.forms.index`, `admin.users.index` dengan halaman placeholder minimal.
- Environment Docker Compose khusus proyek `form-haji` (PHP 8.5.13 + Node 24 + Composer, MySQL 8.4.13, Mailpit), database dev `form_haji` dan test `form_haji_test`, disk privat `files` & `form_assets`, queue `database`, upload limit 12M/16M, seeder Admin idempotent.
- Test T00 + starter kit yang tersisa: 41 passed (235 assertions), Pint dan PHPStan level 7 lulus, typecheck/build/check frontend lulus.
- Verifikasi selesai; menunggu orchestrator mengisi `.agent/STATE.md` bagian "Perintah proyek" (isi siap tempel di bawah) dan acceptance T00.

## File berubah

- `Dockerfile`, `docker-compose.yml`, `docker/php/local.ini`, `docker/mysql/init/01-create-test-database.sql`, `.dockerignore` — environment proyek Docker Compose khusus `form-haji` (PHP 8.5 + ekstensi `pdo_mysql`, `intl`, `zip`, `gd`, `mbstring`, `bcmath`, `pcntl`; Node 24 + Composer; upload limit 12M/16M; MySQL 8.4; Mailpit; inisialisasi DB test).
- `.env.example` — konfigurasi MySQL/Mailpit/queue dan placeholder kosong `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`.
- `.env` (lokal, di-ignore; tidak dilaporkan isinya) — `APP_KEY`, kredensial dev DB/root dan Admin dev lokal yang di-generate.
- `app/Enums/Role.php` — enum string-backed `admin`/`cs`.
- `app/Models/User.php` — cast `Role` + `is_active`, fillable `role`/`is_active`, `isAdmin()`, hapus `MustVerifyEmail`/2FA/passkey traits.
- `app/Http/Middleware/EnsureUserIsActive.php` — logout + invalidasi sesi + redirect login dengan flash error untuk user nonaktif; terpasang di group `web` via `bootstrap/app.php`.
- `app/Http/Middleware/HandleInertiaRequests.php` — shared props persis kontrak (tanpa field sensitif; guest `auth.user=null`, `auth.can` semua false).
- `app/Providers/FortifyServiceProvider.php`, `config/fortify.php` — registrasi/verifikasi email/2FA/passkey dinonaktifkan; `home=/forms`; custom `authenticateUsing` menolak akun nonaktif dengan pesan kontrak; reset password tetap aktif.
- `app/Providers/AppServiceProvider.php` — Gate `access-admin` hanya untuk role Admin.
- `app/Http/Controllers/Settings/ProfileController.php`, `SecurityController.php` — hapus destroy akun/2FA/passkey; profil & ubah password tetap.
- `routes/web.php`, `routes/settings.php` — root redirect, stub route Inertia, admin gate `can:access-admin`, route settings tanpa hapus akun/RequirePassword.
- `bootstrap/app.php` — daftarkan `EnsureUserIsActive` pada middleware `web`.
- `config/admin.php`, `database/seeders/AdminUserSeeder.php`, `database/seeders/DatabaseSeeder.php` — seeder Admin idempotent dari env `ADMIN_*` via config, skip aman jika kosong, tidak mencetak password.
- `config/filesystems.php` — disk privat `files` (`storage/app/private/files`) dan `form_assets` (`storage/app/private/form_assets`), `visibility=private`, `serve=false`.
- `database/migrations/2026_12_17_000000_add_role_and_is_active_to_users_table.php` — kolom `role` default `cs` (index) dan `is_active` default true (index). Migration passkey/2FA starter kit dihapus sebelum migrate pertama.
- `database/factories/UserFactory.php` — default role `cs`, `is_active=true`, state `admin()` dan `inactive()`.
- `phpunit.xml` — DB test MySQL `form_haji_test` di host `mysql` (bukan SQLite), username `form_haji`, password dari `.env`.
- `tests/TestCase.php` — `withoutVite()` agar test backend tidak bergantung build manifest frontend.
- `tests/Feature/Auth/AuthenticationTest.php`, `tests/Feature/Auth/PasswordResetTest.php`, `tests/Feature/ExampleTest.php`, `tests/Feature/Settings/ProfileUpdateTest.php`, `tests/Feature/Settings/SecurityTest.php` — test starter kit disesuaikan (login aktif/nonaktif, reset password, profil, ubah password, route hapus akun 405).
- `tests/Feature/T00/InternalAccessTest.php`, `InertiaSharedPropsTest.php`, `AdminSeederTest.php`, `EnvironmentConfigurationTest.php` — test acceptance T00.
- Frontend scaffold T00: `resources/js/pages/forms/index.tsx`, `resources/js/pages/submissions/index.tsx`, `resources/js/pages/admin/forms/index.tsx`, `resources/js/pages/admin/users/index.tsx` (placeholder minimal, akan diganti T01–T05); `resources/js/types/auth.ts`, `resources/js/types/global.d.ts` (tipe shared props); `resources/js/pages/auth/login.tsx` (hapus tautan register, tampilkan flash error); `resources/js/pages/settings/profile.tsx`, `security.tsx` (hapus hapus-akun/2FA/passkey/verifikasi); `resources/js/components/app-sidebar.tsx`, `app-header.tsx` (tautan placeholder `/forms`, `/submissions`); `resources/js/app.tsx` (hapus welcome); `vite.config.ts` (host 0.0.0.0, port 5175, strictPort); `package.json` + `package-lock.json` (uninstall `@laravel/passkeys`, `input-otp`); file starter kit untuk register/verify-email/2FA/passkey/confirm-password/dashboard/welcome/delete-user dihapus; generated Wayfinder diregenerasi.
- `public/build/**` — hasil build baseline (gitignored).

## Kontrak / skema / route

- Shared props (`HandleInertiaRequests`): `auth.user = {id,name,email,role} | null`, `auth.can = {manageForms,manageUsers,deleteSubmissions}` (true hanya Admin), `flash = {success,error,info}` dari session flash (default null), juga tersedia aman di halaman guest (login: `auth.user=null`, can false).
- Route final T00 (`php artisan route:list`):
    - `GET /` name `home` — auth → redirect `forms.index`, guest → redirect `login`.
    - `GET /forms` name `forms.index` (auth) → Inertia `forms/index`.
    - `GET /submissions` name `submissions.index` (auth) → Inertia `submissions/index`.
    - `GET /admin/forms` name `admin.forms.index` (auth + `can:access-admin`) → Inertia `admin/forms/index`; CS 403, guest redirect login.
    - `GET /admin/users` name `admin.users.index` (auth + `can:access-admin`) → Inertia `admin/users/index`; CS 403, guest redirect login.
    - Auth starter kit: `GET/POST /login` (`login`, `login.store`), `POST /logout` (`logout`), `GET/POST /forgot-password` (`password.request`, `password.email`), `GET /reset-password/{token}` & `POST /reset-password` (`password.reset`, `password.update`).
    - Settings: `GET/PATCH /settings/profile` (`profile.edit`, `profile.update`), `GET /settings/security` (`security.edit`), `PUT /settings/password` (`user-password.update`), `GET /settings/appearance` (`appearance.edit`), `GET /settings` redirect profile.
    - Tidak ada route `register`, `register.store`, `profile.destroy`, `dashboard`; `DELETE /settings/profile` → 405 (method tidak tersedia) dan user tetap ada. `GET/POST /register` → 404.
- Migration users: `role` string(20) default `cs` index, `is_active` boolean default true index; `users` tetap menyimpan `email_verified_at` nullable untuk kompatibilitas starter kit.
- Seeder: `php artisan db:seed --class=AdminUserSeeder --force` membaca `config('admin.seed')` dari `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`; `DatabaseSeeder` memanggilnya.

## Keputusan teknis

- Sumber starter kit: packagist `laravel/react-starter-kit` v1.0.1 masih Laravel 12, sehingga digunakan branch `main` resmi yang mensyaratkan Laravel 13 (`laravel/framework ^13.17`, Inertia Laravel ^3, Fortify ^1.45, Wayfinder ^0.1) pada commit `528c23be248f19a316048a1f8fbe3f74d6c73807`.
- Fitur auth opsional starter kit 2FA/passkey/password-confirmation/email-verification/registration dinonaktifkan karena tidak diminta kontrak T00; ini juga menutup jalur login passkey yang berpotensi melewati cek `is_active`. Reset password, profil, ubah password tetap aktif.
- `EnsureUserIsActive` ditempel ke group `web` (bukan hanya route `auth`) agar semua request terautentikasi—termasuk route Fortify/settings—tertolak saat user dinonaktifkan di tengah sesi; guest tidak terpengaruh.
- Login nonaktif: kredensial diverifikasi lebih dulu; hanya jika password cocok akun nonaktif mendapat pesan persis `Akun Anda dinonaktifkan. Hubungi Admin.`; password salah tetap pesan generik.
- Environment memakai Docker Compose project `form-haji` dengan volume named khusus `form_haji_vendor` dan `form_haji_node_modules` untuk kecepatan (bind mount `/mnt/d` 9p sangat lambat untuk vendor/node_modules; sebelum volume, 1 test ~35 detik; sesudah volume suite 41 test ~9 detik). Direktori host `vendor/` dan `node_modules/` dibiarkan kosong sebagai mount point (gitignored).
- Database test `form_haji_test` dibuat oleh init script MySQL dengan grant untuk user `form_haji`; `phpunit.xml` mengatur koneksi MySQL test; test memakai `RefreshDatabase` hanya pada DB test.
- Tidak ada dependency aplikasi baru di luar starter kit resmi; `laravel/chisel`, `laravel/sail`, `laravel/pao`, `laravel/pail` adalah bawaan starter kit (dev/kit). Tidak ada git init/commit/push.

## Environment dan perintah proyek (untuk `.agent/STATE.md`)

- Environment: Docker Compose untuk proyek ini saja (`name: form-haji`), file `docker-compose.yml`, image app `form-haji-app:local` (build dari `Dockerfile`). Service: `app` (PHP 8.5.13 CLI + Node v24.24.0 + npm 11.21.3 + Composer 2.11.2; ekstensi `pdo_mysql`, `intl`, `zip`, `gd`, `mbstring`, `bcmath`, `pcntl`, `fileinfo`), `mysql` (MySQL 8.4.13), `mailpit` (`axllent/mailpit:latest`). Semua container proyek lain tidak disentuh.
- Port host (semua bind `127.0.0.1`): aplikasi HTTP `8095` (container 8000), Vite `5175` (container 5175), MySQL `3310` (container 3306), Mailpit SMTP `1027` (container 1025), Mailpit UI `8027` (container 8025).
- Start/stop: `docker compose up -d` (pertama kali / setelah ubah Dockerfile: `docker compose up -d --build`); `docker compose ps`; `docker compose logs app --tail=100`. Jangan jalankan `docker compose down -v` (menghapus volume DB proyek ini); jangan sentuh project Docker lain.
- Perintah backend (jalankan di container `app`):
    - `docker compose exec app php artisan migrate`
    - `docker compose exec app php artisan migrate:status`
    - `docker compose exec app php artisan test`
    - `docker compose exec app composer test` (menjalankan `pint --parallel --test`, `phpstan analyse`, lalu `artisan test`)
    - `docker compose exec app vendor/bin/pint --test`
    - `docker compose exec app vendor/bin/phpstan analyse`
    - `docker compose exec app php artisan db:seed --class=AdminUserSeeder --force`
    - `docker compose exec app php artisan route:list`
    - `docker compose exec app php artisan wayfinder:generate --with-form`
    - (nanti) `docker compose exec app php artisan queue:work`
- Perintah frontend (di container `app`; jangan jalankan build di host):
    - `docker compose exec app npm run check` (`vp check`: lint + format check; `npm run check:fix` untuk auto-fix)
    - `docker compose exec app npm run types:check` (`tsc --noEmit`)
    - `docker compose exec app npm run build` (`vp build`; juga menjalankan plugin Wayfinder)
    - `docker compose exec app npm run dev` (Vite di 0.0.0.0:5175; tersedia di http://127.0.0.1:5175)
- Fresh environment (jika named volume vendor/node_modules belum ada/di-reset): `mkdir -p vendor node_modules` di root proyek, lalu `docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist` dan `docker compose run --rm --no-deps app npm ci`, kemudian `docker compose up -d`. Jangan jalankan `composer install`/`npm install` di host (toolchain PHP host tidak punya `pdo_mysql` dan upload limit host 2M).
- Database: dev `form_haji`, test `form_haji_test` (MySQL 8.4, InnoDB/utf8mb4). User aplikasi `form_haji`. Nama env kredensial: `DB_HOST` (`mysql` di container), `DB_PORT` (`3306`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`; nilai password ada di `.env` lokal dan **tidak dicantumkan** di handoff. Test memakai `phpunit.xml` (DB `form_haji_test`; password mengikuti `.env`).
- SMTP lokal: Mailpit service `mailpit`, SMTP dari container `mailpit:1025` (host `127.0.0.1:1027`), UI `http://127.0.0.1:8027`; `.env` lokal `MAIL_HOST=mailpit`, `MAIL_PORT=1025`.
- PHP upload efektif: `upload_max_filesize=12M`, `post_max_size=16M`, `memory_limit=512M` (`docker/php/local.ini`).
- Versi dependency aktual:
    - PHP 8.5.13 (CLI container), Laravel `13.48.0`, Inertia Laravel `3.8.0`, Fortify `1.45.0`, Wayfinder `0.1.23`, PHPUnit `12.5.50`, Larastan `3.16.0`, Pint `1.33.0`, Chisel `0.1.1` (starter kit), MySQL `8.4.13`.
    - Node v24.24.0, npm 11.21.3, Composer 2.11.2, React `19.3.1`, React DOM `19.3.1`, `@inertiajs/react` `3.11.0`, TypeScript `5.9.3`, Tailwind CSS `4.3.5` (`@tailwindcss/vite`), Vite via `vite-plus` 1.8.0 / `@voidzero-dev/vite-plus-core` 8.3.8001, lucide-react `0.475.0`, sonner `2.0.8`; shadcn/ui memakai komponen + token hasil starter kit resmi (Radix UI packages, `components.json`, Tailwind 4).
    - Diskon: versi persis paket Radix/transitive bisa dicek `docker compose exec app npm list --depth=0`.

## Invariant dan keamanan

- Registrasi publik dan hapus akun sendiri tidak tersedia di backend; route register 404 dan profile.destroy tidak terdaftar.
- User nonaktif: login ditolak dengan pesan persis (hanya setelah password valid); sesi aktif diakhiri middleware `EnsureUserIsActive` (logout, invalidasi sesi, regenerate token) dan request berikutnya guest.
- Shared props tidak mengirim model user mentah; hanya `id,name,email,role`; tidak ada password/remember_token/secret. `auth.can` dihitung di backend dari role.
- Route admin dilindungi middleware `auth` + Gate `can:access-admin`; CS 403, guest redirect login.
- Disk `files` dan `form_assets` privat di `storage/app/private/**`, tidak di disk public, `serve=false`.
- Seeder membaca secret hanya dari env/config; tidak mencetak password; email dinormalisasi lowercase; idempotent via `updateOrCreate` keyed email; skip aman bila env kosong.
- `.env` tidak dimasukkan ke handoff/evidence dan gitignored; tidak ada secret/PII nyata di test/fixture.

## Verifikasi

- `docker compose exec -T app php artisan migrate --force` — sukses di DB `form_haji`: 4 migration ran (`users`, `cache`, `jobs`, `add_role_and_is_active_to_users_table`), batch 1; `migrate:status` semua `Ran`.
- `docker compose exec -T app php artisan test` — **41 passed (235 assertions), duration ~8.9s**, DB MySQL `form_haji_test`. Test penting: `AuthenticationTest` (login aktif, nonaktif ditolak pesan persis, nonaktif + password salah tidak membocorkan status, logout, rate limit), `PasswordResetTest` (5 lulus), `ProfileUpdateTest` (5 lulus termasuk hapus akun 405), `SecurityTest` (3 lulus), `T00\InternalAccessTest` (root redirect, register 404 GET/POST, guest redirect, CS 403 admin, admin render halaman, sesi nonaktif ditolak middleware, route names), `T00\InertiaSharedPropsTest` (admin/cs/guest, tanpa field sensitif, flash), `T00\AdminSeederTest` (idempotent 2x + skip kosong), `T00\EnvironmentConfigurationTest` (DB test MySQL terpisah, disk privat, queue database, upload limit > 4MB).
- `docker compose exec -T app composer test` — Pint `PASS 52 files`, PHPStan `[OK] No errors` (level 7), test 41 passed.
- `docker compose exec -T app vendor/bin/pint --test` — PASS; `vendor/bin/phpstan analyse` — `[OK] No errors`.
- `docker compose exec -T app npm run types:check` — lulus (tsc --noEmit tanpa error).
- `docker compose exec -T app npm run check` — semua 81 file terformat, 53 file tanpa lint warning/error.
- `docker compose exec -T app npm run build` — `✓ 2289 modules transformed`, `✓ built in ~7.5s`, manifest `public/build/manifest.json` ada.
- `docker compose exec -T app php artisan route:list` — route T00 sesuai daftar di atas; `register`, `profile.destroy`, `dashboard` tidak ada.
- `docker compose exec -T app php -r 'echo ini_get("upload_max_filesize")."/".ini_get("post_max_size");'` — `12M/16M`; `memory_limit=512M`.
- `AdminUserSeeder` dijalankan dua kali di dev `form_haji` dan dua kali di `form_haji_test` (override `DB_DATABASE=form_haji_test`) — tetap `users=1, admins=1` di masing-masing DB; output hanya pesan selesai tanpa password.
- HTTP smoke via `curl` ke `http://127.0.0.1:8095`: `GET /` → 302 ke `/login`; `GET /login` → 200; `GET /register` → 404; `POST /register` → 404; `GET /forms` → 302 ke `/login`; HTML login memuat asset `build/assets/...`.
- `vendor/bin/wayfinder:generate --with-form` dijalankan setelah perubahan route; helper generated ada di `resources/js/actions`, `resources/js/routes`, `resources/js/wayfinder` (gitignored; jangan diedit manual).

## Risiko dan keterbatasan

- Halaman `forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index` adalah placeholder minimal buatan T00 dan wajib diganti T01/T02/T03/T04; shell/komponen UI final belum dikerjakan.
- `composer`/`npm` dijalankan di container `app`; host PHP tidak punya `pdo_mysql` dan upload limit 2M. Volume named `form_haji_vendor` dan `form_haji_node_modules` harus diisi ulang dengan `composer install` / `npm ci` bila volume hilang (jangan `docker compose down -v` karena juga menghapus volume DB proyek ini).
- Direktori host `vendor/` dan `node_modules/` sengaja kosong sebagai mount point; jangan dihapus saat container berjalan (bisa melepas mount; `mkdir -p` + restart container memulihkan).
- Route `user/confirm-password` bawaan Fortify masih terdaftar karena Fortify mendaftarkan route password-confirmation tanpa syarat, tetapi halaman/`RequirePassword` sudah dihapus dan tidak ada UI yang merujuknya; dapat dirapikan di task berikutnya bila perlu.
- `config/inertia.php` bawaan starter kit memiliki konfigurasi SSR `enabled=true`; SSR tidak dibangun/dijalankan di T00 dan tidak dipakai kontrak; build client-side berjalan normal.
- `public/build/**` dan file generated Wayfinder gitignored; setelah perubahan route backend jalankan `php artisan wayfinder:generate --with-form`, dan build frontend ulang untuk aset web. Test backend memakai `withoutVite()` sehingga tidak bergantung manifest.
- Belum ada git repository/commit (tidak diinisialisasi tanpa izin).
- `.env` lokal berisi kredensial dev yang di-generate (termasuk Admin dev lokal); nilainya tidak dicatat di handoff. `.env.example` memakai placeholder kosong.

## Pekerjaan lanjutan

- Orchestrator: tulis bagian "Perintah proyek" di `.agent/STATE.md` dari blok Environment di atas, update `tasks/TASKS.md`/STATE setelah review/accepted, lalu naikkan `T01-FE-SHELL` dan `T02-BE-BUILDER` menjadi `ready`.
- T01-FE-SHELL: ganti placeholder/shell starter kit, terapkan token UI Almira, navigasi berbasis role/`auth.can`, bersihkan sisa teks auth starter kit, pertahankan kontrak route yang ada; jalankan `npm run check`, `types:check`, `build`.
- T02-BE-BUILDER: ganti stub `admin.forms.index` dengan implementasi nyata; tambah route builder/publish/asset sesuai kontrak; jangan menyentuh `/forms` stub sebelum T03.
- Semua agent: gunakan perintah container di atas; jangan jalankan `migrate:fresh`/`reseed`/`db:wipe` di DB dev; test hanya ke `form_haji_test`.
