# 00 — Scope Produk

## 1. Ringkasan

**Form Builder Internal Almira** adalah aplikasi web internal untuk tim CS Almira Travel:

1. Admin membangun form secara visual dengan drag & drop, mengatur validasi dan conditional logic, lalu mempublikasikannya.
2. CS mengisi form, menyimpan draft untuk form panjang, dan mengirim jawaban final.
3. CS dan Admin meninjau semua submission, mengedit dengan jejak revisi, dan mengekspor data ke Excel/CSV.
4. Email konfirmasi dikirim ke CS yang mengirim form final.

Contoh form acuan: Pendaftaran Umroh Online, Pendaftaran Haji (SPPH Online), Closing Umroh, Closing Haji, Request Fasilitas Jamaah Umroh Private. Kesamaan pola: field panjang, radio/select, tanggal terpisah, upload gambar, counter, currency, radio grid, dropdown wilayah bertingkat, tombol dan footer berwarna.

## 2. Tujuan MVP

- Admin dapat membuat dan mengubah form tanpa menulis kode.
- Perubahan form tidak merusak submission lama (versioning).
- CS dapat menyimpan draft dan melanjutkan form panjang.
- Setiap perubahan submission tercatat sebagai revisi yang dapat ditelusuri.
- Data submission dapat difilter dan diekspor.
- Data pribadi (KTP, KK, paspor, foto) tersimpan privat dan aksesnya terkontrol.
- Frontend dan backend dapat dikerjakan paralel berdasarkan kontrak yang disepakati.

## 3. Pengguna dan peran

| Peran | Deskripsi                                                                                                                                                                                 |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Admin | Staf pusat yang mengelola form, versi, publish, pengguna, dan tetap dapat mengisi/melihat/mengedit/mengekspor submission serta menghapus/memulihkan submission.                           |
| CS    | Tim internal yang mengisi form, menyimpan draft, mengirim jawaban, melihat/mengedit semua submission, dan mengekspor data. Tidak dapat mengelola form/pengguna atau menghapus submission. |

Semua pengguna dibuat Admin. Tidak ada registrasi publik. Akun nonaktif tidak dapat login dan sesi aktifnya ditolak.

## 4. Matriks izin

| Aksi                                                              | Admin                      | CS                         |
| ----------------------------------------------------------------- | -------------------------- | -------------------------- |
| Login/logout, ubah profil sendiri                                 | Ya                         | Ya                         |
| Kelola pengguna (buat, ubah, aktif/nonaktif, reset password)      | Ya                         | Tidak                      |
| Lihat daftar form published                                       | Ya                         | Ya                         |
| Isi form published & simpan draft sendiri                         | Ya                         | Ya                         |
| Lihat draft milik user lain                                       | Tidak                      | Tidak                      |
| Buat/ubah form, builder, publish, arsip                           | Ya                         | Tidak                      |
| Preview form draft                                                | Ya                         | Tidak                      |
| Lihat semua submission (termasuk yang terhapus jika filter trash) | Ya                         | Ya (hanya aktif)           |
| Edit semua submission (buat revisi)                               | Ya                         | Ya                         |
| Hapus submission (soft delete)                                    | Ya                         | Tidak                      |
| Pulihkan submission terhapus                                      | Ya                         | Tidak                      |
| Export Excel/CSV                                                  | Ya                         | Ya                         |
| Lihat riwayat revisi & diff                                       | Ya                         | Ya                         |
| Lihat activity log                                                | Tidak ada UI khusus di MVP | Tidak ada UI khusus di MVP |

Catatan: `trashed` hanya dapat diakses Admin. CS yang mencoba membuka submission terhapus mendapat 404/403.

## 5. Kebutuhan fungsional

### 5.1 Fondasi dan auth

- FR-01 Login/logout internal; registrasi publik dihapus.
- FR-02 Role Admin/CS dan status aktif; middleware menolak akun nonaktif.
- FR-03 Shell aplikasi dengan navigasi berbasis role.
- FR-04 Manajemen pengguna oleh Admin.

### 5.2 Builder form

- FR-10 Daftar form admin; buat form baru; arsipkan form.
- FR-11 Builder 3 panel: palette field, canvas drag & drop, inspector properti.
- FR-12 Section dan field dapat diurutkan; field dapat dipindahkan antar-section; lebar field 1–12 kolom.
- FR-13 Semua tipe field MVP tersedia dengan konfigurasi validasi masing-masing.
- FR-14 Conditional logic `visibleWhen` dapat diatur per field.
- FR-15 Pengaturan form: nama, deskripsi, header (judul, subjudul, logo), tema warna, tombol submit, footer.
- FR-16 Simpan draft versi, preview draft tanpa menyimpan data, publish dengan validasi schema.
- FR-17 Versi published immutable; publish berikutnya membuat nomor versi baru dan draft kerja baru.

### 5.3 Pengisian form, draft, submit

- FR-20 Daftar form published untuk CS/Admin.
- FR-21 Renderer dinamis dari schema; layout grid 12 kolom; radio grid; currency; stepper; date parts; file upload; wilayah bertingkat.
- FR-22 Conditional logic di client untuk UX dan di server untuk validasi final.
- FR-23 Draft manual save; satu draft per user per form; draft privat; draft boleh belum lengkap.
- FR-24 Upload file maksimal 4 MB per file, maksimal 5 file per field, MIME allowlist, privat.
- FR-25 Submit final dengan validasi lengkap, idempotent terhadap double submit, membuat submission + revisi 1.
- FR-26 Migrasi draft saat form menerbitkan versi baru (lihat `docs/02-data-model.md`).
- FR-27 Email konfirmasi queued ke CS pembuat setelah commit.

### 5.4 Submission, revisi, export

- FR-30 Daftar semua submission dengan filter form, CS, rentang tanggal, dan (Admin) status trash; pagination.
- FR-31 Detail submission: jawaban lengkap sesuai versi form, file, metadata pembuat/waktu, riwayat revisi & diff.
- FR-32 Edit submission oleh CS/Admin; membuat revisi baru; optimistic lock; alasan opsional; tanpa email.
- FR-33 Hapus (soft delete) dan restore hanya Admin; tercatat di activity log.
- FR-34 Export Excel/CSV per form dengan filter yang sama; boleh CS/Admin; tercatat di audit; aman dari formula injection.

## 6. Di luar scope MVP

- Form publik tanpa login atau link publik.
- Registrasi publik, lupa password via email boleh memakai fitur starter kit, tetapi bukan pendaftaran akun.
- Integrasi CRM, WhatsApp API, email marketing, payment, atau ERP.
- Multi-tenant, multi-cabang, atau isolasi data per cabang (semua CS melihat semua submission).
- Approval workflow atau status submission (selain draft/submitted/soft-deleted).
- Versioning jawaban per field dengan tampilan side-by-side penuh (cukup daftar perubahan per revisi).
- Autosave, collaborative editing real-time, komentar, mention.
- Form builder bebas posisi (free-canvas) atau custom CSS/JS.
- Nested conditional groups, calculated fields, atau ekspresi formula.
- Tema gelap untuk form publik, animasi kompleks.
- Aplikasi mobile native atau API publik; pengecualian: outbound webhook n8n per form (D-64) mengirim event ke URL webhook n8n tanpa menyediakan API publik/inbound.
- Manajemen master wilayah melalui UI (cukup seeder).
- UI khusus activity log/audit viewer.

## 7. Ukuran keberhasilan

- Admin dapat membuat form baru dengan field dan conditional logic lalu publish tanpa bantuan developer.
- CS dapat menyimpan draft, menutup browser, membuka kembali, melanjutkan, dan submit tanpa kehilangan data.
- Setiap edit submission memiliki revisi baru yang dapat dilihat siapa, kapan, dan apa yang berubah.
- Perubahan form ke versi baru tidak mengubah tampilan/label submission lama.
- Export menghasilkan kolom yang benar untuk form yang dipilih dan tidak dapat diekspor tanpa memilih form.
- File sensitif tidak dapat diakses tanpa login; draft user lain tidak dapat diakses.
- CS tidak dapat menghapus submission; Admin dapat soft delete dan restore.
- Seluruh acceptance criteria di `docs/06-acceptance.md` lulus atau disetujui pengguna.
