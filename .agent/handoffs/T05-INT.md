# Handoff T05-INT — Integrasi M04 Manajemen Pengguna + Finalisasi Shell

## Status

completed — siap QA manual M04 pengguna (task `review` sampai QA lolos)

## Ringkasan

- Integrasi `T05-BE-USERS` + `T05-FE-USERS` selesai: 3 route Admin nyata (`admin.users.index`, `admin.users.store`, `admin.users.update`), halaman `/admin/users` nyata dengan dialog Tambah/Edit, validasi & error server per field, guard self/last-active-admin, activity log aman.
- Route starter kit `settings/appearance` (`appearance.edit`) dihapus backend; halaman `resources/js/pages/settings/appearance.tsx` dan 8 file komponen/hook starter kit tak terpakai dihapus frontend; settings tinggal Profil & Ubah Password; tidak ada tautan registrasi/hapus akun/2FA/passkey/verifikasi/appearance.
- Wayfinder diregenerasi resmi (`php artisan wayfinder:generate --with-form`); route `admin.users.index/store/update` sinkron.
- Smoke HTTP runtime Admin + CS (kredensial tidak dicetak):
    1. Login Admin → `GET /admin/users` 200 props nyata semua user tanpa field sensitif.
    2. Create CS (email uppercase dinormalisasi lowercase, password valid) → 302; user muncul di daftar; login CS sukses ke `/forms`, `GET /admin/users` sebagai CS → 403.
    3. Admin update nama CS tanpa password → berhasil; login CS lama tetap sukses (password tidak berubah).
    4. Guard self: Admin menurunkan role diri sendiri → error `role`; menonaktifkan diri sendiri → error `is_active`; data Admin tetap `admin`/aktif.
    5. Create email duplikat case-insensitive → error `email`.
    6. User uji + activity log terkait dibersihkan; DB dev kembali 1 Admin aktif, 0 log; data wilayah tetap utuh.
- Backend: 26 test T05 baru, total **193 passed (3230 assertions)**; Pint & PHPStan lulus.
- Checklist QA manual M04: `.agent/evidence/T05-INT-checklist.md`.

## File berubah

- `.agent/handoffs/T05-INT.md` — laporan ini.
- `.agent/evidence/T05-INT-checklist.md` — checklist QA M04.
- `.agent/STATE.md`, `tasks/TASKS.md` — status.
- (dari worker, terintegrasi) `app/Http/Controllers/Admin/UserController.php`, `app/Services/UserManagementService.php`, `app/Policies/UserPolicy.php`, `app/Http/Requests/Admin/StoreUserRequest.php`, `UpdateUserRequest.php`, `routes/web.php`, `routes/settings.php`, `tests/Feature/T05/**`, `resources/js/pages/admin/users/index.tsx`, `resources/js/components/users/user-form-dialog.tsx`, `resources/js/types/contracts.ts`, file generated Wayfinder; file starter kit dihapus.

## Kontrak / skema / route

- Route terverifikasi `route:list --path=admin/users`: `GET /admin/users` (`admin.users.index`), `POST /admin/users` (`admin.users.store`), `PUT /admin/users/{user}` (`admin.users.update`). Tidak ada route hapus user.
- Route `settings`: `settings` redirect, `profile.edit`, `profile.update`, `security.edit`, `user-password.update`; `appearance.edit` tidak ada.
- Props index `{users:[{id,name,email,role,is_active,created_at}]}` urut nama; password/remember_token tidak pernah dikirim.
- Pesan flash persis: `"Pengguna dibuat."`, `"Pengguna diperbarui."`; error field `name`,`email`,`role`,`is_active`,`password`,`password_confirmation`; guard self/last-admin pada `is_active`/`role`.
- Activity log: `user_created`, `user_updated`, `user_deactivated` (hanya transisi aktif→nonaktif); metadata aman (tanpa email/nama/password).
- Regresi: register 404, login nonaktif pesan persis, sesi nonaktif ditolak middleware, root redirect, role CS 403 admin, shared props konsisten.

## Keputusan teknis / integrasi

- Guard self dan last-active-admin dicek dalam transaksi + `lockForUpdate` di `UserManagementService`; error validasi pada `is_active`/`role`.
- Update tanpa perubahan tetap menulis `user_updated` dengan `changed_fields: []`; password kosong tidak mengubah hash.
- `HandleAppearance` middleware masih terdaftar di backend (share cookie appearance ke view) meski UI appearance sudah dihapus; tidak ada tautan/penggunaan UI—dapat dibersihkan bila diinginkan pada polish lanjutan, bukan blocker.
- Pembersihan FE: `pages/settings/appearance.tsx`, `components/alert-error.tsx`, `components/ui/{collapsible,icon,navigation-menu,placeholder-pattern,toggle-group,toggle}.tsx`, `hooks/use-clipboard.ts` dihapus; dipastikan tidak dirujuk.

## Verifikasi

- `docker compose exec -T app composer test` — Pint PASS (158 files), PHPStan level 7 `[OK] No errors`, **193 passed (3230 assertions)** di `form_haji_test`; exit 0.
- `docker compose exec -T app php artisan route:list --path=admin/users` — 3 route; `--path=settings` — 5 route (tanpa appearance).
- `docker compose exec -T app php artisan wayfinder:generate --with-form` — sukses.
- `docker compose exec -T app npm run types:check` — lulus.
- `docker compose exec -T app npm run check` — lulus: 147 file terformat, 86 file tanpa lint warning/error.
- `docker compose exec -T app npm run build` — lulus (`✓ built in 12.77s`, 2437 modules).
- Smoke HTTP runtime Admin+CS & guard lulus; cleanup DB dev (users=1 Admin aktif, logs=0, wilayah utuh).
- Tidak ada browser tool: dialog, error fokus, table mobile, toast, focus trap, dan visual 360px belum diuji — QA manual.

## Risiko dan keterbatasan

- Verifikasi visual/interaksi browser belum dilakukan; QA manual M04 wajib.
- `HandleAppearance` middleware backend masih ada meski route/page appearance sudah dihapus (tidak berdampak UI).
- Guard last-active-admin non-self teruji via service/test; secara HTTP pelaku Admin aktif selalu tersisa, sehingga jalur HTTP utama adalah guard self.
- Activity log update tanpa perubahan tetap tercatat `user_updated` (changed_fields kosong).
- `npm run check` mencakup markdown `.agent/**`/`tasks/**`; edit orchestrator diformat.
- Tidak ada commit/push; repo belum diinisialisasi git.

## Pekerjaan lanjutan

- Pengguna menjalankan checklist QA M04 `.agent/evidence/T05-INT-checklist.md`.
- Jika lolos: tandai `T05-BE-USERS`, `T05-FE-USERS`, `T05-INT` `verified`; M04 selesai.
- Lanjut `T06-QA`: checklist QA final menyeluruh berdasarkan `docs/06-acceptance.md` §G (alur Admin & CS, builder, draft/submit/email, versi baru, edit/konflik/diff, delete/restore, export xlsx/csv, file access, mobile/aksesibilitas), perbaikan bug via brief pemilik area, catat bukti QA tersanitasi + risiko residual O-01/O-02/O-03, lalu tandai modul/task `verified` setelah pengguna menyatakan lolos.
