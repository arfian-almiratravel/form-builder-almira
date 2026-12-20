# Brief T05-FE-USERS — Halaman pengguna + finalisasi shell

## Tujuan

Frontend M04: halaman `/admin/users` nyata (tabel pengguna, dialog Tambah Pengguna/Edit, validasi & error server per field, petunjuk proteksi self/last-admin), finalisasi shell/navigasi ke semua route nyata, pembersihan sisa halaman starter kit yang tidak dipakai (termasuk `settings/appearance`), responsif & aksesibel. Typecheck/check/build lulus.

## Modul dan referensi

- Task: `T05-FE-USERS` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10 (Frontend)
    - `docs/04-contracts.md` §1, §2, §7
    - `docs/05-ui-spec.md` §1.1, §2, §3.1, §3.10, §5, §6, §7
    - `docs/06-acceptance.md` AC-04–AC-06, AC-60, AC-61, AC-63, AC-64
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff: `.agent/handoffs/T01-FE-SHELL.md`, `.agent/handoffs/T04-FE-SUBMISSIONS.md`
- Acceptance: AC-04, AC-05, AC-06, AC-60, AC-61, AC-63, AC-64.

## Dependency dan konteks state

- M00–M03 `verified`. `T05-FE-USERS` berjalan paralel dengan `T05-BE-USERS` (backend).
- Backend sedang menambah `admin.users.index` (props nyata), `admin.users.store` (POST Inertia), `admin.users.update` (PUT Inertia), guard self/last-active-admin, dan menghapus route `settings/appearance` (`appearance.edit`); jangan bergantung backend selesai lebih dulu.
- Frontend scope: `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `.agent/handoffs/T05-FE-USERS.md`. **Jangan** ubah backend/routes/database/tests/docs/tasks/STATE/package.json/lockfile; jangan tambah dependency; jangan edit manual file generated Wayfinder.
- Halaman sekarang: `pages/admin/users/index.tsx` placeholder (tombol Tambah Pengguna disabled) dengan `DataTable`/`EmptyState`/`RoleBadge`/`ActiveStatusBadge`; `pages/settings/appearance.tsx` halaman info mode terang (route backend akan dihapus paralel); `pages/settings/profile.tsx`, `security.tsx` tetap; `pages/auth` hanya login/forgot/reset; sidebar `components/app-sidebar.tsx` navigasi Form/Submission/Kelola Form/Pengguna via `auth.can`; `use-media-query`, `ConfirmDialog`, `PageHeader`, `DataTable`, `EmptyState`, `lib/format` (formatDate/formatDateTime), token Almira.
- Gunakan path literal kontrak `/admin/users`, `/admin/users/{id}` (jangan impor helper Wayfinder store/update yang belum ada; Wayfinder diregenerasi resmi di `T05-INT`). Route `admin/users/index` generated tetap dipakai untuk breadcrumb bila tersedia.
- Semua perintah di container `app`: `docker compose exec app npm run types:check`, `... npm run check`, `... npm run build`, `... npx vp check ...`. Jangan npm di host. `npm run check` mencakup markdown `.agent/**`/`tasks/**`; jangan ubah markdown di luar scope.

## Ruang lingkup

1. **Tipe props**: pastikan/update `AdminUsersIndexProps` di `resources/js/types/contracts.ts` (atau setara) = `{users: Array<{id,name,email,role:'admin'|'cs',is_active:boolean,created_at:string}>}`.
2. **Halaman `admin/users/index` (ganti placeholder)**:
    - `PageHeader` "Pengguna" + deskripsi "Kelola akun staf internal Almira." + tombol **Tambah Pengguna** (membuka Dialog/Sheet).
    - Tabel/DataTable (responsif, scroll horizontal/card di mobile): kolom **Nama**, **Email**, **Role** (`RoleBadge`), **Status** (`ActiveStatusBadge`), **Dibuat** (`formatDate`), **Aksi** tombol **Edit** (ikon/menu berlabel). Tidak ada tombol hapus.
    - Empty state "Belum ada pengguna."; loading/error state wajar; data dari props.
    - Aksi **Edit** membuka dialog/Sheet yang sama dengan data user terpilih.
3. **Dialog/Sheet Form Pengguna** (`components/users/user-form-dialog.tsx` atau setara; ikuti pola dialog T04/FE):
    - Mode **Tambah**: fields Nama (wajib), Email (wajib, type email), Role (select `admin`/`cs`, default `cs`), Status Aktif (checkbox/switch, default true), Password (wajib, type password, reveal toggle bila ada pola), Konfirmasi Password (wajib). Submit `POST /admin/users` via Inertia `useForm`/router dengan body `{name,email,role,is_active,password,password_confirmation}`.
    - Mode **Edit**: fields Nama, Email, Role, Status Aktif; Password & Konfirmasi opsional dengan hint "Kosongkan jika tidak diubah" (jangan kirim password kosong sebagai string? Kirim null/omit; pastikan backend menerima null/absent). Submit `PUT /admin/users/{id}` body `{name,email,role,is_active,password?,password_confirmation?}`.
    - Tampilkan error server per field (`errors.name`, `errors.email`, `errors.role`, `errors.is_active`, `errors.password`, `errors.password_confirmation`) di bawah field terkait dengan `aria-invalid`/`aria-describedby`; error tetap tampil di dialog (jangan menutup dialog saat 422); fokus field error pertama; data form tidak hilang.
    - Petunjuk proteksi jelas (Alert/info di dialog edit, terutama saat mengedit diri sendiri): "Anda tidak dapat menonaktifkan atau menurunkan role akun sendiri. Minimal satu Admin aktif harus tersisa." Backend tetap otoritatif menolak dengan error pada `is_active`/`role`—tampilkan pesan server tersebut.
    - Processing state: tombol Simpan disabled/spinner saat request; jangan tutup dialog/menampilkan sukses sebelum respons server; sukses → tutup dialog, reset form, flash toast global (`"Pengguna dibuat."`/`"Pengguna diperbarui."`), daftar ter-update dari props; batal/tutup reset error dan state.
    - Dialog Radix focus trap + Esc, aksesibilitas label `htmlFor`, tombol berlabel.
4. **Finalisasi shell & pembersihan**:
    - Pastikan semua tautan navigasi mengarah ke route nyata: Form `/forms`, Submission `/submissions`, Kelola Form `/admin/forms`, Pengguna `/admin/users`; menu pengguna topbar (nama, email, role, Profil, Ubah Password, Logout) benar; tidak ada tautan mati.
    - Hapus halaman `resources/js/pages/settings/appearance.tsx` (backend menghapus route `settings/appearance` paralel); pastikan tidak ada import/tautan ke file tersebut/route `appearance` di komponen/layout/settings. Settings hanya Profil & Ubah Password.
    - Pastikan tidak ada tautan/halaman registrasi, hapus akun, 2FA, passkey, verifikasi email, atau sisa halaman starter kit tak terpakai yang tersisa; hapus file/komponen/components/layout yang benar-benar tidak dirujuk tanpa merusak auth/profil/password/form pages T01–T04. Jangan hapus komponen yang masih dipakai halaman lain.
    - Cek konsistensi empty/loading/error state halaman-halaman yang ada (jangan regresi `forms/index`, `forms/fill`, `admin/forms/*`, `submissions/*`); cek mobile 360–390px & keyboard dasar.
5. **Kualitas**:
    - Tidak ada mock/fixture di jalur produksi; jangan memanggil endpoint di luar kontrak; jangan `eval`/`dangerouslySetInnerHTML`.
    - Gunakan token/komponen yang ada; jangan hex mentah berulang.
    - Aksesibilitas & responsif: dialog focus trap/Esc, label/error `aria`, target klik nyaman, tabel mobile scroll/kartu.

## Di luar ruang lingkup

- Backend/routes/database/tests (milik `T05-BE-USERS`); dependency baru; perubahan kontrak docs; edit manual Wayfinder; commit/push.
- Fitur baru di luar manajemen pengguna/finalisasi shell.

## File yang boleh diubah

- `resources/js/**` (jangan edit manual `resources/js/actions/**`, `routes/**`, `wayfinder/**`)
- `resources/css/**`
- `resources/views/app.blade.php`
- `.agent/handoffs/T05-FE-USERS.md`

## File yang tidak boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`
- `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`, `composer.json`
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`

## Kontrak/spesifikasi kunci (ringkas)

- Props index `{users:[{id,name,email,role,is_active,created_at}]}` urut nama (dari backend); waktu ISO UTC → tampilkan tanggal Asia/Jakarta (`formatDate`).
- Store Inertia `POST /admin/users` body `{name,email,password,password_confirmation,role,is_active}`.
- Update Inertia `PUT /admin/users/{user}` body `{name,email,role,is_active,password?,password_confirmation?}`; password opsional (kosong tidak dikirim/tidak diubah).
- Error field keys `name`, `email`, `role`, `is_active`, `password`, `password_confirmation`; guard self/last-admin muncul di `is_active`/`role`.
- Flash sukses `"Pengguna dibuat."` / `"Pengguna diperbarui."` (toast global).
- Tidak ada tombol/route hapus pengguna; CS tidak bisa membuka halaman admin (403 dari backend & menu tidak tampil).
- Hapus route/page appearance; settings tinggal profil & password.

## Acceptance criteria

1. `/admin/users` (Admin) menampilkan daftar pengguna nyata dengan kolom Nama, Email, Role, Status Aktif/Nonaktif, Dibuat, Aksi Edit; urut sesuai backend; empty/loading/error state.
2. Tombol Tambah Pengguna membuka dialog; submit membuat user via `POST /admin/users`, menampilkan error validasi server per field, sukses menutup dialog + toast + daftar terbaru.
3. Edit membuka dialog terisi data user; password opsional (kosong tidak mengubah); submit via `PUT /admin/users/{id}`; error server tampil per field; sukses memperbarui daftar + toast.
4. Petunjuk proteksi self/last-admin tampil; error server `is_active`/`role` ditampilkan jelas tanpa menutup dialog/menghapus isian.
5. Tidak ada aksi/tautan hapus user; CS tidak melihat menu Pengguna dan route admin 403 (backend).
6. Navigasi shell lengkap menuju route nyata; tidak ada tautan registrasi/hapus akun/2FA/passkey/verifikasi/appearance; halaman `settings/appearance.tsx` dihapus dan tidak dirujuk; profil & ubah password tetap ada dan berfungsi.
7. Tidak ada impor/file starter kit yatim yang menyebabkan error build/typecheck; halaman T01–T04 tidak regresi.
8. Responsif mobile/tablet, dialog focus trap/Esc, label/error `aria`, keyboard (AC-63/64).
9. Tidak ada mock di produksi; path literal kontrak; Wayfinder sinkron setelah regenerasi orchestrator (AC-60/61).
10. `npm run types:check`, `npm run check` (scoped/full; catat markdown di luar scope), `npm run build` lulus.

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npx vp check resources/js resources/css resources/views/app.blade.php` — hasil; catat jika `npm run check` penuh tertahan markdown orchestrator.
- `docker compose exec app npm run build` — hasil ringkas.
- Bila backend T05 sudah tersedia: smoke HTTP/runtime login Admin → `/admin/users` props → create/update (valid & invalid) → guard self; jika belum tersedia, catat untuk `T05-INT`.
- Browser tool tidak tersedia: verifikasi visual/interaksi diserahkan QA/`T05-INT`.

## Laporan wajib

Tulis `.agent/handoffs/T05-FE-USERS.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, file berubah/komponen, kontrak/route/props, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked tulis bagian terhenti/keputusan dibutuhkan.
