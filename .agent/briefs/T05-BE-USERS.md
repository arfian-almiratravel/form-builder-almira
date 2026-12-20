# Brief T05-BE-USERS — Backend manajemen pengguna

## Tujuan

Backend M04: manajemen pengguna Admin nyata di `/admin/users` (daftar, buat, ubah) sesuai `docs/04-contracts.md` §7, dengan validasi ketat, password rules starter kit, guard self/last-active-admin, activity log aman, otorisasi Admin-only, dan test lengkap termasuk regresi akun nonaktif. Stub `/admin/users` T00 diganti; route starter kit appearance dihapus (koordinasi finalisasi FE).

## Modul dan referensi

- Task: `T05-BE-USERS` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10 (Backend), §11
    - `docs/00-scope.md` §3–§4, §5.1
    - `docs/02-data-model.md` §2.1, §2.10
    - `docs/04-contracts.md` §1, §2, §7, §8
    - `docs/06-acceptance.md` AC-01–AC-08, AC-62, AC-65
    - `docs/09-verification.md`
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff: `.agent/handoffs/T00-BE-SCAFFOLD.md` (role/middleware/Fortify), `.agent/handoffs/T02-BE-BUILDER.md` (pola Admin controller/request), `.agent/handoffs/T04-BE-SUBMISSIONS.md` (pola test/policy)
- Acceptance: AC-04, AC-05, AC-06, AC-07, AC-08, AC-62, AC-65.

## Dependency dan konteks state

- M00–M03 `verified`. `T05-BE-USERS` berjalan paralel dengan `T05-FE-USERS` (scope file disjoint: backend tidak menyentuh `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`).
- Existing: `User` model (fillable name/email/password/role/is_active; casts role `App\Enums\Role` admin/cs, is_active bool, password hashed; `isAdmin()`), migration role/is_active, `EnsureUserIsActive` middleware global route web, `FortifyServiceProvider` login menolak akun nonaktif pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`, Gate `access-admin`, route stub `Route::inertia('/admin/users', 'admin/users/index')->name('admin.users.index')`, `ActivityLogger`, `Iso8601` helper, `Password::defaults()` dari starter kit, `ProfileController`/`SecurityController` settings.
- Route `settings/appearance` (`appearance.edit`) masih ada di `routes/settings.php`; **hapus route tersebut** (kontrak §2: appearance boleh dihapus; halaman FE dihapus paralel oleh `T05-FE-USERS`). Pastikan tidak ada referensi lain ke `appearance.edit` di backend/test yang rusak.
- Test backend memakai `form_haji_test`, `ensure_pages_exist=true`; halaman `admin/users/index` sedang diganti paralel FE (nama file tetap). Test backend assert props/OTORISASI, jangan bergantung detail render FE.
- Semua perintah di container `app`: `docker compose exec app php artisan test`, `... composer test`, `... vendor/bin/pint --test`, `... vendor/bin/phpstan analyse`, `... php artisan route:list`. Jangan `migrate:fresh`/`migrate:reset`/`db:wipe` di DB dev (tidak perlu migration baru); jangan commit/push; jangan regenerate Wayfinder (orchestrator di `T05-INT`); jangan edit file generated.

## Ruang lingkup

1. **Endpoint** (semua di `routes/web.php` dalam group admin `auth` + `can:access-admin`; nama/path persis §7/§8):
    - `GET /admin/users` — `admin.users.index` — ganti stub Inertia. Halaman `admin/users/index` dengan props `{users: Array<{id,name,email,role:'admin'|'cs',is_active:boolean,created_at:string}>}`; urut `name` lalu `id`; tanpa pagination. Semua user (aktif & nonaktif) tampil. `created_at` ISO 8601 UTC. Hanya Admin; CS 403; guest redirect login/401.
    - `POST /admin/users` — `admin.users.store` — Inertia. Hanya Admin. Body `{name, email, password, password_confirmation, role, is_active?}`. Validasi: `name` wajib string 1–255; `email` wajib email valid maks 255, normalisasi lowercase + trim, unik case-insensitive (`users.email`); `password` wajib confirmed + aturan `Password::defaults()` (minimal aturan starter kit; jangan melemahkan); `role` wajib in `admin,cs`; `is_active` opsional boolean default true. Buat user (password di-hash oleh cast `hashed`), email lowercase. Sukses redirect back `flash.success = "Pengguna dibuat."`; activity log `user_created` metadata aman (mis. `user_id`, `role`, `is_active`; **tanpa email/nama/password**). Error validasi redirect back `errors.<field>`.
    - `PUT /admin/users/{user}` — `admin.users.update` — Inertia. Hanya Admin. Body `{name,email,role,is_active,password?,password_confirmation?}`. Validasi: name/email/role/is_active wajib; email unik case-insensitive mengabaikan user ini, lowercase; `password` opsional (`nullable`; kosong → tidak diubah); jika diisi wajib confirmed + `Password::defaults()`; `password_confirmation` required_with password; jangan pernah kosongkan/menimpa password bila tidak diisi. Guard proteksi:
        - Admin tidak dapat menonaktifkan (`is_active=false`) atau menurunkan role (`role != admin`) **dirinya sendiri** → error validasi pada `is_active` dan/atau `role` (pesan jelas Indonesia), data tidak berubah.
        - Perubahan yang membuat **tidak ada Admin aktif tersisa** (target adalah Admin aktif yang akan dinonaktifkan/diturunkan, dan tidak ada Admin aktif lain selain target) ditolak → error pada `is_active`/`role`, data tidak berubah.
        - Guard dicek dalam transaksi/lock yang aman terhadap race (hitung active admin `role=admin, is_active=true` dengan `lockForUpdate` atau setara). Jika validasi lain gagal, tidak ada perubahan.
        - Sukses: update user; activity log `user_updated` metadata aman (`user_id`, field yang berubah berupa nama kolom/role/status saja; tanpa email/nama/password), tambah log `user_deactivated` bila user berubah dari aktif → nonaktif. Redirect back `flash.success = "Pengguna diperbarui."`. Error validasi redirect back `errors.<field>` (`name`,`email`,`role`,`is_active`,`password`).
        - Tidak ada route hapus user. Password rules mengikuti `Password::defaults()` starter kit (jangan hardcode aturan berbeda).
    - Efek nonaktif: pastikan user yang dinonaktifkan tidak dapat login (pesan persis T00) dan sesi aktifnya ditolak request berikutnya (`EnsureUserIsActive`) — test regresi; aktivasi kembali memungkinkan login.
2. **Service/Policy/Request**:
    - Policy `UserPolicy` (atau perluas Gate): viewAny/view/create/update hanya Admin (`role === admin`); jangan mengizinkan CS. Controller tipis; validasi di Form Request (`StoreUserRequest`, `UpdateUserRequest`); logika guard/transaksi di service/action (mis. `UserManagementService`) atau controller tipis dengan transaksi; `ActivityLogger` untuk log aman.
    - Jangan mencatat password/email/nama di log/activity metadata; jangan pernah mengirim password di props/JSON.
3. **Test feature** (MySQL `form_haji_test`, `RefreshDatabase`):
    - Index: Admin 200 props persis (users id/name/email/role/is_active/created_at, urut nama, semua user termasuk nonaktif, tanpa password/remember_token); CS 403; guest redirect/401; user nonaktif ditolak.
    - Store: Admin buat Admin & CS sukses (password hashed, is_active default true/eksplisit false, email lowercase), flash sukses, activity log `user_created` tanpa PII; validasi name/email/password (required, confirmed, rule defaults)/role/is_active; email duplikat case-insensitive (`CS@example.com` vs `cs@example.com`) ditolak; CS 403 & guest.
    - Update: ubah nama/email/role/status sukses; password optional (tidak diisi → hash lama tetap; diisi valid → hash berubah + bisa login dengan password baru); password confirmation salah/aturan lemah ditolak; email unik mengabaikan diri sendiri, duplikat user lain ditolak (case-insensitive); role/is_active invalid ditolak; flash `"Pengguna diperbarui."`; log `user_updated` + `user_deactivated` saat berubah nonaktif; tanpa log deactivated bila tetap aktif.
    - Guard: Admin tidak dapat menonaktifkan diri sendiri (`errors.is_active`), tidak dapat menurunkan role diri sendiri (`errors.role`), tidak dapat melakukan keduanya; Admin lain tidak dapat menonaktifkan/menurunkan Admin aktif terakhir (mis. jika hanya ada 1 admin aktif; jika ada 2 admin aktif, menonaktifkan salah satu boleh); perubahan yang ditolak tidak mengubah data dan tidak menulis log sukses. Aktivasi/penonaktifan CS oleh Admin boleh.
    - Regresi akun nonaktif: login ditolak pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`; sesi aktif user yang baru dinonaktifkan ditolak middleware pada request berikutnya; setelah diaktifkan kembali login sukses.
    - Route: nama/path persis `admin.users.index/store/update`; tidak ada route delete user; route `appearance.edit` sudah tidak ada (404/route missing) dan halaman lain (profile/security/password) tetap ada; CS 403 untuk semua route admin users.
    - Activity metadata hanya field aman (assert tidak memuat email/password/nama).
4. **Hapus route starter kit tak terpakai**:
    - Hapus `Route::inertia('settings/appearance', ...)` di `routes/settings.php`; pastikan route settings profile/security/password tetap. Tidak perlu menghapus controller (tidak ada khusus). Pastikan test/route list sesuai.

## Di luar ruang lingkup

- Frontend `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (milik `T05-FE-USERS`).
- Fitur di luar manajemen pengguna; perubahan kontrak docs; dependency baru.
- Migration baru (skema users/role/is_active sudah ada); `migrate:fresh`/`db:wipe`; commit/push; regenerate Wayfinder/manual generated.

## File yang boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**` (hanya bila perlu; kemungkinan tidak), `routes/**` (web/settings), `tests/**`, `lang/**`, `.env.example` (tidak perlu).
- `.agent/handoffs/T05-BE-USERS.md`

## File yang tidak boleh diubah

- `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (termasuk generated Wayfinder)
- `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`
- Migration yang sudah dijalankan; project Docker lain.

## Kontrak/spesifikasi kunci (ringkas)

- Props index persis `{users:[{id,name,email,role,is_active,created_at}]}`, urut nama, ISO UTC.
- Store/update: field/aturan §7; pesan flash persis `"Pengguna dibuat."`, `"Pengguna diperbarui."`; error key field; password opsional saat update; email lowercase/unik; password rule `Password::defaults()`.
- Guard self: tidak boleh nonaktifkan/demote diri sendiri; tidak boleh menghilangkan Admin aktif terakhir. Error `is_active`/`role`.
- Activity log: `user_created`, `user_updated`, `user_deactivated` (bila aktif→nonaktif); metadata tanpa PII/email/nama/password.
- Hanya Admin; CS 403; guest redirect/401; tidak ada route delete user; appearance route dihapus.

## Acceptance criteria

1. AC-04 CS tidak dapat mengakses `/admin/users` (403) dan tidak melihat menu admin; shared props tidak berubah.
2. AC-05 Admin dapat membuat pengguna dan mengubah nama/email/role/status/password; email unik case-insensitive; password mengikuti aturan starter kit; tidak ada route hapus user.
3. AC-06 Admin tidak dapat menonaktifkan/menurunkan dirinya sendiri; perubahan yang menghabiskan Admin aktif terakhir ditolak; data tidak berubah.
4. AC-07 Seeder Admin tetap idempotent/tidak berubah; test tidak memakai password nyata di repo/log.
5. AC-01/02/03 regresi: register 404, login user aktif/nonaktif pesan persis, sesi nonaktif ditolak, root redirect tidak berubah.
6. AC-62 seluruh test backend lulus di `form_haji_test`; Pint & PHPStan lulus.
7. AC-65 tidak ada secret/PII (email/nama/password) di activity metadata/log/test/fixture; props tanpa password/remember_token.
8. Route `admin.users.index/store/update` persis; `appearance.edit` tidak ada; route settings lain tetap.

## Verifikasi wajib

- `docker compose exec app php artisan test` — jumlah lulus/gagal + nama test T05 penting.
- `docker compose exec app composer test` (Pint + PHPStan + test) — hasil.
- `docker compose exec app php artisan route:list --path=admin/users` — 3 route; `route:list --path=settings` — appearance hilang, profile/security/password ada.
- Sanitasi bukti (tanpa secret/email/password nyata).

## Laporan wajib

Tulis `.agent/handoffs/T05-BE-USERS.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, file berubah, kontrak/route/props, keputusan teknis (pesan guard, struktur log, service), verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked tulis bagian terhenti/keputusan dibutuhkan.
