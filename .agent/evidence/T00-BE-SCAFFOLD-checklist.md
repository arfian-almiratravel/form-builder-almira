# Checklist QA Manual — T00-BE-SCAFFOLD

Status: **lulus** — diterima pengguna pada 2026-12-18 (dasar: perintah pengguna menjalankan T01-FE-SHELL dan T02-BE-BUILDER setelah T00). Bukti otomatis ada di `.agent/handoffs/T00-BE-SCAFFOLD.md`.

## Prasyarat

- Jalankan `docker compose up -d` di `/mnt/d/form-haji` (proyek `form-haji`, jangan sentuh container proyek lain).
- Aplikasi: http://127.0.0.1:8095 — Mailpit UI: http://127.0.0.1:8027 — MySQL host: 127.0.0.1:3310.
- Admin dev lokal sudah di-seed dari `.env` (`ADMIN_EMAIL`/`ADMIN_PASSWORD` di `.env` lokal; jangan dibagikan). Jika perlu reseed: `docker compose exec app php artisan db:seed --class=AdminUserSeeder --force`.

## Checklist

1. Buka `http://127.0.0.1:8095/` tanpa login → diarahkan ke `/login`.
2. Buka `http://127.0.0.1:8095/register` (GET) dan submit POST ke `/register` → 404.
3. Halaman login tidak menampilkan tautan registrasi. Login sebagai Admin dari `.env` → diarahkan ke `/forms` (halaman placeholder T00).
4. Sebagai Admin, buka `/admin/forms` dan `/admin/users` → halaman placeholder dapat dirender (tidak error).
5. Buat/ubah user CS di DB dev (atau pakai seeder/factory) lalu login sebagai CS:
    - `/forms` dan `/submissions` dapat dibuka.
    - `/admin/forms` dan `/admin/users` → 403.
6. Logout (POST) berfungsi; login ulang berfungsi.
7. Ubah `is_active=false` untuk user yang sedang login di DB dev, lalu refresh/request berikutnya → sesi ditolak dan diarahkan ke login dengan pesan `"Akun Anda dinonaktifkan. Hubungi Admin."`.
8. Login dengan user nonaktif → ditolak dengan pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`.
9. Cek halaman profil (`/settings/profile`) dan ubah password (`/settings/security`) tersedia dan berfungsi; tidak ada menu hapus akun/2FA/passkey/verifikasi email.
10. Cek `php artisan test` di container `app` → 41 passed; `npm run types:check` dan `npm run build` lulus (lihat handoff).

## Hasil QA

- Tanggal: 2026-12-18
- Penguji: pengguna
- Hasil: lulus (diterima; lanjut ke T01/T02)
