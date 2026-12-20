# Checklist QA Manual — M03 Submission, Revisi, Export (T04-INT)

Status: menunggu QA pengguna. Bukti otomatis: `.agent/handoffs/T04-INT.md`, `.agent/handoffs/T04-BE-SUBMISSIONS.md`, `.agent/handoffs/T04-FE-SUBMISSIONS.md`.
Prereq: `docker compose up -d`; aplikasi `http://127.0.0.1:8095`; Mailpit `http://127.0.0.1:8027`. Siapkan form published dengan field teks/pilihan/wilayah/file/currency + minimal 2 submission (Admin & CS); gunakan data uji lokal, bukan data pelanggan nyata.

## A. Daftar & filter

1. `/submissions` (CS & Admin) menampilkan submission aktif semua user, urut terbaru, 20/halaman; kolom ID, Form + versi, CS pembuat, Waktu Submit, Revisi, Terakhir Diedit, Aksi.
2. Filter Form, CS, Dari/Sampai (tanggal Asia/Jakarta, inklusif) bekerja dan tersimpan di query string; tanggal `Dari > Sampai` ditolak dengan pesan.
3. Admin melihat filter Status Aktif/Terhapus/Semua; CS tidak melihatnya (dan mencoba query `trashed=only` → 403).
4. Pagination next/prev mempertahankan filter; empty state sesuai filter; loading/error state/retry wajar.
5. Tabel responsif di tablet/mobile (scroll horizontal/kartu); header semantik; tombol aksi berlabel.

## B. Export

6. Tombol Export Excel & CSV disabled dengan pesan "Pilih form terlebih dahulu" sampai filter Form dipilih; aktif setelah Form dipilih.
7. Klik Export Excel dan Export CSV mengunduh file `submissions-form-{form_id}-{tanggal}.{xlsx|csv}` berisi seluruh baris terfilter (bukan hanya halaman), revisi terbaru, kolom metadata + field sesuai versi form, nilai opsi/wilayah/file/currency benar.
8. Buka file xlsx & csv: aman dari formula injection (nilai `=`, `+`, `-`, `@` tidak dieksekusi); CSV UTF-8 delimiter koma quoting benar (koma/baris baru).
9. Export tanpa Form (via URL) ditolak dengan error; `form_id` wajib. CS & Admin boleh export. Tidak ada email terkirim.
10. Cek activity log `submission_exported` tercatat tanpa jawaban/PII (bila bisa diperiksa).

## C. Detail submission

11. Semua CS dapat membuka detail siapa pun; metadata (pembuat, waktu submit, revisi aktif, terakhir diedit) tampil.
12. Jawaban dikelompokkan per section sesuai schema versi submission; field presentasi/tidak terisi tidak menampilkan error; opsi, tanggal, currency, file (Lihat/Unduh via route berizin) terformat.
13. Riwayat revisi tampil terbaru di atas: revisi 1 "Pengiriman awal"/changes kosong, revisi berikutnya alasan (jika ada) + diff `label: sebelum → sesudah`.
14. Submission terhapus: Admin melihat banner sampah + tombol Pulihkan; CS mendapat 404.
15. Setelah form menerbitkan versi published baru, detail submission lama tetap menampilkan schema/label/opsi versi lama.

## D. Edit submission & konflik

16. Tombol Edit membuka `/submissions/{id}/edit` dengan banner "Perubahan disimpan sebagai revisi baru dan tidak mengirim email."; form memakai schema versi submission (field baru versi terbaru tidak muncul).
17. Ubah nilai, isi alasan opsional (maks 500), simpan → redirect detail, revisi naik, revisi lama tetap utuh, diff tampil, tidak ada email.
18. Upload file baru saat edit berhasil (memakai `submission_id`); file lama tetap dapat diakses/dipertahankan; menghapus file dari jawaban tidak merusak riwayat.
19. Dua sesi edit: sesi A simpan dulu (revisi naik), sesi B simpan dengan data lama → Alert konflik `base_revision_no` menonjol + tombol "Muat Ulang Data Terbaru"; tidak menimpa diam-diam; setelah reload data terbaru tampil.
20. Error validasi server dipetakan ke field yang benar + scroll/fokus error pertama; state tidak hilang.
21. Edit submission terhapus tidak diizinkan (redirect detail + pesan error).

## E. Hapus, pulihkan, file

22. Hapus hanya Admin: dialog konfirmasi menyebut soft delete/sampah; setelah hapus baris hilang dari daftar default, muncul di filter Terhapus dengan badge; CS tidak melihat tombol Hapus/Pulihkan (dan backend 403).
23. Admin dapat memulihkan dari daftar trash maupun detail; setelah restore submission muncul kembali.
24. File submission terhapus hanya dapat diakses Admin; setelah restore CS dapat mengakses kembali.
25. `submissions_count` di `/admin/forms` berubah sesuai (aktif saja) setelah hapus/restore.

## F. Tampilan/aksesibilitas

26. Mobile 360–390px: daftar (filter/tabel), detail, dan edit dapat digunakan; dialog fokus/Esc; target klik nyaman.
27. Keyboard/focus ring/label/error `aria` dasar bekerja; tidak ada stack trace/data mentah server ke pengguna.

## Hasil QA

- Tanggal:
- Penguji:
- Hasil: `lulus` / `ada bug` (langkah reproduksi + browser/viewport)
