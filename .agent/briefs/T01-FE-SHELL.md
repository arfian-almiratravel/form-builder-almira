# Brief T01-FE-SHELL — Token, shell, navigasi, placeholder

## Tujuan

Shell aplikasi internal siap dipakai: token visual Almira terpasang di CSS, sidebar/navigasi berbasis role dan `auth.can`, brand teks "Form Builder Almira", flash toast, sisa UI auth yang tidak dipakai dibersihkan, dan halaman placeholder bertipe props kontrak tersedia untuk modul berikutnya. Typecheck, check/lint, dan build lulus.

## Modul dan referensi

- Task: `T01-FE-SHELL` (lihat `tasks/TASKS.md` §T01-FE-SHELL)
- Dokumen acuan:
    - `AGENTS.md` §6 (kepemilikan file), §9, §10 (Frontend)
    - `docs/05-ui-spec.md` §1.1, §2, §3.1–3.2, §5, §6, §7
    - `docs/04-contracts.md` §1–§2 (shared props, auth, root)
    - `docs/06-acceptance.md` AC-01, AC-04, AC-63, AC-64
    - `.agent/STATE.md` (Perintah proyek)
- Acceptance: AC-01 (login tidak memuat tautan registrasi), AC-04 (nav admin tidak tampil untuk CS), AC-63/AC-64 (aksesibilitas/responsif dasar).

## Dependency dan konteks state

- T00-BE-SCAFFOLD sudah accepted dan `verified`. Stack aktual: Laravel 13.48, Inertia 3.8, React 19.3, TypeScript 5.9, Tailwind 4.3, shadcn/ui + Radix yang terpasang di starter kit, lucide-react, sonner.
- Semua perintah dijalankan di container `app`: `docker compose exec app npm run check`, `docker compose exec app npm run types:check`, `docker compose exec app npm run build`. Jangan jalankan npm di host.
- Backend berjalan paralel mengerjakan `T02-BE-BUILDER` (area `app/**`, `routes/**`, `database/**`, `tests/**`). Jangan menyentuh file backend, dan jangan regenerate Wayfinder manual; regenerasi Wayfinder dilakukan orchestrator di `T02-INT`.
- File generated Wayfinder (`resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**`) jangan diedit manual.
- Catatan T00: halaman `resources/js/pages/forms/index.tsx`, `submissions/index.tsx`, `admin/forms/index.tsx`, `admin/users/index.tsx` masih placeholder minimal; `pages/auth/login.tsx` sudah tanpa tautan register dan menampilkan flash error; `pages/settings/profile.tsx` & `security.tsx` sudah disesuaikan; ada route placeholder `/forms`, `/submissions`, `/admin/forms`, `/admin/users`.

## Ruang lingkup

1. **Token visual (`resources/css/app.css`)**:
    - Terapkan token dari `docs/05-ui-spec.md` §1.1 ke variabel shadcn/Tailwind: primary `#0B3B60`, primary-foreground `#FFFFFF`, aksen oranye `#E87722` (brand accent terbatas), background `#F5F7FA`, card `#FFFFFF`, foreground `#13202B`, muted-foreground `#64748B`, border `#E2E8F0`, destructive `#B42318`, success `#15803D`. Light mode saja (hilangkan/abaikan dark theme bila tidak dipakai).
    - Radius kontrol 8–10px, card 12–14px; focus ring solid 2px primary dengan offset; jangan hapus focus ring tanpa pengganti. Hindari hex mentah tersebar di komponen—gunakan token/varian.
    - Pastikan kontras teks AA dan `prefers-reduced-motion` dihormati.
2. **Shell aplikasi**:
    - Sidebar kiri desktop / Sheet mobile: brand teks **Form Builder Almira** (tanpa logo resmi).
    - Navigasi: **Form** → `/forms` (semua user), **Submission** → `/submissions` (semua user), **Kelola Form** → `/admin/forms` (hanya jika `auth.can.manageForms`), **Pengguna** → `/admin/users` (hanya jika `auth.can.manageUsers`). Item aktif ditandai jelas (background/aksen).
    - Topbar: judul/breadcrumb halaman, menu pengguna (nama, email, role; tautan Settings profil/password; Logout). Hapus tautan/menu appearance atau sisa menu yang tidak dipakai; pertahankan profil & ubah password.
    - Flash message dari server ditampilkan sebagai toast sonner: `flash.success` (success), `flash.error` (destructive), `flash.info` (default); pastikan tidak dobel tampil setelah navigasi.
    - Halaman login & settings disesuaikan dengan token/brand; tetap tanpa tautan registrasi; pesan akun nonaktif tampil jelas.
3. **Halaman placeholder bertipe props kontrak**:
    - `forms/index` menerima props kontrak `{ forms: Array<{ id, name, description, published_version_no, draft }> }` (lihat `docs/04-contracts.md` §5) — untuk T01 cukup render placeholder/empty state yang aman dengan props opsional/empty; **jangan** memanggil endpoint di luar stub T00. Gunakan tipe lokal/tipe kontrak yang tidak bergantung generated helper baru.
    - `submissions/index` menerima props kontrak §6 (boleh placeholder).
    - `admin/forms/index` menerima props kontrak §4 `{ forms: [...] }` (boleh placeholder; akan diganti T02-FE-BUILDER).
    - `admin/users/index` placeholder (akan diganti T05-FE-USERS).
    - Pastikan keempatnya dapat dirender dengan props minimal T00 dan tidak error saat props kosong/terisi.
4. **Komponen reusable awal** di `resources/js/components/app/**` (atau lokasi wajar sesuai `docs/01-architecture.md` §3):
    - `PageHeader` (judul, deskripsi, actions), `EmptyState` (ikon, judul, deskripsi, aksi), `DataTable`/table state (loading skeleton, empty, error, wrapper scroll horizontal responsif), variasi `Badge` status (draft/published/archived, aktif/nonaktif), `ConfirmDialog` (focus trap, Esc, processing state), `FilterBar` dasar.
    - Gunakan komponen shadcn/ui yang sudah ada (`alert`, `badge`, `button`, `card`, `dialog`, `dropdown-menu`, `input`, `label`, `select`, `sheet`, `skeleton`, `spinner`, `tooltip`, `sonner`, dll). **Jangan menambah dependency npm baru** dan jangan mengubah `package.json`/lockfile (di luar izin area FE). Jika komponen butuh Radix package yang belum terpasang, pakai primitif yang ada atau laporkan usulan dependency ke orchestrator.
5. **Kebersihan auth/UI starter kit**:
    - Hapus tautan registrasi yang tersisa; hapus UI appearance yang tidak ditautkan; hapus sisa tautan/setting 2FA, passkey, verifikasi email, hapus akun, atau halaman starter kit yang tidak dirujuk (hati-hati jangan merusak auth/profil/password). Pastikan tidak ada impor ke file yang sudah dihapus.
    - Pastikan tidak ada impor endpoint/route yang belum ada di luar stub T00.
6. **Aksesibilitas & responsif dasar**: label terhubung, focus visible, target klik ≥36px, navigasi keyboard pada menu/sidebar/dialog, tampilan desktop & mobile (sidebar jadi Sheet).

## Di luar ruang lingkup

- Builder, field registry, renderer form, submission detail/edit/export, halaman admin final (dikerjakan T02+).
- Perubahan backend, route, migration, test backend, Wayfinder manual, dependency baru.
- Simpan jawaban form, endpoint baru, atau data mock yang diimpor ke jalur produksi.

## File yang boleh diubah

- `resources/js/**` (kecuali `resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**` jangan diedit manual)
- `resources/css/**`
- `resources/views/app.blade.php`
- `.agent/handoffs/T01-FE-SHELL.md`

## File yang tidak boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`
- `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`, `composer.json`
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`

## Kontrak/spesifikasi kunci

- Shared props (`docs/04-contracts.md` §1): `auth.user {id,name,email,role} | null`, `auth.can {manageForms,manageUsers,deleteSubmissions}`, `flash {success,error,info}`.
- Navigasi: menu admin hanya muncul untuk `auth.can.manageForms` / `auth.can.manageUsers`; CS tidak melihat menu admin dan tidak dapat membuka route admin (403 dari backend).
- Nama produk UI: **Form Builder Almira**.
- Token warna & tipografi mengikuti `docs/05-ui-spec.md` §1.1; light mode saja.
- Halaman placeholder tidak boleh mengimpor fixture/mock ke jalur produksi.

## Acceptance criteria

1. Token warna/typography/focus ring diterapkan di `resources/css/app.css` dan dipakai komponen; tidak ada dark theme aktif.
2. Shell menampilkan brand "Form Builder Almira", navigasi sesuai role/`auth.can`, item aktif jelas, menu pengguna (nama/email/role, settings, logout), dan topbar.
3. CS tidak melihat menu admin; Admin melihat menu Kelola Form & Pengguna.
4. Login tanpa tautan registrasi; appearance/hapus akun/2FA/passkey/verifikasi email tidak tampil/ditautkan; profil & ubah password tetap berfungsi.
5. Flash server tampil sebagai toast sesuai jenisnya.
6. Empat halaman placeholder (`forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index`) dapat dirender dengan props minimal T00 dan props kosong tanpa error.
7. Komponen reusable awal tersedia (`PageHeader`, `EmptyState`, `DataTable`/table state, `Badge` status, `ConfirmDialog`, `FilterBar`).
8. Tampilan desktop & mobile (Sheet) rapi; navigasi keyboard/focus visible dasar berjalan.
9. `npm run types:check`, `npm run check`, `npm run build` lulus di container `app`.

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npm run check` — hasil (atau `npm run check:fix` lalu check ulang bila ada format).
- `docker compose exec app npm run build` — hasil ringkas.
- Cek manual/smoke: buka `http://127.0.0.1:8095` (atau jelaskan bila tidak bisa), login Admin & CS, cek navigasi role, toast, halaman placeholder, tampilan mobile 390px/360px. Catat jika browser tool tidak tersedia.
- Pastikan tidak ada file di luar scope berubah.

## Laporan wajib

Tulis `.agent/handoffs/T01-FE-SHELL.md` mengikuti `.agent/templates/HANDOFF.md` (status, ringkasan, file berubah, kontrak/route/props, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step).
Jangan mengklaim selesai tanpa bukti. Jika butuh dependency/file di luar izin, tulis `BLOCKED`/usulan, jangan lakukan sendiri.
