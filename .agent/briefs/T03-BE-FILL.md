# Brief T03-BE-FILL — Backend wilayah, file, draft, submit, email

## Tujuan

Backend M02 lengkap: master wilayah Indonesia + endpoint region, upload/akses file privat, daftar form published + halaman fill, draft (replace + migrasi versi), submit final transaksional dengan validasi server lengkap/conditional logic/region/file, idempotency, revisi 1, activity log, dan email queued setelah commit. Semua acceptance AC-30–AC-41 terbukti dengan feature test di database test MySQL.

## Modul dan referensi

- Task: `T03-BE-FILL` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10, §11
    - `docs/00-scope.md` §4–§5.3
    - `docs/01-architecture.md` §4, §6.2, §8–§10
    - `docs/02-data-model.md` §2.5–§2.9, §2.10
    - `docs/03-form-schema.md` §4, §5, §6 (6.1–6.3), §7, §8, §9
    - `docs/04-contracts.md` §1, §3, §5, §6 (file)
    - `docs/06-acceptance.md` AC-30–AC-41, AC-62, AC-65
    - `docs/09-verification.md`
    - Fixture: `docs/fixtures/form-schema.sample.json`, `docs/fixtures/answers.sample.json`
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff sebelumnya: `.agent/handoffs/T02-BE-BUILDER.md` (pola service/test/enum), `.agent/handoffs/T02-INT.md`
- Acceptance: AC-30–AC-41, AC-62, AC-65.

## Dependency dan konteks state

- T00 `verified`; T01/T02 `verified` oleh pengguna; M01 selesai. `T03-BE-FILL` berjalan paralel dengan `T03-FE-FILL` (scope file disjoint: backend tidak menyentuh `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`).
- Endpoint/route builder M01 sudah ada di `routes/web.php`; stub `GET /forms` dan `GET /submissions` dari T00 **masih** ada. Ganti hanya yang menjadi scope T03 (`/forms` dan route baru T03); jangan ganggu route admin/builder/asset.
- `users.role` (`App\Enums\Role`), `users.is_active`, middleware `EnsureUserIsActive`, Gate `access-admin`, shared props, disk privat `files` & `form_assets`, queue `database`, Mailpit lokal sudah tersedia dari T00.
- Model/enum/service builder T02 (`Form`, `FormVersion`, `FormAsset`, `FormStatus`, `FormVersionStatus`, `FieldType`, `RegionLevel`, `ActivityLogger`, `FormSchemaValidator`, dll.) tersedia. Reuse bila cocok; jangan ubah perilaku builder.
- `tests/TestCase.php` memakai default `inertia.testing.ensure_pages_exist=true`; halaman baru `forms/fill`, `submissions/show` dibuat paralel oleh `T03-FE-FILL`. Untuk test backend yang hanya assert redirect (mis. submit → `submissions.show`), jangan merender halaman; verifikasi rendering halaman di T03-INT.
- Semua perintah di container `app`: `docker compose exec app php artisan migrate`, `... php artisan test`, `... composer test`, `... vendor/bin/pint --test`, `... vendor/bin/phpstan analyse`, `... php artisan route:list`, `... php artisan db:seed --class=...`.
- Jangan `migrate:fresh`/`migrate:reset`/`db:wipe` di DB dev/shared/produksi. Test hanya di `form_haji_test` (`phpunit.xml`). Jangan commit/push. Jangan regenerate Wayfinder (dilakukan orchestrator di `T03-INT`) dan jangan edit file generated.

## Ruang lingkup

1. **Migration & model** (migration baru; jangan edit migration lama):
    - Master wilayah: `provinces` (code varchar(10) PK, name varchar(100)), `regencies` (code varchar(10) PK, province_code FK, name, index province_code/name), `districts` (code varchar(10) PK, regency_code FK, name, index), `villages` (code varchar(15) PK, district_code FK, name varchar(150), postal_code varchar(10) nullable, index). String PK, bukan auto-increment. FK konsisten.
    - `submission_drafts`: id, form_id FK cascade, form_version_id FK, user_id FK cascade, answers JSON, timestamps; unique `(form_id, user_id)`, index `user_id`.
    - `submissions`: id, form_id FK, form_version_id FK, created_by FK users, submitted_at timestamp, current_revision_no unsigned int default 1, last_edited_by nullable FK users, last_edited_at nullable, idempotency_key char(36) unique, deleted_at nullable (SoftDeletes), timestamps; index `(form_id, submitted_at)`, `created_by`, `deleted_at`, `form_version_id`.
    - `submission_revisions`: id, submission_id FK cascade, revision_no unsigned int, answers JSON, change_reason varchar(500) nullable, edited_by FK users, created_at only; unique `(submission_id, revision_no)`, index `submission_id`.
    - `files`: id, form_version_id FK, field_id varchar(64), uploaded_by FK users, submission_id nullable FK submissions, original_name varchar(255), disk varchar(50), path varchar(500), mime_type varchar(100), size_bytes unsigned bigint, checksum_sha256 char(64) nullable, timestamps; index `submission_id`, `(uploaded_by, submission_id)`, `(form_version_id, field_id)`.
    - Model Eloquent: `Province`, `Regency`, `District`, `Village`, `SubmissionDraft`, `Submission` (SoftDeletes, cast datetime/JSON), `SubmissionRevision` (tanpa updated_at), `File` (jangan bentrok nama `Illuminate\Http\File`; gunakan alias/nama model sesuai konvensi). Cast JSON `answers`; relasi; enum/level yang sudah ada (`RegionLevel`, `FieldType`).
2. **Seeder wilayah**:
    - Ambil dataset wilayah Indonesia yang kredibel/publik (kode resmi BPS/Kemendagri; mis. dataset publik terkurasi) dan seed ke 4 tabel. **Jangan mengarang nama/kode.** Catat sumber (nama dataset, URL/commit/versi, tanggal) di handoff dan komentar seeder.
    - Seeder idempotent (`upsert`/`updateOrCreate`, transaksi/chunk aman); jalankan/verifikasi dua kali menghasilkan jumlah baris sama.
    - Sertakan seluruh provinsi Indonesia dan data turunannya sesuai dataset yang dipilih (minimal seluruh provinsi + kabupaten/kota + kecamatan + desa dari sumber). Jika ukuran besar, gunakan chunk/bulk insert. Catat jumlah per level di handoff.
    - Jangan memanggil API eksternal saat runtime aplikasi. Simpan data seed di `database/seeders/data/**` (atau format efisien yang wajar) dan ikut di repo.
    - Test otomatis tidak perlu men-seed seluruh dataset tiap test; gunakan subset fixture kecil untuk validasi wilayah, tetapi uji idempotensi seeder pada subset/perintah terpisah dan catat bukti.
3. **Service domain** (controller tipis, Form Request untuk validasi input, Policy/otorisasi):
    - `RegionService`: query per level, parent validation, search (mengandung kata kunci, case-insensitive sesuai DB), limit; validasi `parent_code` untuk endpoint.
    - `ConditionalLogicEvaluator`: semantik persis `docs/03-form-schema.md` §5 (all/any, `eq`, `neq`, `in`, `not_in`, `gt`, `gte`, `lt`, `lte`, `empty`, `not_empty`, perbandingan ketat sesuai tipe, field tersembunyi dianggap kosong, evaluasi topologis/rantai dependency, deteksi siklus defensif). Tanpa `eval`/eksekusi kode.
    - `AnswerValidator` + `AnswerCanonicalizer`: validasi final §6.3: tolak key yang bukan field answerable; hitung visibilitas topologis dari nilai mentah (trim dulu); field tersembunyi diabaikan/dibuang; field terlihat: required, format email/phone (`^\+?[0-9][0-9\s\-()]{5,19}$`, 6–15 digit), text/textarea min/max length (`mb_strlen`), number/currency/stepper integer & min/max, date_parts tanggal kalender valid & minDate/maxDate, select/radio nilai opsi valid, region_select kode ada di level + relasi induk-anak cocok dengan jawaban field `dependsOn` (dan induk tidak kosong/tersembunyi), file_upload: array ID unik, jumlah ≤ maxFiles dan ≤ 5, minimal 1 jika required, setiap file milik user, cocok `field_id` & `form_version_id`, MIME/size tervalidasi, belum terikat submission lain (kecuali edit submission yang sama—untuk T03 submit baru), dll. Kanonikalisasi: trim string, string kosong opsional → `null`, integer, tanggal ISO `YYYY-MM-DD`, opsi value, kode wilayah, `file_upload` → array ID file **string** unik (`string[]` sesuai §4.2/§6.2; `FileMeta.id` number dikonversi ke string saat disimpan di answers). Field terlihat kosong → `null`/`[]`. Jangan menyimpan key tersembunyi di answers final.
    - `DraftService`: migrasi draft §8 saat versi published berubah (pertahankan key yang field ID ada di versi baru dan tipe field sama; buang key lain; nilai dipertahankan apa adanya tetapi bentuk dasar tidak cocok dibuang; update `form_version_id`; untuk jawaban `file_upload` yang dipertahankan, pastikan file draft terkait tetap valid untuk submit berikutnya—mis. perbarui `files.form_version_id` untuk file unbound milik uploader yang direferensikan, atau aturan konsisten lain yang Anda test; catat keputusan di handoff). Upsert/replace draft (`answers` mengganti seluruh isi), satu baris per user+form; draft privat hanya pemilik; delete draft saat submit sukses. Kembalikan `upgradeNotice` persis `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."` bila migrasi terjadi.
    - Validasi draft §6.2: objek parsial; key harus ID field answerable di versi published saat ini; bentuk dasar string/integer/null/array string; tidak menegakkan required/format/range/options/conditional/relasi wilayah; tetap cek key dikenal, tipe nilai dasar benar, dan file ID pada array milik user dan belum terikat submission. Error key `answers`/`answers.<fieldId>`/`file`.
    - `FileStorageService`: simpan ke disk privat `files`, nama acak (UUID/ULID + ekstensi aman dari MIME terdeteksi), deteksi MIME asli server (bukan ekstensi/nama klien), ukuran ≤ 4.194.304 byte, MIME termasuk `accept` field, checksum sha256, sanitasi `original_name`, path tidak pernah dikirim ke frontend; sajikan file dengan otorisasi.
    - `SubmissionService`: submit final dalam transaksi: cek idempotency key lebih dulu (jika sudah ada: milik user sama → redirect `submissions.show` + `flash.info = "Form ini sudah dikirim sebelumnya."`; milik user lain → error validasi `idempotency_key`), kunci draft user (`lockForUpdate`) bila ada, validasi final terhadap versi published terbaru, canonicalize, buat `submissions` (`form_version_id` versi published terbaru, created_by user, submitted_at UTC, current_revision_no=1, idempotency_key) + `submission_revisions` revisi 1 (`edited_by` user), ikat file ke submission (`files.submission_id`), hapus draft, catat activity log `submission_submitted` dengan metadata aman (form_id, submission_id, revision_no; tanpa jawaban/PII), commit, lalu dispatch email **setelah commit** ke email `created_by` (queued). Kegagalan email tidak membatalkan submission. Jangan ada email untuk draft.
    - `SubmissionDiffService` dasar (boleh siapkan interface/kosong untuk revisi 1, dipakai penuh T04).
    - `SubmissionSubmittedMail` (ShouldQueue) + template di `resources/views/emails/**` (bahasa Indonesia; hanya konfirmasi form, ID submission, nama form, waktu; **tanpa jawaban/isi file**). Queue koneksi `database`; dispatch `afterCommit`. Activity log aman opsional (`email_queued`/`email_failed`) tanpa PII.
    - Policy: draft hanya pemilik; form published untuk fill/draft/submit; file access (lihat endpoint); FormAsset/Form existing.
4. **Endpoint** (semua di `routes/web.php`, middleware `web` + `auth` + `EnsureUserIsActive`; nama route/path persis):
    - `GET /regions/{level}` — `regions.index` (JSON). Level `province|regency|district|village`; level lain 404. Query `parent_code`: wajib untuk regency/district/village, harus kosong untuk province; jika salah → 422 `errors.parent_code`. `search`: opsional string 1–100; `limit`: opsional integer 1–100 default 50. Response 200 `{data:[{code,name}]}` urut `name`; parent tidak ada → `{data:[]}`. Auth semua user login.
    - `GET /forms` — `forms.index` — Inertia `forms/index` (ganti stub T00). Hanya form `status=published`, urut nama. Props `{forms:[{id,name,description,published_version_no,draft:{updated_at}|null}]}`; `draft` hanya draft milik user saat ini (null jika tidak ada). `published_version_no` dari versi published aktif.
    - `GET /forms/{form}/fill` — `forms.fill` — Inertia `forms/fill`. Auth semua user; form harus `status=published` (selain itu 404). Props persis `{form:{id,name}, version:{id,version_no,schema}, draft:{answers,updated_at}|null, files:Record<string,FileMeta>, upgradeNotice:string|null}`. Sebelum mengembalikan props, migrasikan draft lama ke versi published terbaru bila perlu dan simpan; `files` hanya file yang direferensikan draft (milik user) dengan bentuk `FileMeta {id,original_name,mime_type,size_bytes,preview_url:'/files/{id}',download_url:'/files/{id}/download'}`; `{}` jika tidak ada.
    - `PUT /forms/{form}/draft` — `forms.draft.save` — Inertia. Auth; form harus published. Body `{answers}` (replace). Migrasikan draft dulu bila perlu, validasi draft §6.2, upsert draft. Sukses redirect back `flash.success = "Draft tersimpan."`; error redirect back dengan `errors` (`answers`, `answers.<fieldId>`, `file`).
    - `POST /forms/{form}/submit` — `forms.submit` — Inertia. Auth; form harus published. Body `{answers, idempotency_key}` (`idempotency_key` wajib UUID). Lihat aturan `SubmissionService`. Sukses redirect ke `submissions.show` dengan `flash.success = "Form berhasil dikirim."`; key sama milik user sama → redirect `submissions.show` + `flash.info = "Form ini sudah dikirim sebelumnya."`; key milik user lain → redirect back `errors.idempotency_key`. Error validasi → redirect back `errors.answers.<fieldId>` / `errors.answers` / `errors.idempotency_key`.
    - **Stub sementara `submissions.show`** (keputusan orchestrator: rute tujuan redirect submit harus ada): `GET /submissions/{submission}` — name `submissions.show` — auth; render Inertia `submissions/show` dengan props minimal `{submission:{id}}`; submission tidak ada → 404; (Cukup untuk T03; T04-BE/FE akan mengganti dengan props penuh §6). Jangan implementasikan daftar/detail/edit/export submission lain di task ini. Frontend T03-FE membuat placeholder `resources/js/pages/submissions/show.tsx`.
    - `POST /files` — `files.store` — JSON multipart, auth semua user login. Field: `file` wajib file ≤ 4.194.304 byte, MIME asli termasuk allowlist field; `field_id` wajib & harus field `file_upload` pada `form_version_id`; `form_version_id` wajib versi form yang ada dengan aturan status: tanpa `submission_id` → harus versi published milik form published (draft); dengan `submission_id` → harus submission aktif yang ada dan `form_version_id === submissions.form_version_id` (versi published/archived milik submission). Validasi parameter lain di luar itu ditolak dengan error key masing-masing: `errors.file`, `errors.field_id`, `errors.form_version_id`, `errors.submission_id`. Tanpa `submission_id` → file draft (`submission_id=null`). Dengan `submission_id` → file terikat submission. Sukses 201 `{data:{file:{id,original_name,mime_type,size_bytes,preview_url:'/files/{id}',download_url:'/files/{id}/download'}}}`.
    - `GET /files/{file}` — `files.show` — auth; inline asli, `Content-Type` MIME tersimpan, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`. Akses: tanpa submission hanya `uploaded_by`; dengan submission: semua user login jika submission tidak terhapus; jika submission terhapus hanya Admin. Tidak berhak → 403/404.
    - `GET /files/{file}/download` — `files.download` — auth; aturan akses sama; attachment dengan `original_name`; header privat.
    - Error JSON mengikuti konvensi §1: 422 `{message, errors}`, guest 401/redirect, 403/404 standar.
5. **Keamanan & invariant**:
    - Semua validasi otoritatif di backend; jangan percaya client; tidak ada `eval`; tidak ada `DB::raw` dengan input user.
    - Transaksi untuk submit (dan migrasi/upsert draft aman dengan lock/unique). Idempotency mencegah submission ganda double click; key user lain ditolak.
    - Field tersembunyi tidak wajib, tidak disimpan di jawaban final; field tersembunyi yang dikirim client diabaikan.
    - File privat; jangan pernah URL publik/disk public; MIME asli; 4 MB; maks 5 file/field; jangan mencatat jawaban/nama file ber-PII (cukup file ID) ke log/activity metadata.
    - Email hanya ke CS pembuat submission saat submit final; tidak saat draft; tidak ada jawaban/file di email.
    - Jangan menuliskan secret/PII/jawaban nyata di test/fixture/log/handoff.
6. **Test wajib** (feature test di `form_haji_test`, `RefreshDatabase`; `Storage::fake('files')`, `Mail::fake()`/`Queue::fake()`):
    - Region endpoint: level valid, level invalid 404, parent_code wajib/terlarang/salah 422, parent tidak ada → [], search, limit (default 50, 1–100, invalid), urutan nama, auth guest.
    - `GET /forms`: hanya published urut nama, draft hanya milik user, props; draft/archived tidak muncul; form fill page: published 200 props, draft/archived 404.
    - Draft: upsert/replace, satu baris per user+form, draft parsial boleh invalid format/required, key dikenal/asing, tipe nilai dasar, file ownership/unbound, draft user lain tidak dapat diakses/terlihat, draft tidak muncul sebagai submission; migrasi draft versi baru (field id+tipe sama dipertahankan, field dihapus dibuang, field baru kosong, tipe berubah dibuang, notice persis, form_version_id updated; file preserved behavior); draft terhapus setelah submit.
    - Conditional logic server: semua operator & all/any, rantai dependency/topologis, field tersembunyi diabaikan tidak disimpan, hidden field required tidak gagal, hidden parent dianggap kosong.
    - Final submit: validasi lengkap semua tipe (required, email, phone, number/currency/stepper min/max, date_parts valid & rentang, select/radio opsi, region child belongs parent/induk kosong, file count/ownership/accept/size/version, unknown keys rejected), canonical trim/null/int/ISO/string file IDs, hidden stripping, field kosong optional.
    - Submit transaksi: submission + revisi 1 (`revision_no=1`, `edited_by` pembuat), draft dihapus, file terikat (`submission_id`), activity log `submission_submitted` tanpa jawaban, rollback atomik saat error (tidak ada data tersimpan), redirect route `submissions.show` + flash success.
    - Idempotency: key sama user sama → redirect existing + flash.info tepat, tidak membuat submission/revisi/email kedua; key user lain → error `idempotency_key`; validasi UUID.
    - Email: `SubmissionSubmittedMail` queued tepat sekali ke email `created_by` setelah commit (bukan semua CS), tidak memuat jawaban/file, tidak ada email untuk draft; kegagalan email tidak membatalkan submit (test yang memadai).
    - Error mapping `answers.<fieldId>` / `answers` / `idempotency_key`; double submit tidak membuat dua submission; nilai form tidak relevan di server.
    - File endpoint: upload valid 201 + metadata/FileMeta, >4MB 422 `file`, MIME dipalsukan/terlarang 422, field_id salah/bukan file_upload 422, form_version_id salah/status salah 422, submission_id salah/versi beda 422, file draft privat hanya uploader (user lain 403/404), file submission diakses semua login, akses file submission terhapus hanya Admin (siapkan aturan policy; test bila memungkinkan), `show` inline + header privat, `download` attachment, 404 jika file hilang.
    - Guest/CS/Admin otorisasi semua endpoint; guest JSON 401/redirect; form unpublished 404 fill/draft/submit; CS boleh draft miliknya & melihat form published; Admin juga boleh.
    - Seeder wilayah idempotent (subset/test) dan bukti running seeder penuh di dev DB.
    - Semua test lulus; Pint & PHPStan lulus; tidak ada test di-skip tanpa alasan.

## Di luar ruang lingkup

- Halaman submission list/detail/edit/export/delete/restore penuh (T04); jangan implementasikan diff/edit revisi (kecuali `SubmissionDiffService` dasar).
- Frontend `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (milik `T03-FE-FILL`).
- Dependency Composer/npm baru di luar yang sudah ada (Laravel Excel belum dipakai di T03).
- Mengubah kontrak `docs/**`; perubahan skema form/builder; perbaikan halaman builder.
- Menyentuh migration lama; `migrate:fresh`/`db:wipe`; commit/push; regenerate Wayfinder.

## File yang boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`, `.env.example` (jika perlu config/env baru yang aman), `composer.json`/`composer.lock` hanya bila benar-benar perlu (sebaiknya tidak; laporkan).
- `.agent/handoffs/T03-BE-FILL.md`

## File yang tidak boleh diubah

- `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (termasuk generated Wayfinder)
- `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`
- Migration yang sudah dijalankan; file/container/volume proyek Docker lain.

## Kontrak/spesifikasi kunci (ringkas)

- Endpoint & nama route: `regions.index`, `forms.index`, `forms.fill`, `forms.draft.save`, `forms.submit`, `files.store`, `files.show`, `files.download`, stub `submissions.show`.
- `FileMeta` = `{id:number, original_name, mime_type, size_bytes, preview_url:'/files/{id}', download_url:'/files/{id}/download'}`.
- Jawaban `file_upload` disimpan/dikanonikalisasi sebagai array ID file **string** unik (`string[]`), contoh `["99"]`; validasi ID di-resolve ke `files.id` integer.
- Pesan persis: akun nonaktif T00; `flash.success` draft `"Draft tersimpan."`; submit sukses `"Form berhasil dikirim."`; idempotent `"Form ini sudah dikirim sebelumnya."`; upgrade notice `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."`.
- Batas file: 4.194.304 byte per file; maks 5 file per field; MIME allowlist field (default jpeg/png/webp/pdf).
- Waktu ISO 8601 UTC di props/JSON; activity log tanpa jawaban/PII.

## Acceptance criteria

1. AC-30 `/forms` hanya form published; draft user ditandai; form draft/archived 404 di `/forms/{form}/fill`.
2. AC-32 conditional logic server konsisten dengan semantik §5; field tersembunyi tidak wajib, tidak disimpan di jawaban final; dependency berantai topologis.
3. AC-33 `GET /regions/{level}` validasi parent/search/limit, hanya login; relasi anak-induk benar; endpoint mengembalikan kode/nama sesuai master; server menolak kode anak bukan milik induk saat submit.
4. AC-34 Upload: >4MB 422; MIME di luar accept/dipalsukan 422; maks 5 file/field ditolak saat final; file privat; file draft hanya uploader; file submission dapat diakses semua login (dan hanya Admin bila submission terhapus).
5. AC-35 Draft parsial replace; satu draft per user+form; draft user lain tidak dapat diakses; draft tidak muncul di submission.
6. AC-36 Draft tersimpan bertahan reload; submit final menghapus draft dan membuat submission revisi 1.
7. AC-37 Draft lama dimigrasikan saat versi published baru (field ID+tipe sama dipertahankan, field baru kosong, field dihapus dibuang), notice tampil, submission lama tetap versi lama.
8. AC-38 Submit final: validasi lengkap server; hidden dibuang; jawaban kanonik; revisi 1; transaksi atomik; file terikat.
9. AC-39 Idempotency key sama tidak membuat submission ganda; user sama diarahkan ke submission ada; key user lain ditolak.
10. AC-40 Submit valid mengirim email queued ke email CS pembuat saja setelah commit; tidak ada email untuk draft/edit/hapus/restore; email tanpa jawaban/file; kegagalan email tidak membatalkan submission.
11. AC-41 Double click submit aman; error validasi memetakan `answers.<fieldId>`.
12. Seeder wilayah idempotent dengan sumber dataset tercatat; tidak ada data palsu.
13. Semua feature test baru + test lama lulus di `form_haji_test`; Pint & PHPStan lulus.

## Verifikasi wajib

- `docker compose exec app php artisan migrate` (DB dev `form_haji`; jangan fresh/reset) — output ringkas.
- `docker compose exec app php artisan db:seed --class=<RegionSeeder>` di DB dev dua kali — bukti idempotent dan jumlah baris per level; catat sumber dataset (jangan menyalin data PII).
- `docker compose exec app php artisan test` — jumlah lulus/gagal dan nama test penting.
- `docker compose exec app composer test` (Pint + PHPStan + test) — hasil.
- `docker compose exec app php artisan route:list` — daftar route T03.
- Sanitasi bukti: tanpa secret/PII/jawaban nyata.

## Laporan wajib

Tulis `.agent/handoffs/T03-BE-FILL.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, file berubah, kontrak/route/migration/skema, keputusan teknis (termasuk sumber dataset wilayah dan keputusan penanganan file saat migrasi draft), verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked (mis. dataset/network), tulis bagian terhenti dan keputusan yang dibutuhkan.
