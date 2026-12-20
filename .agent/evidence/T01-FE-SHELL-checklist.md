# Checklist QA Manual — T01-FE-SHELL

Status: menunggu QA pengguna. Bukti otomatis: `.agent/handoffs/T01-FE-SHELL.md`; T02-BE-BUILDER paralel sudah `review` tetapi halaman builder baru dikerjakan T02-FE-BUILDER.

## Prasyarat

- `docker compose up -d`; aplikasi `http://127.0.0.1:8095`; Mailpit UI `http://127.0.0.1:8027`.
- Login Admin dari `.env` lokal; siapkan user CS lokal untuk cek role (jangan pakai data nyata).

## Checklist

1. Tampilan light mode konsisten; warna utama biru tua `#0B3B60`, aksen oranye terbatas, latar `#F5F7FA`; tidak ada dark mode.
2. Login tanpa tautan registrasi; `/register` → 404.
3. Brand sidebar/login tampil teks **Form Builder Almira**.
4. Admin melihat menu: Form, Submission, Kelola Form, Pengguna. CS hanya melihat Form dan Submission.
5. Item aktif navigasi ditandai jelas; menu pengguna topbar menampilkan nama, email, role, tautan Profil/Ubah Password, Logout.
6. Navigasi mobile (≤390px): sidebar menjadi Sheet, dapat dibuka/ditutup, menu admin tetap sesuai role.
7. Login dengan akun nonaktif menampilkan pesan `"Akun Anda dinonaktifkan. Hubungi Admin."` di form login.
8. Settings hanya Profil dan Ubah Password; tidak ada appearance, hapus akun, 2FA, passkey, atau verifikasi email.
9. Halaman placeholder `/forms`, `/submissions`, `/admin/forms`, `/admin/users` tampil rapi dengan empty state; tidak error.
10. Toast flash (success/error/info) tampil sekali saat ada flash dari server (bisa diuji lewat aksi berikutnya/QA backend).
11. Focus ring keyboard terlihat pada tombol/link/input; dialog konfirmasi (jika muncul) dapat ditutup Esc dan menahan fokus.
12. `npm run types:check`, `npm run check`, `npm run build` lulus di container `app` (sudah diverifikasi orchestrator).

## Hasil QA

- Tanggal:
- Penguji:
- Hasil: `lulus` / `ada bug` (tulis langkah reproduksi)
