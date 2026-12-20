# Handoff T02-BE-BUILDER — Backend form builder, versi, publish, preview, asset

## Status

completed

## Ringkasan

- Menambah tabel/model `forms`, `form_versions`, `form_assets`, `activity_logs` beserta enum `FormStatus`, `FormVersionStatus`, `FieldType`, `RegionLevel` dan helper waktu ISO 8601 UTC (`App\Support\Iso8601`).
- Mengganti stub `GET /admin/forms` dengan implementasi nyata dan menambah seluruh endpoint builder/publish/archive/preview/asset sesuai `docs/04-contracts.md` §4 (route name, props Inertia, payload JSON, error 422, dan `GET /form-assets/{formAsset}`).
- Mengimplementasikan `FormSchemaValidator` (validasi simpan draft §7.1 vs publish §7.2 + §1–§5, tanpa `eval`), `FormVersionService`, `FormPublisher` (transaksi + `lockForUpdate`), `FormArchiver` (idempotent + log sekali), `FormAssetService` (disk privat `form_assets`, nama acak, MIME asli, maks 4.194.304 byte), dan `ActivityLogger` (metadata aman tanpa jawaban/PII).
- Menambah 44 feature test T02 yang menutup AC-10–AC-20, AC-62, otorisasi Admin/CS/guest/user nonaktif, bentuk error JSON, dan bukti file privat; total suite backend 85 test lulus.
- Tidak menyentuh `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.opencode/**`, atau dependency (`composer.json`/`composer.lock` tidak berubah). Wayfinder **tidak** diregenerasi (dijadwalkan orchestrator di `T02-INT`).

## File berubah

- `database/migrations/2026_12_18_000001_create_forms_table.php` — tabel `forms` tanpa FK `current_version_id` (menghindari siklus FK).
- `database/migrations/2026_12_18_000002_create_form_versions_table.php` — tabel `form_versions` + unique `(form_id, version_no)` + index `(form_id, status)`.
- `database/migrations/2026_12_18_000003_add_current_version_foreign_key_to_forms_table.php` — FK `forms.current_version_id` → `form_versions.id` (`nullOnDelete`).
- `database/migrations/2026_12_18_000004_create_form_assets_table.php` — tabel `form_assets` (metadata aset privat).
- `database/migrations/2026_12_18_000005_create_activity_logs_table.php` — tabel `activity_logs` + index `action`, `(subject_type, subject_id)`, `created_at`.
- `app/Enums/FormStatus.php`, `app/Enums/FormVersionStatus.php`, `app/Enums/FieldType.php`, `app/Enums/RegionLevel.php` — enum domain.
- `app/Models/Form.php`, `app/Models/FormVersion.php`, `app/Models/FormAsset.php`, `app/Models/ActivityLog.php` — relasi, cast JSON/enum/datetime, helper `FormAsset::url()`.
- `app/Support/Iso8601.php` — formatter waktu UTC ISO 8601 (`Y-m-d\TH:i:s\Z`).
- `app/Services/FormSchemaValidator.php` — validator draft vs publish, aturan tipe field, visibleWhen, siklus, region `dependsOn`, `file_upload`, settings/warna/panjang teks, default value, kepemilikan asset.
- `app/Services/FormVersionService.php` — default schema v1, buat form + draft v1, ambil draft kerja/published, simpan draft (transaksi/lock, hanya versi draft milik form, form archived ditolak, normalisasi label/key null → string kosong).
- `app/Services/FormPublisher.php` — publish transaksional: arsipkan published lama, promosikan draft, update `forms`, buat draft kerja `v+1` salinan schema, activity log `form_published`.
- `app/Services/FormArchiver.php` — arsip form transaksional dan idempotent, activity log `form_archived` hanya sekali.
- `app/Services/FormAssetService.php` — validasi MIME asli/ukuran, simpan ke disk privat `form_assets` dengan path `forms/{form_id}/{uuid}.{ext}`, payload aset.
- `app/Services/ActivityLogger.php` — pencatatan audit dengan metadata aman.
- `app/Http/Requests/Admin/StoreFormRequest.php`, `SaveBuilderRequest.php`, `PublishFormRequest.php`, `UploadFormAssetRequest.php` — validasi request + authorize Admin.
- `app/Http/Controllers/Admin/FormController.php` — index, store, builder, save, publish, archive, preview + payload props/payload kontrak.
- `app/Http/Controllers/Admin/FormAssetController.php` — upload aset form (201).
- `app/Http/Controllers/FormAssetShowController.php` — tampilkan aset inline dari disk privat + `Cache-Control: private, no-store`.
- `routes/web.php` — mengganti stub `admin.forms.index` dan menambah route builder/publish/archive/preview/assets/`form-assets.show`; stub `/forms`, `/submissions`, `/admin/users` dibiarkan.
- `tests/Support/BuildsFormFixtures.php` — helper fixture schema/form untuk test T02.
- `tests/TestCase.php` — menambah `config()->set('inertia.testing.ensure_pages_exist', false)` agar test backend tidak gagal selama halaman React FE belum dibuat (paralel); nama komponen tetap diuji.
- `tests/Feature/T02/FormBuilderTest.php` — create/index/builder/save/publish/immutability/preview/archive + route name/path.
- `tests/Feature/T02/FormSchemaPublishValidationTest.php` — validasi publish lengkap (semua tipe field, all types, visibleWhen/operator/siklus, region dependsOn, options, file_upload, settings/warna/panjang, default value, kepemilikan asset, id/key duplikat).
- `tests/Feature/T02/FormAssetTest.php` — upload valid/jpeg/batas 4 MB, penolakan MIME palsu/ukuran/kosong, akses login/CS, header privat, 404.
- `tests/Feature/T02/FormBuilderAccessTest.php` — guest, CS, Admin nonaktif, CS view aset vs admin form.

## Kontrak / skema / route

- Route baru/berubah (semua di `routes/web.php`):
    - `GET /admin/forms` — `admin.forms.index` — Inertia `admin/forms/index`, props `forms[{id,name,status,published_version_no,submissions_count,updated_at}]` urut `updated_at` desc.
    - `POST /admin/forms` — `admin.forms.store` — Inertia, body `{name}` 1–255, buat form draft + draft v1, redirect `admin.forms.builder`.
    - `GET /admin/forms/{form}/builder` — `admin.forms.builder` — Inertia `admin/forms/builder`, props `form`, `version` (draft kerja), `assets`.
    - `PUT /admin/forms/{form}/builder` — `admin.forms.builder.save` — JSON `{version_id,schema}`, 200 `{data:{version:{id,version_no,status:'draft',schema,updated_at}}}`.
    - `POST /admin/forms/{form}/publish` — `admin.forms.publish` — JSON `{version_id}`, 200 `{data:{form, published_version, working_draft}}`.
    - `POST /admin/forms/{form}/archive` — `admin.forms.archive` — JSON tanpa body, idempotent, 200 `{data:{form:{id,status:'archived'}}}`.
    - `GET /admin/forms/{form}/preview` — `admin.forms.preview` — Inertia `admin/forms/preview`, props `{form:{id,name}, version:{id,version_no,status:'draft',schema}, assets, preview:true}`.
    - `POST /admin/forms/{form}/assets` — `admin.forms.assets.store` — multipart `file`, 201 `{data:{asset:{id,url,name,mime_type,size_bytes}}}`.
    - `GET /form-assets/{formAsset}` — `form-assets.show` — auth semua user login, inline dari disk privat, `Cache-Control: private, no-store`.
    - Middleware admin: `auth` + `can:access-admin`; Form Request juga `authorize()` memeriksa `isAdmin()`.
- Migration: `forms` (status string(20) default draft index, `current_version_id` nullable index + FK `nullOnDelete`, `created_by` FK restrict), `form_versions` (`version_no`, status, JSON schema, `published_at`, `published_by`, unique `(form_id, version_no)`, index `(form_id, status)`), `form_assets` (metadata + index `(form_id, created_at)`), `activity_logs` (created_at only, index action/subject/created_at).
- Schema default v1: `schemaVersion=1`, section `sec_bagian_1` `"Bagian 1"` fields `[]`, settings default §1/§2 dengan `header.title = name`, `submitLabel=Kirim`, `successMessage=Jawaban berhasil dikirim.`, tema/footer default sample.
- Error JSON mengikuti `docs/04-contracts.md` §1: validasi 422 `{message, errors}`, `errors.schema` berupa `string[]`, `errors.version_id`, `errors.file`, `errors.name`; guest JSON 401 `{message}`; CS 403 `{message}`.
- Activity log yang ditulis modul ini: `form_published` (metadata `form_id`, `version_id`, `version_no`, `working_draft_id`), `form_archived` (metadata `form_id`). Tanpa jawaban/PII.

## Keputusan teknis

- Validasi publish ketat mengikuti `docs/03-form-schema.md` §1–§5 & §7.2: `settings` harus memuat `header` (title wajib), `theme` 5 warna hex, dan `footer` (backgroundColor hex); `submitLabel`/`successMessage` opsional saat publish (default dokumen). Frontend harus mengirim schema lengkap hasil default/editor.
- `ConvertEmptyStringsToNull` Laravel mengubah `label: ""`/`key: ""` menjadi `null`; validator simpan draft menerima `null` untuk label/key sebagai string kosong, dan `FormVersionService` menormalkannya kembali ke `""` saat menyimpan draft. Publish tetap menolak label/key kosong dan field tanpa `required` boolean.
- Publish memakai `DB::transaction` + `lockForUpdate()` pada form lalu versi (urutan sama dengan simpan draft) sehingga gagal validasi tidak mengubah state apa pun. Versi published/archived tidak punya jalur update apa pun selain transisi publish.
- `visibleWhen` divalidasi terstruktur tanpa `eval`: referensi field harus answerable dan ada, bukan diri sendiri, operator/value cocok tipe target, maksimal 10 kondisi, `logic` all/any, dan siklus dideteksi dengan Kahn topological check.
- `region_select.dependsOn` divalidasi levelnya (province null; regency→province; district→regency; village→district) dan keberadaan/tipe field induk. Validasi keberadaan kode wilayah untuk `defaultValue` belum bisa dilakukan karena tabel master wilayah berada di luar scope T02 (lihat Risiko).
- Aset form memakai disk privat `form_assets`; nama file acak `forms/{form_id}/{uuid}.{ext}` (ekstensi diturunkan dari MIME terdeteksi server, bukan nama klien), `original_name` disanitasi. Validasi MIME memakai `mimetypes:` Laravel + pemeriksaan ulang `UploadedFile::getMimeType()` dan ukuran di service.
- `form-assets.show` membaca konten disk privat lalu mengembalikan response dengan `Content-Type` dari metadata, `Content-Disposition: inline`, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`; Symfony menormalkan header menjadi `no-store, private` (kedua direktif tetap ada).
- `submissions_count` pada index diisi `0` dengan komentar eksplisit; tabel `submissions` baru dibuat di T04 sehingga belum ada sumber hitungan aktif.
- `tests/TestCase.php` mematikan pengecekan keberadaan file halaman Inertia (`inertia.testing.ensure_pages_exist=false`) karena halaman `admin/forms/builder`/`preview` milik `T02-FE-BUILDER` belum ada saat backend selesai paralel; assertion nama komponen tetap berjalan.
- Tidak ada dependency baru, tidak ada perubahan frontend, tidak ada commit/push.

## Verifikasi

- `docker compose exec -T app php artisan migrate --force` — sukses di DB dev `form_haji`, 5 migration baru batch 2 `DONE`; `migrate:status` menunjukkan `2026_12_18_000001`–`000005` semua `Ran`.
- `docker compose exec -T app php artisan test --compact` — **85 passed (1217 assertions)**, duration ~26.4s, DB test MySQL `form_haji_test`. 44 test baru T02:
    - `T02\FormBuilderTest` (20 test): create/default draft/redirect, validasi nama, index props/urutan/`submissions_count`, builder props + asset, save draft valid, save draft partial (`label` kosong) lalu publish ditolak, save draft invalid 422 `errors.schema` tanpa perubahan data, penolakan versi asing/published/unknown/archived, publish sukses + activity log, publish versi berikutnya mengarsipkan published lama, publish gagal tidak mengubah state, tanpa field answerable, wrong version/archived, published immutable saat draft diedit, preview tidak menulis apa pun (`Queue::fake` + cek DB), preview form archived, archive idempotent + log sekali, versi/data tetap setelah archive, route name/path, service default schema.
    - `T02\FormSchemaPublishValidationTest` (13 test): semua tipe field + asset milik form lolos save+publish, visibleWhen valid (neq/in/not_empty/empty/any), tanpa section/answerable ditolak, referensi tidak ada/self/presentasi ditolak, siklus 2 dan 3 field ditolak, logic/ kondisi/operator/tipe value salah ditolak, region dependsOn salah level/missing/self ditolak, options/layout invalid, file_upload invalid (maxFiles/accept/defaultValue), settings/warna/panjang teks invalid, default value/rentang invalid, asset milik form lain/missing ditolak, field id pendek/key invalid/duplikat ditolak.
    - `T02\FormAssetTest` (7 test): upload PNG/JPEG + batas tepat 4.194.304 byte (201), penolakan file kosong/PDF/spoof MIME asli/4.097 KB (422 `errors.file`), aset privat di fake disk, show guest redirect login, CS/Admin bisa akses inline dengan header privat, 404 record/file hilang, guest upload JSON 401 & CS 403, isolasi aset per form.
    - `T02\FormBuilderAccessTest` (4 test): guest halaman admin redirect login + JSON 401, CS 403 di semua route admin form + tidak mengubah data, Admin nonaktif ditolak middleware `EnsureUserIsActive`, CS tetap bisa lihat aset tetapi tidak bisa kelola form.
- `docker compose exec -T app composer test` — **EXIT 0**: Pint PASS 84 files, PHPStan `[OK] No errors` (level 7), `85 passed (1217 assertions)`.
- `docker compose exec -T app vendor/bin/pint --test` — PASS 84 files; `vendor/bin/phpstan analyse` — `[OK] No errors`.
- `docker compose exec -T app php artisan route:list --path=admin/forms` — 8 route (`admin.forms.index`, `store`, `builder`, `builder.save`, `publish`, `archive`, `preview`, `assets.store`); `--path=form-assets` — `form-assets.show` `GET form-assets/{formAsset}`.

## Risiko dan keterbatasan

- Konflik kecil dokumen: regex id field `^fld_[a-z0-9_]{4,48}$` (§1/brief) menolak dua id pada `docs/fixtures/form-schema.sample.json` (`fld_dp`, `fld_ktp`, < 4 karakter setelah `fld_`). Backend mengikuti regex eksplisit brief/dokumen; fixture atau frontend perlu memakai id minimal 4 karakter setelah `fld_`, atau orchestrator menetapkan keputusan baru sebelum `T02-INT`.
- Validasi publish untuk `region_select.defaultValue` baru memeriksa bentuk string kode (non-kosong, maks 15); keberadaan kode di tabel master wilayah belum dapat divalidasi karena tabel wilayah belum ada di T02 (scope T03/T04).
- `submissions_count` di `GET /admin/forms` masih `0` sampai modul submission T04 tersedia.
- Halaman React `admin/forms/index`, `admin/forms/builder`, `admin/forms/preview` belum ada di task ini (milik `T02-FE-BUILDER`); test backend mematikan cek file halaman. Wayfinder belum diregenerasi agar tidak konflik dengan FE yang berjalan paralel.
- Publish menuntut schema settings lengkap (§2); bila frontend mengirim settings parsial saat publish akan mendapat 422 `errors.schema`. Pastikan FE mempertahankan default schema dari backend saat menyimpan/mengedit.
- Header `Cache-Control` dinormalkan Symfony menjadi `no-store, private` (bukan urutan literal `private, no-store`), tetap memuat kedua direktif.
- Belum ada git repository/commit; tidak ada perubahan di luar scope file backend/test/handoff.

## Pekerjaan lanjutan

- Orchestrator: review handoff dan file, lalu lanjut `T02-FE-BUILDER` setelah `T01-FE-SHELL`; pada `T02-INT` jalankan `docker compose exec app php artisan wayfinder:generate --with-form`, typecheck/build FE, smoke test halaman `admin/forms/index`, `admin/forms/builder`, `admin/forms/preview`, dan putuskan konflik regex id field vs fixture contoh.
- `T03-BE-FILL`: saat tabel master wilayah tersedia, tambahkan validasi keberadaan kode wilayah untuk `region_select.defaultValue` (bila diperlukan) dan lanjutkan endpoint region/draft/submit/file.
- `T04-BE-SUBMISSIONS`: ganti `submissions_count` hardcoded di `FormController::index` dengan hitungan submission aktif (`deleted_at=null`) dan gunakan tabel submission.
- Pastikan halaman React yang dibuat `T02-FE-BUILDER` benar-benar ada agar `Test`/`T02-INT` dapat mengembalikan default `inertia.testing.ensure_pages_exist=true` bila diinginkan.
