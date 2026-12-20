# Checklist QA Manual — M01 Builder (T02-INT)

Status: menunggu QA pengguna. Bukti otomatis: `.agent/handoffs/T02-INT.md`, `.agent/handoffs/T02-BE-BUILDER.md`, `.agent/handoffs/T02-FE-BUILDER.md`.

## Prasyarat

- `docker compose up -d` di `/mnt/d/form-haji`; aplikasi `http://127.0.0.1:8095`.
- Login Admin dari `.env` lokal; siapkan user CS lokal untuk cek otorisasi.
- Jangan memakai data pelanggan nyata.

## A. Shell & navigasi (T01)

1. Tampilan light mode konsisten: biru tua `#0B3B60`, aksen oranye terbatas, latar `#F5F7FA`, tidak ada dark mode.
2. Brand "Form Builder Almira" tampil di login dan sidebar.
3. Admin melihat menu Form, Submission, Kelola Form, Pengguna; CS hanya Form dan Submission. CS membuka `/admin/forms` → 403.
4. Topbar menampilkan menu pengguna (nama, email, role, Profil, Ubah Password, Logout). Mobile ≤390px sidebar menjadi Sheet.
5. Login akun nonaktif ditolak dengan pesan `"Akun Anda dinonaktifkan. Hubungi Admin."`; Settings tanpa appearance/hapus akun/2FA/passkey/verifikasi email.

## B. Daftar form admin

6. `/admin/forms` menampilkan daftar/empty state; tombol **Buat Form** membuka dialog nama; error nama kosong tampil; sukses redirect ke builder.
7. Tabel menampilkan nama, badge status (Draft/Published/Archived), versi published, jumlah submission, terakhir diperbarui (Asia/Jakarta), aksi Buka Builder/Lihat dan Arsipkan (dialog konfirmasi). Form archived tidak menampilkan aksi arsip.

## C. Builder 3 panel

8. Halaman builder menampilkan 3 panel desktop (palette, canvas, inspector) dengan brand/topbar, badge `Draft vN`, tombol Simpan Draft, Preview, Publish, dan indikator belum disimpan.
9. Palette memuat semua tipe: Teks, Teks Panjang, Email, Telepon, Angka, Currency, Counter, Tanggal, Dropdown, Radio, Provinsi/Kabupaten/Kecamatan/Desa, Upload File, Judul, Paragraf, Gambar.
10. Tambah field via klik dan via drag dari palette; field muncul di section aktif/terakhir; kartu menampilkan label, badge Wajib/lebar, indikator Logika.
11. Drag & drop urutkan field dalam section, pindahkan field antar-section, urutkan section; ada fallback menu/keyboard naik-turun/pindah section. Tidak ada data hilang.
12. Duplikat field membuat ID baru/key unik dan membersihkan referensi diri; hapus field/section meminta konfirmasi dan membersihkan referensi menggantung.
13. Inspector tab Field: ubah label, key, placeholder, help, required, lebar 1–12; validasi per tipe (min/max length, min/max angka/currency/stepper, min/max tanggal, options editor select/radio, layout radio 1–3 kolom, region level + dependsOn, file multiple/maxFiles/accept); error client untuk konfigurasi invalid (options kosong, dependsOn salah level, maxFiles >5) terlihat.
14. Editor `visibleWhen`: aktifkan, logic all/any, tambah kondisi field+operator+value; referensi invalid/self/siklus ditandai; publish menolak dengan 422 `errors.schema` dan state tidak hilang.
15. Inspector tab Form: header (judul, subjudul, pilih/upload logo), tema 5 warna hex, footer teks+warna, label tombol, pesan sukses. Upload aset JPG/PNG/WebP ≤4 MB berhasil dan bisa dipilih; file invalid (PDF/teks/>4MB) menampilkan error `errors.file`.
16. **Simpan Draft**: tombol disabled saat request; sukses toast dan indikator dirty hilang; schema invalid 422 menampilkan daftar `errors.schema` tanpa menghapus perubahan; reload halaman menampilkan schema tersimpan.
17. **Preview**: bila ada perubahan belum disimpan, diminta simpan dulu; halaman preview menampilkan banner "Mode Preview — data tidak disimpan", header/tema/footer/semua field read-only, upload nonaktif, tombol submit tidak mengirim data.
18. **Publish**: dialog konfirmasi; publish valid mengubah status Published v1 dan draft kerja menjadi v2 di builder; publish invalid 422 tidak mengubah status/versi; data lokal tidak hilang.
19. Form archived: banner read-only, tombol edit/simpan/publish/upload/arsip nonaktif; backend menolak perubahan.
20. Responsif: <1100px panel palette/inspector menjadi Sheet/Drawer tanpa kehilangan state; <768px muncul peringatan namun tetap dapat menambah field; mobile 360px form preview terbaca.
21. Aksesibilitas: keyboard dapat menjangkau palette/tombol/inspector/dialog; focus ring terlihat; Esc menutup dialog; dialog menahan fokus; ikon punya label.

## D. Otorisasi & data

22. Sebagai CS, seluruh route `/admin/forms*` (halaman & JSON) → 403; guest diarahkan login.
23. Setelah QA, hapus form uji yang tidak diperlukan dari DB dev (atau gunakan form contoh yang akan dipakai T03) dan catat di hasil QA.

## Hasil QA

- Tanggal:
- Penguji:
- Hasil: `lulus` / `ada bug` (tulis langkah reproduksi + browser/viewport)
