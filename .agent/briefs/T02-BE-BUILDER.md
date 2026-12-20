# Brief T02-BE-BUILDER — Backend form builder, versi, publish, preview, asset

## Tujuan

Backend lengkap untuk modul builder M01: tabel/model `forms`, `form_versions`, `form_assets`, `activity_logs`, validator schema simpan draft vs publish, service versi/publish/asset/activity, policy Admin, endpoint Inertia + JSON persis kontrak `docs/04-contracts.md` §4, dan feature test yang membuktikan acceptance AC-10–AC-20. Stub `GET /admin/forms` dari T00 diganti implementasi nyata; `/forms` stub milik T03 tidak disentuh.

## Modul dan referensi

- Task: `T02-BE-BUILDER` (lihat `tasks/TASKS.md` §T02-BE-BUILDER)
- Dokumen acuan:
    - `AGENTS.md` §3, §6, §9, §10 (Backend), §11
    - `docs/00-scope.md` §4–§5.2
    - `docs/01-architecture.md` §3–§4, §6.1, §8, §10
    - `docs/02-data-model.md` §2.2–§2.4, §2.10
    - `docs/03-form-schema.md` §1–§5, §7.1, §7.2, §10; fixture `docs/fixtures/form-schema.sample.json`
    - `docs/04-contracts.md` §1, §4 (route/props/payload/error)
    - `docs/06-acceptance.md` AC-10–AC-20, AC-62
    - `docs/09-verification.md`
    - `.agent/STATE.md` (Perintah proyek)
- Acceptance: AC-10–AC-20, AC-62.

## Dependency dan konteks state

- T00-BE-SCAFFOLD sudah accepted dan `verified`. Environment Docker Compose proyek `form-haji`; semua perintah di container `app`:
    - `docker compose exec app php artisan migrate`, `... php artisan test`, `... composer test`, `... vendor/bin/pint --test`, `... vendor/bin/phpstan analyse`, `... php artisan route:list`.
    - DB dev `form_haji`, DB test `form_haji_test` (`phpunit.xml`); jangan `migrate:fresh`/`migrate:reset`/`db:wipe` di DB dev.
- Auth/role/shared props/disk privat `files` & `form_assets`/queue `database` sudah tersedia dari T00. `users.role` enum `App\Enums\Role`, `users.is_active`.
- Gate admin tersedia: Gate `access-admin` dan shared props `auth.can`; route admin memakai middleware `auth` + `can:access-admin`.
- Frontend berjalan paralel mengerjakan `T01-FE-SHELL` (area `resources/js/**`, `resources/css/**`). **Jangan mengubah `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`** dan jangan regenerate Wayfinder di task ini (orchestrator akan regenerate di `T02-INT`) agar tidak konflik dengan FE. Jangan mengedit `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.opencode/**`.
- T00 meninggalkan stub `routes/web.php`: `Route::inertia('/forms', ...)`, `Route::inertia('/submissions', ...)`, `Route::inertia('/admin/forms', ...)`, `Route::inertia('/admin/users', ...)`. Ganti hanya `admin.forms.index` dengan controller nyata; biarkan stub lain apa adanya.

## Ruang lingkup

1. **Migration & model** (migration baru; jangan mengubah migration yang sudah dijalankan):
    - `forms`: id, name varchar(255), description text nullable, status (`draft|published|archived`, default `draft`), current_version_id nullable FK `form_versions.id`, created_by FK `users.id`, timestamps; index `status`, `current_version_id`. Tangani siklus FK: buat `forms` tanpa FK `current_version_id`, lalu `form_versions`, lalu tambahkan FK (migration terpisah/alter).
    - `form_versions`: id, form_id FK cascade, version_no unsigned int, status (`draft|published|archived`), schema JSON, published_at nullable, published_by nullable FK `users.id`, timestamps; unique `(form_id, version_no)`, index `(form_id, status)`.
    - `form_assets`: id, form_id FK cascade, uploaded_by FK `users.id`, original_name, disk, path, mime_type, size_bytes, timestamps.
    - `activity_logs`: id, user_id nullable FK `users.id`, action varchar(100), subject_type nullable, subject_id nullable, metadata JSON nullable, ip_address varchar(45) nullable, created_at; index `action`, `(subject_type, subject_id)`, `created_at`.
    - Enum PHP: `App\Enums\FormStatus`, `App\Enums\FormVersionStatus` (atau nama konsisten), pertimbangkan `FieldType`/`RegionLevel` bila dipakai validator. Model `Form`, `FormVersion`, `FormAsset`, `ActivityLog`; relasi, fillable/guarded, cast JSON schema/metadata dan enum status; helper relasi draft/published sesuai kebutuhan. Jangan menyimpan secret/PII di activity metadata.
2. **Service domain** (controller tipis; validasi request di Form Request; logika di service):
    - `FormSchemaValidator`:
        - `validateForSaveDraft(array $schema, ?Form $form)` sesuai `docs/03-form-schema.md` §7.1: `schemaVersion=1`, `sections` array, section `id` unik berawalan `sec_`, `fields` array, field `id` unik berawalan `fld_`, `type` valid, `width` 1–12, field answerable punya `key` string (jika ada) dan `label` string (boleh string kosong saat save draft), `required` boolean jika ada, `settings` objek jika ada. Kembalikan daftar pesan error schema yang dapat dipakai untuk 422 `errors.schema`.
        - `validateForPublish(array $schema, Form $form)` sesuai §7.2 dan seluruh §1–§5: minimal 1 section + 1 field answerable, id/key unik, key valid `^[a-z][a-z0-9_]{0,63}$`, id `^fld_[a-z0-9_]{4,48}$`, label tidak kosong, options 1–100 valid/unik, validation valid, defaultValue valid, `visibleWhen` valid (fieldId ada, bukan diri sendiri, bukan presentasi, operator/value sesuai tabel §5, tipe value cocok dengan tipe field target, tanpa siklus, 1–10 kondisi, logic all/any), `region_select.level` valid & `dependsOn` sesuai level (province null, regency→province, district→regency, village→district dan ada di schema), `file_upload` aturan (multiple/maxFiles 1–5, multiple=false→maxFiles=1, accept subset & non-kosong), `image.assetId` milik form, `settings.header.assetId` milik form, semua warna hex `#RRGGBB` valid, batas panjang teks/settings sesuai §2. Jangan pakai `eval`; hanya validasi terstruktur.
    - `FormVersionService`: membuat draft v1 default (satu section kosong `"Bagian 1"`, `header.title = form name`, settings default §1/§2), mengambil versi draft kerja/published, menyimpan schema draft (hanya versi `draft` milik form dan belum berubah/archived ditolak), membuat draft kerja baru dari schema published.
    - `FormPublisher` / publish action dalam transaksi (`DB::transaction` + `lockForUpdate` pada form/versi): validasi publish; jika gagal tidak mengubah state apa pun; jika sukses: published lama → `archived`, draft → `published` (isi `published_at`, `published_by`), `forms.status=published`, `forms.current_version_id` = versi baru, buat versi draft baru `version_no = published.version_no + 1` dengan salinan schema, activity log `form_published`. Pastikan hanya ada satu draft per form.
    - `FormAssetService`: simpan aset ke disk privat `form_assets` dengan nama acak + ekstensi aman, validasi MIME asli (image/jpeg, image/png, image/webp) + ukuran maks 4 MB (`4_194_304` byte), simpan metadata, checksum bila relevan.
    - `ActivityLogger`: catat aksi penting (`form_published`, `form_archived`, dll) tanpa jawaban/PII.
    - Policy `FormPolicy` (hanya Admin untuk semua aksi form builder) atau gunakan Gate admin; pastikan CS/guest ditolak sesuai kontrak.
3. **Endpoint sesuai `docs/04-contracts.md` §4** (route di `routes/web.php`, middleware `auth` + `can:access-admin`, nama route persis):
    - `GET /admin/forms` — `admin.forms.index` — Inertia `admin/forms/index`, props `forms` array `{id,name,status,published_version_no,submissions_count,updated_at}` urut `updated_at` desc, tanpa pagination. `submissions_count` = jumlah submission aktif (tidak terhapus); karena tabel `submissions` belum ada di M01, kembalikan 0 dengan cara yang aman/terdokumentasi (mis. cek `Schema::hasTable('submissions')` atau relasi count hanya bila tersedia; jelaskan di handoff) tanpa membuat tabel submission dini. Ganti stub lama.
    - `POST /admin/forms` — `admin.forms.store` — Inertia; body `{name}` wajib string 1–255; buat form `status=draft`, `current_version_id=null`, versi draft v1 schema default §1 (`header.title=name`, section `"Bagian 1"`, settings default); redirect ke `admin.forms.builder`; error `errors.name`.
    - `GET /admin/forms/{form}/builder` — `admin.forms.builder` — Inertia `admin/forms/builder`; props persis: `form {id,name,description,status,current_version_id,published_version_no}`, `version {id,version_no,status:'draft',schema,updated_at}`, `assets [{id,url:'/form-assets/{id}',name,mime_type,size_bytes}]`. Form archived tetap dapat dilihat (frontend read-only). Pastikan props memakai versi draft kerja.
    - `PUT /admin/forms/{form}/builder` — `admin.forms.builder.save` — JSON; body `{version_id, schema}`; validasi `version_id` harus versi draft milik form; form archived ditolak; schema divalidasi §7.1; sukses 200 `{data:{version:{id,version_no,status:'draft',schema,updated_at}}}`; error 422 `errors.schema` (string[]) atau `errors.version_id`. Jangan mengubah versi published/archived.
    - `POST /admin/forms/{form}/publish` — `admin.forms.publish` — JSON; body `{version_id}`; validasi publish §7.2; transaksi publish seperti di atas; sukses 200 `{data:{form:{id,name,status:'published',current_version_id,published_version_no},published_version:{id,version_no,published_at},working_draft:{id,version_no}}}`; error 422 `errors.schema`/`errors.version_id`; gagal tidak mengubah state apa pun.
    - `POST /admin/forms/{form}/archive` — `admin.forms.archive` — JSON; tanpa body; hanya Admin; idempotent; set `forms.status=archived`; sukses 200 `{data:{form:{id,status:'archived'}}}`; activity log `form_archived` (hindari log ganda jika sudah archived).
    - `GET /admin/forms/{form}/preview` — `admin.forms.preview` — Inertia `admin/forms/preview`; props `{form:{id,name}, version:{id,version_no,status:'draft',schema}, assets:[...], preview:true}`; memakai versi draft kerja tersimpan; **tidak** membuat draft/submission/email dan tidak menulis data.
    - `POST /admin/forms/{form}/assets` — `admin.forms.assets.store` — JSON multipart; field `file` wajib (image/jpeg, image/png, image/webp, maks 4 MB); sukses 201 `{data:{asset:{id,url:'/form-assets/{id}',name,mime_type,size_bytes}}}`; error 422 `errors.file`.
    - `GET /form-assets/{formAsset}` — `form-assets.show` — Auth (semua user login); kembalikan gambar inline dari disk privat `form_assets` dengan `Cache-Control: private, no-store`; 404 jika tidak ada/data tidak ada. Pastikan aset form milik form mana pun boleh dilihat user login (kontrak: auth semua user login), tapi gunakan route berizin (bukan disk publik).
    - Error JSON mengikuti konvensi §1: 422 `{message, errors}`, 401/403/404 standar Laravel, sukses `{data:...}`. Waktu ISO 8601 UTC.
4. **Validasi/keamanan**:
    - Semua aturan bisnis di backend; jangan percaya client. `PUT builder` hanya versi draft form itu; form archived tidak bisa simpan/publish. Schema published/archived immutable (tidak ada jalur update).
    - `version_id` yang bukan milik form / bukan draft → 422 `errors.version_id`.
    - Asset publish: `image.assetId` dan `settings.header.assetId` harus milik form yang sama; selain itu publish gagal 422 `errors.schema`.
    - CS tidak dapat mengakses semua route `/admin/forms*` dan route mutasi; guest redirect login (JSON: 401/redirect sesuai konvensi Laravel). Test per role.
    - Semua transaksi multi-tabel memakai DB transaction; gunakan `lockForUpdate` saat publish/simpan versi.
5. **Feature test** (MySQL `form_haji_test`, `RefreshDatabase`):
    - CRUD form: create form → status draft, versi draft v1 default, builder props; daftar form admin props/urutan/`submissions_count`.
    - Save draft valid/invalid (422 `errors.schema`, data tidak berubah); versi published tidak bisa diubah; archived ditolak; version_id salah ditolak.
    - Publish sukses (published lama archived, draft→published, current_version_id, draft kerja baru v+1, activity log); publish gagal (schema invalid) tidak mengubah state; publish tanpa field answerable ditolak; visibleWhen: referensi tidak ada/self-reference/siklus ditolak; region dependsOn salah level ditolak; asset bukan milik form ditolak; warna/panjang/opsi/file_upload invalid ditolak.
    - Versi immutable: perubahan draft tidak mengubah published; schema published tidak bisa disimpan lewat route builder.
    - Preview props & tidak menulis data/draft/submission/email; preview form archived/draft berfungsi Admin.
    - Asset upload valid, MIME/ukuran invalid ditolak 422 `errors.file`, aset privat + route `form-assets.show` perlu login, accessible ke user login, 404 bila tidak ada.
    - Otorisasi: guest diarahkan login, CS 403 untuk semua route admin form + asset upload; Admin sukses.
    - JSON error shape sesuai §1; route name/path sesuai §4.
    - Pastikan test tidak memakai SQLite/DB dev, tidak menulis file ke disk nyata (`Storage::fake('form_assets')`).
6. **Verifikasi**:
    - `docker compose exec app php artisan migrate` di DB dev `form_haji` (aman, tambah tabel baru).
    - `docker compose exec app php artisan test` — semua lulus.
    - `docker compose exec app composer test` (Pint + PHPStan + test) atau perintah setara; perbaiki styling/static analysis.
    - `docker compose exec app php artisan route:list` — catat route baru.
    - Jangan regenerate Wayfinder (lihat konteks paralel); jangan commit/push.

## Di luar ruang lingkup

- Endpoint `/forms` CS, submission, wilayah, file upload `POST /files`, draft, submit, revisi, export, email.
- Implementasi frontend builder/preview/daftar form (dikerjakan `T02-FE-BUILDER`); halaman/komponen React, CSS, Wayfinder.
- Manajemen user `/admin/users` dan penambahan dependency Composer/npm di luar starter kit.
- Migrasi/tabel submission/wilayah/draft/submission_revisions/files (T03/T04).

## File yang boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**` (bila perlu, kemungkinan tidak), `composer.json`/`composer.lock` hanya bila benar-benar diperlukan (laporkan; sebaiknya tidak), `.env.example` bila menambah config env yang perlu didokumentasikan.
- `.agent/handoffs/T02-BE-BUILDER.md`

## File yang tidak boleh diubah

- `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (termasuk generated Wayfinder)
- `resources/views/emails/**` tidak relevan; jangan ubah tanpa kebutuhan
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`
- File/container/volume proyek Docker lain; migration yang sudah dijalankan.

## Kontrak/spesifikasi kunci

- Route names: `admin.forms.index`, `admin.forms.store`, `admin.forms.builder`, `admin.forms.builder.save`, `admin.forms.publish`, `admin.forms.archive`, `admin.forms.preview`, `admin.forms.assets.store`, `form-assets.show`.
- Halaman Inertia: `admin/forms/index`, `admin/forms/builder`, `admin/forms/preview` (nama komponen persis; file React belum harus ada di task ini).
- Props/payload/error persis `docs/04-contracts.md` §4; sukses JSON `{data: ...}`; error 422 `{message, errors}`; waktu ISO 8601 UTC.
- Schema/validasi persis `docs/03-form-schema.md` §1–§5, §7.1, §7.2; conditional logic tanpa `eval`.
- Versi published immutable; publish dalam satu transaksi; hanya satu draft per form; schema published tidak dapat diubah builder.
- Disk privat `form_assets`; aset tidak disajikan dari `public/`; route `form-assets.show` wajib auth.
- Jangan mencatat jawaban/PII/secret di activity metadata/log/test/fixture.

## Acceptance criteria

1. AC-10 Admin membuat form baru → form `draft`, versi draft v1 schema default, redirect ke builder.
2. AC-13 Save draft valid tersimpan; schema invalid 422 `errors.schema` tanpa mengubah data; published tidak berubah; CS belum melihat perubahan (route admin CS 403).
3. AC-14 Preview merender draft tersimpan; tidak membuat draft/submission/email; props sesuai kontrak.
4. AC-15 Publish schema tidak lengkap ditolak 422 tanpa mengubah versi/status; publish valid mempromosikan draft→published, arsipkan published lama, buat draft kerja baru, update `forms.current_version_id` dalam satu transaksi.
5. AC-16 Setelah publish, builder tetap mengedit draft kerja baru; perubahan draft tidak mengubah published.
6. AC-17 Form archived: status archived (hilang dari daftar CS nanti), data/versi tetap, builder read-only (save/publish ditolak).
7. AC-18 Schema published tidak dapat diubah lewat route builder; hanya versi draft yang bisa disimpan.
8. AC-19 Asset form tervalidasi (jpeg/png/webp, maks 4MB), privat, dapat diakses user login, publish menolak `assetId` bukan milik form.
9. AC-20 Publish menolak `visibleWhen` referensi tidak ada/self-reference/siklus, `dependsOn` salah, dan form tanpa field answerable.
10. Semua test backend lulus di `form_haji_test`; Pint & PHPStan lulus; tidak ada perubahan di luar scope.

## Verifikasi wajib

- `docker compose exec app php artisan migrate` (DB dev `form_haji`) — output ringkas.
- `docker compose exec app php artisan test` — jumlah test lulus/gagal dan nama test penting.
- `docker compose exec app composer test` (atau `vendor/bin/pint --test` + `vendor/bin/phpstan analyse` + test) — hasil.
- `docker compose exec app php artisan route:list` — daftar route builder/assets baru.
- Bukti otorisasi CS/guest dan bentuk error JSON.
- Sanitasi bukti (tanpa secret/PII/jawaban nyata).

## Laporan wajib

Tulis `.agent/handoffs/T02-BE-BUILDER.md` mengikuti `.agent/templates/HANDOFF.md` (status, ringkasan, file berubah, kontrak/route/props/migration, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step, catatan bahwa Wayfinder belum diregenerasi dan akan dilakukan di T02-INT).
Jangan mengklaim selesai tanpa bukti. Jika blocked (kontrak ambigu/kebutuhan dependency), tulis bagian yang terhenti dan keputusan yang dibutuhkan.
