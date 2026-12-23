# 06 — Acceptance Criteria

Setiap task wajib merujuk acceptance yang relevan. Pengujian otomatis membuktikan backend/frontend; QA manual pengguna membuktikan alur nyata sebelum `verified`.

## A. Fondasi (M00)

- AC-01 Registrasi publik tidak tersedia: `GET/POST /register` → 404; halaman login tidak memuat tautan registrasi.
- AC-02 User aktif dapat login; user nonaktif ditolak dengan pesan `"Akun Anda dinonaktifkan. Hubungi Admin."`; perubahan `is_active=false` membuat sesi lama ditolak pada request berikutnya.
- AC-03 Root `/` mengarahkan user login ke `/forms` dan guest ke `/login`.
- AC-04 Shared props Inertia memuat `auth.user` (tanpa password/secret) dan `auth.can` sesuai role; CS tidak dapat mengakses route `/admin/*` (403) dan tidak melihat menunya.
- AC-05 Admin dapat membuat pengguna, mengubah nama/email/role/status/password; email unik; password mengikuti aturan starter kit; tidak ada route hapus user.
- AC-06 Admin tidak dapat menonaktifkan/menurunkan dirinya sendiri; perubahan yang menghabiskan Admin aktif terakhir ditolak.
- AC-07 Seeder lokal/test idempotent membuat minimal satu Admin tanpa menulis password nyata ke repo/log.
- AC-08 Environment dan perintah proyek tercatat di `.agent/STATE.md`; test berjalan di database MySQL test terpisah.

## B. Builder & versioning (M01)

- AC-10 Admin dapat membuat form baru → form `draft` dengan versi draft v1; builder terbuka.
- AC-11 Builder menampilkan 3 panel; field dapat ditambah dari palette, dipilih, diubah propertinya, diduplikasi, dihapus, diurutkan dengan drag & drop, dan dipindah antar-section; section dapat diurutkan; tersedia fallback keyboard/menu.
- AC-12 Semua tipe field MVP dapat dikonfigurasi sesuai `docs/03-form-schema.md`; inspector menolak/menandai konfigurasi tidak valid (mis. options kosong, dependsOn salah level, maxFiles > 5).
- AC-13 `PUT /admin/forms/{form}/builder` menyimpan draft; versi published tidak berubah; CS belum melihat perubahan; error schema 422 tidak mengubah data.
- AC-14 `GET /admin/forms/{form}/preview` merender draft tersimpan; tidak membuat draft/submission, tidak mengirim email, upload nonaktif.
- AC-15 Publish dengan schema tidak lengkap ditolak 422 dan tidak mengubah versi/status; publish valid mempromosikan draft→published, mengarsipkan published lama, membuat draft kerja baru, dan mengisi `forms.current_version_id` dalam satu transaksi.
- AC-16 Setelah publish, form muncul di `/forms` CS; builder tetap mengedit draft kerja baru; perubahan draft tidak mengubah published.
- AC-17 Form archived hilang dari daftar CS; data submission/versi tetap; builder read-only.
- AC-18 Schema published tidak dapat diubah lewat route builder; hanya versi draft yang bisa disimpan.
- AC-19 Asset form (logo/gambar) tervalidasi (image jpeg/png/webp, maks 4 MB), tersimpan privat, dapat diakses user login; publish menolak `assetId` yang bukan milik form.
- AC-20 Publish menolak `visibleWhen` yang mereferensikan field tidak ada, self-reference, atau siklus; publish menolak form tanpa field answerable.

## C. Renderer, wilayah, file, draft, submit (M02)

- AC-30 `/forms` hanya menampilkan form published; draft user ditandai; form draft/archived → 404 di `/forms/{form}/fill`.
- AC-31 Renderer menampilkan field sesuai urutan section/lebar grid, semua tipe field, radio grid, tanggal 3 dropdown, currency format Rupiah, stepper, dan upload.
- AC-32 Conditional logic client dan server konsisten untuk seluruh operator dan `all`/`any`; field tersembunyi tidak wajib, tidak dikirim/diabaikan, dan tidak tersimpan; dependency berantai dievaluasi topologis.
- AC-33 `GET /regions/{level}` dapat diakses tanpa login (read-only, rate limit) untuk form internal maupun form publik, serta memvalidasi `parent_code`/`search`/`limit`; memilih provinsi memuat kabupaten yang benar; memilih induk baru mereset anak; server menolak kode anak yang bukan milik induk.
- AC-34 Upload file: ukuran > 4 MB ditolak 422; MIME di luar `accept` ditolak; MIME dipalsukan (ekstensi palsu) ditolak; maks 5 file per field; file privat tidak dapat diakses tanpa login; file draft hanya dapat diakses uploader; file submission dapat diakses semua user login.
- AC-35 Draft: `PUT /forms/{form}/draft` menyimpan jawaban parsial (required/format/conditional tidak ditegakkan), satu draft per user+form, replace penuh; draft user lain tidak dapat diakses; CS tidak dapat melihat draft orang lain; draft tidak muncul di daftar submission.
- AC-36 Draft bertahan setelah reload; user lain tidak terpengaruh; submit final menghapus draft dan membuat submission revisi 1.
- AC-37 Form menerbitkan versi baru saat draft lama ada: saat dibuka, draft dimigrasikan (field ID+tipe sama dipertahankan, field baru kosong, field dihapus dibuang), notice tampil; submission lama tetap memakai versi lama.
- AC-38 Submit final: validasi server lengkap (required, format email/phone, angka/currency/stepper, tanggal & rentang, opsi valid, wilayah induk-anak, file count/kepemilikan); field tersembunyi dibuang; jawaban disimpan kanonik; revisi 1 dibuat; transaksi atomik.
- AC-39 Submit dengan `idempotency_key` sama tidak membuat submission ganda; user sama diarahkan ke submission yang ada; key milik user lain ditolak.
- AC-40 Submit valid mengirim email queued ke email CS pembuat submission (bukan semua CS), setelah commit; tidak ada email untuk draft/edit/hapus/restore; email tidak memuat jawaban/file; kegagalan email tidak membatalkan submission.
- AC-41 Double click submit tidak membuat dua submission; error validasi memetakan ke field yang benar (`answers.<fieldId>`), nilai form tidak hilang.

## D. Submission, revisi, export (M03)

- AC-50 `/submissions` menampilkan semua submission aktif untuk CS dan Admin; filter form/CS/tanggal bekerja; pagination 20; urutan terbaru dulu.
- AC-51 Semua CS dapat membuka detail submission milik siapa pun; detail menampilkan jawaban sesuai schema versi submission, file, metadata, dan riwayat revisi.
- AC-52 Edit submission membuat revisi baru (`revision_no` naik), tidak menimpa revisi lama; `current_revision_no`, `last_edited_by`, `last_edited_at` diperbarui; activity log `submission_edited`; tidak ada email.
- AC-53 Edit dengan `base_revision_no` usang ditolak tanpa membuat revisi; pesan konflik jelas; UI menyediakan reload.
- AC-54 Edit memakai schema versi submission meskipun form sudah punya versi published lebih baru; field/opsi baru tidak muncul di edit lama.
- AC-55 `change_reason` opsional; jika diisi tersimpan dan tampil di riwayat; perubahan nilai ditampilkan sebagai diff `before → after` yang benar (termasuk opsi, wilayah, file, angka, tanggal).
- AC-56 CS tidak dapat menghapus submission (403) dan tidak dapat melihat submission terhapus (404); Admin dapat soft delete dan restore; setelah delete, submission hilang dari daftar default, muncul di filter trash Admin; setelah restore muncul kembali.
- AC-57 Export tanpa `form_id` ditolak; CS dan Admin dapat export xlsx dan csv dengan filter yang sama; seluruh baris terfilter (bukan hanya halaman) ikut; kolom sesuai versi form; metadata lengkap; nilai opsi/wilayah/file terformat benar; `submission_exported` tercatat tanpa jawaban.
- AC-58 Export aman dari formula injection: nilai yang diawali `=`, `+`, `-`, `@` tidak dieksekusi sebagai formula; karakter/format CSV benar (UTF-8, delimiter koma, quoting).
- AC-59 File submission terhapus hanya dapat diakses Admin; setelah restore CS dapat mengakses lagi; URL file selalu melalui route berizin.

## E. Integrasi, kualitas, rilis (M04/M05)

- AC-60 Tidak ada mock/fixture yang diimpor ke jalur produksi; semua halaman memakai props/endpoint nyata.
- AC-61 Wayfinder/generated helpers sinkron dengan route backend; typecheck dan build frontend lulus.
- AC-62 `php artisan test` lulus di database test; Pint (jika ada) dan PHPStan (jika dikonfigurasi) lulus; tidak ada test yang bergantung pada database dev.
- AC-63 Aksesibilitas dasar: navigasi keyboard pada builder (termasuk fallback sort), label/error field, focus visible, dialog focus trap, kontras AA.
- AC-64 Responsif: form dapat diselesaikan di mobile 360px; daftar submission dapat digunakan di tablet/mobile; builder dapat digunakan di desktop dan tidak kehilangan data saat panel berubah.
- AC-65 Tidak ada secret/PII/jawaban form di log, activity metadata, fixture, atau repo.
- AC-66 Semua acceptance di atas diverifikasi otomatis atau manual; hasil QA pengguna dicatat sebelum status `verified`.

## F. Test wajib minimal backend

- Feature test per role untuk setiap route (admin, cs, guest, user nonaktif).
- Schema validator: save draft vs publish; field types; conditional cycles; region dependsOn; default values; asset ownership.
- Conditional logic: semua operator, all/any, hidden stripping, chained dependency, hidden parent.
- Answer validator/canonicalizer: semua tipe, required, format, region parent-child, file ownership/count, unknown keys.
- Draft: upsert, replace, privacy, migration antar versi, deletion after submit.
- Submit: transaction, idempotency, email queued once, canonical answers, revision 1.
- Revision: optimistic conflict, sequential numbering, no overwrite, no email, version isolation.
- Delete/restore: admin only, soft delete, CS 404, files access.
- Export: filter, columns, values, formula injection, audit.
- Region endpoint: level, parent validation, search, limit.
- File upload: size/mime/ownership/policy/draft/submission access.
- User management: guards self/last admin, password rules, inactive login.

## G. Checklist QA manual pengguna (ringkas)

1. Login Admin, buat form baru, tambah field dari tiap kategori, atur validasi dan conditional logic, drag & drop, simpan, preview, publish.
2. Login CS, isi form panjang, upload file (≤4 MB dan >4 MB), biarkan autosave berjalan, reload, lanjutkan, submit; cek email di Mailpit/`MAIL_*`.
3. Ubah form dan publish versi baru; pastikan submission lama tetap tampil benar; draft lama dimigrasikan dengan notice.
4. Sebagai CS: lihat semua submission, edit, isi alasan, simpan; cek riwayat revisi dan diff; coba buka halaman admin dan hapus (harus ditolak).
5. Dua sesi edit bersamaan: simpan sesi kedua setelah sesi pertama → muncul konflik dan tidak menimpa.
6. Export Excel dan CSV dengan filter form, CS, tanggal; buka hasil dan cocokkan kolom/nilai; cek tombol export nonaktif tanpa form.
7. Admin: soft delete, lihat filter trash, restore; cek akses file sebagai CS saat terhapus vs setelah restore.
8. Cek tampilan mobile form, tampilan submission, dan aksesibilitas keyboard dasar.
9. Admin: buka Kelola Form, pilih "Jadikan Template" pada form yang sudah disusun, cek template muncul di menu Template; buat form baru dari template (dari dialog Buat Form Baru maupun halaman Template), pastikan field/pengaturan/logo tersalin dan judul header memakai nama form baru; edit nama/deskripsi template; hapus template dan pastikan form yang sudah dibuat tetap aman; login CS pastikan menu dan route template ditolak.
10. Admin: buat form kosong di builder, tambahkan salah satu field Wilayah (mis. Provinsi) dari palette → muncul rantai lengkap Provinsi → Kabupaten/Kota → Kecamatan → Desa yang tertaut; ulangi menambah field Wilayah untuk blok alamat kedua dan pastikan rantai baru tidak tertukar; ubah label Kecamatan menjadi "Kecamatan (sesuai KTP)" dan pastikan tautan tetap; pastikan Level/Induk tampil read-only dan kontrolnya ada di "Pengaturan lanjutan" yang tertutup default; buka Pengaturan lanjutan, ubah Level Wilayah manual dan pastikan Field Induk diarahkan ulang; hapus field induk dan pastikan field anak pindah ke kandidat lain di atasnya atau dikosongkan dengan peringatan; pindahkan field anak ke atas induknya → muncul peringatan urutan terbalik dan publish ditolak.

## H. Revisi prioritas — Responses per form & stabilitas pengisian

- AC-70 Setiap form punya halaman `/forms/{form}/submissions` (tab Respons) berisi kolom jawaban dinamis dari schema (union antar versi), nilai terformat, filter CS/tanggal/trash, pagination, dan export Excel/CSV langsung untuk form tersebut; CS/Admin dapat mengakses form published/archived, CS tidak dapat membuka form draft; tautan Respons tersedia di daftar form CS, kelola form Admin, dan tabel Semua Submission.
- AC-71 Halaman isi form memakai `Cache-Control: no-store`; draft tersimpan otomatis (debounce) dan ada backup lokal; reload/back di tengah pengisian memulihkan jawaban (server atau backup lokal) tanpa meminta user mengisi ulang dari kosong.
- AC-72 Setelah submit sukses, riwayat halaman form diganti (`replace`) sehingga Back tidak kembali ke form terisi; reload halaman detail tidak mengirim ulang; form baru mulai kosong hanya jika dibuka lagi dengan sengaja.
- AC-73 Idempotency key disimpan per tab sampai submit sukses; double click, retry setelah error jaringan, atau reload setelah respons hilang tidak membuat submission ganda; data dan key dipertahankan saat submit gagal validasi.
- AC-74 Kegagalan autosave tidak menghilangkan isian: data tetap di backup lokal, status error terlihat, dan simpan dicoba ulang untuk error yang dapat pulih atau saat user mengubah/menyimpan ulang.
- AC-75 Klik **Publish** di builder otomatis menyimpan schema lokal saat ini lalu publish tanpa perlu klik Simpan Draft. Jika simpan gagal, tidak ada publish; jika publish gagal validasi, draft sudah tersimpan dan error publish tampil.
- AC-78 Setiap form memiliki `slug` unik yang dibuat otomatis dari nama/judul form saat dibuat (lowercase, huruf/angka/tanda hubung; duplikat mendapat akhiran `-2`, `-3`, dst; judul tanpa huruf/angka memakai fallback `form`). Semua URL form (CS: `/forms/{slug}/fill`, `/forms/{slug}/submissions`; Admin: `/admin/forms/{slug}/builder`, `/preview`, `/category`, `/publish`, `/archive`, `/assets`) memakai slug, bukan ID numerik. Form lama di-backfill dari nama saat migration tanpa menghapus data. Payload daftar form menyertakan `slug`; baris Semua Submission menyertakan `form_slug`.
- AC-81 Form published dapat diisi publik tanpa login lewat `/forms/{slug}` (jamaah maupun CS); daftar form internal, halaman Respons, builder Admin, dan area internal lain tetap wajib login. Halaman publik memakai `noindex, nofollow`, rate limit per IP, honeypot anti-bot, dan backup draft `localStorage` (tanpa draft server untuk tamu); tidak ada field metadata otomatis (identitas dibuat manual sebagai field form bila perlu). Submission tamu tercatat dengan `created_by=null`/`edited_by=null`, tampil di Semua Submission/Respons/detail/export dengan pengisi `Publik` (user login memakai nama user), serta dapat diedit CS/Admin sebagai revisi baru. Upload file tamu memakai `guest_token` dan signed URL sementara; file tidak dapat dipakai tamu lain.
- AC-80 Builder tidak menampilkan input “Key jawaban”, istilah `snake_case`, maupun key internal pada kartu field; key internal dibuat/dinormalisasi otomatis (dari label atau tipe field) dan tetap stabil saat label diubah. Judul kolom export Excel/CSV hanya memakai label field; label ganda diberi akhiran ` (2)`, ` (3)`, dst.; perubahan label dengan key sama memakai label terbaru untuk data lama dan baru; export tetap menggabungkan kolom semua versi published/archived sehingga submission lama (mis. 5 field) tetap masuk meski versi terbaru punya 7 field, dengan kolom baru bernilai kosong untuk submission lama.
- AC-82 Admin dapat menyimpan draft kerja terbaru sebuah form sebagai template (nama unik, deskripsi opsional) lewat aksi "Jadikan Template" di Kelola Form; halaman Template menampilkan nama, deskripsi, jumlah bagian/field, dan waktu diperbarui. Template dapat dipakai membuat form baru dari halaman Template maupun dialog "Buat Form Baru" di Kelola Form: form baru dibuat sebagai draft v1 dengan slug unik, schema section/field/opsi/validasi/logika/settings disalin, aset gambar yang direferensikan disalin ke form baru dan seluruh `assetId` di-remap, serta `settings.header.title` diganti nama form baru. Nama/deskripsi template dapat diubah (nama unik) dan template dapat dihapus tanpa memengaruhi form yang pernah dibuat; hanya Admin yang dapat mengakses, mengelola, dan memakai template (CS/guest ditolak).
- AC-83 Di builder, menambahkan field wilayah apa pun dari palette (klik/drag: Provinsi, Kabupaten/Kota, Kecamatan, atau Desa) otomatis membuat satu rantai lengkap Provinsi → Kabupaten/Kota → Kecamatan → Desa berurutan di posisi field dan saling tertaut, dengan item yang ditambahkan menjadi field terpilih; setiap penambahan membuat blok rantai baru sehingga dua alamat dapat dibuat dengan menambah blok berikutnya lalu mengganti label. Label field (termasuk field hasil auto-create) dapat diubah bebas tanpa memutus tautan. Menghapus field induk otomatis mengarahkan field anak ke kandidat lain di atasnya atau mengosongkan `dependsOn` dengan peringatan. Memindahkan field/section manual yang membuat field induk berada di bawah field anak menampilkan peringatan urutan terbalik di builder dan publish ditolak (client & server) sampai urutan diperbaiki.
- AC-87 Admin dapat mengelola satu atau beberapa koneksi Google Sheets per form (nama, autentikasi Service Account atau akun Google OAuth, link/ID atau Picker, nama tab, aktif/nonaktif, backfill), menghubungkan/memutus akun Google, menguji koneksi, menghapus koneksi tanpa menghapus spreadsheet, serta melihat log per submission dengan tombol kirim ulang. Hanya Admin; CS/guest ditolak. Aktivasi gagal jika koneksi/izin tidak valid; duplikat spreadsheet+tab pada form yang sama ditolak.
- AC-88 Sinkronisasi satu arah ke Google Sheets berjalan lewat queue untuk submit final, edit, soft delete, restore, publish/archive (header) ke semua koneksi aktif; kegagalan Google tidak menggagalkan aksi submission. Baris memakai revisi terbaru dengan kunci `submission_id`, pengisi tamu `Publik`, soft delete menghapus baris, restore menambahkan kembali. Sync semua memproses per-chunk, memperbarui progres, menulis log per submission, dan merekonsiliasi baris stale. Mapping kolom berbasis header; field baru di ujung kanan; kolom manual dipertahankan; nilai `RAW`; email kegagalan pertama ke Admin pembuat koneksi.
- AC-89 Admin dapat menghubungkan akun Google via OAuth (state + PKCE, token terenkripsi, refresh otomatis, tandai perlu hubungkan ulang bila gagal), memilih spreadsheet lewat Google Picker, membuat spreadsheet baru, dan daftar tab memakai akun Google terpilih. Koneksi OAuth memakai token akun tersebut untuk test/sync; memutus akun menonaktifkan koneksi terkait.
- AC-90 Kolom file upload di Google Sheets menampilkan nama file seperti export (mis. `ebook.jpg; foto.png`) dan setiap nama file dapat diklik menuju `/files/{id}` melalui rich-text hyperlink Google Sheets API; beberapa file dalam satu sel memiliki link masing-masing; export Excel/CSV tidak berubah.
- AC-86 Halaman `/submissions` menampilkan bar chart biasa "Submission per Form" (satu seri) dari seluruh submission yang cocok dengan filter aktif (bukan hanya halaman tabel), urut total terbanyak lalu nama form. Jika filter tanggal kosong, chart memakai default 30 hari terakhir (Asia/Jakarta, inklusif) dan menampilkan badge "Default 30 hari"; jika filter tanggal diisi, periode mengikuti filter. Filter form, CS, dan status trash (Admin) diikuti; default hanya submission aktif. Chart menampilkan total dan empty state bila tidak ada data.
- AC-85 Halaman pengisian form tidak menampilkan tombol "Simpan Draft" manual maupun keterangan "Tersimpan otomatis <waktu>" di tampilan; autosave server untuk user login dan backup localStorage untuk semua pengguna tetap berjalan otomatis, dan status sementara hanya muncul saat menunggu/menyimpan atau gagal. Tombol "Kirim" tetap tersedia; tombol Simpan Draft di builder tidak berubah.
- AC-84 Di Inspector field wilayah, Level Wilayah dan Field Induk ditampilkan ringkas sebagai informasi read-only di tampilan utama; kontrol untuk mengubah keduanya disembunyikan di bagian "Pengaturan lanjutan" yang tertutup secara default. Jika dibuka, Level Wilayah tetap dapat diubah (Field Induk otomatis diarahkan ulang ke kandidat sesuai di atasnya) dan Field Induk tetap dapat dipilih manual (kandidat di bawah field ditandai).
- AC-77 Admin dapat melihat, menambah, dan mengubah kategori form (nama unik, urutan, aktif/nonaktif); CS/guest ditolak. Kategori awal ter-seed `Umum`, `Haji`, `Umroh`; kategori aktif terakhir tidak dapat dinonaktifkan; tidak ada hapus kategori. Setiap form wajib punya satu kategori (default `Umum` bila create tanpa `category_id`). Daftar form Admin/CS menampilkan badge kategori dan filter kategori; halaman Respons menampilkan kategori form; builder dapat mengubah kategori tanpa mengubah versi/revisi.
- AC-76 Sebelum ada submission final, publish berulang (perubahan field maupun kosmetik) tetap menampilkan revisi `v1` di Kelola Form/daftar form. Setelah ada submission final, publish dengan perubahan struktur/aturan field menaikkan `revision_no` (v2, v3, ...); perubahan kosmetik saja tidak menaikkan nomor revisi meski snapshot internal baru dibuat. Submission lama tetap terikat snapshot lamanya; submission baru memakai snapshot baru; `form_version_no` yang tampil di daftar/edit/export mengikuti nomor revisi bisnis. Submission terhapus tetap dihitung sebagai riwayat.
