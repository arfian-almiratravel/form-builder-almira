# Handoff T04-BE-SUBMISSIONS — Submission, revisi, diff, soft delete, restore, export

## Status

completed

## Ringkasan

- Mengganti seluruh stub submission (`submissions.index`/`show`) dengan implementasi backend M03: daftar submission dengan filter/pagination 20, detail dengan schema versi submission + file + riwayat revisi + diff, edit sebagai revisi baru immutable dengan optimistic lock `base_revision_no`, soft delete/restore khusus Admin, dan export xlsx/csv per form dengan Laravel Excel.
- Menambah `SubmissionRevisionService` (transaksi + `lockForUpdate`, validasi jawaban memakai schema `form_version_id` submission, file binding yang mempertahankan file terikat submission ini dan file baru via `POST /files` `submission_id`, revisi `current+1`, update pointer/last edited, activity log `submission_edited`, tanpa email), `SubmissionDiffService` lengkap (label opsi, nama wilayah, nama file, tanggal, angka, currency, field terhapus di akhir), dan `SubmissionExporter` + `SubmissionExport` (metadata tetap, kolom union multi-versi, format nilai, sanitasi formula, xlsx via Laravel Excel, CSV stream RFC 4180).
- Menambah `SubmissionPolicy`, Form Request `SubmissionIndexRequest`/`SubmissionExportRequest`/`SubmissionUpdateRequest` + `SubmissionFilterRequest`, rule tanggal ketat `DateYmd`, dan DTO `SubmissionFilters` (filter tanggal Asia/Jakarta inklusif).
- Memasang dependency yang disetujui `maatwebsite/excel:^4.0` (**terpasang 4.0.8**) di container `app`; tidak mengubah dependency lain secara langsung (lihat Risiko untuk update transitif `--with-all-dependencies`).
- `SubmissionController@show` sekarang mengembalikan props penuh §6; `FormController@index` menghitung `submissions_count` aktif via `withCount('submissions')` (soft delete dikecualikan).
- Menambah 29 feature test T04 di `tests/Feature/T04` yang menutup AC-50–AC-59, AC-62, AC-65; total suite backend **167 passed (2801 assertions)**; Pint & PHPStan level 7 lulus.
- Tidak ada migration baru, tidak ada perubahan data dev, tidak menyentuh frontend/Wayfinder/dokumen kontrak/STATE/tasks.

## File berubah

- `composer.json`, `composer.lock` — hanya menambah `maatwebsite/excel:^4.0` (4.0.8) + dependency transitifnya.
- `routes/web.php` — `submissions.index` (ganti stub), `submissions.export`, `submissions.show`, `submissions.edit`, `submissions.update`, `submissions.destroy`, `submissions.restore`; `export` didaftarkan sebelum `{submission}` dan semua parameter submission `whereNumber`.
- `app/Providers/AppServiceProvider.php` — `Route::bind('submission', ...)` memakai `Submission::withTrashed()` dengan validasi numerik (404 untuk non-numerik/tidak ada).
- `app/Policies/SubmissionPolicy.php` (baru) — `view` (trashed hanya Admin), `update` (user aktif; trashed ditangani service), `delete`/`restore` (Admin), `export` (user aktif).
- `app/Rules/DateYmd.php` (baru) — validasi `YYYY-MM-DD` + `checkdate`.
- `app/Support/SubmissionFilters.php` (baru) — normalisasi filter, apply query dengan batas hari Asia/Jakarta (UTC), `toArray`, `count`.
- `app/Http/Requests/SubmissionFilterRequest.php`, `SubmissionIndexRequest.php`, `SubmissionExportRequest.php`, `UpdateSubmissionRequest.php` (baru) — validasi filter, `trashed` Admin-only (CS → 403), `form_id` wajib export, format xlsx/csv, `failedValidation` export mengisi `flash.error`, `change_reason` trim/nullable/maks 500.
- `app/Services/SubmissionRevisionService.php` (baru) — update submission sebagai revisi baru transaksional + lock + conflict message persis.
- `app/Services/SubmissionDiffService.php` — rewrite: format diff human-readable, field unknown di akhir dengan fallback label, revisi 1 `changes: []` ditangani controller.
- `app/Services/SubmissionExporter.php`, `app/Services/SubmissionExport.php` (baru) — query export, union kolom multi-versi, formatting, sanitasi formula, xlsx (Laravel Excel + custom value binder + number format per sel currency) dan CSV stream.
- `app/Services/AnswerValidator.php` — file yang sudah terikat ke submission yang sedang diedit boleh dipertahankan/dipakai walau uploader berbeda; submit T03 tidak berubah.
- `app/Services/RegionService.php` — tambah `namesFor()` batch code → name untuk export/diff.
- `app/Http/Controllers/SubmissionController.php` — implementasi penuh index/export/show/edit/update/destroy/restore; props §6; flash/pesan persis.
- `app/Models/Form.php` — relasi `submissions()`.
- `app/Http/Controllers/Admin/FormController.php` — `submissions_count` via `withCount('submissions')` (hanya aktif, soft delete dikecualikan).
- `tests/Feature/T04/T04TestCase.php`, `SubmissionIndexTest.php`, `SubmissionShowTest.php`, `SubmissionEditTest.php`, `SubmissionDeleteRestoreTest.php`, `SubmissionExportTest.php`, `SubmissionAccessAndCountTest.php` (baru) — 29 feature test.
- `.agent/handoffs/T04-BE-SUBMISSIONS.md` — laporan ini.

Tidak berubah: `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `database/migrations/**` (tidak perlu migration baru), `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`.

## Kontrak / skema / route

- Route terverifikasi `php artisan route:list --path=submissions` (urutan):
    - `GET /submissions` — `submissions.index` — Inertia `submissions/index`.
    - `GET /submissions/export` — `submissions.export` — unduhan xlsx/csv.
    - `GET /submissions/{submission}` — `submissions.show` — Inertia `submissions/show`.
    - `GET /submissions/{submission}/edit` — `submissions.edit` — Inertia `submissions/edit`.
    - `PUT /submissions/{submission}` — `submissions.update` — Inertia.
    - `DELETE /submissions/{submission}` — `submissions.destroy` — Inertia (Admin).
    - `POST /submissions/{submission}/restore` — `submissions.restore` — Inertia (Admin).
- Props index/show/edit persis `docs/04-contracts.md` §6; semua waktu ISO 8601 UTC (`Y-m-d\TH:i:s\Z`). `filters`, `formOptions`, `userOptions`, `submissions.{data,meta,links}`; pagination 20, default aktif, urut `submitted_at desc, id desc`.
- Filter `date_from`/`date_to` inklusif Asia/Jakarta: `submitted_at >= date_from 00:00 WIB` dan `< (date_to+1 hari) 00:00 WIB`; `date_from > date_to` → 422 `date_to`; tanggal tidak valid (mis. `2026-02-30`) → 422 `date_from`/`date_to`; `trashed=only|with` hanya Admin (CS → 403); `page` ≥ 1.
- Export query sama dengan index + `form_id` wajib + `format` xlsx (default)/csv; error JSON (Accept json) 422 `{message, errors}`, request web redirect back + `errors` + `flash.error`; nama file `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}` (waktu Asia/Jakarta); header `Cache-Control: private, no-store`; log `submission_exported` metadata `{form_id, format, exported_rows, filters_count}`.
- `SubmissionRevisionService`: lock row submission `withTrashed`; trashed → error validasi `submission` `"Submission terhapus tidak dapat diedit."`; `current_revision_no != base_revision_no` → error `base_revision_no` persis `"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."` tanpa revisi/perubahan; sukses membuat revisi `current+1`, update `current_revision_no`, `last_edited_by`, `last_edited_at`, log `submission_edited` metadata `{form_id, submission_id, revision_no}`; **tanpa email**.
- Pesan/flash: update sukses `"Perubahan tersimpan sebagai revisi baru."`; delete sukses `"Submission dipindahkan ke sampah."`; delete sudah terhapus `flash.info = "Submission sudah berada di sampah."` (tanpa log ganda); restore sukses `"Submission dipulihkan."`; restore submission aktif `flash.info = "Submission tidak berada di sampah."` (tanpa log ganda); edit submission terhapus → redirect `submissions.show` + `flash.error = "Submission terhapus tidak dapat diedit."`.
- Show submission terhapus: Admin 200 (`deleted_at` ISO), CS 404. Edit terhapus: redirect show + flash.error (CS follow → 404). File mengikuti `FilePolicy` T03 (submission aktif semua user login; terhapus hanya Admin; file revisi lama tetap dapat diakses).

## Keputusan teknis

- **Dependency**: `docker compose exec app composer require maatwebsite/excel:^4.0 --with-all-dependencies` memasang `maatwebsite/excel 4.0.8` + `phpoffice/phpspreadsheet 5.13.0`, `maennchen/zipstream-php 3.2.2`, `markbaker/matrix 3.0.1`, `markbaker/complex 3.0.2`, `phpoffice/wmf 0.2.1`, `composer/pcre 3.4.0`, `composer/semver 3.6.2`; upgrade transitif `nesbot/carbon 3.15.2 → 3.16.0` dan `league/commonmark 2.10.13 → 2.10.15`; `laravel/framework` tidak berubah.
- **Header export**: 7 kolom metadata persis `submission_id`, `form_version_no`, `created_by`, `submitted_at`, `current_revision_no`, `last_edited_by`, `last_edited_at` (nilai `created_by`/`last_edited_by` = nama user, null → kosong; waktu Asia/Jakarta `Y-m-d H:i:s`). Kolom field memakai `key` sebagai identitas, header `"{label} ({key})"` bila label ≠ key (jika sama cukup `key`); label diambil dari versi terbaru yang memiliki key. Header juga disanitasi formula.
- **Union kolom multi-versi**: kolom dibentuk dari seluruh versi non-draft (`published`/`archived`) milik form, urut `version_no desc`; field versi terbaru tampil sesuai urutan schema, lalu key yang hanya ada di versi lama ditambahkan di akhir; label header dari versi terbaru yang punya key; nilai tiap baris diformat memakai schema `form_version_id` submission masing-masing (opsi/label sesuai versi itu), kolom yang tidak ada di versi baris → kosong.
- **Format nilai export**: opsi `select`/`radio` → label opsi fallback value; `region_select` → nama wilayah dari master fallback kode; `file_upload` → nama asli file dipisah `; ` fallback ID; `date_parts` → `YYYY-MM-DD`; `currency` di xlsx = integer dengan number format `Rp #,##0`, di CSV = integer tanpa pemisah; `number`/`stepper` = integer; kosong → CSV string kosong, xlsx sel kosong (PhpSpreadsheet tidak menyimpan string kosong; nilai dibaca `null`/blank).
- **Format diff**: `select`/`radio` label; `region_select` nama wilayah fallback kode; `file_upload` nama file dipisah `; ` fallback ID; `date_parts` `YYYY-MM-DD`; `number`/`stepper` angka; **`currency` diff tampilan `Rp 1.234.567`** (tanda ribuan titik); nilai kosong `""`. Hanya field yang berubah; urut schema; field yang tidak ada di schema saat ini diletakkan di akhir dengan label terbaik dari versi form lain (fallback `field_id`).
- **Sanitasi formula injection**: semua string sel/header yang diawali `=`, `+`, `-`, `@`, tab, atau CR diberi prefix apostrof `'`. Xlsx memakai custom value binder: int/float → `TYPE_NUMERIC`, string → `TYPE_STRING` (tidak ada formula), sel kosong → null; CSV memakai `fputcsv` (delimiter `,`, enclosure `"`, escape `''`, UTF-8 tanpa BOM).
- **Export implementasi**: xlsx via `Excel::raw(new SubmissionExport(...), Xlsx)` (Laravel Excel writer memakai temp resmi dan menghapus temp; tidak ada file permanen); format currency per sel diterapkan via event `AfterSheet` sehingga aman untuk kolom campuran antar versi. CSV via `response()->streamDownload` + `fputcsv`.
- **User/form options**: `userOptions` = semua user aktif + user yang pernah membuat submission (termasuk submission terhapus), urut nama lalu id; `formOptions` = form berstatus `published` + form yang punya submission apa pun (termasuk terhapus), unik per id, urut nama lalu id.
- **`filters_count` export**: jumlah param filter aktif = `form_id` + `created_by`/`date_from`/`date_to`/`trashed` yang terisi (minimal 1 karena `form_id` wajib).
- **Route binding**: binding `submission` global memakai `withTrashed()` dan validasi digit; route export tidak tertangkap parameter (`submissions/export` sebelum `{submission}` + `whereNumber`).
- **Test**: `tests/Feature/T04/T04TestCase.php` memakai `RefreshDatabase` MySQL `form_haji_test`, `Storage::fake('files')`, `Mail::fake()` (via T03TestCase); `ensure_pages_exist` tetap `true` dan halaman FE `submissions/edit.tsx` sudah tersedia saat verifikasi akhir. Test tidak bergantung detail render FE (assert props/status/redirect).

## Invariant dan keamanan

- Revisi immutable: edit selalu insert `submission_revisions` baru `revision_no = current+1`; revisi lama tidak disentuh; file yang tidak lagi direferensikan tetap terikat submission.
- Optimistic lock: `lockForUpdate()` pada row submission di dalam transaksi; pengecekan `base_revision_no` sebelum validasi/penulisan; konflik → `ValidationException` tanpa perubahan.
- Validasi jawaban edit memakai schema `form_version_id` submission (bukan versi published terbaru); validasi final lengkap (required, tipe, format, opsi, region induk-anak, conditional/hidden stripping, file ownership/field/versi/binding/jumlah/MIME/ukuran) ditegakkan lewat `AnswerValidator`.
- File: existing file terikat submission yang sama boleh dipakai editor lain; file unbound milik user lain atau terikat submission lain ditolak; hanya file unbound yang di-bind ke submission (`whereNull('submission_id')`); file baru `POST /files` dengan `submission_id` submission ini diterima.
- Otorisasi backend: guest redirect login / JSON 401; user nonaktif ditolak middleware; CS 403 untuk delete/restore/`trashed` filter; CS 404 untuk show submission terhapus; CS/Admin boleh list/detail/edit/export. Policy `SubmissionPolicy` + `Gate::authorize` di controller.
- Soft delete hanya Admin, tidak hard delete; delete/restore idempotent (tidak menggandakan activity log). `submissions_count` hanya menghitung submission aktif.
- File privat tetap lewat route berizin `files.show`/`files.download`; file submission terhapus hanya Admin; setelah restore CS dapat akses lagi; file revisi lama tetap dapat diakses selama submission aktif.
- Activity log/metadata bebas jawaban/PII/nama file/email: `submission_edited {form_id,submission_id,revision_no}`, `submission_deleted {form_id,submission_id}`, `submission_restored {form_id,submission_id}`, `submission_exported {form_id,format,exported_rows,filters_count}`.
- Tidak ada email pada edit/delete/restore/export (test `Mail::assertNothingQueued`).

## Verifikasi

- `docker compose exec -T app composer require maatwebsite/excel:^4.0 --with-all-dependencies` — sukses, `maatwebsite/excel 4.0.8` terpasang (dependensi transitif di atas).
- `docker compose exec -T app php artisan migrate --force` — `INFO Nothing to migrate.` (tidak ada migration baru).
- `docker compose exec -T app php artisan route:list --path=submissions` — 7 route tampil; `submissions.export` sebelum `submissions/{submission}`; nama/path sesuai kontrak.
- `docker compose exec -T app php artisan test` — **167 passed (2801 assertions)**, 36.9s di MySQL `form_haji_test` (138 test lama + 29 test T04):
    - `T04\SubmissionAccessAndCountTest` (4): nama/path/urutan route, guest/401, user nonaktif ditolak, CS 403 delete/restore/trashed & export CS/Admin boleh, `submissions_count` akurat dan berubah setelah delete/restore.
    - `T04\SubmissionIndexTest` (4): default aktif, urut terbaru, pagination 20/meta/links, filter form/creator/tanggal batas hari Asia/Jakarta (`16:59:59Z` vs `17:00:00Z`), `trashed only/with` Admin, CS 403, validasi 422, `formOptions`/`userOptions`, metadata last edited.
    - `T04\SubmissionShowTest` (4): props kontrak, schema versi submission, jawaban revisi aktif, `files` map, revisions terbaru dulu, revisi 1 `changes: []`, diff opsi/wilayah/file/tanggal/angka/currency + field tak dikenal di akhir dengan label fallback, submission terhapus Admin/CS 404, isolasi versi setelah publish v2.
    - `T04\SubmissionEditTest` (8): props edit + `base_revision_no`; update revisi baru tanpa menimpa lama + metadata + log + tanpa email; `change_reason` trim/opsional/maks 500; konflik `base_revision_no` pesan persis tanpa revisi; isolasi versi form; validasi required/opsi/conditional/hidden/unknown key/region induk-anak; existing file submission + upload baru `POST /files` `submission_id` + tolak file milik lain/terikat submission lain; trashed edit redirect flash.error dan update error `submission`; CS lain boleh edit.
    - `T04\SubmissionDeleteRestoreTest` (4): Admin soft delete + log + hilang dari default/muncul trash; CS 403/404; delete ulang `flash.info` tanpa log ganda; restore + log + muncul kembali; restore aktif `flash.info`; akses file submission terhapus hanya Admin dan kembali CS setelah restore; file revisi lama tetap dapat diakses.
    - `T04\SubmissionExportTest` (5): `form_id` wajib + format validasi (JSON 422 & web redirect `errors` + `flash.error`); xlsx 21 baris (lebih dari halaman index 20) dengan header metadata + field, label opsi/wilayah, nama file `; `, tanggal, angka, currency numeric + format `Rp #,##0`, CSV currency integer `1250000`; CSV UTF-8 delimiter koma quoting benar (koma, kutip, newline), filter creator/tanggal/trashed sama; formula injection `=`, `+`, `-`, `@` menjadi `'=...` string di xlsx (data type string, bukan formula) dan CSV; multi-versi union kolom per key + label header versi terbaru + nilai label opsi sesuai versi masing-masing + revisi terbaru; log `submission_exported` tanpa jawaban/PII; tanpa email.
- Bukti read-back export (dummy test data, tersanitasi): test xlsx memuat ulang file via `PhpOffice\PhpSpreadsheet\IOFactory` (PhpSpreadsheet 5.13.0) dan test CSV mem-parse ulang via `fgetcsv`; diverifikasi header `submission_id,...,Biaya (biaya)`; sel `=1+1`/`+SUM(A1:A2)`/`-2+3`/`@cmd` tersimpan sebagai `'=1+1` dkk bertipe string; sel currency `1250000` bertipe numeric dengan format `Rp #,##0`; CSV `José, "Spesial"` dan `"Baris\nBaru"` round-trip benar; metadata log hanya ID/format/jumlah/filter count.
- `docker compose exec -T app composer test` — EXIT 0: `config:clear`, Laravel Pint PASS (147 files), PHPStan level 7 `[OK] No errors`, **167 passed (2801 assertions)**.

## Risiko dan keterbatasan

- `composer require --with-all-dependencies` melakukan update transitif `nesbot/carbon 3.15.2 → 3.16.0` dan `league/commonmark 2.10.13 → 2.10.15`; Laravel framework tetap `13.17.x` dan seluruh 167 test lulus.
- Nilai kosong di file xlsx tersimpan sebagai sel kosong (PhpSpreadsheet `getValue()` → `null` saat dibaca ulang), bukan string `''`; CSV tetap string kosong. Jika integrator mensyaratkan literal string kosong di xlsx, perlu keputusan lanjutan (keterbatasan format xlsx/PhpSpreadsheet).
- Header kolom field memakai format `Label (key)`; label diambil dari versi form terbaru yang memiliki key (sesuai keputusan brief). Jika orchestrator/FE mengharapkan format lain, perubahan terpusat di `SubmissionExporter::build`.
- `filters_count` menghitung `form_id` sebagai filter aktif; timestamp export memakai Asia/Jakarta. Keduanya dicatat di handoff.
- Diff `currency` memakai format tampilan `Rp 1.234.567` (berbeda dari nilai mentah numeric di xlsx); nilai export currency di CSV integer tanpa pemisah sesuai §9.
- `userOptions` menyertakan user aktif tanpa submission dan user nonaktif yang pernah membuat submission (termasuk submission terhapus); pilihan ini konsisten dan terdokumentasi.
- Wayfinder belum diregenerasi (disengaja; dilakukan orchestrator di `T04-INT`). Halaman FE `submissions/edit.tsx` sudah ada saat verifikasi akhir, tetapi test backend tetap tidak bergantung detail render FE.
- Verifikasi browser/manual belum dilakukan; daftar submission/export/delete/restore di UI tetap perlu QA manual M03.

## Pekerjaan lanjutan

- Orchestrator `T04-INT`: regenerasi Wayfinder (`php artisan wayfinder:generate --with-form`), cocokkan props FE dengan payload T04 (header/format diff/export), smoke test alur lihat → edit (2 sesi konflik) → diff → export xlsx/csv → delete/restore Admin → CS forbidden, siapkan checklist QA M03.
- Setelah QA M03 lolos: lanjut M04 (`T05-BE-USERS` + `T05-FE-USERS`), lalu `T05-INT` dan `T06-QA`.
