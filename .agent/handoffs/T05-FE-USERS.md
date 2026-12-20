# Handoff T05-FE-USERS — Halaman pengguna + finalisasi shell

## Status

completed — implementasi frontend, pembersihan halaman starter kit, typecheck/scoped check/build, dan smoke HTTP/runtime backend T05 lulus. Verifikasi visual/interaksi browser nyata diserahkan ke `T05-INT`/QA manual karena browser tool tidak tersedia.

## Ringkasan

- Mengganti placeholder `admin/users/index` dengan halaman pengguna nyata: `PageHeader` "Pengguna" + deskripsi "Kelola akun staf internal Almira." + tombol **Tambah Pengguna**; `DataTable` responsif (scroll horizontal) dengan kolom Nama (penanda "Anda" untuk akun sendiri), Email, Role (`RoleBadge`), Status (`ActiveStatusBadge`), Dibuat (`formatDate`), dan Aksi tombol **Edit** berikon; tanpa tombol hapus. Empty state "Belum ada pengguna." dengan aksi tambah, skeleton loading, error state + retry, dan refresh aman dari event router GET saja.
- Menambahkan `components/users/user-form-dialog.tsx`: satu Dialog Radix untuk mode **Tambah** dan **Edit**; field Nama, Email, Role (`cs` default/create), Status Aktif (default aktif), Password + Konfirmasi dengan `PasswordInput` (reveal toggle). Validasi client ringan (wajib, format email, konfirmasi cocok) dan error server per field ditampilkan di bawah kontrol dengan `aria-invalid`/`aria-describedby`/`role="alert"`.
- Mode edit: password dan konfirmasi opsional ("Kosongkan jika tidak diubah."); saat keduanya kosong, transform Inertia menghapus `password`/`password_confirmation` dari payload sehingga backend tidak mengubah password. Alert proteksi self/last-admin tampil di dialog edit (teks khusus saat mengedit akun sendiri); error server pada `role`/`is_active` ditampilkan di field terkait dan Alert ringkas di atas form tanpa menutup dialog atau menghilangkan isian.
- Submit memakai Inertia `useForm` ke path literal kontrak `POST /admin/users` dan `PUT /admin/users/{id}` (tanpa impor helper Wayfinder store/update). Processing state menonaktifkan tombol/spinner dan mengunci penutupan dialog; sukses menutup dialog, reset form, dan mengandalkan flash global; error fokus ke field pertama yang bermasalah. Network/HTTP exception ditampilkan sebagai toast ramah tanpa modal mentah.
- Finalisasi shell: verifikasi navigasi sidebar (`/forms`, `/submissions`, `/admin/forms`, `/admin/users` dengan gating `auth.can`), menu pengguna topbar (nama, email, role, Profil, Ubah Password, Keluar), dan settings (hanya Profil & Ubah Password) sudah benar; tidak ada tautan registrasi/hapus akun/2FA/passkey/verifikasi/appearance. Menghapus `pages/settings/appearance.tsx` dan file/komponen starter kit yang tidak dirujuk.
- Memperbarui `AdminUsersIndexProps` di `types/contracts.ts` agar `users` wajib sesuai kontrak §7 (halaman tetap memakai fallback defensif `usersProp ?? []` untuk masa paralel backend).

## File berubah

- `resources/js/types/contracts.ts` — `AdminUsersIndexProps.users` dijadikan wajib (`AdminUserListItem[]`) sesuai kontrak §7.
- `resources/js/components/users/user-form-dialog.tsx` (baru) — dialog form Tambah/Edit Pengguna, validasi client, error server per field, transform password opsional, proteksi self/last-admin, aksesibilitas & processing state.
- `resources/js/pages/admin/users/index.tsx` — halaman `/admin/users` nyata (tabel, tambah/edit dialog, empty/loading/error/retry, penanda akun sendiri).
- Dihapus: `resources/js/pages/settings/appearance.tsx` — route `settings/appearance` sudah dihapus backend; tidak ada tautan/import tersisa.
- Dihapus (komponen/hook starter kit tidak dirujuk): `resources/js/components/alert-error.tsx`, `resources/js/components/ui/collapsible.tsx`, `resources/js/components/ui/icon.tsx`, `resources/js/components/ui/navigation-menu.tsx`, `resources/js/components/ui/placeholder-pattern.tsx`, `resources/js/components/ui/toggle-group.tsx`, `resources/js/components/ui/toggle.tsx`, `resources/js/hooks/use-clipboard.ts`.
- `.agent/handoffs/T05-FE-USERS.md` — laporan ini.
- Generated Wayfinder: build plugin meregenerasi helper otomatis (`resources/js/routes/admin/users/index.ts` kini memuat `store`/`update`; direktori route `appearance` hilang mengikuti backend). Tidak ada edit manual pada file generated; regenerasi resmi tetap di `T05-INT`.

Tidak mengubah backend/routes/database/tests/docs/tasks/STATE/package.json/lockfile/dependency.

## Kontrak / skema / route

- `GET /admin/users` (`admin.users.index`) — props `{ users: Array<{ id,name,email,role:'admin'|'cs',is_active:boolean,created_at:string }> }`; urutan dari backend; tanggal ditampilkan `formatDate` (Asia/Jakarta).
- `POST /admin/users` (`admin.users.store`) — Inertia body `{ name, email, role, is_active, password, password_confirmation }`.
- `PUT /admin/users/{user}` (`admin.users.update`) — Inertia body `{ name, email, role, is_active, password?, password_confirmation? }`; password kosong tidak dikirim.
- Error field yang dipetakan: `name`, `email`, `role`, `is_active`, `password`, `password_confirmation`; guard self/last-admin pada `role`/`is_active`; key tak dikenal masuk Alert ringkas.
- Flash sukses `"Pengguna dibuat."` / `"Pengguna diperbarui."` ditampilkan oleh `FlashToaster` global; tidak ada toast sukses lokal tambahan.
- Breadcrumb memakai `index()` dari `@/routes/admin/users` (helper generated tetap tersedia).

## Keputusan teknis

- Validasi client hanya melengkapi UX (required, format email, konfirmasi password); validasi otoritatif tetap backend. Form memakai `noValidate` agar pesan konsisten dalam Bahasa Indonesia dan tidak bergantung tooltip browser.
- Dialog di-mount kondisional dengan `key` per mode/user lalu di-unmount saat ditutup, sehingga state/error selalu bersih saat dibuka kembali; `preserveState: true` + `preserveScroll: true` menjaga dialog tetap terbuka saat backend mengembalikan error validasi (redirect back + `errors`).
- Fokus error pertama dilakukan via `requestAnimationFrame` ke elemen ber-id (`user-name`, `user-email`, `user-role`, `user-is-active`, `user-password`, `user-password-confirmation`), fallback ke Alert `user-form-alert`; `scrollIntoView({ block: 'nearest' })` tanpa animasi agar menghormati reduced motion.
- Loading/error halaman didengarkan dari event router global hanya untuk request `GET`, sehingga submit dialog (`POST`/`PUT`) tidak memicu skeleton/error halaman; error dialog ditangani `onNetworkError`/`onHttpException` dengan toast ramah dan `return false`.
- Password kosong saat edit dihilangkan dari payload lewat `form.transform` (bukan dikirim string kosong) sesuai kontrak; name/email di-trim di client dan tetap dinormalisasi backend.
- `DataTable` dipakai apa adanya (scroll horizontal, skeleton, empty di dalam tabel, error + retry) untuk konsistensi dengan halaman T04; target tombol Edit dibuat 36px (`h-9`).

## Verifikasi

- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit`, exit 0, tanpa error).
- `docker compose exec -T app npx vp check resources/js resources/css resources/views/app.blade.php` — lulus: `All 86 files are correctly formatted`, `Found no warnings or lint errors in 85 files`.
- `docker compose exec -T app npm run build` — lulus: `✓ built in 14.05s` (2437 modules); chunk `users-*.js` 21.40 kB terbentuk; plugin Wayfinder selesai tanpa error; hanya catatan opsional `fontaine` yang sudah ada sebelumnya.
- `docker compose exec -T app npm run check` (penuh) — gagal hanya pada format 4 file markdown di luar scope: `.agent/STATE.md`, `.agent/briefs/T05-BE-USERS.md`, `.agent/briefs/T05-FE-USERS.md`, `tasks/TASKS.md`. Seluruh file frontend dalam scope dan handoff ini sudah terformat/lulus scoped check; file markdown orchestrator tidak diubah.
- Smoke HTTP/runtime (`http://127.0.0.1:8000` di container `app`, kredensial admin dibaca dari `.env` tanpa dicetak; cookie + XSRF ditangani skrip):
    - login Admin sukses; `GET /admin/users` → 200 komponen `admin/users/index`, `users` berisi 1 Admin dengan key `id,name,email,role,is_active,created_at`.
    - `POST /admin/users` invalid (email salah, name kosong, password pendek/beda) → 422 dengan error key `email,name,password`.
    - `POST /admin/users` valid → 302 ke `/admin/users`; user baru muncul dengan `role=cs`, `is_active=true`.
    - `PUT /admin/users/{id}` valid tanpa field password → 302; nama berubah, role menjadi `admin`, `is_active=true` (password tidak berubah).
    - Guard self: `PUT /admin/users/{admin}` dengan `role=cs`, `is_active=false` → 422 dengan error key `is_active,role` dan pesan `"Anda tidak dapat menonaktifkan akun Anda sendiri."` / `"Anda tidak dapat menurunkan role akun Anda sendiri."`; akun Admin tetap `role=admin`, `is_active=true`.
    - Cleanup: user uji dan 2 activity log terkait dihapus; tersisa `users=1`, `admins_active=1`.
- Tidak ada browser tool: verifikasi visual desktop/mobile 360–390px, focus trap/Esc, fokus error pertama, toast, dan keyboard diserahkan ke `T05-INT`/QA manual.

## Catatan UI

- Memakai token/komponen proyek: `PageHeader`, `DataTable`, `EmptyState`, `RoleBadge`, `ActiveStatusBadge`, `Dialog`, `Alert`, `Select`, `Checkbox`, `Input`, `Label`, `PasswordInput`, `InputError`, `Button`, token `primary`, `destructive`, `muted-foreground`, `border`, `card`.
- Dialog dibatasi tinggi `max-h-[calc(100dvh-2rem)]` dan dapat di-scroll di mobile; tabel memakai scroll horizontal `DataTable`; form satu kolom nyaman di 360px.
- Aksesibilitas: label `htmlFor` untuk semua kontrol termasuk Select/Checkbox, error `aria-describedby` + `aria-invalid` + `role="alert"`, Alert error `tabIndex={-1}` sebagai fallback fokus, ikon dekoratif `aria-hidden`, tombol Edit berlabel, `Dialog` Radix focus trap + Esc/outside terkunci saat processing, `prefers-reduced-motion` dihormati (tanpa animasi scroll).
- Tidak ada `dangerouslySetInnerHTML`, `eval`, mock/fixture produksi, atau data PII/secret di kode/log.

## Risiko dan keterbatasan

- Interaksi browser nyata (fokus otomatis Radix, focus trap saat error server, toast flash, tampilan 360px, perilaku Select/Checkbox keyboard) belum diverifikasi visual karena tidak ada browser tool; perlu QA manual/T05-INT.
- `npm run check` penuh tidak dijalankan ulang untuk seluruh repo pada handoff ini; verifikasi scoped frontend lulus. File markdown di luar scope (`.agent/**`, `tasks/**`) tetap tanggung jawab orchestrator.
- Wayfinder generated diperbarui otomatis oleh plugin build mengikuti route backend yang sudah selesai; tetap perlu regenerasi resmi di `T05-INT` untuk memastikan sinkronisasi final (AC-61).
- Halaman mengandalkan `flash.success` global dari backend untuk toast; bila backend mengubah mekanisme flash, toast tidak muncul meski daftar tetap ter-update dari props.
- Fallback defensif `usersProp ?? []` menjaga halaman tidak crash bila props belum tersedia; setelah integrasi backend final props selalu ada.

## Pekerjaan lanjutan

- `T05-INT`: regenerasi Wayfinder resmi, jalankan `npm run check` penuh/format markdown, smoke Inertia nyata (validasi server redirect back + error per field + fokus pertama, guard self/last-admin di UI, flash toast, CS 403 + menu tersembunyi), dan cek regresi halaman T01–T04.
- QA manual M04: desktop & mobile 360–390px, keyboard dialog/Select/Checkbox, edit akun sendiri (proteksi tampil dan backend menolak), password kosong saat edit tidak mengubah password, dan settings hanya Profil & Ubah Password.
