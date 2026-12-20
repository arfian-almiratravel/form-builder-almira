# Handoff T01-FE-SHELL — Token, shell, navigasi, placeholder

## Status

completed

## Ringkasan

- Token visual Almira diterapkan di `resources/css/app.css` (light mode saja, tanpa blok `.dark`), termasuk primary `#0B3B60`, brand accent `#E87722`, background `#F5F7FA`, success `#15803D`, destructive `#B42318`, radius kontrol 8px/card 12px, focus ring 2px primary dengan offset, dan `prefers-reduced-motion`. `resources/views/app.blade.php` tidak lagi memasang tema gelap.
- Shell aplikasi: sidebar desktop / Sheet mobile dengan brand teks **Form Builder Almira**, navigasi **Form** (`/forms`) dan **Submission** (`/submissions`) untuk semua user, serta **Kelola Form** (`/admin/forms`) dan **Pengguna** (`/admin/users`) hanya bila `auth.can.manageForms` / `auth.can.manageUsers`. Item aktif memakai background sidebar-accent + aksen garis primary + `aria-current="page"`.
- Topbar menampilkan trigger sidebar, breadcrumb halaman, dan menu pengguna (avatar, nama, role; dropdown berisi nama/email/role badge, tautan Profil & Ubah Password, dan Keluar). Menu pengguna lama di sidebar footer dihapus.
- Flash server (`flash.success` / `flash.error` / `flash.info`) ditampilkan sebagai toast sonner lewat `FlashToaster` di `AppLayout`, dengan dedupe per objek flash agar tidak dobel (termasuk React StrictMode). Halaman login tetap menampilkan `flash.error` inline (mis. akun nonaktif).
- Komponen reusable awal dibuat di `resources/js/components/app/`: `PageHeader`, `EmptyState`, `DataTable` (skeleton, empty di dalam tabel, error + retry, scroll horizontal), `StatusBadge` (`FormStatusBadge`, `ActiveStatusBadge`, `RoleBadge`, `VersionBadge`), `ConfirmDialog` (focus trap Radix, Esc/outside terkunci saat processing, tombol batal via `DialogClose`), `FilterBar`, `UserMenu`, `FlashToaster`. Helper format tunggal ditambahkan di `resources/js/lib/format.ts` (tanggal/waktu Asia/Jakarta `id-ID`, `Rp`, ukuran file, role).
- Halaman placeholder bertipe props kontrak dan aman untuk props kosong/minimal T00: `forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index`. Aksi yang belum tersedia (Isi Form, Buat Form, Buka Builder, Tambah Pengguna) ditampilkan disabled dengan keterangan; tidak ada endpoint/route baru yang dipanggil.
- Pembersihan starter kit: halaman login/forgot/reset/settings diterjemahkan dan memakai token; appearance tidak lagi ditautkan di Settings (halaman `/settings/appearance` dipertahankan sebagai halaman info ringan agar route backend tidak rusak); tidak ada tautan registrasi, hapus akun, 2FA, passkey, atau verifikasi email. File starter kit tak terpakai dihapus (`app-header`, `app-header-layout`, `nav-footer`, `nav-user`, `appearance-tabs`, `use-appearance`, `auth-card-layout`, `auth-split-layout`, `app-logo-icon`).

## File berubah

- `resources/css/app.css` — token Almira, light-only, focus ring, reduced motion, token `success`/`brand-accent`/`on-destructive`.
- `resources/views/app.blade.php` — hapus deteksi dark mode & style dark; latar light sesuai token.
- `resources/js/app.tsx` — hapus `initializeTheme`, default nama aplikasi "Form Builder Almira", progress bar memakai `var(--primary)`.
- `resources/js/types/contracts.ts` — tipe props kontrak untuk `forms/index`, `admin/forms/index`, `submissions/index`, `admin/users/index`.
- `resources/js/types/index.ts` — ekspor tipe kontrak.
- `resources/js/lib/format.ts` — helper format tanggal/waktu Asia/Jakarta, uang, angka, ukuran file, role.
- `resources/js/hooks/use-flash-toast.ts` — baca `flash` dari shared props dan tampilkan toast sonner dengan dedupe.
- `resources/js/components/app/flash-toaster.tsx` — pemasang hook flash toast.
- `resources/js/components/app/page-header.tsx` — komponen `PageHeader`.
- `resources/js/components/app/empty-state.tsx` — komponen `EmptyState`.
- `resources/js/components/app/data-table.tsx` — komponen `DataTable` generik dengan state loading/empty/error.
- `resources/js/components/app/status-badge.tsx` — variasi badge status form, aktif/nonaktif, role, versi.
- `resources/js/components/app/confirm-dialog.tsx` — dialog konfirmasi dengan processing state & focus trap.
- `resources/js/components/app/filter-bar.tsx` — komponen `FilterBar` dasar.
- `resources/js/components/app/user-menu.tsx` — menu pengguna topbar.
- `resources/js/components/app-sidebar.tsx` — brand teks & navigasi berbasis `auth.can`.
- `resources/js/components/app-sidebar-header.tsx` — topbar breadcrumb + menu pengguna.
- `resources/js/components/nav-main.tsx` — navigasi aktif, label grup, `aria-current`, tutup Sheet mobile saat klik.
- `resources/js/components/app-logo.tsx` — brand teks "Form Builder Almira" (tanpa logo resmi).
- `resources/js/components/user-menu-content.tsx` — menu pengguna: nama/email/role, Profil, Ubah Password, Keluar.
- `resources/js/components/user-info.tsx` — hapus kelas dark, pakai token.
- `resources/js/components/input-error.tsx` — warna `text-destructive`, `role="alert"`.
- `resources/js/components/text-link.tsx` — link memakai token primary.
- `resources/js/components/password-input.tsx` — focus ring & aria-label Indonesia.
- `resources/js/components/alert-error.tsx` — judul default Indonesia.
- `resources/js/components/ui/button.tsx`, `input.tsx`, `select.tsx`, `dialog.tsx`, `sheet.tsx`, `alert.tsx`, `badge.tsx`, `sidebar.tsx`, `sonner.tsx` — focus ring 2px + offset, token warna, `DialogContent` `showCloseButton`, toast light/richColors memakai token, varian badge `success`/`warning`.
- `resources/js/layouts/app-layout.tsx` — pasang `FlashToaster`.
- `resources/js/layouts/auth/auth-simple-layout.tsx` — brand "Form Builder Almira" & kartu login light mode.
- `resources/js/layouts/settings/layout.tsx` — hapus tautan Appearance, label Indonesia, item aktif memakai token primary.
- `resources/js/pages/forms/index.tsx` — placeholder bertipe props kontrak `{ forms }`.
- `resources/js/pages/submissions/index.tsx` — placeholder bertipe props kontrak `{ submissions, ... }` dengan `DataTable` bila ada data.
- `resources/js/pages/admin/forms/index.tsx` — placeholder bertipe props kontrak `{ forms }` dengan badge status/versi.
- `resources/js/pages/admin/users/index.tsx` — placeholder bertipe props kontrak `{ users }` dengan badge role/status.
- `resources/js/pages/auth/login.tsx`, `forgot-password.tsx`, `reset-password.tsx` — UI Indonesia, brand, token, tanpa tautan registrasi, pesan error/nonaktif jelas.
- `resources/js/pages/settings/profile.tsx`, `security.tsx` — label Indonesia, `aria-invalid`/`aria-describedby`, token.
- `resources/js/pages/settings/appearance.tsx` — halaman info mode terang (tanpa toggle appearance).
- Dihapus: `resources/js/components/app-header.tsx`, `resources/js/components/appearance-tabs.tsx`, `resources/js/components/nav-footer.tsx`, `resources/js/components/nav-user.tsx`, `resources/js/components/app-logo-icon.tsx`, `resources/js/hooks/use-appearance.tsx`, `resources/js/layouts/app/app-header-layout.tsx`, `resources/js/layouts/auth/auth-card-layout.tsx`, `resources/js/layouts/auth/auth-split-layout.tsx` — sisa starter kit yang tidak dipakai.

## Kontrak / skema / route

- Shared props dipakai sesuai `docs/04-contracts.md` §1: `auth.user`, `auth.can.manageForms/manageUsers/deleteSubmissions`, `flash.success/error/info`.
- Navigasi memakai path kontrak `/forms`, `/submissions`, `/admin/forms`, `/admin/users`; menu admin hanya dirender jika `auth.can` true (CS tidak melihat menu; backend tetap 403).
- Props placeholder mengikuti kontrak: `forms/index` §5, `admin/forms/index` §4, `submissions/index` §6, `admin/users/index` §7; semua dibuat opsional dengan default kosong agar stub T00 tanpa props tetap aman.
- Tidak ada route/endpoint baru yang dipanggil; tidak ada perubahan Wayfinder manual; tidak ada dependency baru.

## Keputusan teknis

- Flash toast dibaca dari shared props (bukan event flash Inertia) karena kontrak backend memakai `flash {success,error,info}`; `FlashToaster` ditempatkan di `AppLayout` (di dalam konteks Inertia) dan login mempertahankan alert inline untuk pesan akun nonaktif.
- Dark mode dinonaktifkan dengan menghapus blok `.dark` dan tidak pernah menambahkan kelas `dark` di root HTML; `@custom-variant dark` dipertahankan agar kelas `dark:` sisa shadcn tidak aktif mengikuti preferensi OS.
- `resources/js/pages/settings/appearance.tsx` tidak dihapus karena route backend `appearance.edit` masih terdaftar; halaman diubah menjadi info mode terang dan tidak ditautkan di Settings.
- `DialogContent` diberi prop `showCloseButton` agar `ConfirmDialog` dapat mengunci penutupan saat processing.
- Placeholder pages memakai `DataTable`/`EmptyState`/`PageHeader` untuk memvalidasi komponen reusable dan tipe props kontrak; aksi yang belum ada dibuat disabled agar tidak memanggil endpoint di luar stub.

## Verifikasi

- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit` tanpa error).
- `docker compose exec -T app npx vp check resources/js resources/css resources/views/app.blade.php` — lulus: 54 file terformat, 53 file tanpa lint warning/error.
- `docker compose exec -T app npm run check` — **gagal hanya karena format markdown 5 file di luar scope**: `.agent/STATE.md`, `.agent/briefs/T01-FE-SHELL.md`, `.agent/briefs/T02-BE-BUILDER.md`, `.agent/evidence/T00-BE-SCAFFOLD-checklist.md`, `.agent/handoffs/T00-BE-SCAFFOLD.md` ("Found formatting issues in 5 files"). Semua file frontend dalam scope sudah bersih (lihat perintah scoped di atas); file `.agent/**` tersebut milik orchestrator dan tidak diubah.
- `docker compose exec -T app npm run build` — lulus: `✓ built in 14.82s`, aset `public/build/assets/app-*.js`, `app-*.css`, dan chunk halaman `forms`, `submissions`, `admin/forms`, `admin/users`, `login`, dll terbentuk. Catatan: plugin Wayfinder di `vite.config.ts` otomatis meregenerasi helper di `resources/js/actions|routes` saat build (terlihat helper route admin form baru dari backend paralel); tidak ada edit manual pada file generated dan orchestrator tetap dapat meregenerasi ulang di `T02-INT`.
- Smoke HTTP (`http://127.0.0.1:8095`, curl): `GET /login` 200 memuat "Form Builder Almira" tanpa teks register; `GET /register` 404; guest `/forms` → 302 `/login`; login Admin sukses; `/forms`, `/submissions`, `/admin/forms`, `/admin/users`, `/settings/profile`, `/settings/security`, `/settings/appearance` semuanya 200 dan komponen Inertia sesuai (`forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index`, `settings/*`).
- Smoke role CS (user CS sementara dibuat lewat tinker lalu dihapus setelah tes): login sukses, shared props `auth.can` semua `false`, `GET /admin/forms` dan `GET /admin/users` → 403.
- Browser tool tidak tersedia di environment ini; pengecekan visual desktop/mobile 360–390px, fokus keyboard, dan toast runtime belum diuji di browser nyata (hanya verifikasi build, tipe, lint, dan HTTP smoke).

## Risiko dan keterbatasan

- `npm run check` penuh masih gagal karena 5 file markdown `.agent/**` (di luar izin edit frontend) belum terformat; perlu orchestrator menjalankan `npm run check:fix` atau memformat file tersebut.
- Pengecekan visual/responsif (Sheet mobile, target klik, focus ring) dan toast runtime belum diverifikasi lewat browser karena tidak ada browser tool; perlu dicek manual saat QA atau T02-INT.
- Halaman `/settings/appearance` masih ada sebagai halaman info ringan karena route backend masih terdaftar; dapat dihapus bersama route-nya di task backend berikutnya bila diinginkan.
- Placeholder `forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index` sengaja menonaktifkan aksi yang endpoint-nya belum ada; akan diganti T02-FE-BUILDER, T03-FE-FILL, T04-FE-SUBMISSIONS, T05-FE-USERS.
- `FlashToaster` hanya terpasang di `AppLayout`; halaman auth mengandalkan alert inline (login) / `status` prop (forgot/reset) untuk pesan server.
- `public/build/**` diperbarui oleh build (gitignored); tidak ada commit/push.

## Pekerjaan lanjutan

- Orchestrator: rapikan format `.agent/**` yang dilaporkan `npm run check` lalu jalankan verifikasi ulang; cek manual tampilan desktop/mobile dan toast di browser.
- `T02-FE-BUILDER`: ganti `admin/forms/index` dan gunakan komponen `PageHeader`/`DataTable`/`StatusBadge`/`ConfirmDialog`/`FilterBar` yang sudah tersedia; regenerasi Wayfinder di `T02-INT` bila route backend berubah.
- `T03-FE-FILL`/`T04-FE-SUBMISSIONS`/`T05-FE-USERS`: ganti halaman placeholder dengan implementasi final; `lib/format.ts` siap dipakai untuk tanggal Asia/Jakarta dan rupiah.
