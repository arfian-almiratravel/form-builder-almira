# Checklist QA Manual — M02 Fill, Draft, Submit (T03-INT)

Status: menunggu QA pengguna. Bukti otomatis: `.agent/handoffs/T03-INT.md`, `.agent/handoffs/T03-BE-FILL.md`, `.agent/handoffs/T03-FE-FILL.md`.
Prereq: `docker compose up -d`; aplikasi `http://127.0.0.1:8095`; Mailpit `http://127.0.0.1:8027`; DB dev sudah ter-seed wilayah (38 provinsi/514 kab/7.285 kec/83.762 desa). Login Admin dari `.env` lokal; siapkan/form published untuk diuji (form contoh dengan field wilayah + upload + conditional).

## A. Daftar form & renderer

1. Sebagai CS/Admin, `/forms` hanya menampilkan form published urut nama; badge versi, deskripsi, tombol **Isi Form**; jika punya draft tampil badge "Draft tersimpan" + waktu Asia/Jakarta dan tombol **Lanjutkan Draft**.
2. `/forms/{form}/fill` menampilkan header/tema/footer form, section, grid 12 kolom (mobile <768px satu kolom), label/help/required.
3. Semua tipe field dapat diisi: text/textarea/email/phone/number, currency (tampil `Rp` + pemisah ribuan, terkirim integer), stepper (−/+ dan batas), date_parts 3 dropdown hari/bulan/tahun (hari menyesuaikan bulan/tahun), select, radio grid 1–3 kolom, region_select, blok presentasi heading/paragraph/image.
4. Form draft/archived → `/forms/{form}/fill` 404; CS hanya melihat form published.

## B. Conditional logic

5. Field dengan `visibleWhen` muncul/hilang sesuai nilai field target (operator eq/neq/in/not_in/gt/gte/lt/lte/empty/not_empty, all/any, dependency berantai).
6. Field tersembunyi tidak divalidasi required; nilainya tidak ikut tersimpan saat submit; muncul kembali bila kondisi berubah.

## C. Wilayah

7. Memilih provinsi memuat daftar kabupaten/kota dari `GET /regions/regency?parent_code=...` (loading/empty/error tampil; pencarian bekerja).
8. Mengganti provinsi mereset kabupaten/kecamatan/desa yang sudah dipilih; field anak disabled bila induk kosong.
9. Submit dengan kode anak yang bukan milik induk ditolak server dengan error field terkait.

## D. File upload

10. Upload JPG/PNG/WebP/PDF ≤4 MB berhasil (progress tampil); daftar file menampilkan nama + ukuran + tombol Lihat/Unduh/Hapus.
11. File >4 MB ditolak dengan pesan jelas (client/server); MIME di luar accept/dipalsukan ditolak; lebih dari `maxFiles`/5 ditolak.
12. Hapus file dari jawaban menghapus referensi (bukan file fisik); submit final mengikat file ke submission.
13. File draft tidak dapat diakses user lain (403/404); file submission dapat diakses semua user login.

## E. Draft

14. **Simpan Draft** menyimpan jawaban parsial (boleh belum lengkap/invalid format), status berubah "Draft tersimpan"/waktu, tidak reload/reset form; error field tampil bila ada.
15. Reload halaman: draft + file termuat kembali; user lain tidak melihat draft; draft tidak muncul di daftar submission.
16. Indikator "Perubahan belum disimpan" muncul saat mengubah jawaban; guard sebelum meninggalkan halaman/reload bekerja.
17. Setelah Admin mempublikasikan versi baru (field ID+tipe sama dipertahankan, field dihapus dibuang, field baru kosong), membuka form menampilkan banner `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."` dan jawaban lama dipertahankan.

## F. Submit & email

18. **Kirim** memvalidasi client (required, format, angka/currency/stepper, tanggal, opsi, wilayah, file); dialog konfirmasi muncul; error field pertama di-scroll/difokus.
19. Submit valid → redirect ke halaman submission dengan toast `"Form berhasil dikirim."`; draft terhapus; submission revisi 1; jawaban tampil sesuai versi form saat submit.
20. Double click/Kirim ulang tidak membuat submission ganda; retry dengan key sama diarahkan ke submission yang sama dengan info `"Form ini sudah dikirim sebelumnya."`.
21. Error server (mis. validasi) tidak menghapus isian; dipetakan ke field yang benar (`answers.<fieldId>`).
22. Email konfirmasi masuk di Mailpit hanya ke email CS/Admin pembuat, setelah submit; isi tidak memuat jawaban/file; tidak ada email saat simpan draft.
23. Setelah submit, Admin publish versi baru; submission lama tetap menampilkan schema/jawaban versi lama.

## G. Tampilan/aksesibilitas/responsif

24. Mobile 360–390px: form dapat diselesaikan; action bar Simpan Draft/Kirim terjangkau; tombol ≥40px; footer/tombol mengikuti tema form.
25. Keyboard: combobox wilayah dapat dioperasikan (Arrow/Enter/Escape), upload/dialog dapat dijangkau, focus ring terlihat, error terhubung `aria`.
26. Tidak ada stack trace/data mentah server ke pengguna; state loading/error/empty wajar.

## Ganti/verifikasi data

- Jangan memakai data pelanggan nyata. Setelah QA, hapus submission/form uji yang tidak dipakai dari DB dev atau catat sebagai data uji lokal.

## Hasil QA

- Tanggal:
- Penguji:
- Hasil: `lulus` / `ada bug` (langkah reproduksi + browser/viewport)
