# Brief T00-BE-SCAFFOLD — Fondasi proyek (gate berurutan)

## Tujuan

Aplikasi Laravel 13 + Inertia React/TypeScript + Tailwind + shadcn/ui berdiri di root `D:\form-haji` tanpa menimpa dokumen proyek, dengan auth internal (tanpa registrasi publik), role `admin`/`cs`, status aktif, database dev + test MySQL terpisah, disk privat, queue `database`, dan perintah proyek terdokumentasi di handoff. Semua acceptance M00 yang dapat diuji otomatis lulus.

## Modul dan referensi

- Task: `T00-BE-SCAFFOLD` (lihat `tasks/TASKS.md` §T00-BE-SCAFFOLD)
- Dokumen acuan:
    - `AGENTS.md` (terutama §2, §4, §6 scaffold exception, §9, §11)
    - `docs/00-scope.md` §3–§5.1
    - `docs/01-architecture.md` §2–§3, §8–§10
    - `docs/02-data-model.md` §2.1 (users) bila perlu
    - `docs/04-contracts.md` §1–§2 (shared props, root, auth, starter kit)
    - `docs/08-decisions.md` D-01–D-03, D-20–D-23, D-25
    - `docs/09-verification.md` §1–§5
- Acceptance: AC-01, AC-02, AC-03, AC-04, AC-07, AC-08; AC-62 (test di DB terpisah, Pint/PHPStan bila ada).

## Dependency dan konteks state

- Task sebelumnya: tidak ada. Ini gate berurutan; FE belum mulai sampai T00 accepted.
- Environment/perintah proyek: belum ditetapkan — T00 wajib menetapkan dan mencatatnya di handoff untuk ditulis orchestrator ke `.agent/STATE.md`.
- Observasi environment host (per 2026-12-17, perlu diverifikasi worker):
    - Repo `/mnt/d/form-haji` hanya berisi `AGENTS.md`, `docs/`, `tasks/`, `.agent/`, `.opencode/`; tidak ada file Laravel/git.
    - Host: PHP 8.5.4 CLI, Composer 2.9.5, Node v22.22.1; **modul PHP `pdo_mysql` tidak ada** di PHP host; `upload_max_filesize=2M`, `post_max_size=8M`.
    - Docker tersedia dan sudah ada container proyek lain (`almira-hris-*`, `wadesk-*`, `hrmgo-*`). Port host terpakai: 8000, 8001, 8081, 3306/3307 (cek ulang). **Jangan menyentuh/menghapus/memakai container, volume, database, atau port proyek lain.**
    - Buat environment proyek ini sendiri (disarankan Docker Compose khusus `form-haji` dengan service PHP + MySQL 8, image PHP dengan `pdo_mysql`, upload limit ≥ 8M/12M; atau cara lain yang Anda buktikan bekerja). Pilih port host bebas dan catat.
- Larangan: jangan `migrate:fresh`, `migrate:reset`, `db:wipe` pada database dev/shared/produksi; jangan hapus container/volume proyek lain; jangan `git push`/commit tanpa izin; jangan inisialisasi git tanpa persetujuan.

## Ruang lingkup

1. Scaffold Laravel 13 + starter kit resmi React/Inertia + TypeScript di root `D:\form-haji`. Karena direktori tidak kosong: scaffold di direktori sementara (bukan di repo lain) lalu salin tanpa menimpa `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/**`, `.opencode/**`. Pastikan file starter kit lengkap (artisan, composer, package.json, vite, tsconfig, resources/js, resources/css, routes, config, bootstrap, public, dll.).
2. Konfigurasi environment & database:
    - `.env.example` dengan placeholder kosong untuk `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`; `.env` lokal untuk dev (jangan masukkan secret nyata ke repo/handoff/evidence; `.env` tidak boleh berisi password asli yang ditulis ke dokumen).
    - MySQL: database dev `form_haji`, database test `form_haji_test`. `phpunit.xml` / `.env.testing` mengarah ke `form_haji_test`; **jangan SQLite untuk test fitur utama**.
    - Queue driver `database` (tabel jobs/failed_jobs ada).
    - Disk privat `files` dan `form_assets` di `config/filesystems.php` (bukan disk publik); arahkan ke storage privat.
    - Pastikan limit upload PHP di environment proyek ≥ 4 MB (`upload_max_filesize` ≥ 8M, `post_max_size` ≥ 12M) dan buktikan nilainya.
    - Pilih port aplikasi/Vite/MySQL yang bebas; catat di handoff.
3. Auth internal:
    - Hapus registrasi publik: `GET/POST /register` → 404 (hapus route + controller/request terkait bila aman). Tautan register di UI boleh tetap ada untuk dihapus T01, tetapi route wajib 404.
    - Verifikasi email tidak diwajibkan; hapus ability "delete own account" (route + UI/controller terkait).
    - Pertahankan login/logout/forgot-password/reset-password, profil, dan ubah password starter kit.
    - Tambah migration users: `role` (`admin`/`cs`, default `cs`), `is_active` boolean default true; cast enum `App\Enums\Role` (string-backed `admin`/`cs`).
    - Middleware `EnsureUserIsActive`: user nonaktif pada sesi aktif ditolak pada request berikutnya (logout + redirect login dengan pesan error `"Akun Anda dinonaktifkan. Hubungi Admin."` atau 403/redirect yang diuji; pastikan sesi tidak bisa mengakses route auth). Terapkan ke semua route `web` terautentikasi.
    - Login menolak akun nonaktif dengan pesan persis: `Akun Anda dinonaktifkan. Hubungi Admin.` (implementasi lewat validasi login/listener; jangan bocorkan status akun selain pesan itu).
4. Shared props Inertia (semua halaman terautentikasi), persis kontrak `docs/04-contracts.md` §1:
    - `auth.user {id, name, email, role}` — tanpa password/secret/remember_token.
    - `auth.can {manageForms, manageUsers, deleteSubmissions}` — true hanya untuk `role === 'admin'`.
    - `flash {success, error, info}` — dari session flash, default null.
    - Pastikan shared props juga tersedia/aman untuk halaman guest (mis. login) sesuai pola starter kit.
5. Routing dasar:
    - `GET /` name `home`: auth → redirect `/forms`; guest → redirect `/login`.
    - `GET /forms` name `forms.index` (auth) → Inertia `forms/index` props minimal (mis. `{}`).
    - `GET /submissions` name `submissions.index` (auth) → Inertia `submissions/index` props minimal.
    - `GET /admin/forms` name `admin.forms.index` (auth + Admin only) → Inertia `admin/forms/index` props minimal.
    - `GET /admin/users` name `admin.users.index` (auth + Admin only) → Inertia `admin/users/index` props minimal.
    - CS/guest yang akses `/admin/*`: guest redirect login; CS 403. Gunakan Gate/Policy atau middleware role; route name persis.
    - Buat halaman placeholder minimal (komponen React sederhana) untuk 4 halaman di atas agar route dapat dirender; T01 akan menggantinya. Jangan buat fitur UI final.
6. Seeder Admin lokal/testing idempotent:
    - Membaca `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` dari env/config (jangan hardcode password nyata di repo).
    - Idempotent: jika email sudah ada, update data tanpa duplikat (atau tidak membuat duplikat); role `admin`, `is_active=true`.
    - Jika env tidak diisi, jangan crash; lewati/beri pesan jelas tanpa mencetak password. `.env.example` memakai placeholder kosong.
7. Environment proyek (Docker Compose atau host):
    - Siapkan cara menjalankan PHP artisan/test/Composer dan Node/npm di environment proyek. Jika memakai Docker Compose, simpan `docker-compose.yml` (dan konfigurasi PHP/nginx bila perlu) di root, gunakan nama project/service khusus, port bebas, volume project-specific, dan jangan menyentuh proyek lain.
    - Jika toolchain hanya ada di container, semua perintah dijalankan lewat container. Pastikan `pdo_mysql`, `intl`, `zip`, `gd`/`fileinfo` tersedia.
    - Pastikan migrations dapat dijalankan ke `form_haji`, test dapat dijalankan ke `form_haji_test`, dan Node typecheck/build baseline dapat dijalankan.
8. Test dasar otomatis (feature test Laravel, database `form_haji_test`):
    - User aktif dapat login; user nonaktif gagal login dengan pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`.
    - User yang dinonaktifkan setelah login ditolak pada request berikutnya oleh middleware.
    - Root `/`: guest → `/login`; auth → `/forms`.
    - `GET/POST /register` → 404.
    - CS mendapat 403 pada `/admin/forms` dan `/admin/users`; guest diarahkan ke login.
    - Shared props Inertia: `auth.user` tanpa field sensitif, `auth.can` benar untuk admin vs cs, `flash` ada.
    - Route stub `forms.index`, `submissions.index`, `admin.forms.index`, `admin.users.index` merender nama halaman Inertia yang benar untuk user berhak.
    - Seeder Admin idempotent (jalankan dua kali, tetap satu baris; gunakan env test).
    - Pastikan test menggunakan database test `form_haji_test` dan tidak bergantung pada database dev.
9. Verifikasi baseline frontend: jalankan `npm run types:check` (atau `npx tsc --noEmit` bila script tidak ada) dan `npm run build` di environment proyek; catat script aktual di handoff. Jika generasi Wayfinder diperlukan, jalankan lewat perintah resmi.
10. Handoff `.agent/handoffs/T00-BE-SCAFFOLD.md` wajib memuat:

- versi aktual Laravel, PHP, Inertia, React, TypeScript, Tailwind, shadcn/ui, dll.;
- environment final: host/Docker Compose, nama service, port aplikasi/Vite/MySQL, path/perintah menjalankan artisan/test/composer/npm, nama DB dev/test, kredensial DB **tanpa password asli** (sebut nama env/var saja), lokasi file konfigurasi;
- daftar route (`route:list` ringkas), file berubah penting, putusan teknis, hasil verifikasi (jumlah test lulus/gagal, hasil build/typecheck, migrate output ringkas);
- catatan bahwa halaman placeholder UI dibuat T00 dan akan diganti T01;
- risiko/keterbatasan dan next step.

## Di luar ruang lingkup

- Fitur builder/form/submission/wilayah/file upload/draft/submit/export/email.
- Halaman UI final, token desain, shell/navigasi (dikerjakan T01-FE-SHELL).
- Package/dependency di luar starter kit resmi (kecuali kebutuhan environment PHP/Docker untuk `pdo_mysql` dsb.; jangan menambah paket Composer/npm aplikasi tanpa persetujuan).
- Inisialisasi git, commit, atau push.
- Mengubah/menghapus proyek lain di mesin ini.

## File yang boleh diubah

- Semua file scaffold Laravel di root `D:\form-haji`: `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/**`, `public/**`, `storage/**` (struktur), `composer.json`, `composer.lock`, `artisan`, `phpunit.xml`, `phpstan.neon`, `.env.example`, `.env` (lokal, tidak dilaporkan isinya), `.env.testing`, `docker-compose*.yml`, `Dockerfile*`, config container/php lain di root, `README` bila perlu.
- Khusus T00 (scaffold exception): `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `package.json`, lockfile JS, `vite.config.*`, `tsconfig.json`, `components.json`.
- `.agent/handoffs/T00-BE-SCAFFOLD.md`.

## File yang tidak boleh diubah

- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`.
- Container/volume/database proyek lain (`almira-hris-*`, `wadesk-*`, `hrmgo-*`).

## Kontrak/spesifikasi kunci

- Shared props (`docs/04-contracts.md` §1): `auth.user {id,name,email,role}`, `auth.can {manageForms,manageUsers,deleteSubmissions}`, `flash {success,error,info}`.
- Root `/` name `home`: auth → `/forms`, guest → `/login`.
- Route stub names/paths: `forms.index` = `GET /forms` → `forms/index`; `submissions.index` = `GET /submissions` → `submissions/index`; `admin.forms.index` = `GET /admin/forms` → `admin/forms/index` (Admin); `admin.users.index` = `GET /admin/users` → `admin/users/index` (Admin).
- Registrasi `/register` → 404; pesan akun nonaktif persis `"Akun Anda dinonaktifkan. Hubungi Admin."`.
- Database test wajib MySQL `form_haji_test`, bukan SQLite, bukan `form_haji`.
- Disk privat bernama `files` dan `form_assets`; queue `database`; upload PHP ≥ 4 MB.
- Seeder Admin idempotent dari env (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`) dengan placeholder kosong di `.env.example`.
- Jangan menaruh secret/password nyata di repo, handoff, log, atau evidence.

## Acceptance criteria

1. Scaffold Laravel 13 + starter kit React/Inertia/TS terpasang di root dan dokumen proyek (`AGENTS.md`, `docs/**`, `tasks/**`, `.agent/**`, `.opencode/**`) tidak berubah/tertimpa.
2. `GET/POST /register` → 404; login/logout/reset password/profil/ubah password tetap berfungsi; hapus akun sendiri tidak tersedia.
3. User aktif login sukses; user nonaktif ditolak dengan pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`; akun yang dinonaktifkan di tengah sesi ditolak middleware pada request berikutnya.
4. `GET /` mengarahkan auth ke `/forms` dan guest ke `/login`.
5. Shared props `auth.user`, `auth.can`, `flash` sesuai kontrak dan tidak membocorkan field sensitif.
6. CS mendapat 403 di `/admin/forms` dan `/admin/users`; guest redirect login; admin dapat mengakses dan halaman Inertia yang benar dirender.
7. Migration berjalan di `form_haji`; test berjalan di `form_haji_test`; seeder Admin idempotent tanpa password nyata di repo.
8. Disk `files` & `form_assets` privat terkonfigurasi, queue `database` terkonfigurasi, limit upload PHP ≥ 4 MB terbukti.
9. `php artisan test` untuk test T00 lulus; typecheck/build baseline frontend lulus (atau dijelaskan bila script berbeda).
10. Handoff mencatat environment/perintah/port/versi secara lengkap untuk dipindahkan orchestrator ke `.agent/STATE.md`.

## Verifikasi wajib

- `php artisan migrate` di environment proyek (DB `form_haji`) — output ringkas.
- `php artisan test` di environment proyek (DB `form_haji_test`) — lampirkan jumlah test lulus/gagal dan nama test penting.
- `php artisan route:list` — ringkas route T00.
- Cek limit upload PHP efektif (`upload_max_filesize`, `post_max_size`) — output.
- Baseline frontend: `npm run types:check` (atau setara) dan `npm run build` — hasil.
- `vendor/bin/pint --test` dan `vendor/bin/phpstan analyse` bila tersedia/dikonfigurasi; jika belum ada, catat.
- Seeder Admin dijalankan dua kali di DB test/dev untuk bukti idempotent (jangan tampilkan password).
- Semua bukti disanitasi (tanpa `.env`, token, password, cookie, PII).

## Laporan wajib

Tulis `.agent/handoffs/T00-BE-SCAFFOLD.md` mengikuti `.agent/templates/HANDOFF.md`.
Jangan mengklaim selesai tanpa bukti. Jika blocked (mis. Docker tidak bisa jalan, dependency tidak tersedia), tulis bagian yang terhenti, langkah yang sudah dicoba, dan keputusan yang dibutuhkan orchestrator/pengguna.
