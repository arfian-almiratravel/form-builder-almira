# Handoff T05-BE-USERS — Backend manajemen pengguna

## Status

completed

## Ringkasan

- Mengganti stub `admin.users.index` dengan implementasi backend M04 penuh di `/admin/users`: daftar semua user (urut `name` lalu `id`, tanpa pagination), buat user, dan ubah user; semua di group admin (`auth` + `can:access-admin`), nama/path route persis `docs/04-contracts.md` §7/§8.
- Menambah `UserPolicy` (Admin aktif saja untuk viewAny/view/create/update; tidak ada delete), Form Request `StoreUserRequest`/`UpdateUserRequest` (validasi ketat + normalisasi email lowercase/trim + rule `Password::defaults()` terpasang), dan `UserManagementService` transaksional dengan guard self/last-active-admin memakai `lockForUpdate()`.
- Respons sukses/error sesuai kontrak: redirect back + `flash.success` `"Pengguna dibuat."`/`"Pengguna diperbarui."`, error validasi key `name`/`email`/`role`/`is_active`/`password`/`password_confirmation`; guard gagal → error pada `is_active`/`role` tanpa perubahan data.
- Activity log aman: `user_created` (`user_id`, `role`, `is_active`), `user_updated` (`user_id`, `changed_fields` berisi nama kolom), `user_deactivated` (`user_id`) hanya saat transisi aktif → nonaktif; tanpa email/nama/password.
- Menghapus route `settings/appearance` (`appearance.edit`) dari `routes/settings.php`; route profile/security/password tetap.
- Menambah 26 feature test T05; total suite backend **193 passed (3230 assertions)**; Pint dan PHPStan level 7 lulus. Tidak ada migration baru, tidak menyentuh frontend/Wayfinder/dokumen kontrak/STATE/tasks, tidak commit/push.

## File berubah

- `routes/web.php` — ganti stub `admin.users.index` dengan `Admin\UserController@index`, tambah `admin.users.store` (`POST /admin/users`) dan `admin.users.update` (`PUT /admin/users/{user}`, `whereNumber('user')`).
- `routes/settings.php` — hapus route `settings/appearance` (`appearance.edit`); route `settings/profile`, `settings/security`, `settings/password` tetap.
- `app/Http/Controllers/Admin/UserController.php` (baru) — index/store/update; payload props kontrak; delegasi logika ke service; `Gate::authorize` viewAny/create/update.
- `app/Http/Requests/Admin/StoreUserRequest.php` (baru) — validasi create + normalisasi email lowercase/trim + `authorize()` Admin aktif.
- `app/Http/Requests/Admin/UpdateUserRequest.php` (baru) — validasi update (email unik mengabaikan diri sendiri, password opsional nullable + confirmed + `Password::defaults()`, `password_confirmation` `required_with:password`).
- `app/Policies/UserPolicy.php` (baru) — `viewAny`/`view`/`create`/`update` hanya Admin aktif; `delete` selalu false.
- `app/Services/UserManagementService.php` (baru) — create/update transaksional, hash password via cast `hashed`, guard self & last active admin, activity log aman.
- `app/Providers/AppServiceProvider.php` — registrasi eksplisit `Gate::policy(User::class, UserPolicy::class)`.
- `tests/Feature/T05/T05TestCase.php`, `UserManagementAccessAndRouteTest.php`, `UserManagementIndexTest.php`, `UserManagementStoreTest.php`, `UserManagementUpdateTest.php`, `UserManagementGuardAndRegressionTest.php` (baru) — 26 feature test T05.
- `.agent/handoffs/T05-BE-USERS.md` — laporan ini.

Tidak berubah: `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `database/migrations/**`, `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`, dependency.

## Kontrak / skema / route

- Route terverifikasi `php artisan route:list --path=admin/users`:
    - `GET /admin/users` — `admin.users.index` — Inertia `admin/users/index`, props `{users: Array<{id,name,email,role,is_active,created_at}>}` urut `name` lalu `id`, semua user aktif & nonaktif, tanpa password/remember_token, `created_at` ISO 8601 UTC.
    - `POST /admin/users` — `admin.users.store` — Inertia, body `{name,email,password,password_confirmation,role,is_active?}`.
    - `PUT /admin/users/{user}` — `admin.users.update` — Inertia, body `{name,email,role,is_active,password?,password_confirmation?}`.
- Tidak ada route hapus user (tidak ada `admin.users.destroy` dan tidak ada method `DELETE` pada path `admin/users/*`).
- Route settings (`php artisan route:list --path=settings`): `settings` redirect, `PUT settings/password` (`user-password.update`), `GET/PATCH settings/profile` (`profile.edit`/`profile.update`), `GET settings/security` (`security.edit`); `appearance.edit` tidak ada dan `GET /settings/appearance` → 404.
- Validasi store: `name` required string max 255 (trim); `email` required email max 255 (trim + lowercase, unik case-insensitive); `password` required string `Password::defaults()` (min 8 bawaan starter kit) + confirmed; `role` in `admin,cs`; `is_active` opsional boolean default true.
- Validasi update: `name`/`email`/`role`/`is_active` wajib; email unik mengabaikan user target; `password` nullable (kosong/null → tidak diubah), jika diisi confirmed + `Password::defaults()`; `password_confirmation` `required_with:password`.
- Activity log: `user_created` metadata `{user_id, role, is_active}`; `user_updated` metadata `{user_id, changed_fields: list<nama_kolom>}`; `user_deactivated` metadata `{user_id}` hanya saat aktif → nonaktif.

## Keputusan teknis

- **Pesan guard** (`UserManagementService` const): self nonaktif `"Anda tidak dapat menonaktifkan akun Anda sendiri."` (`is_active`); self turun role `"Anda tidak dapat menurunkan role akun Anda sendiri."` (`role`); Admin aktif terakhir nonaktif `"Tidak dapat menonaktifkan Admin aktif terakhir."` (`is_active`); Admin aktif terakhir turun role `"Tidak dapat menurunkan role Admin aktif terakhir."` (`role`). Jika self & last-admin bersamaan, pesan self dipakai pada field terkait (tidak duplikat).
- **Race safety**: `update()` di dalam `DB::transaction`; mengunci semua baris Admin aktif (`role=admin, is_active=true`) dengan `lockForUpdate()` urut `id` lebih dulu, lalu mengunci baris target, baru menghitung sisa Admin aktif selain target; gagal guard → `ValidationException` tanpa tulis/log. Semua Admin aktif dihitung ulang dari hasil lock (current read) sehingga dua perubahan bersamaan tidak bisa sama-sama lolos.
- **Password**: memakai `Password::defaults()` (mengembalikan rule `Password::default()`, default min 8) konsisten dengan starter kit, tidak melemahkan aturan. Password hanya diisi ke model saat tidak null/string kosong; cast `hashed` melakukan hash; `password_confirmation` tidak pernah disimpan/dilog.
- **Update no-op**: perubahan sukses tetap mencatat `user_updated` dengan `changed_fields: []` bila tidak ada kolom berubah (sesuai kontrak sukses selalu log `user_updated`); data tidak ditulis ulang bila tidak dirty.
- **Email**: `prepareForValidation` melakukan trim + `Str::lower`; service juga menormalkan lowercase; MySQL collation `utf8mb4_unicode_ci` + rule unique setelah normalisasi menutup duplikat case-insensitive.
- **Index query**: memilih hanya kolom `id,name,email,role,is_active,created_at` (tanpa password/remember_token), satu query tanpa N+1.
- **Otorisasi berlapis**: middleware route `auth` + `can:access-admin`, `EnsureUserIsActive` pada group web, `authorize()` Form Request (Admin aktif), `Gate::authorize` di controller via `UserPolicy`, dan `Gate::policy` eksplisit di `AppServiceProvider`.
- **Settings**: route appearance dihapus tanpa menghapus controller/middleware `HandleAppearance` (cookie tema tidak terkait route dan tetap dipakai root view).

## Verifikasi

- `docker compose exec -T app php artisan test --filter=T05` — **26 passed (429 assertions)**, duration ~6.3s; rincian kelas:
    - `T05\UserManagementAccessAndRouteTest` (6): 3 route nama/path/method persis + tidak ada delete route; appearance hilang + profile/security/password tetap; guest redirect login & JSON 401; CS 403 tanpa perubahan data; Admin nonaktif ditolak middleware; Admin render komponen `admin/users/index`.
    - `T05\UserManagementIndexTest` (1): props persis urut `name` lalu `id`, semua user termasuk nonaktif, role/is_active tipe benar, `created_at` ISO UTC, tanpa password/remember_token.
    - `T05\UserManagementStoreTest` (3): buat Admin default `is_active=true` + email lowercase/trim + password hashed + flash `"Pengguna dibuat."` + log `user_created` aman; buat CS nonaktif; 11 kasus validasi (name/email/password/role/is_active/duplikat case-insensitive) ditolak tanpa membuat user/log.
    - `T05\UserManagementUpdateTest` (7): update nama/email/role sukses + log `user_updated` aman; deaktivasi log `user_updated` + `user_deactivated` dan reaktivasi tidak menambah log deactivated; password optional (omitted/empty/null) hash tetap; update password hash berubah + login dengan password baru; password lemah/mismatch/tanpa konfirmasi ditolak hash tetap; email unik abaikan diri sendiri & tolak milik user lain case-insensitive; validasi field invalid tanpa mengubah data.
    - `T05\UserManagementGuardAndRegressionTest` (9): self nonaktif/turun role/keduanya ditolak; Admin tunggal self nonaktif ditolak; Admin lain menonaktifkan Admin kedua saat masih ada Admin aktif lain boleh; guard last-active-admin non-self lewat service (deactivate/turun role) ditolak; CS boleh dinonaktifkan & log deactivated hanya pada transisi; regresi login nonaktif ditolak pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`, sesi aktif ditolak middleware, aktivasi kembali login sukses; metadata seluruh action bebas email/nama/password.
- `docker compose exec -T app composer test` — **EXIT 0**: `config:clear`, Laravel Pint PASS **158 files**, PHPStan level 7 `[OK] No errors`, **193 passed (3230 assertions)** (167 test lama + 26 test T05), duration ~42.9s di MySQL `form_haji_test`.
- `docker compose exec -T app vendor/bin/pint --test` — PASS 158 files; `vendor/bin/phpstan analyse` — `[OK] No errors`.
- `docker compose exec -T app php artisan route:list --path=admin/users` — 3 route: `GET admin/users` (`admin.users.index`), `POST admin/users` (`admin.users.store`), `PUT admin/users/{user}` (`admin.users.update`).
- `docker compose exec -T app php artisan route:list --path=settings` — 5 route: `settings` redirect, `PUT settings/password` (`user-password.update`), `GET settings/profile` (`profile.edit`), `PATCH settings/profile` (`profile.update`), `GET settings/security` (`security.edit`); `appearance.edit` tidak tampil.
- `docker compose exec -T app php artisan migrate:status` — seluruh migration lama `Ran`; tidak ada migration baru untuk T05.
- Regresi T00–T04 lulus di suite penuh (termasuk register 404, root redirect, seeder Admin idempotent, shared props, dan seluruh alur builder/fill/submission/export).

## Risiko dan keterbatasan

- Cabang guard "Admin lain menonaktifkan/menurunkan Admin aktif terakhir" secara HTTP tidak dapat dicapai oleh Admin aktif biasa (karena pelaku Admin aktif itu sendiri ikut terhitung sebagai Admin aktif); guard diuji langsung lewat `UserManagementService` dengan actor Admin nonaktif berbeda. Guard self diuji lewat HTTP. Keduanya memakai jalur kode yang sama.
- `password_confirmation` saat password diisi tanpa konfirmasi menghasilkan error pada `password` (`confirmed`) dan `password_confirmation` (`required_with`); frontend sebaiknya menampilkan error kedua field.
- Update tanpa perubahan tetap menulis activity log `user_updated` dengan `changed_fields: []`.
- Wayfinder belum diregenerasi (disengaja; dilakukan orchestrator di `T05-INT`). Halaman `resources/js/pages/admin/users/index.tsx` diganti paralel oleh `T05-FE-USERS`; test backend hanya assert komponen/props/status.
- Verifikasi browser/manual dan QA UI M04 belum dilakukan.

## Pekerjaan lanjutan

- Orchestrator `T05-INT`: regenerasi Wayfinder (`docker compose exec app php artisan wayfinder:generate --with-form`), typecheck/check/build FE, cocokkan field form FE dengan payload error/guard, smoke test `/admin/users` (list/buat/ubah/guard) + regresi cepat login/role, lalu siapkan checklist QA M04.
- Setelah QA M04 lolos: lanjut `T06-QA` sesuai `docs/09-verification.md`.
