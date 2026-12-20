# Checklist QA Manual — M04 Manajemen Pengguna + Finalisasi Shell (T05-INT)

Status: menunggu QA pengguna. Bukti otomatis: `.agent/handoffs/T05-INT.md`, `.agent/handoffs/T05-BE-USERS.md`, `.agent/handoffs/T05-FE-USERS.md`.
Prereq: `docker compose up -d`; aplikasi `http://127.0.0.1:8095`; login Admin dari `.env` lokal. Gunakan email uji lokal (bukan data pelanggan nyata).

## A. Halaman pengguna

1. Admin membuka `/admin/users`: tabel pengguna menampilkan Nama, Email, Role (Admin/CS), Status (Aktif/Nonaktif), Dibuat, aksi **Edit**; urut nama; tidak ada tombol hapus.
2. CS tidak melihat menu **Pengguna**; membuka `/admin/users` sebagai CS → 403.
3. Empty state/loading/error state wajar; tabel responsif di mobile/tablet (scroll horizontal/kartu).

## B. Tambah pengguna

4. Tombol **Tambah Pengguna** membuka dialog: Nama, Email, Role (admin/cs), Status Aktif, Password + Konfirmasi (dengan tombol lihat password).
5. Submit kosong/invalid menampilkan error per field di bawah field (`name`, `email`, `password`, `role`, `is_active`), dialog tetap terbuka, isian tidak hilang, fokus ke error pertama.
6. Email duplikat (beda kapitalisasi) ditolak; password lemah/tidak cocok konfirmasi ditolak.
7. Buat CS valid → dialog tertutup, toast `"Pengguna dibuat."`, user muncul di daftar; email tersimpan lowercase.
8. Login user baru berhasil; akun nonaktif (jika `is_active=false`) gagal login dengan pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`.

## C. Edit pengguna & guard

9. Klik **Edit**: dialog terisi data user; Password/Konfirmasi opsional dengan petunjuk "Kosongkan jika tidak diubah".
10. Update nama/email/role/status tanpa password → sukses, toast `"Pengguna diperbarui."`, password lama tetap bisa login.
11. Update dengan password baru valid → simpan; login dengan password lama gagal, password baru sukses.
12. Petunjuk proteksi self/last-admin tampil; saat Admin mengedit dirinya sendiri dan mencoba menurunkan role atau menonaktifkan diri → error server pada `role`/`is_active`, data tidak berubah.
13. Admin tidak dapat membuat tidak ada Admin aktif tersisa (jika hanya satu Admin aktif, penonaktifan/penurunan ditolak).
14. Menonaktifkan CS aktif → CS yang sedang login ditolak pada request berikutnya (diarahkan login + pesan nonaktif); mengaktifkan kembali → bisa login lagi.

## D. Finalisasi shell & pembersihan

15. Sidebar/navigasi: Form `/forms`, Submission `/submissions`, Kelola Form `/admin/forms` (Admin), Pengguna `/admin/users` (Admin); item aktif jelas; menu pengguna topbar (nama, email, role, Profil, Ubah Password, Logout) berfungsi.
16. Settings hanya Profil dan Ubah Password; `/settings/appearance` tidak ada (404) dan tidak ada tautan appearance; tidak ada tautan/halaman registrasi, hapus akun, 2FA, passkey, verifikasi email.
17. Login, lupa password, reset password, profil, ubah password tetap berfungsi; `/register` tetap 404.
18. Mobile 360–390px: sidebar menjadi Sheet, halaman pengguna/dialog dapat digunakan; focus ring/keyboard/Esc/dialog focus trap bekerja.

## Hasil QA

- Tanggal:
- Penguji:
- Hasil: `lulus` / `ada bug` (langkah reproduksi + browser/viewport)
