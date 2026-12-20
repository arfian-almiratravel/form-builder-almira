# Handoff T03-BE-FILL — Backend wilayah, file, draft, submit, email

## Status

completed

## Ringkasan

- Menambah 5 migration baru (master wilayah 4 tabel, `submission_drafts`, `submissions`, `submission_revisions`, `files`) beserta model Eloquent, relasi, cast JSON/datetime, SoftDeletes, dan index/unique constraint sesuai kontrak.
- Mengisi master wilayah Indonesia lengkap dari dataset publik **cahyadsn/wilayah** (Kepmendagri No. 300.2.2-2138 Tahun 2025) ke `database/seeders/data/regions/*.tsv.gz` via `RegionSeeder` idempotent; endpoint `GET /regions/{level}` dengan validasi `parent_code`/`search`/`limit` dan urutan nama.
- Mengimplementasikan `ConditionalLogicEvaluator` (semua operator §5, `all`/`any`, topologis, hidden dianggap kosong, defensif siklus tanpa `eval`), `AnswerValidator` + `AnswerCanonicalizer` (validasi final lengkap §6.3, region induk-anak, file ownership/version/MIME/ukuran/jumlah, hidden stripping, kanonikalisasi), dan validasi draft §6.2.
- Mengimplementasikan `DraftService` (replace penuh, satu draft per user+form, privat, migrasi versi §8 + rebind file draft), `FileStorageService` (disk privat `files`, nama acak, MIME asli, 4 MiB, checksum), `SubmissionService` (transaksi + lock draft + idempotency + revisi 1 + bind file + hapus draft + activity log + email queued setelah commit), `SubmissionSubmittedMail` + template email tanpa jawaban/file, serta `SubmissionDiffService` dasar.
- Menambah endpoint `forms.index`, `forms.fill`, `forms.draft.save`, `forms.submit`, `files.store`, `files.show`, `files.download`, `regions.index`, dan stub `submissions.show` sesuai kontrak; Policy `FormPolicy`, `SubmissionDraftPolicy`, `FilePolicy`; serta validasi `region_select.defaultValue` terhadap master wilayah saat publish.
- Menambah 53 feature test T03 di `tests/Feature/T03` yang menutup AC-30–AC-41, AC-62, AC-65; total suite backend **138 test lulus**. Tidak menyentuh frontend, Wayfinder, dokumen kontrak, atau dependency (`composer.json`/lockfile tidak berubah).

## File berubah

- `database/migrations/2026_12_18_000006_create_regions_tables.php` — tabel `provinces`, `regencies`, `districts`, `villages` (string PK, FK, index).
- `database/migrations/2026_12_18_000007_create_submission_drafts_table.php` — tabel `submission_drafts` + unique `(form_id, user_id)`.
- `database/migrations/2026_12_18_000008_create_submissions_table.php` — tabel `submissions` + unique `idempotency_key`, soft delete, index kontrak.
- `database/migrations/2026_12_18_000009_create_submission_revisions_table.php` — tabel `submission_revisions` + unique `(submission_id, revision_no)`.
- `database/migrations/2026_12_18_000010_create_files_table.php` — tabel `files` + index kontrak.
- `app/Models/Province.php`, `Regency.php`, `District.php`, `Village.php` — model wilayah string PK tanpa timestamps.
- `app/Models/SubmissionDraft.php`, `Submission.php`, `SubmissionRevision.php`, `File.php` — model draft/submission/revisi/file dengan relasi & cast.
- `database/seeders/RegionSeeder.php` — seeder idempotent (upsert chunk 500) dengan override `usingDataPath()` untuk test subset.
- `database/seeders/data/regions/{provinces,regencies,districts,villages}.tsv.gz` — dataset wilayah hasil konversi dari sumber publik (lihat Keputusan teknis).
- `app/Services/FormSchemaReader.php` — helper baca field answerable, accept, maxFiles.
- `app/Services/RegionService.php` — query level, search escape wildcard, batch parent lookup, cek eksistensi.
- `app/Services/ConditionalLogicEvaluator.php` — evaluator `visibleWhen`.
- `app/Services/AnswerCanonicalizer.php` — normalisasi bentuk jawaban final.
- `app/Services/AnswerValidator.php` — validasi final §6.3 + error `answers.<fieldId>` / `answers`.
- `app/Services/DraftService.php` — simpan draft §6.2, migrasi §8, rebind file draft.
- `app/Services/FileStorageService.php` — simpan file privat, MIME asli, checksum, `FileMeta`.
- `app/Services/SubmissionService.php` — submit final transaksional, idempotency, binding file, log, email pasca-commit.
- `app/Services/SubmissionDiffService.php` — diff dasar untuk T04.
- `app/Services/FormSchemaValidator.php` — menambah validasi eksistensi kode `region_select.defaultValue` ke master wilayah saat publish (melalui `RegionService`).
- `app/Mail/SubmissionSubmittedMail.php` — mailable queued (`ShouldQueueAfterCommit`) tanpa jawaban/file.
- `resources/views/emails/submission-submitted.blade.php` — template email ringkas (form, ID submission, waktu).
- `app/Policies/FormPolicy.php`, `SubmissionDraftPolicy.php`, `FilePolicy.php` — otorisasi fill/hidden/form; draft pemilik; akses file draft/submission/terhapus.
- `app/Http/Requests/RegionIndexRequest.php`, `SaveDraftRequest.php`, `SubmitFormRequest.php`, `StoreFileRequest.php` — validasi request.
- `app/Http/Controllers/RegionController.php`, `FormFillController.php`, `FileController.php`, `SubmissionController.php` — controller tipis.
- `routes/web.php` — mengganti stub `/forms`, menambah route regions/forms fill-draft-submit/files/submissions.show; route admin/asset tetap.
- `tests/Feature/T03/T03TestCase.php` — base test T03 (`Storage::fake`, `Mail::fake`, matikan cek file halaman Inertia selama FE paralel, helper publikasi/fixture).
- `tests/Feature/T03/RegionTest.php`, `RegionSeederTest.php`, `FormFillIndexTest.php`, `DraftTest.php`, `DraftMigrationTest.php`, `ConditionalLogicTest.php`, `FinalAnswerValidationTest.php`, `SubmitTest.php`, `FileTest.php`, `T03RoutesAndAccessTest.php` — 53 feature test T03.
- `tests/Fixtures/regions/*.tsv.gz` — subset nyata dataset wilayah untuk test seeder/validasi region.

## Kontrak / skema / route

- Route baru/berubah (semua di `routes/web.php`, middleware `web` + `auth` + `EnsureUserIsActive`):
    - `GET /regions/{level}` — `regions.index` — JSON `{data:[{code,name}]}`, level invalid 404, validasi `parent_code`/`search`/`limit`.
    - `GET /forms` — `forms.index` — Inertia `forms/index`, props `{forms:[{id,name,description,published_version_no,draft:{updated_at}|null}]}`.
    - `GET /forms/{form}/fill` — `forms.fill` — Inertia `forms/fill`, props `{form,version,draft,files,upgradeNotice}`; migrasi draft saat dibuka.
    - `PUT /forms/{form}/draft` — `forms.draft.save` — Inertia redirect back, flash `"Draft tersimpan."`; error `answers`/`answers.<fieldId>`.
    - `POST /forms/{form}/submit` — `forms.submit` — Inertia redirect `submissions.show`, flash `"Form berhasil dikirim."`; idempotent same-user redirect + `flash.info = "Form ini sudah dikirim sebelumnya."`; key user lain error `idempotency_key`.
    - `POST /files` — `files.store` — JSON multipart 201 `{data:{file:FileMeta}}`; error `file`/`field_id`/`form_version_id`/`submission_id`.
    - `GET /files/{file}` — `files.show` — inline, `Content-Type` tersimpan, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`.
    - `GET /files/{file}/download` — `files.download` — attachment `original_name`, header privat sama.
    - `GET /submissions/{submission}` — `submissions.show` — stub sementara Inertia `submissions/show` props `{submission:{id}}` (numeric constraint; T04 mengganti).
- Props `FileMeta` = `{id, original_name, mime_type, size_bytes, preview_url:'/files/{id}', download_url:'/files/{id}/download'}`; jawaban `file_upload` disimpan sebagai `string[]` ID file unik.
- Pesan persis: `"Draft tersimpan."`, `"Form berhasil dikirim."`, `"Form ini sudah dikirim sebelumnya."`, `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."`.
- Activity log: `submission_submitted` metadata `{form_id, submission_id, revision_no}`; `email_queued`/`email_failed` metadata `{form_id, submission_id, email_to_user_id}`; tanpa jawaban/nama file/email/PII.

## Keputusan teknis

- **Sumber dataset wilayah**: `https://github.com/cahyadsn/wilayah`, file `db/wilayah.sql` sesuai **Kepmendagri No. 300.2.2-2138 Tahun 2025**, commit `d68e8d5516f969d1905d0b2940f20034becb0db7` (2026-02-13, MIT License), diunduh 2026-12-18. Data dikonversi menjadi 4 file `*.tsv.gz` (`code<TAB>name`; parent code diturunkan dari prefix kode bertitik) agar tidak perlu parsing SQL saat runtime. Kode resmi disimpan apa adanya (provinsi `11`, kabupaten `11.01`, dst). Dataset tidak memuat kode pos, sehingga `villages.postal_code` nullable dan tetap `null`.
- **Jumlah dataset**: provinsi **38**, kabupaten/kota **514**, kecamatan **7.285**, desa/kelurahan **83.762** (total 91.599 baris). Diverifikasi dengan `RegionSeeder` di DB dev dua kali dengan jumlah sama; test otomatis memakai subset 2/3/5/10 baris di `tests/Fixtures/regions`.
- **Seeder tidak masuk `DatabaseSeeder`**: dijalankan eksplisit dengan `php artisan db:seed --class=RegionSeeder` sesuai `STATE.md`; upsert per level dalam transaksi dan chunk 500. Tidak menghapus baris lama yang tidak ada di dataset (tidak ada data lama sebelum T03).
- **Migrasi draft + file**: saat draft dimigrasikan ke versi published baru, key dipertahankan hanya jika field ID ada dan tipe sama; bentuk dasar tidak cocok dibuang; untuk `file_upload` hanya ID file milik uploader, belum terikat submission, `field_id` cocok, dan berasal dari form yang sama yang dipertahankan; file tersebut di-rebind `form_version_id` ke versi published terbaru. Pola yang sama diterapkan saat `PUT draft` untuk file unbound versi lama pada field yang sama (agar submit berikutnya valid). File yang terikat submission lain/uploader lain/field lain dibuang dari draft, tidak diubah kepemilikannya.
- **Validasi draft §6.2**: hanya key dikenal, bentuk dasar string/integer/null atau array string untuk file, kepemilikan/unbound file (plus `field_id` dan form yang sama); tidak menegakkan required/format/range/opsi/conditional/region.
- **Submit final**: `AnswerValidator` menghitung visibilitas dari nilai mentah (trim) dan hanya memvalidasi/menyimpan field terlihat; field tersembunyi diabaikan walau required/walau dikirim client. Validasi file memeriksa kepemilikan, `field_id`, `form_version_id`, belum terikat submission lain, MIME dalam `accept`, ukuran 1..4.194.304 byte, disk `files`, dan field accept dari schema. Error divalidasi per key `answers.<fieldId>` / `answers`; `idempotency_key` divalidasi UUID.
- **Submit transaksi & idempotency**: cek key lebih dulu (dengan `withTrashed`); transaksi mengunci row draft user (bila ada), memakai published version terbaru, membuat submission + revisi 1, bind file via update, hapus draft, tulis `submission_submitted`. Duplikat key akibat balapan ditangkap lewat `UniqueConstraintViolationException` dan diresolusi menjadi `existing`. Email dikirim di luar transaksi setelah commit dengan `SubmissionSubmittedMail` yang mengimplementasikan `ShouldQueueAfterCommit`; kegagalan queue ditangkap, submission tetap sukses, dicatat `email_failed` tanpa PII.
- **Policy file**: file draft hanya uploader (termasuk Admin ditolak); file submission semua user aktif; submission soft-deleted hanya Admin; file hilang di disk 404.
- **Region default publish**: `FormSchemaValidator` kini menolak `region_select.defaultValue` yang tidak ada di master wilayah; ini menuntut wilayah sudah di-seed sebelum publish form dengan default wilayah.
- **Test T03**: base `T03TestCase` memakai `RefreshDatabase` di `form_haji_test`, `Storage::fake('files')`, `Mail::fake()`, dan menonaktifkan `inertia.testing.ensure_pages_exist` agar test backend tidak gagal saat halaman `forms/fill`/`submissions/show` dibuat paralel oleh `T03-FE-FILL`. Rendering halaman nyata diverifikasi di T03-INT.
- Tidak ada dependency baru, tidak ada perubahan `composer.json`/lockfile, tidak ada regenerasi Wayfinder, tidak ada commit/push.

## Verifikasi

- `docker compose exec -T app php artisan migrate --force` — sukses di DB dev `form_haji`: 5 migration baru (`2026_12_18_000006`–`000010`) batch 3 `DONE`; `migrate:status` semua `Ran`.
- `docker compose exec -T app php artisan db:seed --class=RegionSeeder --force` (run 1) — `RegionSeeder selesai: provinsi=38, kabupaten/kota=514, kecamatan=7285, desa/kelurahan=83762` (1.700 ms).
- `docker compose exec -T app php artisan db:seed --class=RegionSeeder --force` (run 2) — output sama (665 ms); query count DB dev `38,514,7285,83762` sama (idempotent).
- `docker compose exec -T app php artisan test --compact` — **138 passed (2093 assertions)**, 30.8s, MySQL `form_haji_test`; 53 test baru T03:
    - `T03\RegionTest` (9): auth/401 guest, urutan & data semua level, level invalid 404, aturan `parent_code` 422/empty province, parent tidak ada → `[]`, search case-insensitive + validasi, limit default 50/1–100/validasi, validasi `region_select.defaultValue` saat publish, akses CS & Admin.
    - `T03\RegionSeederTest` (1): idempotensi seeder subset 3x run, relasi & parent code benar.
    - `T03\FormFillIndexTest` (6): hanya form published urut nama, draft hanya milik user, props, form draft/archived 404, fill tanpa draft, migrasi draft v1→v2 + notice + rebind file.
    - `T03\DraftTest` (6): simpan partial/replace/privasi, draft parsial tanpa format/required, validasi key/tipe/file ownership-unbound, rebind file basi, 404 form draft/archived & guest.
    - `T03\DraftMigrationTest` (3): filter file invalid/rebind file valid, drop bentuk dasar salah, `SubmissionDiffService` dasar.
    - `T03\ConditionalLogicTest` (4): semua operator ketat, all/any & rantai dependency, siklus defensif, hidden stripping + hidden required/parent.
    - `T03\FinalAnswerValidationTest` (4): kanonikalisasi semua tipe + optional kosong, error format per field, relasi wilayah induk-anak, aturan file (ownership/jumlah/MIME/ukuran/versi/binding/duplikat).
    - `T03\SubmitTest` (7): submit sukses + revisi 1/bind file/hapus draft/log/email, admin submit, idempotency (double click, user lain, UUID invalid), rollback validasi, rollback atomik saat error tengah transaksi, kegagalan email tidak membatalkan submit, submission lama tetap versi lama setelah publish v2.
    - `T03\FileTest` (8): upload draft + `FileMeta` + path acak/checksum, batas tepat 4 MiB + PDF, tolak >4 MiB/MIME palsu/accept, validasi field/versi/submission, guest, akses file draft hanya uploader + header privat, file submission semua user/terhapus hanya Admin/restore, 404 record/file hilang.
    - `T03\T03RoutesAndAccessTest` (5): route name/path persis, guest ditolak semua endpoint, user nonaktif ditolak, stub `submissions.show`, akses CS/Admin.
- `docker compose exec -T app composer test` — **EXIT 0**: `config:clear`, Laravel Pint PASS 130 files, PHPStan (level 7) `[OK] No errors` (101 files), **138 passed (2093 assertions)**.
- `docker compose exec -T app php artisan route:list --path=forms` — `forms.index`, `forms.fill`, `forms.draft.save`, `forms.submit` + route admin builder tetap; `--path=submissions` — `submissions.index`, `submissions.show`; `--path=files` — `files.store`, `files.show`, `files.download`; `--path=regions` — `regions.index`.

## Risiko dan keterbatasan

- Seeder wilayah penuh hanya dijalankan manual di DB dev pada task ini; test otomatis memakai subset. Lingkungan test baru yang menjalankan fitur publish dengan `region_select.defaultValue` perlu seed wilayah lebih dulu.
- Dataset tidak menyediakan kode pos; kolom `villages.postal_code` tetap `null` sampai ada sumber terpisah.
- `RegionSeeder` tidak menghapus baris yang tidak ada lagi di dataset; jika dataset diperbarui dan ada kode yang dicabut, baris lama tetap ada sampai ada keputusan pembersihan.
- Halaman `forms/fill` dan `submissions/show` milik `T03-FE-FILL`; test T03 mematikan `ensure_pages_exist` sementara agar tidak gagal selama pekerjaan paralel. T03-INT wajib memverifikasi halaman nyata + regenerate Wayfinder.
- `submissions.show` masih stub minimal `{submission:{id}}`; detail/revisi/export penuh adalah scope T04.
- `SubmissionDiffService` baru memformat nilai skalar/array secara dasar (label opsi, nama wilayah, nama file, dan `before → after` penuh untuk T04 belum diformat khusus); revisi 1 tidak memakai diff.
- Email `email queued` bergantung pada queue `database`/worker; kegagalan queue dicatat `email_failed` tanpa PII dan tidak membatalkan submit.
- Header `Cache-Control` dinormalkan Symfony menjadi `no-store, private` (kedua direktif ada), sama seperti catatan T02 untuk aset.

## Pekerjaan lanjutan

- Orchestrator: review handoff/file; lanjutkan `T03-INT` setelah `T03-FE-FILL`: regenerate Wayfinder (`php artisan wayfinder:generate --with-form`), migrasi + seed wilayah dev sudah dijalankan, smoke test alur fill → upload → draft → reload → migrasi draft → submit → email Mailpit/queue → akses file → tolak 4MB/MIME, siapkan checklist QA.
- `T04-BE-SUBMISSIONS`: ganti stub `SubmissionController@show` dengan props penuh §6, tambah `SubmissionDiffService` format lengkap (opsi/wilayah/file), route `/submissions/export` sebelum `submissions/{submission}`, `submissions_count` di `/admin/forms` pakai hitungan aktif, dan gunakan ulang `AnswerValidator` dengan `$existingSubmission`/binding file submission yang sama saat edit.
- Pertahankan `FormSchemaValidator` terikat `RegionService`; pastikan DB dev/QA sudah menjalankan `RegionSeeder` sebelum publish form dengan default wilayah.
