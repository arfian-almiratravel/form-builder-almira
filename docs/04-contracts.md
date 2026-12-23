# 04 — Kontrak Route, Props, dan Payload

Kontrak ini adalah baseline **approved** untuk implementasi. Perubahan harus melalui orchestrator dan dicatat di `.agent/STATE.md`.

## 1. Konvensi umum

- Semua route di `routes/web.php`, middleware `web` + `auth` + middleware user aktif, kecuali route login.
- Route model binding memakai ID numerik. Daftarkan `submissions/export` sebelum `submissions/{submission}` atau batasi parameter numerik.
- Route name memakai dot; frontend boleh memakai Wayfinder (generated) atau path literal dari kontrak.
- Halaman Inertia memakai nama halaman di kontrak (mis. `forms/fill` → `resources/js/pages/forms/fill.tsx`).
- Shared props Inertia untuk semua halaman terautentikasi:

```ts
type SharedProps = {
    auth: {
        user: { id: number; name: string; email: string; role: 'admin' | 'cs' };
        can: {
            manageForms: boolean; // role === 'admin'
            manageUsers: boolean; // role === 'admin'
            deleteSubmissions: boolean; // role === 'admin'
        };
    };
    flash: {
        success: string | null;
        error: string | null;
        info: string | null;
    };
};
```

- Semua CS dan Admin boleh melihat/mengedit/mengekspor submission; `deleteSubmissions` hanya Admin.
- Error validasi Inertia: redirect back dengan `errors` standar Laravel. Key error jawaban dinamis: `answers.<fieldId>`; error umum jawaban: `answers`; error revisi: `base_revision_no`; error upload: `file`; error user: nama field.
- Endpoint JSON:
    - Request: `Accept: application/json`; untuk JSON gunakan `Content-Type: application/json`; untuk upload `multipart/form-data`.
    - CSRF: kirim `X-XSRF-TOKEN` dari cookie `XSRF-TOKEN` (axios/Inertia sudah mengatur).
    - Error validasi: HTTP 422 `{ "message": string, "errors": { "<key>": string[] } }`.
    - 401/403/404/419 mengikuti standar Laravel dengan `{ "message": string }` untuk 401/403/404.
    - Sukses: 200/201 `{ "data": ... }` kecuali disebut lain.
- Semua waktu di props/JSON dikirim ISO 8601 UTC (mis. `2026-12-17T08:00:00Z`); frontend menampilkan Asia/Jakarta. Tanggal filter `date_from`/`date_to` adalah tanggal Asia/Jakarta (`YYYY-MM-DD`), inklusif.
- `FileMeta`:

```ts
type FileMeta = {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    preview_url: string; // GET /files/{id}
    download_url: string; // GET /files/{id}/download
};
```

- `FormSchema` sesuai `docs/03-form-schema.md`.

## 2. Auth, root, dan pengaturan starter kit

| Method | Path                                                       | Name        | Keterangan                                                                                                                         |
| ------ | ---------------------------------------------------------- | ----------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/`                                                        | `home`      | Auth → redirect `/forms`; guest → redirect `/login`.                                                                               |
| —      | `/login`, `/logout`, `/forgot-password`, `/reset-password` | starter kit | Pertahankan alur login/logout/reset password starter kit.                                                                          |
| —      | `/register`                                                | dihapus     | Registrasi publik menghasilkan 404.                                                                                                |
| —      | settings profil/password                                   | starter kit | Pertahankan ubah profil & password sendiri. Hapus ability hapus akun sendiri dan verifikasi email wajib; appearance boleh dihapus. |

Halaman login memakai halaman starter kit yang disesuaikan tanpa tautan registrasi. User nonaktif gagal login dengan pesan umum `"Akun Anda dinonaktifkan. Hubungi Admin."` dan sesi lamanya ditolak middleware.

## 3. Region (JSON)

### `GET /regions/{level}` — `regions.index`

Publik (tanpa login), read-only, rate limit `throttle:120,1`; dipakai form internal maupun form publik. `{level}`: `province` | `regency` | `district` | `village`; level lain → 404.

Query:

| Param         | Aturan                                                                                                                                  |
| ------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `parent_code` | Wajib untuk `regency`/`district`/`village` (kode induk langsung); harus kosong untuk `province`. Jika salah → 422 `errors.parent_code`. |
| `search`      | Opsional; string 1–100; filter nama mengandung kata kunci.                                                                              |
| `limit`       | Opsional; integer 1–100; default 50.                                                                                                    |

Response 200:

```json
{ "data": [{ "code": "31", "name": "DKI JAKARTA" }] }
```

Diurutkan berdasarkan `name`. Parent code yang tidak ada → `data: []`.

## 4. Admin — form dan builder

Catatan: parameter route `{form}` pada semua endpoint form adalah **slug** form (contoh `form-request-private`), bukan ID numerik. Slug dibuat dari `name` saat form dibuat dan unik.

### `GET /admin/forms` — `admin.forms.index`

Halaman: `admin/forms/index`. Hanya Admin.

```ts
props = {
    forms: Array<{
        id: number;
        slug: string; // slug unik dari nama form
        name: string;
        category: { id: number; name: string };
        status: 'draft' | 'published' | 'archived';
        published_version_no: number | null; // snapshot internal (tidak ditampilkan sebagai revisi)
        published_revision_no: number | null; // nomor revisi bisnis (ditampilkan di UI)
        submissions_count: number; // submission aktif (tidak terhapus)
        updated_at: string;
    }>,
    categories: Array<{ id: number; name: string; is_active: boolean }>; // semua kategori untuk dialog/filter
    templates: Array<{ id: number; name: string }>; // opsi template untuk dialog Buat Form Baru, urut name, id
};
```

Urut `updated_at` desc. Tidak ada pagination (jumlah form internal kecil).

### `POST /admin/forms` — `admin.forms.store`

Inertia. Body: `{ name: string, category_id?: number, template_id?: number|null }` (`name` wajib 1–255; `category_id` opsional, default kategori aktif bernama `Umum`; jika dikirim harus kategori aktif; `template_id` opsional, jika dikirim harus ada di `form_templates`). Hanya Admin.

- Tanpa `template_id`: membuat form `status=draft` dengan slug unik dari `name` (`Str::slug`, fallback `form`, akhiran `-2`, `-3`, dst bila duplikat), versi draft v1 dengan schema default: satu section kosong berjudul `"Bagian 1"`, `header.title = name`, settings default lain sesuai `docs/03-form-schema.md`.
- Dengan `template_id`: membuat form `status=draft` dengan slug unik dari `name` dan versi draft v1 yang schema-nya disalin dari template (lihat `POST /admin/templates/{template}/use`).
  Sukses: redirect ke `admin.forms.builder` (memakai slug). Error: `errors.name`, `errors.category_id`, `errors.template_id`.

### `GET /admin/forms/{form}/builder` — `admin.forms.builder`

Halaman: `admin/forms/builder`. Hanya Admin. Form archived tetap bisa dilihat read-only (frontend menonaktifkan simpan/publish).

```ts
props = {
  form: {
    id: number
    slug: string
    name: string
    description: string | null
    category: { id: number; name: string }
    status: 'draft' | 'published' | 'archived'
    current_version_id: number | null
    published_version_no: number | null
    published_revision_no: number | null
  }
  categories: Array<{ id: number; name: string; is_active: boolean }>
  version: {                 // versi draft kerja
    id: number
    version_no: number
    status: 'draft'
    schema: FormSchema
    updated_at: string
  }
  assets: Array<{
    id: number
    url: string              // /form-assets/{id}
    name: string
    mime_type: string
    size_bytes: number
  }>
}
```

### `PUT /admin/forms/{form}/builder` — `admin.forms.builder.save`

JSON. Hanya Admin. Body:

```json
{
    "version_id": 12,
    "schema": { "schemaVersion": 1, "sections": [], "settings": {} }
}
```

- `version_id` harus versi draft milik form dan belum berubah; form archived ditolak.
- Schema divalidasi dengan aturan simpan draft (`docs/03-form-schema.md` §7.1), boleh belum lengkap untuk publish.
- Sukses 200:

```json
{
    "data": {
        "version": {
            "id": 12,
            "version_no": 2,
            "status": "draft",
            "schema": {},
            "updated_at": "..."
        }
    }
}
```

- Error 422: `errors.schema` (string[]) untuk schema tidak valid; `errors.version_id` jika versi salah/usang/form diarsipkan.

### `PUT /admin/forms/{form}/category` — `admin.forms.category.update`

JSON. Hanya Admin. Body: `{ "category_id": number }` (wajib, kategori aktif). Mengubah kategori form tanpa membuat versi/snapshot baru dan tanpa menaikkan `revision_no`. Sukses 200:

```json
{ "data": { "form": { "id": 1, "category": { "id": 2, "name": "Haji" } } } }
```

Error 422: `errors.category_id`; CS → 403.

### `POST /admin/forms/{form}/publish` — `admin.forms.publish`

JSON. Hanya Admin. Body: `{ "version_id": number }`.

- Validasi publish lengkap (`docs/03-form-schema.md` §7.2).
- **Publish = Simpan + Publish di UI:** tombol Publish builder otomatis menyimpan schema lokal saat ini (`PUT builder`) terlebih dahulu, lalu memanggil endpoint ini. Jika simpan gagal, publish dibatalkan; jika publish gagal validasi, draft sudah tersimpan.
- Transaksi: published lama → archived; draft → published; form `status=published`, `current_version_id` diperbarui; buat draft kerja baru `version_no = published.version_no + 1` dengan salinan schema.
- **Aturan `revision_no` bisnis:** publish pertama = 1. Selama form belum pernah memiliki submission final (draft tidak dihitung; submission terhapus tetap dihitung), publish ulang mempertahankan `revision_no` yang sama (`v1`). Setelah ada submission, `revision_no` naik +1 hanya jika publish mengubah struktur/aturan isian (field/section/urutan, tipe, key, opsi, wajib, validasi, logic, relasi wilayah, atau nilai default). Perubahan kosmetik (label, placeholder, help text, width, layout radio, judul section, header, tema, tombol, pesan sukses, footer, aset, blok presentasi) tetap membuat snapshot internal baru tetapi tidak menaikkan `revision_no`. `version_no` internal tetap naik setiap publish untuk menjaga snapshot dan migrasi draft; UI memakai `revision_no`.
- Sukses 200:

```json
{
    "data": {
        "form": {
            "id": 1,
            "slug": "form-umroh",
            "name": "Form Umroh",
            "status": "published",
            "current_version_id": 15,
            "published_version_no": 1,
            "published_revision_no": 1
        },
        "published_version": {
            "id": 15,
            "version_no": 1,
            "revision_no": 1,
            "published_at": "2026-12-17T09:00:00Z"
        },
        "working_draft": { "id": 16, "version_no": 2 }
    }
}
```

- Error 422: `errors.schema` atau `errors.version_id`. Gagal publish tidak mengubah state apa pun.

### `POST /admin/forms/{form}/archive` — `admin.forms.archive`

JSON. Hanya Admin. Tanpa body. Idempotent. Sukses 200:

```json
{ "data": { "form": { "id": 1, "status": "archived" } } }
```

### `GET /admin/forms/{form}/preview` — `admin.forms.preview`

Halaman: `admin/forms/preview`. Hanya Admin. Memakai versi draft kerja yang tersimpan (bukan state lokal yang belum disimpan). Props:

```ts
props = {
  form: { id: number; slug: string; name: string }
  version: { id: number; version_no: number; status: 'draft'; schema: FormSchema }
  assets: Array<{ id: number; url: string; name: string; mime_type: string; size_bytes: number }>
  preview: true
}
```

Preview tidak membuat draft/submission, tidak mengirim email, dan menonaktifkan upload file (tampilkan keterangan bahwa upload hanya tersedia saat mengisi form).

### `POST /admin/forms/{form}/assets` — `admin.forms.assets.store`

JSON multipart. Hanya Admin. Field: `file` (wajib; `image/jpeg`, `image/png`, `image/webp`; maks 4 MB). Sukses 201:

```json
{
    "data": {
        "asset": {
            "id": 7,
            "url": "/form-assets/7",
            "name": "logo.png",
            "mime_type": "image/png",
            "size_bytes": 12000
        }
    }
}
```

Error 422: `errors.file`.

### `GET /form-assets/{formAsset}` — `form-assets.show`

Publik untuk aset milik form `published` (dipakai halaman isi form publik); aset form draft/arsip hanya untuk user login. User login dapat mengakses semua aset form. Mengembalikan gambar inline dari disk privat (`Cache-Control: private, no-store`). 404 jika tidak ada atau tamu meminta aset form non-published.

## 5. Region, file, dan form untuk CS/Admin

### `GET /forms` — `forms.index`

Halaman: `forms/index`. Semua user login. Hanya form `status=published`, urut nama.

```ts
props = {
    forms: Array<{
        id: number;
        slug: string; // dipakai untuk URL /forms/{slug}/fill dan /forms/{slug}/submissions
        name: string;
        description: string | null;
        category: { id: number; name: string };
        published_version_no: number; // snapshot internal
        published_revision_no: number; // nomor revisi bisnis (badge UI)
        submissions_count: number; // submission aktif (tidak terhapus)
        draft: { updated_at: string } | null; // draft milik user saat ini
    }>,
};
```

### `GET /forms/{form}/submissions` — `forms.submissions.index`

Halaman: `forms/submissions/index`. Semua user login. Form harus `published`/`archived`; CS membuka form `draft` → 404; Admin boleh melihat form draft (daftar kosong). Halaman respons per form (tab Responses): filter `created_by`, `date_from`, `date_to`, `trashed` (khusus Admin), `page`; export memakai `submissions.export` dengan `form_id` form ini.

```ts
props = {
    form: {
        id: number;
        slug: string;
        name: string;
        status: 'draft' | 'published' | 'archived';
        published_version_no: number | null;
        category: { id: number; name: string };
    };
    filters: {
        created_by: number | null;
        date_from: string | null;
        date_to: string | null;
        trashed: 'only' | 'with' | null;
    };
    userOptions: Array<{ id: number; name: string }>;
    columns: Array<{ key: string; label: string }>; // union field answerable antar versi non-draft
    submissions: {
        data: Array<{
            id: number;
            created_by: { id: number; name: string };
            submitted_at: string;
            current_revision_no: number;
            last_edited_at: string | null;
            last_edited_by: { id: number; name: string } | null;
            is_deleted: boolean;
            deleted_at: string | null;
            values: Record<string, string>; // key kolom → nilai tampilan terformat
        }>;
        meta: { current_page: number; last_page: number; per_page: number; total: number };
        links: { prev: string | null; next: string | null };
    };
};
```

- Kolom jawaban memakai union `key` versi published/archived (snapshot terbaru dulu, key lama ditambahkan di akhir), sama dengan model export; label kolom memakai label terbaru untuk `key` tersebut dan label ganda diberi akhiran ` (2)`, ` (3)`, dst.
- `submissions.data[].form_version_no` pada daftar submission, detail edit, dan export memakai `revision_no` bisnis; `submissions.form_version_id` internal tetap menunjuk snapshot schema yang dipakai submission tersebut.
- Nilai tiap baris diformat dari jawaban revisi terbaru memakai schema versi submission: label opsi, nama wilayah, nama file, tanggal ISO, angka, dan format `Rp` untuk currency.

### `GET /forms/{form}` - `forms.fill`

Halaman: `forms/fill`. **Publik (tanpa login)** — dapat diisi jamaah maupun CS. Form harus `published`; draft/arsip/tidak ada → 404. URL lama `/forms/{form}/fill` diarahkan (redirect) ke `/forms/{form}`. Halaman memakai `noindex, nofollow` dan rate limit per IP. Props:

```ts
props = {
  form: { id: number; slug: string; name: string }
  version: { id: number; version_no: number; schema: FormSchema } // published terbaru
  draft: { answers: Record<string, unknown>; updated_at: string } | null
  files: Record<string, FileMeta>   // hanya file draft user login; {} untuk tamu
  upgradeNotice: string | null      // terisi jika draft dimigrasikan ke versi baru
  submitted: boolean                // true saat ?submitted=1 (halaman sukses)
}
```

- Jika draft ada pada versi published lama, backend memigrasikannya sesuai `docs/03-form-schema.md` §8 sebelum mengembalikan props dan menyimpan hasil migrasi.
- Frontend menyimpan `draft.updated_at` untuk ditampilkan; tidak ada optimistic lock pada draft (satu draft hanya bisa diubah pemiliknya).
- Response halaman memakai header `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` dan `Pragma: no-cache` (middleware `NoStoreResponse`) agar reload/back tidak menampilkan form basi.
- Frontend melakukan autosave draft (debounce ±1,2 detik) + backup `localStorage` per user+form; jawaban yang belum tersimpan dipulihkan saat reload/back. Idempotency key submit disimpan di `sessionStorage` per tab sampai submit sukses.

- Tamu (tanpa login) tidak memakai draft server: `draft=null`, `files={}`, `upgradeNotice=null`; isian disimpan di `localStorage` browser (termasuk `guest_token` acak per form). User login tetap memakai draft server.
- Halaman publik tidak menambah field metadata otomatis; identitas pengisi (mis. nama/No. WhatsApp) dibuat manual oleh Admin sebagai field form biasa. Halaman publik memakai honeypot anti-bot serta `noindex, nofollow`.
- Tamu yang berhasil submit diarahkan ke `/forms/{slug}?submitted=1` (halaman sukses); user login tetap ke `submissions.show`.

### `PUT /forms/{form}/draft` - `forms.draft.save`

Hanya user login (tamu tidak memanggil endpoint ini). Form harus `published`.

Body: `{ "answers": { "fld_...": "..." } }` — objek jawaban lengkap (replace, bukan patch), mengikuti aturan draft `docs/03-form-schema.md` §6.2.

- Backend memigrasikan draft lama dulu bila versi published berubah, lalu menyimpan `answers` ke draft versi terbaru (upsert satu baris per user+form).
- Request Inertia biasa: redirect back, `flash.success = "Draft tersimpan."`; props `draft` terbarui.
- Request JSON (`Accept: application/json`, dipakai autosave frontend): 200 `{ "data": { "draft": { "answers": {...}, "updated_at": "..." } } }` dengan `Cache-Control: no-store, private`.
- Error validasi: redirect back (Inertia) atau 422 JSON `errors` (`answers`, `answers.<fieldId>`, atau `file`).

### `POST /forms/{form}/submit` — `forms.submit`

Inertia. **Publik (tanpa login)** untuk jamaah maupun CS; user login juga boleh. Form harus `published`; rate limit per IP.

Body:

```json
{
    "answers": {},
    "idempotency_key": "uuid-v4",
    "guest_token": "uuid-v4",
    "website": ""
}
```

Aturan:

- `idempotency_key` wajib UUID; frontend membuat satu UUID per sesi halaman fill (disimpan di `sessionStorage` per tab sampai sukses) dan memakainya ulang untuk retry setelah reload/back atau gangguan jaringan.
- Jika sudah ada submission dengan key tersebut:
    - milik user yang sama → redirect ke `submissions.show` dengan `flash.info = "Form ini sudah dikirim sebelumnya."`;
    - milik user lain → error validasi `idempotency_key`.
- Validasi final jawaban terhadap versi published terbaru (`docs/03-form-schema.md` §6.3). Field tersembunyi diabaikan.
- Transaksi: kunci draft user (jika ada) → buat `submissions` + `submission_revisions` revisi 1 → ikat file → hapus draft → activity log `submission_submitted` → commit → queue email ke `created_by`.
- Sukses: redirect ke `submissions.show` dengan `flash.success = "Form berhasil dikirim."`. Frontend memakai `replace: true` sehingga tombol Back tidak kembali ke form yang sudah dikirim; backup lokal dan idempotency key tab dibersihkan.
- Error: redirect back dengan `errors.answers.<fieldId>` / `errors.answers` / `errors.idempotency_key`; isian, backup lokal, dan idempotency key tetap dipertahankan untuk retry.

- `guest_token` wajib UUID untuk tamu; `website` honeypot harus kosong (diisi -> error validasi `website`). Identitas pengisi tidak disimpan sebagai metadata terpisah; Admin/CS dapat menambahkan field form sendiri bila diperlukan.
- Tamu yang sukses diarahkan ke `/forms/{slug}?submitted=1` dengan `flash.success`; submission tamu memiliki `created_by=null`, `edited_by=null` di revisi 1, dan tidak mengirim email konfirmasi. Key idempotency milik tamu dicek bersama `guest_token`.
- Transaksi: kunci draft user (jika ada) -> buat `submissions` + `submission_revisions` revisi 1 (`created_by`/`edited_by` = user atau `null`) -> ikat file -> hapus draft -> activity log -> commit -> email hanya untuk user login.

### `POST /files` - `files.store`

JSON multipart. User login atau tamu (publik).

| Field             | Aturan                                                                                            |
| ----------------- | ------------------------------------------------------------------------------------------------- |
| `file`            | Wajib; file; ukuran ≤ 4.194.304 byte; MIME harus termasuk `accept` field                          |
| `field_id`        | Wajib; harus field `file_upload` di `form_version_id`                                             |
| `form_version_id` | Wajib; versi form yang ada (published/archived untuk edit; published untuk draft)                 |
| `submission_id`   | Opsional; hanya untuk user login saat edit submission aktif; tamu ditolak jika mengirim field ini |
| `guest_token`     | Wajib UUID untuk tamu; opsional/diabaikan untuk user login; mengikat file draft ke browser tamu   |

- Tanpa `submission_id`: file draft (`submission_id=null`), hanya boleh diakses uploader (user login via `/files/{id}`, tamu via signed URL `/guest-files/{id}?expires=...&signature=...` yang berlaku 24 jam).
- Dengan `submission_id`: file langsung terikat submission; semua user login boleh mengakses sesuai aturan submission (submission terhapus → hanya Admin).
- Sukses 201:

```json
{
    "data": {
        "file": {
            "id": 99,
            "original_name": "ktp.jpg",
            "mime_type": "image/jpeg",
            "size_bytes": 823123,
            "preview_url": "/files/99",
            "download_url": "/files/99/download"
        }
    }
}
```

- Error 422: `errors.file`, `errors.field_id`, `errors.form_version_id`, `errors.submission_id`, `errors.guest_token`.

### `GET /guest-files/{file}` - `files.guest.show` dan `GET /guest-files/{file}/download` - `files.guest.download`

Publik dengan middleware `signed` (URL sementara dari respons `POST /files` tamu; berlaku 24 jam). Hanya untuk file tamu (`uploaded_by=null`); file milik user login -> 404. Signature salah/kedaluwarsa -> 403.

### `GET /files/{file}` - `files.show` dan `GET /files/{file}/download` - `files.download`

Auth. Akses:

- file tanpa submission → hanya `uploaded_by`;
- file dengan submission → semua user login jika submission tidak terhapus; jika submission terhapus hanya Admin.

`show` mengembalikan file inline; `download` mengembalikan attachment dengan nama asli. Header `Cache-Control: private, no-store`. Selain akses → 403/404.

## 6. Submission, revisi, export

### `GET /submissions` — `submissions.index`

Halaman: `submissions/index`. Semua user login. Query filter:

| Param                  | Aturan                                                               |
| ---------------------- | -------------------------------------------------------------------- |
| `form_id`              | opsional; integer; harus ada                                         |
| `created_by`           | opsional; integer; harus ada di users                                |
| `date_from`, `date_to` | opsional; `YYYY-MM-DD`; inklusif Asia/Jakarta; `date_from ≤ date_to` |
| `trashed`              | opsional; `only` atau `with`; **hanya Admin** (CS mengirim → 403)    |
| `page`                 | opsional integer ≥ 1                                                 |

Default: hanya submission aktif (`deleted_at=null`), urut `submitted_at` desc, 20 per halaman. Props:

```ts
props = {
  filters: {
    form_id: number | null
    created_by: number | null
    date_from: string | null
    date_to: string | null
    trashed: 'only' | 'with' | null
  }
  formOptions: Array<{ id: number; name: string }>      // semua form yang punya submission + form published
  userOptions: Array<{ id: number; name: string }>
  chart: {
    period: { date_from: string | null; date_to: string | null; is_default: boolean }
    data: Array<{ form_id: number; form_name: string; total: number }>
    total: number
  }
  submissions: {
    data: Array<{
      id: number
      form_id: number
      form_slug: string
      form_name: string
      form_version_no: number
      created_by: { id: number; name: string }
      submitted_at: string
      current_revision_no: number
      last_edited_at: string | null
      last_edited_by: { id: number; name: string } | null
      is_deleted: boolean
      deleted_at: string | null
    }>
    meta: { current_page: number; last_page: number; per_page: number; total: number }
    links: { prev: string | null; next: string | null }
  }
}
```

Chart: agregasi jumlah submission **per form** dari seluruh baris yang cocok dengan filter aktif (bukan hanya halaman tabel), urut `total` desc lalu `form_name` asc; hanya form dengan total > 0 yang muncul. Jika `date_from` dan `date_to` keduanya kosong, `chart.period` memakai default 30 hari terakhir (Asia/Jakarta, inklusif; `is_default=true`); jika salah satu/keduanya diisi, dipakai apa adanya (`is_default=false`). Filter `form_id`, `created_by`, dan `trashed` (Admin) tetap diikuti.

### `GET /submissions/export` — `submissions.export`

Semua user login. Query: filter yang sama dengan index (`form_id`, `created_by`, `date_from`, `date_to`, `trashed` Admin-only) ditambah:

- `form_id` **wajib**.
- `format`: `xlsx` (default) atau `csv`.

Response: unduhan file `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}`. Export memakai seluruh baris terfilter (bukan hanya halaman aktif), revisi terbaru tiap submission, judul kolom field berupa **label field** (label terbaru untuk key yang sama; label ganda diberi akhiran ` (2)`, dst.; kolom merupakan union semua versi published/archived), metadata kolom: `submission_id`, `form_version_no`, `pengisi`, `submitted_at`, `current_revision_no`, `last_edited_by`, `last_edited_at` (`pengisi` = nama user pembuat untuk submission login, atau `Publik` untuk tamu tanpa login). Detail kolom dan sanitasi di `docs/03-form-schema.md` §9 dan `docs/06-acceptance.md`. Catat activity log `submission_exported` (jumlah baris, format, form_id, jumlah filter; tanpa jawaban).

Error: jika `Accept: application/json` → 422 JSON; jika request web → redirect back dengan `errors`/`flash.error` (`form_id` wajib, format tidak valid, dsb).

### `GET /submissions/{submission}` — `submissions.show`

Halaman: `submissions/show`. Semua user login; submission terhapus hanya Admin (CS → 404). Props:

```ts
props = {
  submission: {
    id: number
    form_id: number
    form_name: string
    created_by: { id: number; name: string }
    submitted_at: string
    current_revision_no: number
    last_edited_by: { id: number; name: string } | null
    last_edited_at: string | null
    deleted_at: string | null
  }
  schema: FormSchema                 // versi form submission
  answers: Record<string, unknown>   // jawaban revisi aktif (kanonik)
  files: Record<string, FileMeta>
  revisions: Array<{
    revision_no: number
    edited_by: { id: number; name: string }
    created_at: string
    change_reason: string | null
    changes: Array<{ field_id: string; label: string; before: string; after: string }>
  }>
}
```

- `revisions` urut terbaru lebih dulu. Revisi 1 `changes: []`.
- `changes` hanya berisi field yang nilainya berubah, dalam urutan schema (field yang sudah tidak ada di schema saat ini ditaruh di akhir dengan label terbaik yang tersedia). `before`/`after` adalah string tampilan siap render; nilai kosong = `""`.

### `GET /submissions/{submission}/edit` — `submissions.edit`

Halaman: `submissions/edit`. Semua user login; submission terhapus → redirect ke detail dengan `flash.error = "Submission terhapus tidak dapat diedit."` (tidak boleh mengedit sebelum restore). Props:

```ts
props = {
  submission: {
    id: number
    form_id: number
    form_name: string
    form_version_id: number
    form_version_no: number
    current_revision_no: number
    created_by: { id: number; name: string }
    submitted_at: string
  }
  schema: FormSchema
  answers: Record<string, unknown>
  files: Record<string, FileMeta>
  base_revision_no: number
}
```

### `PUT /submissions/{submission}` — `submissions.update`

Inertia. Semua user login. Submission terhapus ditolak dengan error `submission`.

Body:

```json
{ "answers": {}, "base_revision_no": 2, "change_reason": "Koreksi nama" }
```

- `base_revision_no` wajib integer; `change_reason` nullable string maks 500.
- Validasi jawaban memakai schema versi submission (aturan final yang sama dengan submit). Upload file baru memakai `POST /files` dengan `submission_id` = submission ini.
- Transaksi: kunci row submission; jika `current_revision_no != base_revision_no` → error validasi `base_revision_no` (`"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."`); buat revisi baru; update `current_revision_no`, `last_edited_by`, `last_edited_at`; activity log `submission_edited`; commit. **Tidak ada email.**
- Sukses: redirect ke `submissions.show` dengan `flash.success = "Perubahan tersimpan sebagai revisi baru."`.
- Error: redirect back dengan `errors.answers.<fieldId>` / `errors.answers` / `errors.base_revision_no` / `errors.change_reason` / `errors.submission`.

### `DELETE /submissions/{submission}` — `submissions.destroy`

Inertia. **Hanya Admin**. Soft delete; activity log `submission_deleted`; redirect ke `submissions.index` dengan `flash.success = "Submission dipindahkan ke sampah."` Sudah terhapus → redirect back `flash.info`.

### `POST /submissions/{submission}/restore` — `submissions.restore`

Inertia. **Hanya Admin**. Restore soft delete; activity log `submission_restored`; redirect back dengan `flash.success = "Submission dipulihkan."`

## 6A. Admin — kategori form

Kategori hanya untuk pengelompokan/filter; tidak membatasi akses CS. Satu form satu kategori. Hanya Admin yang dapat mengelola; tidak ada route hapus (nonaktifkan lewat update). Minimal satu kategori aktif harus tersedia.

| Method | Path                           | Name                      | Body / Props                                                                                                                                                                                                         |
| ------ | ------------------------------ | ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/admin/categories`            | `admin.categories.index`  | Halaman `admin/categories/index`; props `categories: [{id, name, sort_order, is_active, forms_count}]` urut `sort_order`, `name`, `id`; memuat aktif + nonaktif                                                      |
| POST   | `/admin/categories`            | `admin.categories.store`  | Inertia `{name (wajib, unik, maks 100), sort_order? (0–9999, default 0), is_active? (bool, default true)}`; sukses redirect back `flash.success = "Kategori dibuat."`                                                |
| PUT    | `/admin/categories/{category}` | `admin.categories.update` | Inertia `{name, sort_order, is_active}`; `name` unik mengabaikan diri sendiri; menonaktifkan kategori aktif terakhir ditolak dengan error `is_active`; sukses redirect back `flash.success = "Kategori diperbarui."` |

Seeder awal (`FormCategorySeeder`, idempotent): `Umum`, `Haji`, `Umroh`. CS/guest ditolak dari route admin.

## 6B. Admin — template form

Template menyimpan salinan **draft kerja terbaru** sebuah form (sections, fields, options, validation, visibleWhen, settings) sebagai snapshot mandiri. Hanya Admin yang dapat membuat, melihat, memakai, mengubah, dan menghapus template; CS/guest ditolak (403/redirect login). Tidak ada kategori template dan tidak ada overwrite template; untuk mengubah isi template, Admin membuat form dari template, mengedit di builder, lalu menyimpannya sebagai template baru.

| Method | Path                              | Name                         | Body / Props                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ------ | --------------------------------- | ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/admin/templates`                | `admin.templates.index`      | Halaman `admin/templates/index`; props `templates: [{id, name, description, sections_count, fields_count, updated_at}]` urut `updated_at` desc, `id` desc; `categories: [{id, name, is_active}]` untuk dialog Gunakan Template                                                                                                                                                                                                                                                                                                                  |
| POST   | `/admin/forms/{form}/template`    | `admin.forms.template.store` | Inertia `{name (wajib, unik, maks 150), description? (maks 500)}`. Menyimpan draft kerja terbaru form (`{form}` = slug) sebagai template; `created_by` = Admin. Sukses redirect ke `admin.templates.index` dengan `flash.success = "Template dibuat."`; error `name`/`description`.                                                                                                                                                                                                                                                             |
| POST   | `/admin/templates/{template}/use` | `admin.templates.use`        | Inertia `{name (wajib, maks 255), category_id? (kategori aktif; default Umum)}`. Membuat form `status=draft` dengan slug unik dari `name` dan draft v1 berisi schema template; seluruh aset yang direferensikan schema disalin ke `form_assets` milik form baru (file di `forms/{newFormId}/...`) dan semua `assetId` di-remap; `settings.header.title` diganti `name`; settings lain disalin. Aset sumber yang tidak ditemukan di-remap menjadi `null`. Sukses redirect ke `admin.forms.builder` (slug form baru); error `name`/`category_id`. |
| PUT    | `/admin/templates/{template}`     | `admin.templates.update`     | Inertia `{name (wajib, unik mengabaikan diri sendiri, maks 150), description? (maks 500)}`. Hanya mengubah nama/deskripsi; schema tidak berubah. Sukses redirect back dengan `flash.success = "Template diperbarui."`; error `name`/`description`.                                                                                                                                                                                                                                                                                              |
| DELETE | `/admin/templates/{template}`     | `admin.templates.destroy`    | Hapus permanen template. Form yang pernah dibuat dari template tidak terpengaruh. Sukses redirect back dengan `flash.success = "Template dihapus."`.                                                                                                                                                                                                                                                                                                                                                                                            |

Catatan: template tidak terikat ke form asal; mengubah form sumber atau menghapus template tidak mengubah schema form lain. `POST /admin/forms` dengan `template_id` memakai logika pembuatan form dari template yang sama.

## 6C. Admin — integrasi Google Sheets

Sinkronisasi satu arah (Almira → Google Sheets) per form, hanya Admin. Satu form dapat memiliki beberapa koneksi spreadsheet/tab. Spreadsheet milik Admin dan dibagikan ke email Google Service Account sebagai Editor. Kredensial disimpan di file JSON privat di luar webroot publik; path diatur lewat env `GOOGLE_SHEETS_SERVICE_ACCOUNT_PATH` (`config/services.php` → `google_sheets.service_account_path`), tidak di database/repo/log. Scope minimal Google Sheets API; dependency resmi `google/apiclient`. CS/guest ditolak dari route admin.

| Method | Path                                                                             | Name                               | Body / Props                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| ------ | -------------------------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| GET    | `/admin/forms/{form}/integrations/google-sheets`                                 | `admin.forms.google-sheet.edit`    | Halaman `admin/forms/google-sheet`; props `form: {id, slug, name, status}`, `integrations: Array<{id, name, spreadsheet_id, spreadsheet_url, sheet_name, is_active, export_existing, app_columns_count, last_synced_at, sync_status, sync_total, sync_processed, sync_started_at, sync_finished_at, last_error, last_error_at, updated_at}>`, `selectedConnectionId: number \| null`, `logs: Array<{id, submission_id, respondent, submitted_at, is_deleted, status, attempts, last_error, last_attempt_at, delivered_at, updated_at}>` (maks 50 log terbaru koneksi terpilih; query `?connection={id}`), `credentialsConfigured: boolean`                                                 |
| POST   | `/admin/forms/{form}/integrations/google-sheets`                                 | `admin.forms.google-sheet.store`   | Inertia `{name (wajib, maks 100), spreadsheet_id (link/ID, dinormalisasi), sheet_name (wajib, maks 100, tanpa [ ] : * ? / \\), is_active (bool), export_existing (bool, default true)}`. Kombinasi `form_id + spreadsheet_id + sheet_name` harus unik; duplikat → error `spreadsheet_id`. Jika `is_active=true`, server menguji koneksi/tab/header dan izin tulis terlebih dahulu; gagal → error `spreadsheet_id`, koneksi tidak disimpan. Jika `export_existing=true`, aktivasi langsung menjadwalkan backfill per-chunk. Sukses redirect ke halaman edit dengan `?connection={id}` dan `flash.success = "Koneksi Google Sheets disimpan."` (atau ditambah kalimat penjadwalan backfill). |
| PUT    | `/admin/forms/{form}/integrations/google-sheets/{integration}`                   | `admin.forms.google-sheet.update`  | Inertia dengan body sama seperti store. Jika link/tab berubah, state sync direset dan koneksi harus diuji ulang; spreadsheet lama tidak dihapus. Jika koneksi berubah dari nonaktif→aktif atau konfigurasi spreadsheet/tab berubah dan `export_existing=true`, backfill dijadwalkan otomatis. Sukses redirect ke halaman edit koneksi tersebut.                                                                                                                                                                                                                                                                                                                                            |
| DELETE | `/admin/forms/{form}/integrations/google-sheets/{integration}`                   | `admin.forms.google-sheet.destroy` | Inertia, tanpa body. Menghapus koneksi beserta log-nya; spreadsheet Google tidak dihapus. Sukses redirect ke halaman edit `flash.success = "Koneksi Google Sheets dihapus. Spreadsheet tidak ikut terhapus."`                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| POST   | `/admin/forms/{form}/integrations/google-sheets/test`                            | `admin.forms.google-sheet.test`    | JSON `{spreadsheet_id, sheet_name}`. Memastikan spreadsheet/tab dapat diakses (membuat tab jika belum ada), menulis header kolom aplikasi jika kosong atau memeriksa kolom `submission_id` + izin tulis jika sudah ada. Sukses 200 `{data: {ok: true, spreadsheet_id, sheet_name, sheet_id, message}}`; gagal 422 `errors.spreadsheet_id` dengan pesan aman.                                                                                                                                                                                                                                                                                                                               |
| POST   | `/admin/forms/{form}/integrations/google-sheets/{integration}/sync`              | `admin.forms.google-sheet.sync`    | Inertia, tanpa body. Hanya untuk koneksi aktif; menolak jika sync sedang berjalan. Mengatur `sync_status=queued`, `sync_total`, `sync_processed=0`, lalu mengirim `SyncFormSheetChunkJob` pertama. Job memproses per-chunk 50 submission, memperbarui progres, menulis log per submission, merekonsiliasi baris stale (submission_id tidak aktif dihapus dan log-nya menjadi `deleted`), dan selesai dengan `sync_status=completed`. Sukses redirect back `flash.success = "Sinkronisasi semua submission dijadwalkan."`                                                                                                                                                                   |
| POST   | `/admin/forms/{form}/integrations/google-sheets/{integration}/logs/{log}/resend` | `admin.forms.google-sheet.resend`  | Inertia, tanpa body. Hanya untuk koneksi aktif dan log milik koneksi tersebut. Mengatur log `pending` lalu mengirim `SyncFormSheetSubmissionJob` untuk submission tersebut. Sukses redirect back `flash.success = "Pengiriman ulang submission dijadwalkan."`                                                                                                                                                                                                                                                                                                                                                                                                                              |

Perilaku sinkronisasi:

- Event yang dikirim lewat queue: submit final baru, edit revisi, soft delete, restore (`SyncFormSheetSubmissionJob`, satu job per koneksi aktif), serta publish/archive untuk sinkronisasi header (`SyncFormSheetHeaderJob`, satu job per koneksi aktif). Draft/email tidak membuat baris. Kegagalan Google tidak pernah menggagalkan submit/edit/hapus/restore; error dicatat di `last_error`/`last_error_at`, log submission, dan activity log aman (tanpa jawaban/PII). Form archived tetap disinkronkan selama koneksi aktif.
- Baris memakai revisi terbaru; kunci baris adalah nilai kolom `submission_id` (kolom boleh dipindah, wajib ada). Submission tamu memakai pengisi `Publik`. Soft delete menghapus baris dan menandai log `deleted`; restore menambahkan kembali dan log kembali `delivered`. Default hanya submission aktif.
- Kolom metadata sama dengan export (`submission_id`, `form_version_no`, `pengisi`, `submitted_at`, `current_revision_no`, `last_edited_by`, `last_edited_at`) + kolom field union published/archived dengan formatter yang sama dengan export; field draft tidak ikut. Mapping berdasarkan nama header: kolom aplikasi boleh dipindah, kolom field yang dihapus tidak ditulis ulang, kolom field baru ditambahkan di ujung kanan sheet tanpa menggeser kolom manual, dan label field yang berubah diperbarui di kolom lamanya bila masih ada. Kolom `submission_id` yang dihapus membuat sync gagal dengan pesan jelas. Nilai ditulis dengan `valueInputOption=RAW`.
- Setiap percobaan menulis/menghapus baris memperbarui `form_sheet_sync_logs` (`pending` → `delivered`/`deleted`/`failed`, `attempts`, `last_error`, `last_attempt_at`, `delivered_at`).
- Job submission/header retry otomatis (3 percobaan); job chunk mencatat kegagalan dan menghentikan sync dengan status `failed`. Lock per koneksi mencegah job submission/header/sync semua saling menimpa.
- Email `FormSheetSyncFailedMail` dikirim ke Admin pembuat koneksi hanya saat koneksi berubah dari tidak gagal menjadi gagal (first failure); kegagalan berulang tidak mengirim email baru sampai ada sinkronisasi sukses yang membersihkan `last_error`. Email berisi nama form, nama koneksi, link spreadsheet, pesan error aman, dan link halaman integrasi.

## 7. Admin - pengguna

### `GET /admin/users` — `admin.users.index`

Halaman: `admin/users/index`. Hanya Admin.

```ts
props = {
    users: Array<{
        id: number;
        name: string;
        email: string;
        role: 'admin' | 'cs';
        is_active: boolean;
        created_at: string;
    }>,
};
```

Urut nama. Tanpa pagination.

### `POST /admin/users` — `admin.users.store`

Inertia. Hanya Admin. Body: `{ name, email, password, password_confirmation, role, is_active? }`.

- `name` wajib 1–255; `email` wajib email valid, unik (lowercase); `password` wajib confirmed + aturan `Password::defaults()` starter kit; `role` in `admin`,`cs`; `is_active` boolean default true.
- Sukses: redirect back `flash.success = "Pengguna dibuat."`; activity log `user_created`.

### `PUT /admin/users/{user}` — `admin.users.update`

Inertia. Hanya Admin. Body: `{ name, email, role, is_active, password?: string|null, password_confirmation?: string|null }`.

- `password` opsional; jika diisi wajib confirmed + aturan password.
- Proteksi: Admin tidak dapat menonaktifkan atau menurunkan role dirinya sendiri; perubahan yang membuat tidak ada Admin aktif tersisa ditolak. Error pada field `is_active` atau `role`.
- Sukses: redirect back `flash.success = "Pengguna diperbarui."`; activity log `user_updated` (+ `user_deactivated` bila berubah menjadi nonaktif).
- Tidak ada route hapus user.

## 8. Ringkasan route name

```text
home
regions.index
forms.index
forms.submissions.index
forms.fill
forms.draft.save
forms.submit

files.store
files.show
files.download
form-assets.show

admin.forms.index
admin.forms.store
admin.forms.builder
admin.forms.builder.save
admin.forms.publish
admin.forms.archive
admin.forms.preview
admin.forms.assets.store

submissions.index
submissions.export
submissions.show
submissions.edit
submissions.update
submissions.destroy
submissions.restore

admin.categories.index
admin.categories.store
admin.categories.update
admin.forms.category.update

admin.forms.template.store
admin.templates.index
admin.templates.use
admin.templates.update
admin.templates.destroy

admin.forms.google-sheet.edit
admin.forms.google-sheet.store
admin.forms.google-sheet.update
admin.forms.google-sheet.destroy
admin.forms.google-sheet.test
admin.forms.google-sheet.sync
admin.forms.google-sheet.resend

admin.users.index
admin.users.store
admin.users.update
```
