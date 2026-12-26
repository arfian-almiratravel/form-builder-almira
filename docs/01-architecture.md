# 01 — Arsitektur

## 1. Gaya arsitektur

**Modular monolith Laravel + Inertia React.** Tidak ada service backend terpisah dan tidak ada REST API publik. Frontend dan backend berbagi satu aplikasi, satu deployment, satu database MySQL.

- Halaman dirender lewat Inertia: route Laravel mengembalikan `Inertia::render('nama/halaman', props)`.
- Mutasi halaman CS (draft, submit, edit) memakai Inertia router/`useForm`.
- Mutasi builder yang kompleks (save schema, publish, upload aset) dan endpoint data kecil (region, file upload, preview file) memakai endpoint JSON dengan session + CSRF yang sama.
- Tidak ada frontend yang memanggil HTTP ke API publik terpisah. Semua route berada di `routes/web.php` dengan middleware `web` + `auth`.

```text
Browser
  │  Inertia request / JSON fetch (session cookie + CSRF)
  ▼
Laravel routes/web.php
  │  middleware: auth, active user, role/policy
  ├─ Inertia controllers ──► React pages (resources/js/pages/**)
  └─ JSON controllers ─────► Services/Actions ──► Eloquent ──► MySQL
                                                   ├─ Storage privat (files, form_assets)
                                                   ├─ Queue database ──► worker ──► SMTP (email)
                                                   └─ Laravel Excel / CSV stream (export)
```

## 2. Stack dan runtime

| Bagian          | Teknologi                                                                      |
| --------------- | ------------------------------------------------------------------------------ |
| Bahasa backend  | PHP 8.4+                                                                       |
| Framework       | Laravel 13.x                                                                   |
| Database        | MySQL 8.x, InnoDB, utf8mb4                                                     |
| Bridge frontend | Inertia.js (versi mengikuti starter kit)                                       |
| Frontend        | React 19 + TypeScript strict + Vite                                            |
| UI              | Tailwind CSS 4 + shadcn/ui + lucide-react                                      |
| Drag & drop     | dnd-kit (`@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities`)           |
| Form            | react-hook-form + Zod (client), validasi Laravel (server)                      |
| Export          | Laravel Excel (`xlsx`) + CSV stream                                            |
| Queue           | Laravel Queue, koneksi `database`                                              |
| Email           | Laravel Mail, SMTP                                                             |
| Storage         | Laravel Filesystem disk privat (`files`), konfigurasi lokal atau S3-compatible |

Versi paket aktual mengikuti starter kit resmi yang diinstal pada T00 dan dicatat di handoff T00. Jangan menambah dependency baru tanpa persetujuan.

## 3. Struktur direktori target (setelah T00)

```text
app/
├── Enums/                      # Role, FormStatus, VersionStatus, FieldType, RegionLevel
├── Http/
│   ├── Controllers/            # tipis; Admin/, Form/, Submission/, User/, RegionController, FileController
│   ├── Middleware/             # EnsureUserIsActive
│   ├── Requests/               # Form Request per aksi
│   └── Resources/              # hanya jika ada response JSON
├── Jobs/                       # SendSubmissionSubmittedEmail
├── Mail/                       # SubmissionSubmittedMail
├── Models/                     # User, Form, FormVersion, FormAsset, Region tables, SubmissionDraft, Submission, SubmissionRevision, File, ActivityLog
├── Policies/                   # FormPolicy, SubmissionPolicy, UserPolicy, FilePolicy
├── Services/
│   ├── Forms/                  # FormSchemaValidator, FormVersionService, FormPublisher, SchemaMigrationService
│   ├── Answers/                # ConditionalLogicEvaluator, AnswerValidator, AnswerCanonicalizer
│   ├── Regions/                # RegionService
│   ├── Submissions/            # DraftService, SubmissionService, SubmissionRevisionService, SubmissionDiffService, SubmissionExporter
│   ├── Files/                  # FileStorageService
│   └── Audit/                  # ActivityLogger
└── Providers/

resources/js/
├── components/
│   ├── ui/                     # shadcn/ui
│   ├── app/                    # shell, sidebar, nav, page-header, data-table, empty-state, confirm-dialog
│   ├── builder/                # palette, canvas, sortable section/field, inspector, preview
│   ├── form-renderer/          # renderer + field components + region combobox + file upload
│   └── submissions/            # revision timeline, diff list, export dialog
├── lib/                        # format, cn, api fetch helper, field-registry helpers
├── pages/                      # Inertia pages: forms/, submissions/, admin/forms/, admin/users/, auth/
├── types/                      # FormSchema, Answers, shared props, kontrak
└── actions|routes|wayfinder/   # generated Wayfinder; jangan diedit manual

resources/css/app.css           # token Tailwind/shadcn + style form-renderer
resources/views/app.blade.php   # root Inertia
resources/views/emails/**       # milik backend

routes/web.php                  # semua route web + JSON internal
routes/console.php              # scheduler bila diperlukan
database/migrations|seeders|factories
tests/Feature|Unit
docs/fixtures/                  # fixture schema & answers untuk FE/BE
```

## 4. Komponen domain backend

| Komponen                                  | Tanggung jawab                                                                                                                   |
| ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `FormSchemaValidator`                     | Validasi struktur saat save draft dan validasi lengkap saat publish; pesan error terstruktur.                                    |
| `FormVersionService`                      | Membuat draft version baru dari versi published, menyimpan schema draft, mengambil versi published/draft.                        |
| `FormPublisher`                           | Validasi publish, transaksi promosi draft→published, arsipkan published lama, buat draft kerja berikutnya.                       |
| `ConditionalLogicEvaluator`               | Evaluasi `visibleWhen` terhadap jawaban; dipakai validator, canonicalizer, diff, dan migrasi.                                    |
| `AnswerValidator` / `AnswerCanonicalizer` | Validasi final per tipe field, required, opsi, tanggal, angka, wilayah, file; buang field tersembunyi; normalisasi nilai kosong. |
| `DraftService`                            | Upsert draft per user+form, migrasi draft ke versi terbaru, hapus draft saat submit.                                             |
| `SubmissionService`                       | Submit final dalam transaksi + idempotency key, attach file, buat revisi 1, dispatch email setelah commit.                       |
| `SubmissionRevisionService`               | Edit submission: cek `base_revision_no`, kunci row, buat revisi baru, update pointer revisi aktif.                               |
| `SubmissionDiffService`                   | Membuat daftar perubahan human-readable antar revisi.                                                                            |
| `SubmissionExporter`                      | Query terfilter, kolom dinamis per form, ambil revisi terbaru, tulis xlsx/csv dengan sanitasi formula.                           |
| `FileStorageService`                      | Simpan/hapus file privat, validasi ukuran/MIME, checksum, URL preview/download terotorisasi.                                     |
| `FormAssetService`                        | Simpan gambar aset form (logo/hero/image block) di disk privat dan sajikan lewat route berizin.                                  |
| `RegionService`                           | Query wilayah per level, pencarian, validasi relasi induk-anak.                                                                  |
| `ActivityLogger`                          | Catat aksi penting tanpa jawaban/PII.                                                                                            |

Controller tidak berisi aturan bisnis. Form Request menangani bentuk input; Policy menangani izin; Service menangani invariant dan transaksi.

## 5. Komponen frontend

| Komponen                    | Tanggung jawab                                                                                                                                                               |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `field-registry.ts`         | Definisi setiap tipe field: label UI, ikon, default config, schema Zod, komponen builder config, komponen renderer, aturan tampilan. Satu sumber untuk builder dan renderer. |
| `FormRenderer`              | Merender header, section, grid 12 kolom, field via registry, tombol submit, footer; menerima `schema`, `answers`, `mode` (`fill`/`edit`/`preview`), `files`, callbacks.      |
| `ConditionalLogic` (client) | Evaluasi `visibleWhen` dengan semantik yang identik dengan backend; menyembunyikan field dan mematikan validasi required untuk field tersembunyi.                            |
| `FormBuilder`               | State schema lokal, palette, canvas sortable (dnd-kit), inspector, save/publish/preview.                                                                                     |
| `RegionSelect`              | Combobox dependent; memanggil `GET /regions/{level}`; menghapus nilai anak saat induk berubah.                                                                               |
| `FileUploadField`           | Upload multipart, progress, preview/download, hapus dari jawaban (file yatim dibersihkan backend), batas 4 MB dan `accept`.                                                  |
| `SubmissionTable`           | Filter, pagination, aksi export, status revisi, tombol edit/hapus/restore sesuai izin.                                                                                       |
| `RevisionTimeline`          | Daftar revisi dan diff yang dikirim backend.                                                                                                                                 |

## 6. Alur request utama

### 6.1 Builder (admin)

1. `GET /admin/forms/{form}/builder` → props form + draft version.
2. Frontend menyimpan state schema lokal; drag & drop mengubah state.
3. `PUT /admin/forms/{form}/builder` (JSON) → simpan draft version.
4. `GET /admin/forms/{form}/preview` → render schema draft tanpa persistensi.
5. `POST /admin/forms/{form}/publish` (JSON) → validasi lengkap; transaksi publish; draft kerja baru dibuat.

### 6.2 CS mengisi form

1. `GET /forms` → daftar form published + draft milik user.
2. `GET /{form}` → schema published terbaru + draft (dimigrasikan bila versi lama) + metadata file. URL lama `/forms/{form}` dan `/forms/{form}/fill` dikembalikan 301 ke `/{form}` dengan query string dipertahankan.
3. `PUT /forms/{form}/draft` → simpan draft parsial.
4. Upload file via `POST /files` (JSON) → file ID dimasukkan ke jawaban.
5. `POST /forms/{form}/submit` → validasi final, transaksi, revisi 1, email queued setelah commit.

### 6.3 Edit submission

1. `GET /submissions/{submission}/edit` → schema versi submission + jawaban revisi aktif + `base_revision_no`.
2. `PUT /submissions/{submission}` → cek `base_revision_no`; buat revisi baru; tanpa email.
3. Jika konflik revisi → error pada `base_revision_no`; UI meminta reload.

### 6.4 Export

`GET /submissions/export?form_id=...&format=xlsx|csv&...filter` → unduh file; catat activity log. CS dan Admin boleh.

## 7. Batas frontend/backend dan kerja paralel

- Kontrak di `docs/03-form-schema.md` dan `docs/04-contracts.md` adalah titik temu. FE dan BE tidak saling menunggu implementasi selama kontrak stabil.
- FE membangun halaman/komponen dengan tipe props dari kontrak dan data fixture lokal/test. Tidak ada mock yang aktif di jalur produksi.
- BE membangun route, validasi, service, dan test sesuai kontrak.
- `routes/**` milik backend. FE tidak mendaftarkan route produksi.
- Generated Wayfinder (`resources/js/routes`, `actions`, `wayfinder`) dibuat oleh tool, bukan editor. Setelah backend menambah route, FE/regenerasi menjalankan perintah resmi sebelum typecheck.
- Integrasi dilakukan pada task `*-INT` setelah BE dan FE task terkait selesai.

## 8. Storage

- Disk privat `files` untuk submission/draft file; disk privat `form_assets` (atau prefix folder) untuk aset form. Tidak ada file yang disajikan langsung dari `public/`.
- Nama file disimpan acak (ULID/UUID + ekstensi aman); nama asli disimpan di DB.
- Path tidak pernah dikirim mentah ke frontend; gunakan route `files.show` / `files.download` / `form-assets.show`.
- Jika berpindah ke S3/R2, hanya konfigurasi disk yang berubah; URL tetap route Laravel.
- Batas upload: 4 MB per file. Pastikan konfigurasi PHP (`upload_max_filesize`, `post_max_size`) dan validasi Laravel sesuai.

## 9. Queue dan email

- Koneksi queue: `database`. Tabel `jobs`, `failed_jobs` standar Laravel.
- Mailable `SubmissionSubmittedMail` mengimplementasikan `ShouldQueue`; dikirim ke email CS pembuat submission.
- Dispatch setelah commit transaksi. Kegagalan email masuk `failed_jobs` dan activity log; tidak membatalkan submission.
- Tidak ada email untuk draft, edit, delete, atau restore.
- Worker dijalankan di environment (Supervisor/systemd). Dokumentasikan perintah worker di STATE.

## 10. Keamanan

- Auth internal; registrasi publik dinonaktifkan. Middleware `EnsureUserIsActive` untuk semua route `auth`.
- Policy/Gate untuk form, submission, file, export, user. UI boleh menyembunyikan aksi, tetapi backend tetap otoritatif.
- CSRF standar Laravel; semua fetch JSON mengirim header XSRF.
- Validasi file: ukuran, MIME asli, allowlist field, kepemilikan; file draft hanya uploader; file submission semua user login (sesuai D-04).
- Jangan mencatat jawaban/PII/isi file ke log atau activity metadata.
- Rate limit login (default starter kit); tidak ada captcha karena internal.
- Soft delete submission; hapus file permanen tidak ada di MVP.
- Formula injection dicegah di export.

## 11. Deployment dan konfigurasi

Deploy ditunda (D-21). Arsitektur hanya mengandalkan:

- PHP 8.4+, ekstensi Laravel standar + MySQL, `pdo_mysql`.
- MySQL 8.x.
- Queue worker untuk koneksi `database`.
- SMTP via env.
- Disk privat lokal (dengan backup) atau S3-compatible via env.

Tidak ada asumsi Vercel/serverless.
