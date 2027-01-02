# 04 — Kontrak Route, Props, dan Payload

Kontrak ini adalah baseline **approved** untuk implementasi. Perubahan harus melalui orchestrator dan dicatat di `.agent/STATE.md`.

## 1. Konvensi umum

- Semua route di `routes/web.php`, middleware `web` + `auth` + middleware user aktif, kecuali route login.
- Route model binding memakai ID numerik. Daftarkan `submissions/export` sebelum `submissions/{submission}` atau batasi parameter numerik.
- Route name memakai dot; frontend boleh memakai Wayfinder (generated) atau path literal dari kontrak.
- Halaman Inertia memakai nama halaman di kontrak (mis. `forms/fill` → `resources/js/pages/forms/fill.tsx`).
- Shared props Inertia untuk semua halaman terautentikasi:

```ts
type RoleSummary = { id: number; slug: string; name: string };

type SharedProps = {
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            role: RoleSummary;
        } | null;
        permissions: string[]; // daftar key permission efektif user
        can: {
            manageForms: boolean; // forms.manage
            publishForms: boolean; // forms.publish
            manageCategories: boolean; // forms.categories.manage
            manageTemplates: boolean; // forms.templates.manage
            viewSubmissions: boolean; // submissions.view atau submissions.delete
            exportSubmissions: boolean; // submissions.export
            editSubmissions: boolean; // submissions.edit
            deleteSubmissions: boolean; // submissions.delete
            importSubmissions: boolean; // submissions.import
            manageUsers: boolean; // users.manage
            manageRoles: boolean; // roles.manage
            manageGoogleSheets: boolean; // google_sheets.manage
            manageGoogleTagManager: boolean; // google_tag_manager.manage
            manageMetaPixel: boolean; // meta_pixel.manage
            manageTelegram: boolean; // telegram.manage
            manageN8n: boolean; // n8n.manage
            manageSocialMedia: boolean; // social_media.manage
            managePayment: boolean; // payment.manage
            viewHistory: boolean; // history.view
        };
    };
    flash: {
        success: string | null;
        error: string | null;
        info: string | null;
    };
    submissionUnrecordedCount: number; // jumlah submission aktif berstatus "Belum Dicatat" (global); 0 untuk guest/tanpa akses
};
```

- RBAC berbasis database (`roles`, `permissions`, `permission_role`). Role Admin sistem selalu memiliki semua permission; role CS/Operasional/Manager dapat diubah Admin dan role kustom dapat dibuat lewat `/admin/roles`. Permission efektif dihitung dari role user dan `is_active=true`; frontend memakai `auth.can` untuk menampilkan/menyembunyikan aksi, backend menegakkan Gate/middleware `can:<permission>` dan Policy di setiap route admin/submission/file.
- Area `/admin/*` memerlukan `auth` + `can:access-admin` (salah satu permission area admin) lalu middleware permission per grup: `forms.manage`, `forms.publish`, `forms.categories.manage`, `forms.templates.manage`, `google_sheets.manage`, `google_tag_manager.manage`, `meta_pixel.manage`, `telegram.manage`, `n8n.manage`, `social_media.manage`, `payment.manage`, `users.manage`, `roles.manage`, `history.view`. Route submission memakai `submissions.view`/`submissions.delete` (`view-submissions`), `submissions.export`, `submissions.edit`, `submissions.delete`; import data memakai `submissions.import`.
- Default role: Admin (semua), CS (`submissions.view`, `submissions.export`, `submissions.edit`), Operasional (`forms.manage`, `forms.publish`, `submissions.view`, `submissions.export`, `submissions.edit`, `submissions.delete`), Manager (permission Operasional + `forms.categories.manage`, `forms.templates.manage`, `history.view`).
- Halaman `/submissions` dan `/forms/{form}/submissions` dapat diakses jika user punya `submissions.view` atau `submissions.delete`; filter `trashed` dan aksi hapus/restore khusus `submissions.delete`; edit khusus `submissions.edit`; export khusus `submissions.export`. Tombol **Import Data** di `/submissions` dan item sidebar hanya tampil jika `auth.can.importSubmissions`; halaman `/submissions/import*` khusus permission `submissions.import` (tidak memerlukan `submissions.view`).
- Status pencatatan **Belum Dicatat / Sudah Dicatat** bersifat global per submission: `submissions.recorded_at=null` berarti Belum Dicatat (default submission baru), `recorded_at` terisi + `recorded_by` berarti Sudah Dicatat. Semua user aktif dengan `submissions.view` atau `submissions.delete` dapat mengubah status lewat `PATCH /submissions/{submission}/recording`; semua user melihat status yang sama. Badge `submissionUnrecordedCount` adalah jumlah submission aktif (tidak terhapus) berstatus Belum Dicatat dan ditampilkan di menu **Semua Submission**; guest/tanpa akses menerima 0. Membuka detail/edit tidak mengubah status; edit tidak mengubah status; soft delete/restore mempertahankan status dan submission terhapus tidak dihitung di badge. Data lama saat migration dianggap Sudah Dicatat (baseline `recorded_at = submitted_at`, `recorded_by = null`). Fitur `submission_reads`/`submissions_new_since` lama sudah dihapus.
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

| Method | Path                                                       | Name                                  | Keterangan                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| ------ | ---------------------------------------------------------- | ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/`                                                        | `home`                                | Auth → redirect `/forms`; guest → redirect `/login`.                                                                                                                                                                                                                                                                                                                                                                                                 |
| —      | `/login`, `/logout`, `/forgot-password`, `/reset-password` | starter kit                           | Pertahankan alur login/logout/reset password starter kit.                                                                                                                                                                                                                                                                                                                                                                                            |
| GET    | `/invitation/{token}`                                      | `invitation.accept`                   | Publik, throttle 60/menit, `NoStoreResponse`. Halaman `auth/accept-invitation`; props `{valid, token, name, email, role_name, message}`. Token valid = `valid=true`; invalid/kedaluwarsa/diterima/user nonaktif = `valid=false` + pesan aman.                                                                                                                                                                                                        |
| POST   | `/invitation/{token}`                                      | `invitation.store`                    | Publik, throttle 10/menit. Body `{password, password_confirmation}`; `Password::defaults()` (min 8) + confirmed. Sukses set password, `password_set_at`, `email_verified_at`, `accepted_at`, log `user_invitation_accepted`, redirect `/login` dengan `flash.success`. Token kedaluwarsa/terpakai/salah atau user nonaktif → error validasi `password`.                                                                                              |
| —      | `/register`                                                | dihapus                               | Registrasi publik menghasilkan 404.                                                                                                                                                                                                                                                                                                                                                                                                                  |
| —      | settings profil/password                                   | starter kit                           | Pertahankan ubah profil & password sendiri. Hapus ability hapus akun sendiri dan verifikasi email wajib; appearance boleh dihapus.                                                                                                                                                                                                                                                                                                                   |
| GET    | `/settings/security`                                       | `security.edit`                       | Halaman `settings/security` (auth). Props `{passwordRules, twoFactor: TwoFactorState}`; `twoFactor = {enabled, method, method_label, confirmed_at, required, pending_method, pending_label, pending_totp, recovery_codes_remaining, masked_email, resend_after_seconds}`. `pending_totp = {secret, otpauth_url, qr_svg}` hanya saat aktivasi TOTP menunggu konfirmasi. Tetap dapat diakses pengguna wajib 2FA yang belum mengaktifkan.               |
| GET    | `/two-factor/challenge`                                    | `two-factor.challenge`                | Publik (tamu), `NoStoreResponse`, throttle 60/menit. Halaman `auth/two-factor-challenge`; props `{method, method_label, masked_email, resend_after_seconds, code_ttl_minutes}`. Hanya untuk sesi `two_factor_pending` (user login dengan 2FA aktif, sesi 10 menit); tidak valid → redirect `/login` + `flash.error`. Untuk metode email, bila kode belum valid server mengirim OTP login.                                                            |
| POST   | `/two-factor/challenge`                                    | `two-factor.challenge.store`          | Publik, throttle 10/menit. Body `{code}` (6 digit TOTP/OTP email atau recovery code format `XXXXX-XXXXX`, case-insensitive). Sukses login penuh + regenerate session → redirect intended/`/forms`; gagal → error validasi `code` tanpa login. TOTP memiliki perlindungan replay; OTP email sekali pakai dan maksimal 5 percobaan.                                                                                                                    |
| POST   | `/two-factor/challenge/resend`                             | `two-factor.challenge.resend`         | Publik, throttle 6/menit. Hanya metode email; cooldown 60 detik dan batas 5 kirim/jam per user; sukses redirect challenge + `flash.success`, terlalu cepat/limit → error `code`.                                                                                                                                                                                                                                                                     |
| POST   | `/settings/two-factor/setup`                               | `settings.two-factor.setup`           | Auth, JSON, throttle 30/menit, `NoStoreResponse`. Body `{method: 'totp' \| 'email', current_password?, current_code?}`. Tanpa 2FA aktif: mulai aktivasi (TOTP → `{method, secret, otpauth_url, qr_svg}`; email → kirim OTP dan `{method, masked_email, resend_after_seconds}`). Saat 2FA aktif: `current_password` + `current_code` wajib untuk ganti metode; metode aktif tetap sampai `confirm` berhasil. Metode yang sama ditolak error `method`. |
| POST   | `/settings/two-factor/confirm`                             | `settings.two-factor.confirm`         | Auth, JSON, throttle 30/menit. Body `{code}`. Mengonfirmasi setup TOTP/email, mengaktifkan metode, membuat 8 recovery code (ditampilkan sekali), log `two_factor_enabled` atau `two_factor_switched` (metadata `user_id`, `method`, `previous_method`). Error `code` bila kode salah/kedaluwarsa/tidak ada setup.                                                                                                                                    |
| DELETE | `/settings/two-factor/pending`                             | `settings.two-factor.pending.destroy` | Auth, JSON, throttle 30/menit. Membatalkan setup yang belum dikonfirmasi tanpa mengubah metode aktif.                                                                                                                                                                                                                                                                                                                                                |
| POST   | `/settings/two-factor/email-code`                          | `settings.two-factor.email-code`      | Auth, JSON, throttle 30/menit. Mengirim OTP email untuk setup email yang tertunda (`setup_email`) atau verifikasi keamanan (`verify`) bila metode aktif email. Cooldown 60 detik + batas 5/jam; respons `{masked_email, resend_after_seconds, message}`; gagal → error `code` + log `two_factor_email_failed`.                                                                                                                                       |
| POST   | `/settings/two-factor/disable`                             | `settings.two-factor.disable`         | Auth, JSON, throttle 30/menit. Body `{current_password, code}` (kode aktif atau recovery code). Menonaktifkan 2FA untuk role opsional; role Admin/Manager ditolak error `two_factor`. Log `two_factor_disabled`.                                                                                                                                                                                                                                     |
| POST   | `/settings/two-factor/recovery-codes`                      | `settings.two-factor.recovery-codes`  | Auth, JSON, throttle 30/menit. Body `{current_password, code}`; verifikasi faktor aktif lalu membuat ulang 8 recovery code (menggantikan lama), log `two_factor_recovery_regenerated`; respons `{recovery_codes}`.                                                                                                                                                                                                                                   |

Halaman login memakai halaman starter kit yang disesuaikan tanpa tautan registrasi. User nonaktif gagal login dengan pesan umum `"Akun Anda dinonaktifkan. Hubungi Admin."` dan sesi lamanya ditolak middleware. Undangan baru dikirim lewat email SMTP/queue berisi tautan `/invitation/{token}` (berlaku 72 jam, sekali pakai); token mentah tidak disimpan di DB/log dan hanya hash SHA-256 (`user_invitations.token_hash`) yang tersimpan.

**Alur login 2FA**: `POST /login` yang kredensialnya valid memakai `TwoFactorLoginResponse`. Jika user memiliki 2FA aktif, sesi login penuh belum dibuat: user di-logout sementara, session menyimpan `two_factor_pending` (10 menit), lalu redirect `/two-factor/challenge` (JSON: `{two_factor:true, method, redirect}`); metode email otomatis mengirim OTP. Jika role wajib 2FA (Admin/Manager) belum mengaktifkan 2FA, login redirect `/settings/security` dengan `flash.info = "Role Anda wajib menggunakan autentikasi dua langkah. Aktifkan sekarang."` (JSON: `{two_factor:false, setup_required:true, message, redirect}`). Middleware `EnsureTwoFactorIsConfigured` juga mengalihkan semua request halaman pengguna wajib yang belum aktivasi ke `/settings/security` (JSON 403 `{message, setup_required:true, redirect}`), kecuali logout, halaman/endpoint `/settings/two-factor/*`, `user-password.update`, dan konfirmasi password. Secret TOTP, kode email, recovery code, dan hash tidak pernah dikirim ke log/activity metadata.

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

## 4. Admin - form dan builder

Akses route di bagian ini serta 6A-6G mengikuti permission (`forms.manage`, `forms.publish`, `forms.categories.manage`, `forms.templates.manage`, `google_sheets.manage`, `google_tag_manager.manage`, `meta_pixel.manage`, `telegram.manage`, `n8n.manage`); secara default role Admin memiliki semuanya, Operasional memiliki `forms.manage` + `forms.publish`, Manager memiliki keduanya ditambah `forms.categories.manage` + `forms.templates.manage`.

Catatan: parameter route `{form}` pada semua endpoint form adalah **slug** form (contoh `form-request-private`), bukan ID numerik. Slug dibuat dari `name` saat form dibuat dan unik. Halaman isi form publik memakai URL kanonik root-level `GET /{form}`; endpoint aksi/internal tetap di `/forms/{form}/...` (`/forms/{form}/submit`, `/forms/{form}/draft`, `/forms/{form}/submissions`) dan daftar form internal tetap `/forms`.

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

### `POST /admin/forms` - `admin.forms.store`

Inertia. Body: `{ name: string, category_id?: number, template_id?: number|null }` (`name` wajib 1–255; `category_id` opsional, default kategori aktif bernama `Umum`; jika dikirim harus kategori aktif; `template_id` opsional, jika dikirim harus ada di `form_templates`). Hanya Admin.

- Tanpa `template_id`: membuat form `status=draft` dengan slug unik dari `name` (`Str::slug`, fallback `form`, akhiran `-2`, `-3`, dst bila duplikat; bila slug bentrok dengan segmen root reserved seperti `login`/`admin`/`forms`/`settings`, dasar slug mendapat akhiran `-form` sebelum penomoran duplikat), versi draft v1 dengan schema default: satu section kosong berjudul `"Bagian 1"`, `header.title = name`, settings default lain sesuai `docs/03-form-schema.md`.
- Dengan `template_id`: membuat form `status=draft` dengan slug unik dari `name` dan versi draft v1 yang schema-nya disalin dari template (lihat `POST /admin/templates/{template}/use`).
  Sukses: redirect ke `admin.forms.builder` (memakai slug). Error: `errors.name`, `errors.category_id`, `errors.template_id`.

### Buat form dari import data (wizard) - permission `forms.manage`

Dialog **Buat Form Baru** di `/admin/forms` memiliki pilihan **Buat Form dari Import** menuju wizard. Semua route berada di area admin (`auth` + `can:access-admin`) dan middleware `can:forms.manage`. Aksi `publish_import` pada simpan akhir juga mewajibkan `forms.publish` dan `submissions.import` (jika tidak dimiliki → 403); aksi `draft` cukup `forms.manage`.

| Method | Path                          | Name                         | Keterangan                                                                                                                                                                                                                                                                                                                                                                                 |
| ------ | ----------------------------- | ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| GET    | `/admin/forms/import`         | `admin.forms.import.index`   | Halaman `admin/forms/import` langkah 1 (upload). Props `{wizard: null, categories: Array<{id,name,is_active}>, default_category_id: number                                                                                                                                                                                                                                                 | null, allowed_field_types: string[]}`; `categories` hanya kategori aktif. |
| POST   | `/admin/forms/import/analyze` | `admin.forms.import.analyze` | Multipart `{file}` CSV/TXT/XLSX maks 10 MB. File disimpan sementara privat di disk `imports` (`form-wizard/{uuid}.{ext}` + metadata `form-wizard/{uuid}.json`), dianalisis parser yang sama dengan Import Data. Gagal validasi → redirect back `errors.file` + file dihapus. Sukses → redirect `admin.forms.import.review` + `flash.success`. File sementara >24 jam dibersihkan otomatis. |
| GET    | `/admin/forms/import/{token}` | `admin.forms.import.review`  | Halaman `admin/forms/import` langkah 2 (konfirmasi). `{token}` UUID file sementara; token/file hilang/kedaluwarsa → redirect `admin.forms.import.index` + `flash.error`. Props di bawah.                                                                                                                                                                                                   |
| POST   | `/admin/forms/import/{token}` | `admin.forms.import.store`   | Body `{name, category_id?: number                                                                                                                                                                                                                                                                                                                                                          | null, action: 'draft'                                                     | 'publish_import', fields: Array<{source_key, include?: boolean, label, type, required?: boolean}>}`. Validasi request: `name`wajib 1–255,`category_id`nullable kategori aktif,`fields`1–200,`label`1–200,`type`salah satu`text | textarea | email | phone | number | currency | stepper | date_parts`, `required`/`include`boolean. Error validasi`fields`, `fields.<i>.label/type/source_key`, `wizard`. |

Props review (`wizard`):

```ts
wizard = {
    token: string
    original_name: string
    source_mode: 'columns' | 'pairs'
    total_rows: number
    default_name: string // dari nama file (buang ekstensi, akhiran "(n)", ambil segmen setelah " - " terakhir)
    proposed_fields: Array<{
        source_key: string
        source_label: string
        source_kind: string
        default_label: string // label di-trim/maks 200 karakter
        suggested_type: string
        preview_value: string // contoh nilai terisi pertama dari 5 baris pratinjau
    }>
    excluded_columns: Array<{ source_key: string; source_label: string; target_label: string }>
    preview_rows: Array<{ row_number: number; values: Record<string, string> }>
}
```

Aturan wizard:

- **Kolom dikecualikan dari field**: kolom metadata mode pasangan (`kind=metadata`: `Waktu`, `Status`, `URL`, `CS - Nama`, `CS - Telepon`, dst.) dan pada mode kolom header yang cocok alias khusus (`Status`/`URL`/`CS *` diabaikan; `Waktu`/tanggal → Tanggal Submit Lama; `ID`/`ID Submission Lama` → ID Submission Lama; hanya special target pertama yang dipakai). Kolom ini tampil di `excluded_columns`, bukan `proposed_fields`. Jika tidak ada calon field sama sekali, analisis file ditolak `errors.file`.
- **Tebakan tipe otomatis** dari label (case/punctuation-insensitive): mengandung email → `email`; whatsapp/wa/telepon/telp/phone/handphone/hp/mobile → `phone`; tanggal/tgl/lahir/birth/date → `date_parts`; nominal/gaji/salary/currency/harga/biaya/tarif/rupiah → `currency`; umur/usia/jumlah/quantity/qty → `number`; ceritakan/alasan/kenapa/mengapa/karya/deskripsi/penjelasan/catatan/pesan/komentar/pengalaman/motivasi/kelebihan/kekurangan/harapan/kritik/saran → `textarea`; selain itu `text`. Tipe dapat diubah manual ke `allowed_field_types` (tipe select/radio/region/file upload diatur lanjut di builder).
- **Pembuatan schema**: field diproses sesuai urutan input yang `include=true` (default `true` bila `include` tidak dikirim); ID field `fld_<slug label>` unik format `^fld_[a-z0-9_]{4,48}$`, key unik format `^[a-z][a-z0-9_]{0,63}$`; label/tipe/required dari input; width 12; validasi default (`text` 0–255, `textarea` 0–5000, `currency` 0–999999999999, `stepper` 0–9999); section pertama `Bagian 1`; settings default dengan `header.title = name`.
- **Aksi `draft`**: membuat form draft + draft v1 berisi schema di atas (activity log `form_created`), menghapus file sementara, redirect `admin.forms.builder` + `flash.success`. Tidak membuat SubmissionImport.
- **Aksi `publish_import`**: dalam satu transaksi membuat form draft, menyimpan schema, publish (validasi publish lengkap; activity log `form_created` + `form_published`, draft kerja v2 otomatis), menyalin file sementara ke file final `imports/{uuid}.{ext}`, membuat `SubmissionImport` status `uploaded` dengan `form_version_id` versi published, `source_columns`, `total_rows`, `mapping` terisi otomatis (kolom terpilih → field ID baru; kolom metadata → `__old_id`/`__submitted_at`/`__ignore`; kolom tidak dipilih → `__ignore`) tervalidasi, lalu menghapus file sementara dan redirect `submissions.import.mapping` + `flash.success`. Import belum dijalankan sampai admin menekan **Mulai Import** di halaman mapping. Jika publish/mapping gagal, transaksi rollback dan file final dihapus; file sementara tetap untuk perbaikan.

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
  history?: ActivityHistoryItem[] // hanya dikirim jika viewer punya history.view
}
```

- `history` berisi maksimal 50 aktivitas terbaru dengan `subject_type` form (mis. `form_created`, `form_draft_saved`, `form_category_changed`, `form_asset_uploaded`, `form_published`, `form_archived`). Prop tidak ada untuk viewer tanpa `history.view`.
- Simpan draft mencatat `form_draft_saved`; publish/arsip memakai log existing; kategori berubah mencatat `form_category_changed` hanya jika kategori berubah.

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

### `DELETE /admin/forms/{form}` — `admin.forms.destroy`

Inertia. Permission: `forms.manage` (CS/guest ditolak 403/redirect login). Body: `{ "confirmation_name": string }`; wajib diisi dan sama dengan nama form (setelah trim).

- Berlaku untuk **semua form dalam status apa pun** (`draft`, `published`, `archived`) dan **boleh memiliki submission/responden**; tidak perlu diarsipkan terlebih dahulu. Nama konfirmasi kosong/salah ditolak dengan `errors.confirmation_name` (pesan `"Ketik nama form untuk konfirmasi penghapusan."` / `"Nama form yang diketik tidak sesuai."`); guest/CS ditolak (redirect login/403).
- Penghapusan permanen dalam transaksi: form, seluruh `form_versions` (termasuk published/archived), `submission_drafts`, `form_assets`, seluruh `submissions` (aktif maupun soft-deleted) beserta `submission_revisions`, `telegram_notification_logs`, `form_sheet_sync_logs`, `files` (file draft maupun file submission), integrasi Google Sheets, serta `submission_imports`/`submission_import_errors` ikut terhapus (hard delete/cascade); file fisik aset, file upload, dan file import privat dihapus setelah commit. Log aktivitas lama dan `form_deleted` (metadata aman `form_id`, `form_name`, `form_slug`) tetap tersimpan; ringkasan riwayat `Form "<nama>" dihapus permanen.`.
- Sukses: redirect ke `admin.forms.index` dengan `flash.success = "Form dihapus permanen."`.

### `GET /admin/forms/{form}/preview` - `admin.forms.preview`

Halaman: `admin/forms/preview`. Hanya Admin. Memakai versi draft kerja yang tersimpan (bukan state lokal yang belum disimpan). Props:

```ts
props = {
  form: { id: number; slug: string; name: string }
  version: { id: number; version_no: number; status: 'draft'; schema: FormSchema }
  assets: Array<{ id: number; url: string; name: string; mime_type: string; size_bytes: number }>
  paymentInfo: PaymentInfo
  preview: true
}
```

Preview tidak membuat draft/submission, tidak mengirim email, dan menonaktifkan upload file (tampilkan keterangan bahwa upload hanya tersedia saat mengisi form). Blok `payment_info` memakai `paymentInfo` global dan menampilkan placeholder di mode preview bila rekening dan panduan kosong.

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
        slug: string; // dipakai untuk URL publik /{slug} dan halaman Respons /forms/{slug}/submissions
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
            is_recorded: boolean; // true = Sudah Dicatat, false = Belum Dicatat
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
- `submissions.data[].is_recorded` mengikuti status pencatatan global yang sama dengan `/submissions` (`recorded_at !== null`); bukan per-user.

### `GET /{form}` - `forms.fill`

Halaman: `forms/fill`. **Publik (tanpa login)** — dapat diisi jamaah maupun CS. URL publik kanonik root-level `/{form}` (contoh `https://daftar.almiratravel.co.id/lamaran-kerja`), sama untuk pengunjung tamu maupun user login. Form harus `published`; draft/arsip/tidak ada → 404. URL lama `/forms/{form}` dan `/forms/{form}/fill` diarahkan permanen (301) ke `/{form}` dengan query string dipertahankan (`?embed=1`, `?submitted=1`, dst) sehingga link dan snippet Embed lama tetap berjalan. Route `GET /{form}` memakai pola slug yang mengecualikan segmen root reserved (`Form::RESERVED_SLUGS`) dan didaftarkan setelah route statis sehingga `/login`, `/admin`, `/settings`, `/forms`, `/submissions`, `/embed`, `/files`, `/form-assets`, `/regions`, `/guest-files`, `/up`, dll. tidak tertutup. Halaman memakai `noindex, nofollow` dan rate limit per IP. Props:

```ts
props = {
  form: { id: number; slug: string; name: string }
  version: { id: number; version_no: number; schema: FormSchema } // published terbaru
  draft: { answers: Record<string, unknown>; updated_at: string } | null
  files: Record<string, FileMeta>   // hanya file draft user login; {} untuk tamu
  upgradeNotice: string | null      // terisi jika draft dimigrasikan ke versi baru
  submitted: boolean                // true saat ?submitted=1 (halaman sukses)
  socialLinks: SocialLink[]         // tautan sosial media global aktif; [] di mode embed atau bila tidak ada platform terisi
  paymentInfo: PaymentInfo          // rekening dan panduan pembayaran global; selalu dikirim (termasuk mode embed)
  gtm: {                            // null jika GTM form nonaktif/tidak valid atau user login (bukan tamu)
    enabled: boolean
    container_id: string            // format GTM-XXXXXXX
    page_view: GtmEventPayload | null      // Almira.FormPageView; null di halaman sukses
    submitted_event: GtmEventPayload | null // Almira.FormSubmitted; hanya sekali dari flash sesi
  } | null
  metaPixel: {                      // null jika Meta Pixel form nonaktif/tidak valid atau user login (bukan tamu)
    enabled: boolean
    pixel_id: string                // hanya angka 10-20 digit
    submit_event: string            // event submit terpilih: Almira.FormSubmitted (custom) atau event standar Meta (Opsi B, selain PageView)
    page_view: boolean              // true hanya di halaman form normal; false di halaman sukses
    submitted_event: MetaPixelSubmittedEvent | null // Almira.FormSubmitted; hanya sekali dari flash sesi
  } | null
  embed: {                          // null di halaman standalone; objek di mode embed (?embed=1)
    submitted_event: EmbedSubmittedEvent | null // Almira.FormSubmitted; sekali dari flash sesi (iframe tidak memuat tracking)
    meta_submit_event: string       // event Meta Pixel terpilih untuk snippet Embed di landing page
  } | null
}

type SocialLink = { platform: 'instagram' | 'tiktok' | 'facebook' | 'youtube' | 'linkedin'; label: string; url: string }
type PaymentAccount = { bank: string; branch: string | null; currency: 'IDR' | 'USD' | null; account_number: string; account_holder: string }
type PaymentInfo = { accounts: PaymentAccount[]; guide: string | null }
type EmbedSubmittedEvent = MetaPixelSubmittedEvent

type MetaPixelSubmittedEvent = {
  event: 'Almira.FormSubmitted'
  event_id: string                  // UUID untuk eventID/dedup
  form_id: number
  form_slug: string
  form_name: string
}

type GtmEventPayload = {
  event: 'Almira.FormPageView' | 'Almira.FormSubmitted'
  event_id: string                  // UUID untuk dedup
  form_id: number
  form_slug: string
  form_name: string
  page_url: string                  // URL publik tanpa query string
}
```

- Jika draft ada pada versi published lama, backend memigrasikannya sesuai `docs/03-form-schema.md` §8 sebelum mengembalikan props dan menyimpan hasil migrasi.
- Frontend menyimpan `draft.updated_at` untuk ditampilkan; tidak ada optimistic lock pada draft (satu draft hanya bisa diubah pemiliknya).
- Response halaman memakai header `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` dan `Pragma: no-cache` (middleware `NoStoreResponse`) agar reload/back tidak menampilkan form basi.
- Frontend melakukan autosave draft (debounce ±1,2 detik) + backup `localStorage` per user+form; jawaban yang belum tersimpan dipulihkan saat reload/back. Idempotency key submit disimpan di `sessionStorage` per tab sampai submit sukses.

- Tamu (tanpa login) tidak memakai draft server: `draft=null`, `files={}`, `upgradeNotice=null`; isian disimpan di `localStorage` browser (termasuk `guest_token` acak per form). User login tetap memakai draft server.
- Halaman publik tidak menambah field metadata otomatis; identitas pengisi (mis. nama/No. WhatsApp) dibuat manual oleh Admin sebagai field form biasa. Halaman publik memakai honeypot anti-bot serta `noindex, nofollow`.
- Tamu yang berhasil submit diarahkan ke `/{slug}?submitted=1` (halaman sukses); user login tetap ke `submissions.show`.
- **Informasi pembayaran global (`paymentInfo`)**: berasal dari `payment_settings` dan selalu dikirim di halaman form (standalone, embed, preview, dan edit submission) dalam bentuk `{accounts, guide}`. Blok presentasi `payment_info` dirender sebagai kartu rekening (bank + cabang + mata uang, nomor rekening dengan tombol salin, nama pemilik) dan accordion **Panduan Pembayaran** bila `guide` terisi. Bila `accounts` kosong dan `guide` null, blok disembunyikan di halaman publik (termasuk embed); di preview/builder ditampilkan placeholder. Blok ini bukan field answerable sehingga tidak masuk jawaban/revisi/export/import/conditional logic dan perubahannya tidak memerlukan publish ulang.
- **Sosial media global (`socialLinks`)**: tautan berasal dari `social_media_settings` (urutan Instagram, TikTok, Facebook, YouTube, LinkedIn; hanya platform yang URL-nya terisi). Ditampilkan di sisi kanan footer form (bar footer `settings.footer`, teks footer tetap di tengah dan ikon di pojok kanan memakai grid 3 kolom, warna latar dan warna teks kontras footer) pada halaman form mandiri, serta sebagai bar footer yang sama di layar sukses standalone setelah submit; seluruh tautan memakai `target="_blank"` + `rel="noopener noreferrer"`. Bila teks footer kosong tetapi ada URL aktif, footer tetap dirender dengan ikon di kanan; bila semua URL kosong ikon tidak dirender dan footer form tetap tampil seperti biasa. Di mode embed (`?embed=1`) `socialLinks` selalu `[]` sehingga ikon/bar sosial media tidak dirender. Perubahan pengaturan berlaku langsung untuk semua form tanpa publish ulang dan tidak tersimpan di schema/versi.
- **Pengalihan tombol Kirim (`settings.submitRedirectEnabled` / `settings.submitRedirectUrl`)**: link statis diatur Admin (mis. `https://wa.me/628123456789?text=Halo%20saya`, hanya `https://` valid maks 2048, tanpa placeholder jawaban). Jika aktif, setelah submit sukses link dibuka di **tab baru** untuk semua pengisi (tamu, user login, maupun mode embed); tab form asal tetap menampilkan halaman sukses/detail submission sehingga event GTM/Meta Pixel dan halaman sukses tidak hilang. Frontend membuka tab kosong secara sinkron saat tombol konfirmasi Kirim diklik lalu mengarahkannya ke link setelah server sukses (menghindari popup blocker); bila tab diblokir, halaman sukses standalone/embed menampilkan tombol **Buka Tautan**. Reload halaman sukses tidak membuka tab baru otomatis. Validasi publish menolak `submitRedirectEnabled=true` tanpa URL `https://` valid; URL tidak pernah dijalankan jika bukan `https://`.
- **Google Tag Manager**: hanya untuk form `published` dengan `gtm_enabled=true` dan `gtm_container_id` valid, serta **hanya untuk pengunjung tamu (tanpa login)**. Snippet resmi GTM (`<script>` di `<head>` + `<noscript>` di awal `<body>`) dirender server-side dari prop `gtm` dan tidak pernah dimuat di builder, preview, daftar form internal, submission internal, login, atau untuk user yang login. Event `Almira.FormPageView` dipush ke `dataLayer` sekali saat halaman form normal terbuka (bukan pada `?submitted=1`); `Almira.FormSubmitted` hanya disimpan sebagai flash sesi saat `SubmissionService::submit` mengembalikan `status=created` untuk tamu dan GTM aktif, lalu dikonsumsi sekali oleh `GET /{slug}?submitted=1`. Event tidak dikirim saat validasi gagal, retry idempotent (`existing`), reload halaman sukses, atau submit/edit oleh user login. Payload hanya `event`, `event_id`, `form_id`, `form_slug`, `form_name`, `page_url` (tanpa jawaban/PII). Halaman sukses tetap memuat container GTM agar event submitted dapat diproses.
- **Meta Pixel**: aturan pemuatan sama seperti GTM (form `published`, `meta_pixel_enabled=true`, `meta_pixel_id` valid `^[0-9]{10,20}$`, hanya tamu; null untuk user login). Base code resmi Meta Pixel (`connect.facebook.net/en_US/fbevents.js`) dirender server-side di `<head>` dengan `fbq('init', PIXEL_ID)` saja; `<noscript>` image PageView dan `fbq('track', 'PageView')` hanya dipicu di halaman form normal (bukan `?submitted=1`). Event submit yang dipanggil mengikuti pilihan `meta_pixel_submit_event` per form: default custom `Almira.FormSubmitted` via `fbq('trackCustom', 'Almira.FormSubmitted', {form_id, form_slug, form_name}, {eventID: event_id})`, atau event standar Meta via `fbq('track', submit_event, {form_id, form_slug, form_name}, {eventID: event_id})` (Opsi B: `ViewContent`, `AddToCart`, `InitiateCheckout`, `AddCustomerInfo`, `AddPaymentInfo`, `Purchase`, `AddToWishlist`, `Lead`, `CompleteRegistration`, `Contact`, `CustomizeProduct`, `Donate`, `FindLocation`, `Schedule`, `Search`, `StartTrial`, `Subscribe`). Event dikirim sekali dari flash sesi saat submission tamu baru (`status=created`) berhasil; tidak dikirim saat validasi gagal, retry idempotent, reload halaman sukses, edit, atau submit user login. Payload non-PII tanpa jawaban/nama/email/HP/file. GTM dan Meta Pixel boleh aktif bersamaan; halaman sukses tetap memuat base code Pixel untuk memproses event submit tanpa PageView tambahan. `PageView` tetap dikirim terpisah saat halaman normal dibuka (tidak dapat dipilih sebagai event submit).
- **Mode embed (`?embed=1`)**: untuk form `published`. Halaman selalu diperlakukan sebagai tamu (mengabaikan sesi login staf), `draft=null`, `files={}`, `upgradeNotice=null`, `gtm=null`, dan `metaPixel=null` sehingga iframe tidak memuat GTM/Meta Pixel. Route `GET /{form}` mengirim header `Content-Security-Policy: frame-ancestors 'self' https://almiratravel.co.id https://*.almiratravel.co.id https://umrohalmiratravel.com https://*.umrohalmiratravel.com`; nginx tidak mengirim `X-Frame-Options` untuk path root slug form `/{slug}` maupun path lama `/forms/{slug}` (agar redirect 301 lama tetap dapat di-frame), sementara halaman internal/login/daftar `/forms`, `/admin`, `/settings`, dll. tetap `SAMEORIGIN` (regex nginx mengecualikan segmen root reserved). Snippet Embed yang disalin dari `/admin/forms` memakai `{origin}/{slug}?embed=1`. Submit/upload di mode embed (termasuk lintas domain allowlist) memakai endpoint stateless `POST /embed/forms/{form}/submit` dan `POST /embed/files` (tanpa cookie sesi/CSRF, selalu tamu, respons JSON, tanpa redirect/flash); `/forms/{form}/submit` + `/files` dengan `embed=true` tetap ada untuk kompatibilitas. Di mode embed, frontend tidak memicu `PageView`/`Almira.FormPageView`; setelah submit tamu baru (`status=created`) berhasil, server menyimpan flash `embed_submitted_event` (`event: 'Almira.FormSubmitted'`, `event_id` UUID, `form_id`, `form_slug`, `form_name`) yang dikonsumsi sekali oleh redirect `?submitted=1&embed=1` menjadi props `embed.submitted_event` (reload/validasi gagal/retry idempotent tidak membawa event). Frontend mengirim pesan ke halaman induk via `postMessage` (target `*`, tanpa jawaban/PII):
    - `{ source: 'almira-form', type: 'resize', height: number }` setiap tinggi konten berubah;
    - `{ source: 'almira-form', type: 'submitted', event: 'Almira.FormSubmitted', event_id, form_id, form_slug, form_name, meta_event, meta_custom: boolean }` sekali per `event_id` (`meta_event` = event submit terpilih dari props `embed.meta_submit_event`; `meta_custom` true hanya untuk `Almira.FormSubmitted`);
    - `{ source: 'almira-form', type: 'request-parent-url' }` diminta anak saat mount; parent membalas `{ source: 'almira-form-parent', type: 'page-url', url: window.location.href }` (snippet juga mengirim saat iframe load) agar submit embed menyimpan URL halaman landing sebagai `submitter_page_url`;
    - parent boleh mengirim `{ source: 'almira-form-parent', type: 'request-height' }`; child hanya merespons dengan mengirim ulang pesan `resize` (tanpa data sensitif).
      Snippet embed di `/admin/forms` meneruskan event `submitted` ke `dataLayer` WordPress dengan `event: 'Almira.FormSubmitted'` (plus `meta_event`; GTM trigger tetap stabil) dan memanggil Meta Pixel landing page sesuai pilihan: `fbq('trackCustom', meta_event, {...}, {eventID})` bila custom, atau `fbq('track', meta_event, {...}, {eventID})` bila event standar (bila `fbq` tersedia di halaman). Karena `meta_event` dibawa lewat `postMessage`, perubahan pilihan event pada form otomatis berlaku pada snippet Embed versi terbaru yang sudah terpasang.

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
    "embed": false,
    "page_url": "https://www.umrohalmiratravel.com/form-pendaftaran-haji-plus-2026/",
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
- Tamu yang sukses diarahkan ke `/{slug}?submitted=1` dengan `flash.success`; submission tamu memiliki `created_by=null`, `edited_by=null` di revisi 1, dan tidak mengirim email konfirmasi. Key idempotency milik tamu dicek bersama `guest_token`.
- `page_url` opsional (tidak wajib); frontend mengirim URL halaman saat submit (standalone: URL halaman form; embed: URL landing page induk dari snippet WordPress). Server menormalkan/menyimpan `submissions.submitter_ip` (dari koneksi), `submitter_user_agent` (dari header User-Agent, maks 512), dan `submitter_page_url` (hanya URL `http`/`https` valid maks 2048; selain itu `null`) untuk semua submission baru (`status=created`, tamu maupun user login). Field tidak valid diabaikan tanpa menggagalkan submit; retry idempotent/edit tidak menimpa; data lama `null`; nilai tidak masuk metadata activity log maupun export.
- `embed` opsional boolean. Jika `true`, request selalu diperlakukan sebagai tamu walaupun ada sesi login, `guest_token` wajib UUID, submit sukses tamu diarahkan ke `/{slug}?submitted=1&embed=1`, dan saat `status=created` hanya flash `embed_submitted_event` (bukan event GTM/Meta Pixel stand-alone). Tanpa `embed`, perilaku tamu/user login tidak berubah.
- Transaksi: kunci draft user (jika ada) -> buat `submissions` + `submission_revisions` revisi 1 (`created_by`/`edited_by` = user atau `null`) -> ikat file -> hapus draft -> activity log -> commit -> email hanya untuk user login.

### `POST /files` - `files.store`

JSON multipart. User login atau tamu (publik).

| Field             | Aturan                                                                                                                                |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `file`            | Wajib; file; ukuran ≤ 4.194.304 byte; MIME harus termasuk `accept` field                                                              |
| `field_id`        | Wajib; harus field `file_upload` di `form_version_id`                                                                                 |
| `form_version_id` | Wajib; versi form yang ada (published/archived untuk edit; published untuk draft)                                                     |
| `submission_id`   | Opsional; hanya untuk user login saat edit submission aktif; tamu ditolak jika mengirim field ini                                     |
| `guest_token`     | Wajib UUID untuk tamu; opsional/diabaikan untuk user login; mengikat file draft ke browser tamu                                       |
| `embed`           | Opsional boolean; jika `true`, request selalu diperlakukan sebagai tamu (guest_token wajib; `submission_id` ditolak) walau user login |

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

- Error 422: `errors.file`, `errors.field_id`, `errors.form_version_id`, `errors.submission_id`, `errors.guest_token`, `errors.embed`.

### `POST /embed/forms/{form}/submit` - `forms.embed.submit`

JSON stateless untuk submit iframe embed (termasuk lintas domain allowlist). Dikecualikan dari CSRF dan tidak bergantung pada cookie sesi; selalu diperlakukan tamu (mengabaikan login). Body sama dengan `POST /forms/{form}/submit` (`answers`, `idempotency_key` UUID, `guest_token` wajib UUID, `website` honeypot, `page_url` opsional; `embed` opsional). Sukses 200 `{ "data": { "status": "created"|"existing", "submission_id": number, "submitted_event": { event, event_id, form_id, form_slug, form_name } | null } }` — `submitted_event` hanya saat `created`. Error validasi 422 JSON `{message, errors}`; throttle per IP; menyimpan Info Pengiriman, email/sheet/Telegram sesuai aturan submission biasa, tanpa redirect/flash sesi. Frontend embed memakai endpoint ini.

### `POST /embed/files` - `files.embed.store`

JSON multipart stateless untuk upload file iframe embed. Dikecualikan dari CSRF; selalu tamu: `guest_token` wajib UUID, `submission_id` ditolak; validasi field/versi/MIME/ukuran sama dengan `POST /files`. Sukses 201 `{ data: { file: FileMeta dengan signed URL guest } }`; error 422 JSON `errors.file`/`errors.field_id`/`errors.form_version_id`/`errors.guest_token`/`errors.submission_id`.

### `GET /guest-files/{file}` - `files.guest.show` dan `GET /guest-files/{file}/download` - `files.guest.download`

Publik dengan middleware `signed` (URL sementara dari respons `POST /files` tamu; berlaku 24 jam). Hanya untuk file tamu (`uploaded_by=null`); file milik user login -> 404. Signature salah/kedaluwarsa -> 403.

### `GET /files/{file}` - `files.show` dan `GET /files/{file}/download` - `files.download`

Auth. Akses:

- file tanpa submission → hanya `uploaded_by`;
- file dengan submission → semua user login jika submission tidak terhapus; jika submission terhapus hanya Admin.

`show` mengembalikan file inline; `download` mengembalikan attachment dengan nama asli. Header `Cache-Control: private, no-store`. Selain akses → 403/404.

## 6. Submission, revisi, export

Akses route submission mengikuti permission: lihat daftar/detail (`submissions.view` atau `submissions.delete`), export (`submissions.export`), edit (`submissions.edit`), hapus/restore/filter `trashed` (`submissions.delete`). Teks "Admin" di bawah merujuk default role yang memiliki permission tersebut; role kustom dapat diberikan permission yang sama.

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
      is_recorded: boolean // true = Sudah Dicatat, false = Belum Dicatat (lihat konvensi umum)
    }>
    meta: { current_page: number; last_page: number; per_page: number; total: number }
    links: { prev: string | null; next: string | null }
  }
}
```

Chart: agregasi jumlah submission **per form** dari seluruh baris yang cocok dengan filter aktif (bukan hanya halaman tabel), urut `total` desc lalu `form_name` asc; hanya form dengan total > 0 yang muncul. Jika `date_from` dan `date_to` keduanya kosong, `chart.period` memakai default 30 hari terakhir (Asia/Jakarta, inklusif; `is_default=true`); jika salah satu/keduanya diisi, dipakai apa adanya (`is_default=false`). Filter `form_id`, `created_by`, dan `trashed` (Admin) tetap diikuti.

Status pencatatan: `is_recorded=false` berarti **Belum Dicatat** dan `is_recorded=true` berarti **Sudah Dicatat**, berlaku global untuk semua user. Badge `submissionUnrecordedCount` adalah jumlah submission aktif yang belum dicatat (sama untuk semua user berizin); membuka detail/edit tidak mengubah status. Perubahan status dilakukan manual lewat `PATCH /submissions/{submission}/recording` dari halaman detail.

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
    recorded_at: string | null   // null = Belum Dicatat
    recorded_by: { id: number; name: string } | null
    submitter_ip: string | null          // Info Pengiriman: IP submitter (null untuk data lama)
    submitter_user_agent: string | null  // Info Pengiriman: User-Agent (maks 512)
    submitter_page_url: string | null    // Info Pengiriman: URL halaman landing/form saat submit
  }
  schema: FormSchema                 // versi form submission
  answers: Record<string, unknown>   // jawaban revisi aktif (kanonik)
  files: Record<string, FileMeta>
  regionNames: Record<string, Record<string, string>> // level => (kode wilayah => nama) untuk jawaban region_select revisi aktif; level tanpa kode ditemukan tidak disertakan, `{}` bila tidak ada field wilayah
  revisions: Array<{
    revision_no: number
    edited_by: { id: number; name: string }
    created_at: string
    change_reason: string | null
    changes: Array<{ field_id: string; label: string; before: string; after: string }>
  }>
  history?: ActivityHistoryItem[] // hanya dikirim jika viewer punya history.view
}
```

- `revisions` urut terbaru lebih dulu. Revisi 1 `changes: []`.
- `regionNames` di-resolve server dari master wilayah untuk kode pada jawaban revisi aktif (level `province`/`regency`/`district`/`village`); halaman detail menampilkan nama wilayah sebagai nilai utama dan kode sebagai teks sekunder, dengan fallback kode + keterangan `(kode wilayah)` bila kode tidak ditemukan di master.
- `history` berisi maksimal 50 aktivitas terbaru dengan `subject_type` submission (mis. `submission_submitted`, `submission_edited`, `submission_recorded`, `submission_unrecorded`, `submission_deleted`, `submission_restored`, `email_queued`, `email_failed`, `form_sheet_synced`); tidak pernah memuat jawaban, file, IP, atau PII di summary.
- `changes` hanya berisi field yang nilainya berubah, dalam urutan schema (field yang sudah tidak ada di schema saat ini ditaruh di akhir dengan label terbaik yang tersedia). `before`/`after` adalah string tampilan siap render; nilai kosong = `""`.
- Membuka halaman detail tidak mengubah status pencatatan; status hanya berubah lewat `PATCH /submissions/{submission}/recording`.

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
  paymentInfo: PaymentInfo
  base_revision_no: number
}
```

- Membuka halaman edit tidak mengubah status pencatatan dan halaman edit tidak menampilkan kontrol status.

### `PUT /submissions/{submission}` — `submissions.update`

Inertia. Semua user login. Submission terhapus ditolak dengan error `submission`.

Body:

```json
{ "answers": {}, "base_revision_no": 2, "change_reason": "Koreksi nama" }
```

- `base_revision_no` wajib integer; `change_reason` nullable string maks 500.
- Validasi jawaban memakai schema versi submission (aturan final yang sama dengan submit). Upload file baru memakai `POST /files` dengan `submission_id` = submission ini.
- Transaksi: kunci row submission; jika `current_revision_no != base_revision_no` → error validasi `base_revision_no` (`"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."`); buat revisi baru; update `current_revision_no`, `last_edited_by`, `last_edited_at`; activity log `submission_edited`; commit. **Tidak ada email.** Edit tidak mengubah `recorded_at`/`recorded_by` dan tidak mengubah status pencatatan.
- Sukses: redirect ke `submissions.show` dengan `flash.success = "Perubahan tersimpan sebagai revisi baru."`.
- Error: redirect back dengan `errors.answers.<fieldId>` / `errors.answers` / `errors.base_revision_no` / `errors.change_reason` / `errors.submission`.

### `PATCH /submissions/{submission}/recording` — `submissions.recording.update`

Inertia. Permission: `submissions.view` atau `submissions.delete` (Gate `view`; submission terhapus hanya Admin). Body `{ "recorded": boolean }`.

- `recorded=true` mengisi `submissions.recorded_at` (UTC now) + `recorded_by` (user saat ini) dan mencatat activity log `submission_recorded`; `recorded=false` mengosongkan keduanya dan mencatat `submission_unrecorded`. Status yang sama berulang bersifat idempotent (tidak menambah log).
- Sukses: redirect back dengan `flash.success = "Submission ditandai Sudah Dicatat."` atau `"Submission ditandai Belum Dicatat."`; error validasi `recorded`.
- Status ini global untuk semua user dan tidak mengubah revisi/jawaban submission.

### `DELETE /submissions/{submission}` — `submissions.destroy`

Inertia. **Hanya Admin**. Soft delete; activity log `submission_deleted`; redirect ke `submissions.index` dengan `flash.success = "Submission dipindahkan ke sampah."` Sudah terhapus → redirect back `flash.info`.

### `POST /submissions/{submission}/restore` — `submissions.restore`

Inertia. **Hanya Admin**. Restore soft delete; activity log `submission_restored`; status pencatatan (`recorded_at`/`recorded_by`) tidak diubah dan submission yang dipulihkan kembali mengikuti status tersebut di daftar/badge; redirect back dengan `flash.success = "Submission dipulihkan."`

## 6.1 Import data submission

Semua route memakai `auth` + middleware `can:submissions.import` (FormRequest juga memeriksa permission). Route memakai binding numerik `{submissionImport}`. Tanggal/waktu di props ISO 8601 UTC.

| Method | Path                                             | Name                              | Keterangan                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| ------ | ------------------------------------------------ | --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/submissions/import`                            | `submissions.import.index`        | Halaman `submissions/import/index`. Props `{formOptions: Array<{id,name,slug,published_version_no,published_revision_no}>, imports: {data: SubmissionImportRow[], meta: PaginationMeta, links: PaginationLinks}}`; `formOptions` hanya form `published` dengan versi published aktif.                                                                                                                                                               |
| POST   | `/submissions/import`                            | `submissions.import.store`        | Multipart `{form_id, file}`. `file` wajib CSV/TXT/XLSX maks 10 MB; `form_id` wajib form published berversi published. File disimpan privat di disk `imports` (`storage/app/private/imports`), dianalisis parser (deteksi mode `columns`/`pairs`, jumlah baris, kolom sumber), lalu redirect `submissions.import.mapping` + `flash.success`. Error validasi `file`/`form_id` (file dihapus bila gagal).                                              |
| GET    | `/submissions/import/{submissionImport}/mapping` | `submissions.import.mapping`      | Halaman `submissions/import/mapping`. Hanya status `uploaded`; status lain redirect ke detail. Bila form tidak lagi published/file hilang redirect index + `flash.error`. Props di bawah.                                                                                                                                                                                                                                                           |
| POST   | `/submissions/import/{submissionImport}/mapping` | `submissions.import.mapping.save` | Body `{mapping: Record<string,string>}`. Validasi mapping terhadap schema versi published saat ini; menyimpan `mapping` + `form_version_id` versi tersebut, status `queued`, lalu dispatch `ProcessSubmissionImportJob` (queue). Redirect `submissions.import.show` + `flash.success` (`"Import dijadwalkan..."` atau `"Import selesai diproses."` untuk queue sync). Error validasi `mapping`; bila sudah diproses redirect detail + `flash.info`. |
| GET    | `/submissions/import/{submissionImport}`         | `submissions.import.show`         | Halaman `submissions/import/show`. Props di bawah; error paginasi 20 baris (`page`). Frontend melakukan partial reload `import` + `failedRows` tiap 2 detik selama status `queued`/`processing`.                                                                                                                                                                                                                                                    |

Tipe props:

```ts
type SubmissionImportRow = {
    id: number
    form: { id: number; name: string; slug: string; status: string }
    form_version: { id: number; version_no: number; revision_no: number } | null
    original_name: string
    file_size: number
    file_extension: string
    source_mode: 'columns' | 'pairs'
    status: 'uploaded' | 'queued' | 'processing' | 'completed' | 'completed_with_errors' | 'failed'
    total_rows: number
    processed_rows: number
    imported_rows: number
    skipped_rows: number
    failed_rows: number
    error_message: string | null
    created_by: { id: number; name: string } | null
    created_at: string
    started_at: string | null
    finished_at: string | null
}

type SubmissionImportSourceColumn = { key: string; label: string; kind: 'column' | 'metadata' | 'pair' }
type SubmissionImportTargetField = { id: string; label: string; type: string } // file_upload tidak ditawarkan

mappingProps = {
    import: SubmissionImportRow
    targetVersion: { id: number; version_no: number; revision_no: number }
    sourceKeys: SubmissionImportSourceColumn[]
    targetFields: SubmissionImportTargetField[]
    mapping: Record<string, string> // source key => field ID | __ignore | __old_id | __submitted_at
    previewRows: Array<{ row_number: number; values: Record<string, string> }> // maks 5 baris data
}

showProps = {
    import: SubmissionImportRow
    mappingRows: Array<{ source_key: string; source_label: string; source_kind: string; target: string; target_label: string }>
    failedRows: {
        data: Array<{ id: number; row_number: number; errors: Array<{ field: string; message: string }> }>
        meta: PaginationMeta
        links: PaginationLinks
    }
}
```

Aturan parser, mapping, dan normalisasi:

- **Deteksi format**: baris direktif `sep=,`/`sep=;`/`sep=<tab>` dilewati; delimiter CSV dideteksi otomatis (`,` `;` tab `|`), BOM UTF-8 didukung, field kutip multiline didukung, encoding non-UTF-8 ditolak dengan pesan aman. XLSX dibaca via PhpSpreadsheet (format sel tanggal/angka dipertahankan).
- **Mode `columns`**: baris header = kolom; source key `col:<index>`; nilai hash fallback memakai seluruh kolom.
- **Mode `pairs`**: header `Nama n`/`Nilai n` (setelah kolom metadata seperti `Waktu`, `Status`, `URL`, `CS - Nama`, `CS - Telepon`) menandai mode pasangan; label aktual diambil dari sel `Nama` tiap baris data sehingga pasangan tambahan di luar header ikut terbaca; source key metadata `col:<index>` (`kind=metadata`), pasangan `pair:<labelKey>` (`kind=pair`). Hash fallback = `Waktu` + seluruh pasangan label/nilai (key diurutkan).
- **Saran mapping otomatis**: metadata `Waktu` -> `__submitted_at`; `Status`/`URL`/`CS - Nama`/`CS - Telepon` -> `__ignore`; kolom/pasangan lain dicocokkan case/punctuation-insensitive dengan label/key field answerable (kecuali `file_upload`). Admin dapat mengubah manual. Satu target field/`__old_id`/`__submitted_at` maksimal satu kolom sumber; minimal satu kolom dipetakan ke field answerable; target `file_upload` ditolak.
- **Normalisasi longgar**: required/min/max/minLength/maxLength/conditional logic form saat ini tidak ditegakkan; nilai kosong menjadi `null` (`[]` untuk file upload); teks/textarea/phone trim outer whitespace dan menormalkan newline (leading 0 telepon dipertahankan); email divalidasi format; number/currency/stepper diparse ke integer (format Indonesia `Rp 4.000.000,-`, `1.500.000,00`, `-2.500`, `(1.000)`); `date_parts` dan `__submitted_at` menerima format Indonesia/umum (`Kamis, 2 Oktober 2025 2:41 pm`, `14/02/2023 09:30`, ISO) dan dikonversi Asia/Jakarta -> UTC/`YYYY-MM-DD`; select/radio mencocokkan value atau label opsi (case-insensitive); region_select menerima kode atau nama wilayah (dicari dalam induk terpilih bila field induk dipetakan), nama ambigu/tidak ditemukan menjadi error baris; `file_upload` tidak diimpor (diganti `[]`).
- **Dedup**: `import_source_id` = trim ID lama (maks 191) bila `__old_id` dipetakan dan sel terisi; selain itu `hash:<sha256>` fallback. Sebelum menyimpan, cek `submissions` dengan `withTrashed()` pada `(form_id, import_source_id)`; duplikat menambah `skipped_rows` tanpa error row. Unique index mencegah balapan.
- **Baris berhasil**: `Submission` + `SubmissionRevision` revisi 1 dalam transaksi per baris; `created_by=null`, `guest_token=null`, info pengiriman `null`, `recorded_at=submitted_at`, `recorded_by=null`, `edited_by=null`, `submitted_at` dari `__submitted_at` (kosong -> waktu mulai proses), `idempotency_key=UUID`, answers kanonik semua field answerable. Tidak mengirim email, Telegram, Google Sheets, Meta Pixel/GTM, atau activity log submit.
- **Baris gagal**: tidak ada submission dibuat; `SubmissionImportError` mencatat `row_number` + daftar `{field, message}` (tanpa nilai mentah). Error tak terduga per baris tidak membatalkan baris lain. Kegagalan fatal (file hilang/rusak, form/versi berubah) mengisi `status=failed` + `error_message` aman.
- **Status akhir**: `completed` bila tidak ada baris gagal (termasuk bila semua duplikat dilewati); `completed_with_errors` bila ada baris gagal; `failed` untuk kegagalan fatal. Import tidak memerlukan `submissions.view`; tautan ke daftar submission hanya tampil bila user punya akses tersebut.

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

Sinkronisasi satu arah (Almira → Google Sheets) per form, hanya Admin. Satu form dapat memiliki beberapa koneksi spreadsheet/tab. Koneksi baru memakai **akun Google (OAuth)** milik Admin dan dapat memilih/membuat spreadsheet lewat Google Picker/Sheets API; koneksi lama bertipe **Service Account** tetap didukung. Spreadsheet milik Admin/akun Google yang dipilih. Kredensial Service Account disimpan di file JSON privat di luar webroot publik via `GOOGLE_SHEETS_SERVICE_ACCOUNT_PATH`; OAuth client (`GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`, `GOOGLE_OAUTH_REDIRECT_URI`) dan Google Picker (`GOOGLE_PICKER_API_KEY`, `GOOGLE_PICKER_APP_ID`) disimpan di env server, tidak di database/repo/log. Token OAuth disimpan terenkripsi di `google_accounts`. CS/guest ditolak dari route admin.

| Method | Path                                                                                | Name                               | Body / Props                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ------ | ----------------------------------------------------------------------------------- | ---------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/admin/forms/{form}/integrations/google-sheets`                                    | `admin.forms.google-sheet.edit`    | Halaman `admin/forms/google-sheet`; props `form`, `integrations` (termasuk `auth_type`, `google_account_id`, `google_account_email`), `selectedConnectionId`, `logs` (maks 50 log terbaru koneksi terpilih; query `?connection={id}`), `googleAccounts` (akun Google milik Admin aktif: `id, email, name, owner_name, needs_reconnect, can_disconnect, connected_at`), `credentialsConfigured`, `oauthConfigured`, `pickerConfigured`.                                                                         |
| POST   | `/admin/forms/{form}/integrations/google-sheets`                                    | `admin.forms.google-sheet.store`   | Inertia `{name, auth_type (service_account/oauth, default service_account), google_account_id (wajib untuk oauth), spreadsheet_id, sheet_name, is_active, export_existing}`. Untuk `oauth`, `google_account_id` harus milik Admin aktif. Jika `is_active=true`, server menguji koneksi/tab/header dan izin tulis dengan akun terpilih; gagal → error `spreadsheet_id`, koneksi tidak disimpan. Jika `export_existing=true`, aktivasi menjadwalkan backfill per-chunk. Sukses redirect ke halaman edit koneksi. |
| PUT    | `/admin/forms/{form}/integrations/google-sheets/{integration}`                      | `admin.forms.google-sheet.update`  | Body sama seperti store. Perubahan `spreadsheet_id`, `sheet_name`, `auth_type`, atau `google_account_id` mereset state sync dan menguji ulang koneksi; spreadsheet lama tidak dihapus. Jika berubah nonaktif→aktif atau konfigurasi berubah dan `export_existing=true`, backfill dijadwalkan otomatis.                                                                                                                                                                                                         |
| DELETE | `/admin/forms/{form}/integrations/google-sheets/{integration}`                      | `admin.forms.google-sheet.destroy` | Menghapus koneksi beserta log-nya; spreadsheet Google tidak dihapus.                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| POST   | `/admin/forms/{form}/integrations/google-sheets/test`                               | `admin.forms.google-sheet.test`    | JSON `{spreadsheet_id, sheet_name, auth_type?, google_account_id?}`. Memastikan spreadsheet/tab dapat diakses (membuat tab jika belum ada), menulis header jika kosong atau memeriksa `submission_id` + izin tulis. Sukses 200 `{data:{ok, spreadsheet_id, sheet_name, sheet_id, message}}`; gagal 422 `errors.spreadsheet_id`.                                                                                                                                                                                |
| POST   | `/admin/forms/{form}/integrations/google-sheets/{integration}/sync`                 | `admin.forms.google-sheet.sync`    | Hanya koneksi aktif; menolak jika sync sedang berjalan. Menjadwalkan `SyncFormSheetChunkJob` pertama; progres, log per submission, rekonsiliasi baris stale, status `completed`/`failed`.                                                                                                                                                                                                                                                                                                                      |
| POST   | `/admin/forms/{form}/integrations/google-sheets/{integration}/logs/{log}/resend`    | `admin.forms.google-sheet.resend`  | Hanya koneksi aktif dan log milik koneksi tersebut. Menandai log `pending` lalu mengirim `SyncFormSheetSubmissionJob` untuk submission tersebut.                                                                                                                                                                                                                                                                                                                                                               |
| GET    | `/admin/forms/{form}/integrations/google/connect`                                   | `admin.forms.google-sheet.connect` | Redirect ke Google OAuth dengan state + PKCE (`S256`), scope `openid email profile`, Google Sheets, dan `drive.file`; menyimpan state/verifier/return URL di session. Gagal jika OAuth belum dikonfigurasi.                                                                                                                                                                                                                                                                                                    |
| GET    | `/admin/integrations/google/callback`                                               | `admin.google.callback`            | Callback OAuth: verifikasi state, tukar code + verifier, ambil profil Google, simpan/update `google_accounts` (token terenkripsi), redirect ke halaman form asal. State salah/izin ditolak → flash error.                                                                                                                                                                                                                                                                                                      |
| DELETE | `/admin/integrations/google/accounts/{account}`                                     | `admin.google.accounts.disconnect` | Hanya pemilik akun. Menonaktifkan koneksi `oauth` yang memakai akun, menghapus akun, dan mencoba revoke token.                                                                                                                                                                                                                                                                                                                                                                                                 |
| POST   | `/admin/integrations/google/accounts/{account}/picker-token`                        | `admin.google.picker-token`        | JSON `{data:{access_token, api_key, app_id}}` untuk Google Picker; token di-refresh bila perlu. Gagal 422 bila akun perlu hubungkan ulang atau Picker belum dikonfigurasi.                                                                                                                                                                                                                                                                                                                                     |
| GET    | `/admin/integrations/google/accounts/{account}/spreadsheets/{spreadsheetId}/sheets` | `admin.google.spreadsheets.sheets` | JSON `{data:{sheets:[{sheet_id,title}]}}` daftar tab spreadsheet memakai akun Google terpilih.                                                                                                                                                                                                                                                                                                                                                                                                                 |
| POST   | `/admin/integrations/google/accounts/{account}/spreadsheets`                        | `admin.google.spreadsheets.store`  | JSON `{title}`; membuat spreadsheet baru di Google Drive akun terpilih via Sheets API. Mengembalikan `{data:{spreadsheet_id, spreadsheet_url, sheets}}`.                                                                                                                                                                                                                                                                                                                                                       |

Perilaku sinkronisasi:

- Event queue: submit final baru, edit, soft delete, restore (`SyncFormSheetSubmissionJob` per koneksi aktif), publish/archive (`SyncFormSheetHeaderJob` per koneksi aktif). Draft/email tidak membuat baris. Kegagalan Google tidak menggagalkan aksi submission; error dicatat di `last_error`/`last_error_at`, log submission, activity log aman.
- Baris memakai revisi terbaru; kunci baris adalah nilai kolom `submission_id` (boleh dipindah, wajib ada). Submission tamu memakai pengisi `Publik`. Soft delete menghapus baris dan log `deleted`; restore menambahkan kembali dan log `delivered`. Default hanya submission aktif.
- Kolom metadata sama dengan export + kolom field union published/archived; mapping berdasarkan nama header: kolom aplikasi boleh dipindah, kolom field yang dihapus tidak ditulis ulang, field baru ditambahkan di ujung kanan, label berubah diperbarui di kolom lama. Nilai ditulis `RAW`. Kolom file upload tetap menampilkan nama file (mis. `ebook.jpg; foto.png`), tetapi tiap nama file diberi rich-text hyperlink ke `/files/{id}` melalui Google Sheets API (`textFormatRuns`); export Excel/CSV tetap berisi nama file saja.
- Setiap percobaan memperbarui `form_sheet_sync_logs` (`pending` → `delivered`/`deleted`/`failed`, `attempts`, `last_error`, `last_attempt_at`, `delivered_at`).
- Job submission/header retry otomatis (3 percobaan); job chunk mencatat kegagalan dan status `failed`. Lock per koneksi.
- Email `FormSheetSyncFailedMail` dikirim ke Admin pembuat koneksi hanya saat koneksi berubah dari tidak gagal menjadi gagal; kegagalan berulang tidak mengirim email baru sampai ada sinkronisasi sukses.
- Koneksi `oauth` memakai access token akun Google; token di-refresh otomatis saat kedaluwarsa. Jika refresh gagal/izin dicabut, akun ditandai `needs_reconnect_at`, koneksi gagal dengan pesan untuk menghubungkan ulang akun Google.

## 6D. Admin - integrasi Google Tag Manager

Integrasi terstruktur per form tanpa input script/OAuth/API key: Admin hanya mengisi toggle aktif dan **GTM Container ID**. Permission: `google_tag_manager.manage` (grup Integrasi; default hanya role Admin). CS/guest ditolak dari route admin (403/redirect login). Snippet GTM resmi dipasang aplikasi; lihat perilaku pemuatan dan event di `GET /{form}` (`forms.fill`).

### `GET /admin/forms/{form}/integrations/google-tag-manager` — `admin.forms.google-tag-manager.edit`

Halaman: `admin/forms/google-tag-manager`. Permission: `google_tag_manager.manage`. Props:

```ts
props = {
  form: { id: number; slug: string; name: string; status: 'draft' | 'published' | 'archived' };
  gtm: { enabled: boolean; container_id: string | null };
}
```

### `PUT /admin/forms/{form}/integrations/google-tag-manager` — `admin.forms.google-tag-manager.update`

Inertia. Permission: `google_tag_manager.manage`. Body `{ enabled: boolean, container_id: string | null }`.

- `container_id` di-trim dan dinormalisasi ke huruf kapital; format wajib `^GTM-[A-Z0-9]{7}$`. Jika `enabled=true`, `container_id` wajib diisi; jika `enabled=false`, boleh kosong/null atau tetap menyimpan ID valid yang ada. Error validasi pada `container_id`/`enabled`.
- Menyimpan `forms.gtm_enabled` + `forms.gtm_container_id` (tidak membuat versi/schema baru, tidak menyalin ke template); activity log `form_gtm_updated` dengan metadata aman `form_id`, `gtm_enabled`, `gtm_container_id`.
- Sukses redirect ke halaman edit dengan `flash.success = "Integrasi Google Tag Manager diaktifkan."` atau `"Integrasi Google Tag Manager disimpan (nonaktif)."`.

## 6E. Admin - integrasi Meta Pixel

Integrasi terstruktur per form tanpa input script/OAuth/API key: Admin hanya mengisi toggle aktif, **Pixel ID** (hanya angka 10-20 digit), dan **Event Meta Pixel saat submit berhasil** (dropdown single-select: custom `Almira.FormSubmitted` default, atau event standar Meta selain `PageView` sesuai Opsi B). Permission: `meta_pixel.manage` (grup Integrasi; default hanya role Admin). CS/guest ditolak dari route admin (403/redirect login). Base code Meta Pixel dipasang aplikasi; lihat perilaku pemuatan dan event di `GET /{form}` (`forms.fill`). Peringatan privasi/script pihak ketiga, tidak ada banner consent bawaan, peringatan double-count bila Pixel ID yang sama juga dipasang lewat GTM, dan peringatan Opsi B (event standar seperti `Purchase`/`AddPaymentInfo`/`AddCustomerInfo` membutuhkan data yang mungkin tidak tersedia di form sehingga dapat membuat laporan/optimasi iklan tidak akurat) ditampilkan di halaman Admin; halaman sukses tidak memicu PageView tambahan.

### `GET /admin/forms/{form}/integrations/meta-pixel` — `admin.forms.meta-pixel.edit`

Halaman: `admin/forms/meta-pixel`. Permission: `meta_pixel.manage`. Props:

```ts
props = {
  form: { id: number; slug: string; name: string; status: 'draft' | 'published' | 'archived' };
  metaPixel: { enabled: boolean; pixel_id: string | null; submit_event: string };
}
```

### `PUT /admin/forms/{form}/integrations/meta-pixel` — `admin.forms.meta-pixel.update`

Inertia. Permission: `meta_pixel.manage`. Body `{ enabled: boolean, pixel_id: string | null, submit_event?: string }`.

- `pixel_id` di-trim; wajib diisi saat `enabled=true`; jika diisi harus cocok `^[0-9]{10,20}$`. Jika `enabled=false`, boleh kosong/null atau tetap menyimpan ID valid yang ada. Error validasi pada `pixel_id`/`enabled`.
- `submit_event` opsional; jika dikirim harus salah satu dari daftar tetap `Almira.FormSubmitted`, `ViewContent`, `AddToCart`, `InitiateCheckout`, `AddCustomerInfo`, `AddPaymentInfo`, `Purchase`, `AddToWishlist`, `Lead`, `CompleteRegistration`, `Contact`, `CustomizeProduct`, `Donate`, `FindLocation`, `Schedule`, `Search`, `StartTrial`, `Subscribe` (single-select; `PageView` tidak termasuk). Nilai di-trim; `PageView`/nama lain/`lead` (case-sensitive) ditolak `errors.submit_event`. Jika field tidak dikirim, nilai tersimpan dipertahankan (form lama default `Almira.FormSubmitted`).
- Menyimpan `forms.meta_pixel_enabled` + `forms.meta_pixel_id` + `forms.meta_pixel_submit_event` (tidak membuat versi/schema baru, tidak menyalin ke template); activity log `form_meta_pixel_updated` dengan metadata aman `form_id`, `meta_pixel_enabled`, `meta_pixel_id`, `meta_pixel_submit_event`; ringkasan aktivasi menyebut ID dan event.
- Sukses redirect ke halaman edit dengan `flash.success = "Integrasi Meta Pixel diaktifkan."` atau `"Integrasi Meta Pixel disimpan (nonaktif)."`.

## 6F. Admin - integrasi Telegram

Notifikasi Telegram untuk submission baru (semua pengisi: tamu maupun user login) dengan **satu bot global** (token terenkripsi + status aktif/nonaktif) dan **pengaturan per form** (toggle + daftar chat tujuan). Permission: `telegram.manage` (grup Integrasi; default hanya role Admin; dapat diberikan ke role kustom). CS/guest ditolak dari route admin (403/redirect login). Bot token disimpan terenkripsi dan tidak pernah dikirim ke browser, log, activity metadata, atau pesan error; verifikasi token memakai Telegram `getMe`. Pengiriman notifikasi lewat queue setelah commit; kegagalan Telegram tidak membatalkan submission dan tidak mengubah jawaban. Bot dapat dinonaktifkan sementara (reversibel) atau dihapus permanen dari aplikasi (fail-closed; bot di Telegram tidak ikut terhapus).

### `GET /admin/integrations/telegram` - `admin.integrations.telegram.edit`

Halaman: `admin/integrations/telegram`. Permission: `telegram.manage`. Props:

```ts
props = {
  telegramBot: {
    token_configured: boolean;
    active: boolean; // true jika token tersimpan DAN is_active=true (siap mengirim)
    token_hint: string | null; // mask mis. "••••••mnop"; tidak pernah berisi token utuh
    bot_username: string | null;
    bot_name: string | null;
    updated_at: string | null; // ISO 8601 UTC
  };
}
```

### `PUT /admin/integrations/telegram` - `admin.integrations.telegram.update`

Inertia. Body `{ bot_token: string }`. Token di-trim, wajib string maks 255, diverifikasi via Telegram `getMe`; gagal validasi/verifikasi mengembalikan `errors.bot_token` tanpa mengubah token lama. Sukses menyimpan `telegram_bot_settings` (token terenkripsi, username/nama bot; baris baru otomatis `is_active=true`, mengganti token pada baris yang sudah ada mempertahankan status aktif/nonaktif), activity log `telegram_bot_updated` dengan metadata `bot_username`, `bot_name` (tanpa token), redirect ke halaman edit dengan `flash.success = "Token bot Telegram disimpan."`.

### `PATCH /admin/integrations/telegram/status` - `admin.integrations.telegram.status`

Inertia. Body `{ active: boolean }`. Permission `telegram.manage`. Menonaktifkan/mengaktifkan bot global: wajib bot sudah tersimpan (`errors.active` bila belum). Menonaktifkan (`active=false`) menyimpan `is_active=false` + `updated_by`, menandai seluruh log `pending`/`failed` menjadi `cancelled` dengan `error_message = "Bot Telegram dinonaktifkan."` (log `sent` tidak berubah); mengaktifkan (`active=true`) menyimpan `is_active=true` tanpa mengirim ulang log `cancelled`/lama. Perubahan mencatat activity log `telegram_bot_status_updated` metadata `{active, bot_username}` (tanpa token). Sukses redirect ke halaman edit dengan `flash.success = "Bot Telegram diaktifkan."` / `"Bot Telegram dinonaktifkan."`; jika status sama → `flash.info = "Bot Telegram sudah aktif."` / `"Bot Telegram sudah nonaktif."` tanpa log baru.

### `DELETE /admin/integrations/telegram` - `admin.integrations.telegram.destroy`

Inertia. Body `{ confirmation_name: string }`; wajib string dan harus sama dengan username bot (tanpa/dengan `@`, case-insensitive; fallback nama bot atau `HAPUS` bila username kosong). Permission `telegram.manage`. Error validasi: `confirmation_name` wajib diisi, `"Nama bot yang diketik tidak sesuai."`, atau `"Belum ada bot Telegram yang dikonfigurasi."` bila tidak ada bot/token. Dalam transaksi: menandai log `pending`/`failed` menjadi `cancelled` dengan `error_message = "Bot Telegram dihapus."` (log `sent` tetap), menonaktifkan `forms.telegram_enabled=false` pada semua form tanpa menghapus `telegram_recipients`, menghapus baris `telegram_bot_settings` (token terenkripsi hilang), mencatat activity log `telegram_bot_deleted` metadata aman `{bot_username, bot_name, disabled_forms_count}`. `telegram_notification_logs` tetap disimpan untuk audit. Sukses redirect ke halaman edit dengan `flash.success = "Bot Telegram dihapus."`. Bot di Telegram tidak ikut terhapus; untuk mencabut token gunakan @BotFather.

### `GET /admin/forms/{form}/integrations/telegram` - `admin.forms.telegram.edit`

Halaman: `admin/forms/telegram`. Permission: `telegram.manage`. Props:

```ts
props = {
  form: { id: number; slug: string; name: string; status: 'draft' | 'published' | 'archived' };
  telegram: {
    enabled: boolean;
    recipients: Array<{ chat_id: string; title: string | null; type: 'private' | 'group' | 'supergroup' | 'channel' | null }>;
    bot: { configured: boolean; active: boolean; username: string | null; name: string | null }; // configured = token tersimpan; active = token + is_active=true
  };
  logs: Array<{ // maksimal 25 log terbaru per form
    id: number;
    submission_id: number;
    chat_id: string;
    chat_title: string | null;
    status: 'pending' | 'sent' | 'failed' | 'cancelled';
    attempts: number;
    error_message: string | null;
    sent_at: string | null; // ISO 8601 UTC
    created_at: string | null; // ISO 8601 UTC
  }>;
}
```

### `PUT /admin/forms/{form}/integrations/telegram` - `admin.forms.telegram.update`

Inertia. Body `{ enabled: boolean, recipients: Array<{ chat_id: string, title?: string | null, type?: 'private'|'group'|'supergroup'|'channel'|null }> }`.

- `enabled` wajib boolean; `recipients` nullable array maks 20; tiap `chat_id` wajib string maks 64 cocok `^-?[0-9]{1,25}$` dan distinct; `title` nullable string maks 255; `type` nullable enum.
- Jika `enabled=true`: minimal satu recipient dan bot global harus sudah dikonfigurasi serta aktif (error `recipients` / `enabled`, mis. `"Bot Telegram sedang dinonaktifkan. Aktifkan bot terlebih dahulu."`). Menyimpan `enabled=false` tetap boleh saat bot nonaktif.
- Menyimpan `forms.telegram_enabled` + `forms.telegram_recipients` (tidak membuat versi/schema, tidak disalin ke template); activity log `form_telegram_updated` metadata aman `form_id`, `telegram_enabled`, `recipients_count`. Redirect ke halaman edit dengan `flash.success = "Integrasi Telegram diaktifkan."` atau `"Integrasi Telegram disimpan (nonaktif)."`.

### `POST /admin/forms/{form}/integrations/telegram/discover` - `admin.forms.telegram.discover`

JSON, permission `telegram.manage`. Memanggil Telegram `getUpdates` (bot global), mendeteksi chat dari `message`/`edited_message`/`my_chat_member`, menduplikasi per `chat_id`. Sukses 200 `{ "data": { "chats": [{ "chat_id": string, "title": string, "type": string|null, "username": string|null }] } }`. Token belum dikonfigurasi / bot nonaktif / error Telegram (mis. 409 webhook aktif) -> 422 `{ message, errors: { bot_token|telegram: [string] } }` (token belum dikonfigurasi → `bot_token`; bot nonaktif → `telegram` dengan pesan `"Bot Telegram sedang dinonaktifkan. Aktifkan bot terlebih dahulu."`); pesan error aman tanpa token.

### `POST /admin/forms/{form}/integrations/telegram/test` - `admin.forms.telegram.test`

JSON, permission `telegram.manage`. Body `{ recipients: [{ chat_id, title? }] }` (1-20, validasi sama). Memakai token bot global tersimpan untuk mengirim pesan tes (bukan jawaban) ke tiap chat; sukses 200 `{ "data": { "results": [{ "chat_id", "title", "ok": boolean, "error": string|null }] } }`. Token belum dikonfigurasi atau bot nonaktif -> 422 `errors.telegram`.

### Pengiriman notifikasi submission

- Hanya saat `SubmissionService::submit` menghasilkan `status=created` (semua pengisi); form harus `telegram_enabled=true`, punya recipients valid, dan bot global tersedia serta **aktif** (`is_active=true` + token). Retry idempotent, edit, soft delete/restore tidak membuat notifikasi.
- Untuk setiap submission baru dibuat baris `telegram_notification_logs` (`status=pending`) per chat tujuan lalu job queue `SendTelegramSubmissionNotification` (`tries=3`, backoff) dikirim setelah commit. Saat bot dinonaktifkan atau dihapus, semua log `pending`/`failed` yang belum terkirim langsung ditandai `cancelled` dengan alasan aman; job juga memeriksa status bot sebelum menghubungi Telegram dan menandai log belum terkirim menjadi `cancelled` bila bot tidak dapat dipakai, sehingga tidak ada pengiriman tertunda yang terkirim setelah aktivasi ulang.
- Job memformat pesan HTML Telegram: nama form, ID submission, waktu WIB, pengisi, dan **semua jawaban terisi** (label + nilai terformat termasuk nama file; nilai di-escape HTML; maks aman di bawah 4096 karakter dengan penanda terpotong); tanpa link detail. Tidak mengirim token/URL file bertanda tangan.
- Job mengirim ke baris `pending`/`failed` yang belum `sent`/`cancelled`; sukses -> `status=sent`, `sent_at`, `error_message=null`; gagal non-retryable -> `failed`; gagal retryable (jaringan/429/5xx) memperbarui `attempts`/`error_message` lalu melempar exception agar di-retry; baris `sent`/`cancelled` tidak dikirim ulang. Jika bot nonaktif/tidak tersedia saat job berjalan, baris `pending`/`failed` diubah menjadi `cancelled` dengan pesan aman (`"Bot Telegram dinonaktifkan."` / `"Token bot Telegram belum dikonfigurasi."`) tanpa memanggil API Telegram.

## 6G. Admin - integrasi n8n (outbound webhook)

Integrasi outbound satu arah (Almira → n8n Webhook Trigger) untuk mengirim event submission final baru per form. Tidak ada API publik/inbound dan tidak ada dependency baru. Permission: `n8n.manage` (grup Integrasi; default hanya role Admin; dapat diberikan ke role kustom). CS/guest ditolak dari route admin (403/redirect login). Implementasi memakai HTTP client Laravel + queue database yang sudah ada; payload jawaban dapat berisi PII sehingga halaman Admin menampilkan peringatan privasi/keamanan. Secret (`forms.n8n_secret`) disimpan terenkripsi dan hanya ditampilkan sekali saat dibuat/di-regenerasi; tidak pernah ditulis ke log, activity metadata, pesan error, atau delivery row. URL webhook (`forms.n8n_webhook_url`) wajib `https://` publik valid maks 2048 karakter, tanpa userinfo/localhost/IP privat/reserved; pengiriman tanpa redirect dan timeout 10 detik.

### `GET /admin/forms/{form}/integrations/n8n` - `admin.forms.n8n.edit`

Halaman: `admin/forms/n8n`. Permission: `n8n.manage`. Props:

```ts
props = {
  form: { id: number; slug: string; name: string; status: 'draft' | 'published' | 'archived' };
  n8n: {
    enabled: boolean;
    webhook_url: string | null;
    webhook_configured: boolean; // URL tersimpan valid https publik
    secret_configured: boolean;
    secret_hint: string | null; // "••••••abcd" atau null
    secret_once: string | null; // hanya terisi sekali pada GET setelah secret dibuat; null setelahnya
  };
  deliveries: Array<{ // maksimal 25 terbaru per form, urut id desc
    id: number;
    submission_id: number | null;
    event: string; // submission.created
    event_id: string; // UUID
    status: 'pending' | 'sent' | 'failed' | 'cancelled';
    attempts: number;
    response_status: number | null;
    error_message: string | null;
    sent_at: string | null; // ISO 8601 UTC
    created_at: string | null; // ISO 8601 UTC
  }>;
}
```

### `PUT /admin/forms/{form}/integrations/n8n` - `admin.forms.n8n.update`

Inertia. Body `{ enabled: boolean, webhook_url?: string | null }`. Validasi: `enabled` wajib boolean; `webhook_url` nullable string maks 2048; saat `enabled=true` wajib diisi; nilai non-kosong harus URL `https://` publik valid (tanpa `http://`, userinfo, localhost, IP privat/reserved, spasi). Jika belum ada secret dan URL/aktivasi disimpan, secret acak 48 hex dibuat otomatis (`n8n_secret` terenkripsi) dan dikirim sekali lewat flash sesi `n8n_secret_once` → props `n8n.secret_once` pada GET berikutnya. Jika `enabled=false`, URL dan secret yang ada dipertahankan dan seluruh delivery `pending` milik form ditandai `cancelled` (`error_message = "Integrasi n8n dinonaktifkan."`). Perubahan menyimpan `forms.n8n_enabled` + `forms.n8n_webhook_url` (tidak membuat versi/schema, tidak disalin dari template), mencatat activity log `form_n8n_updated` metadata `{form_id, n8n_enabled, webhook_configured, secret_generated}` (tanpa URL/secret), redirect ke halaman edit dengan `flash.success = "Integrasi n8n diaktifkan."` atau `"Integrasi n8n disimpan (nonaktif)."`.

### `POST /admin/forms/{form}/integrations/n8n/test` - `admin.forms.n8n.test`

JSON, permission `n8n.manage`. Memerlukan `n8n_webhook_url` valid dan secret tersimpan (boleh saat integrasi nonaktif); jika belum → 422 `errors.webhook_url` / `errors.secret`. Mengirim sinkron `POST` ke webhook dengan payload `{ event: 'test.ping', event_id: UUID, sent_at: ISO UTC, form: { id, slug, name } }` dan header `X-Almira-Token: <secret>` (timeout 10 detik, tanpa redirect). Sukses 200 `{ "data": { "ok": boolean, "status": number|null, "error": string|null } }` (HTTP non-2xx dilaporkan `ok=false`, error aman tanpa token/body mentah). Test ping tidak membuat baris `n8n_deliveries`.

### `POST /admin/forms/{form}/integrations/n8n/secret` - `admin.forms.n8n.secret`

JSON, permission `n8n.manage`. Membuat secret acak baru (48 hex), menyimpannya terenkripsi, mencatat activity log `form_n8n_updated` metadata `{form_id, n8n_enabled, webhook_configured, secret_rotated: true}`, dan mengembalikan 200 `{ "data": { "secret": string, "secret_hint": "••••••abcd" } }`. Secret lama langsung tidak berlaku dan nilai penuh tidak muncul di props/log.

### `POST /admin/forms/{form}/integrations/n8n/deliveries/{delivery}/resend` - `admin.forms.n8n.resend`

Inertia, permission `n8n.manage`. Delivery harus milik `{form}` (selain itu 404). Hanya boleh saat `n8n_enabled=true` dan konfigurasi webhook lengkap; jika tidak → redirect ke halaman edit dengan `flash.error = "Aktifkan integrasi n8n dan pastikan URL webhook sudah diisi sebelum mengirim ulang."`. Membuat baris `n8n_deliveries` baru untuk submission yang sama dengan `event_id` UUID baru (status `pending`, attempts 0), meng-enqueue `SendN8nWebhook`, redirect ke halaman edit dengan `flash.success = "Pengiriman ulang webhook n8n dijadwalkan."`.

### Pengiriman webhook n8n

- Dipicu hanya saat `SubmissionService::submit` menghasilkan `status=created` (semua pengisi: tamu maupun user login), setelah commit; form harus `n8n_enabled=true`, URL valid, dan secret tersedia. Retry idempotent, edit, soft delete/restore, import, dan test ping tidak membuat delivery.
- Untuk setiap submission baru dibuat `n8n_deliveries` (`event=submission.created`, `event_id` UUID, `status=pending`, `attempts=0`) lalu job queue `SendN8nWebhook` (`tries=3`, backoff `[10, 60, 180]`). Payload tidak disimpan di database.
- Payload `submission.created`: `event`, `event_id`, `sent_at` (ISO UTC), `form: { id, slug, name, form_version_no }` (`form_version_no` = nomor revisi bisnis `revision_no ?? version_no`), `submission: { id, submitted_at, current_revision_no, respondent, respondent_user_id, is_guest, page_url }`, `answers` (field terlihat yang ada di jawaban revisi aktif: `field_id`, `key`, `label`, `type`, `value` kanonik, `display` hasil formatter export), `files` (metadata `field_id`, `file_id`, `original_name`, `mime_type`, `size_bytes`; tanpa isi file/URL unduhan). Field tersembunyi tidak dikirim.
- Header `X-Almira-Token: <secret>` dan `User-Agent: FormBuilderAlmira-N8n/1.0`; timeout 10 detik, connect timeout 5 detik, tanpa redirect.
- Hasil: 2xx → `sent` (`sent_at` terisi, `error_message=null`); 408/429/5xx/timeout/koneksi → retryable (status `failed`, `attempts` bertambah, exception dilempar untuk retry sampai batas tries); 4xx lain → gagal permanen `failed`; `sent`/`cancelled` tidak dikirim ulang. Jika integrasi nonaktif atau konfigurasi tidak lengkap saat job berjalan, delivery `pending`/`failed` diubah menjadi `cancelled` dengan pesan aman (`"Integrasi n8n dinonaktifkan."` / `"Konfigurasi webhook n8n belum lengkap."`) tanpa memanggil n8n. Kegagalan n8n tidak pernah membatalkan submission.
- Menghapus form menghapus `n8n_deliveries` via cascade; tidak ada payload jawaban di tabel log/activity.

## 6H. Admin - sosial media global

Semua route memakai prefix `/admin`, middleware `auth` + user aktif, dan permission `social_media.manage` (grup Administrasi; default hanya Admin; dapat diberikan ke role kustom). User tanpa permission → 403. Pengaturan bersifat global (bukan per form), tidak masuk schema/versi form, dan disimpan di tabel singleton `social_media_settings`.

### `GET /admin/settings/social-media` - `admin.settings.social-media.edit`

Halaman: `admin/settings/social-media`. Props:

```ts
props = {
  socialMedia: {
    instagram_url: string | null;
    tiktok_url: string | null;
    facebook_url: string | null;
    youtube_url: string | null;
    linkedin_url: string | null;
    updated_at: string | null; // ISO 8601 UTC; null bila baris belum pernah diperbarui
  };
};
```

### `PUT /admin/settings/social-media` - `admin.settings.social-media.update`

Inertia, permission `social_media.manage`. Body `{ instagram_url?, tiktok_url?, facebook_url?, youtube_url?, linkedin_url? }` masing-masing string nullable maks 2048. Nilai di-trim; string kosong/null disimpan sebagai `null` (ikon platform tidak ditampilkan). URL yang terisi wajib URL `https://` publik valid tanpa spasi/userinfo, menolak `http://`, `localhost`, IP privat/reserved; error validasi dikembalikan pada field terkait (`errors.<field>`) tanpa mengubah data. Sukses menyimpan baris singleton (mengisi `updated_by`), mencatat activity log `social_media_updated` dengan metadata aman `{configured_platforms: string[], configured_count: number}` (tanpa URL), lalu redirect ke halaman edit dengan `flash.success = "Tautan sosial media disimpan."`. Perubahan langsung berlaku untuk semua form tanpa publish ulang.

## 6I. Admin - informasi pembayaran global

Semua route memakai prefix `/admin`, middleware `auth` + user aktif, dan permission `payment.manage` (grup Administrasi; default hanya Admin; dapat diberikan ke role kustom). User tanpa permission → 403. Pengaturan bersifat global (bukan per form), tidak masuk schema/versi form, dan disimpan di tabel singleton `payment_settings`. Perubahan langsung berlaku untuk semua form tanpa publish ulang.

### `GET /admin/settings/payment` - `admin.settings.payment.edit`

Halaman: `admin/settings/payment`. Props:

```ts
props = {
  paymentInfo: {
    accounts: Array<{
      bank: string;
      branch: string | null;
      currency: 'IDR' | 'USD' | null;
      account_number: string;
      account_holder: string;
    }>;
    guide: string; // string kosong bila panduan belum diisi
    updated_at: string | null; // ISO 8601 UTC; null bila baris belum pernah diperbarui
  };
};
```

Urutan `accounts` mengikuti urutan tampil. Data awal dari migration berisi 13 rekening resmi (pemilik `PT. Almira Berkah Abadi`; nomor rekening BRI `187101000038306`) dan `guide` kosong.

### `PUT /admin/settings/payment` - `admin.settings.payment.update`

Inertia, permission `payment.manage`. Body:

```json
{
    "accounts": [
        {
            "bank": "Bank Mandiri",
            "branch": "CAB. SAHARJO",
            "currency": "IDR",
            "account_number": "1240006318183",
            "account_holder": "PT. Almira Berkah Abadi"
        }
    ],
    "guide": "1. Transfer ke rekening tujuan.\n2. Simpan bukti transfer."
}
```

- `accounts` wajib array maksimal 30 item (daftar kosong diperbolehkan). Setiap item: `bank` wajib string maks 80; `branch` nullable string maks 80; `currency` nullable `IDR` atau `USD` (case-insensitive, disimpan uppercase); `account_number` wajib string 4–30 digit angka setelah spasi dan tanda hubung dihapus; `account_holder` wajib string maks 100. Nilai string di-trim; string kosong pada `branch`/`currency` disimpan `null`.
- `guide` nullable string maks 5000; di-trim dan string kosong disimpan `null`.
- Error validasi dikembalikan per field (`errors.accounts`, `errors.accounts.<index>.<field>`, `errors.guide`) tanpa mengubah data.
- Sukses menyimpan baris singleton (mengisi `updated_by`), mencatat activity log `payment_settings_updated` dengan metadata aman `{accounts_count, has_guide}` (tanpa nomor rekening atau isi panduan), lalu redirect ke halaman edit dengan `flash.success = "Informasi pembayaran disimpan."`.

## 7. Admin - pengguna, role, dan undangan

Semua route di bagian ini memakai prefix `/admin` dan middleware `auth`, user aktif, serta permission grup (`users.manage` untuk pengguna/undangan, `roles.manage` untuk role). User tanpa permission → 403.

### `GET /admin/users` — `admin.users.index`

Halaman: `admin/users/index`. Permission: `users.manage`.

```ts
props = {
    users: Array<{
        id: number;
        name: string;
        email: string;
        role: RoleSummary; // { id, slug, name }
        is_active: boolean;
        invitation_status: 'active' | 'invited' | 'expired' | 'not_invited';
        invitation_expires_at: string | null; // hanya saat status invited
        can_resend_invitation: boolean; // password_set_at null dan is_active true
        two_factor_enabled: boolean;
        two_factor_method: 'totp' | 'email' | null; // hanya saat enabled
        two_factor_required: boolean; // role Admin/Manager
        created_at: string;
    }>,
    roles: Array<{
        id: number;
        slug: string;
        name: string;
        is_system: boolean;
    }>,
};
```

Urut nama lalu id. Tanpa pagination. Status undangan: `active` = `password_set_at` terisi; `invited` = undangan terbaru belum diterima dan belum kedaluwarsa; `expired` = undangan terbaru sudah lewat `expires_at`; `not_invited` = `password_set_at` null tanpa undangan.

### `POST /admin/users` — `admin.users.store`

Inertia. Permission: `users.manage`. Body: `{ name, email, role_id, is_active? }`. Tidak ada field password.

- `name` wajib 1–255; `email` wajib email valid, unik (lowercase); `role_id` wajib integer dan ada di `roles`; `is_active` boolean default true.
- Jika `is_active=true`: buat undangan 72 jam, kirim email via queue (`UserInvitationMail`) ke email user; `flash.success = "Pengguna dibuat. Email undangan dikirim."`. Jika `is_active=false`: tidak membuat undangan/email; `flash.success = "Pengguna dibuat. Akun nonaktif; aktifkan untuk mengirim undangan."`.
- Activity log `user_created` (metadata aman: `user_id`, `role_id`, `role`, `is_active`, `invited`), lalu `user_invitation_sent` bila email dijadwalkan. Password user diisi acak dan `password_set_at=null` sampai undangan diterima.

### `PUT /admin/users/{user}` — `admin.users.update`

Inertia. Permission: `users.manage`. Body: `{ name, email, role_id, is_active }`. Tidak ada field password.

- `password`/`password_confirmation` legacy diabaikan; reset password hanya lewat fitur lupa password.
- Jika user belum menentukan password (`password_set_at=null`): mengganti email atau role saat aktif, atau mengaktifkan kembali akun nonaktif, membuat undangan baru (menghapus undangan lama) dan mengirim email; menonaktifkan membatalkan undangan belum diterima. Jika user sudah punya password, perubahan email/role/status tidak mengirim undangan.
- Proteksi: user tidak dapat menonaktifkan atau mengubah role dirinya sendiri; perubahan yang membuat tidak ada Admin aktif tersisa ditolak. Error pada field `is_active` atau `role_id`.
- Sukses: redirect back `flash.success = "Pengguna diperbarui."`; activity log `user_updated` (+ `user_deactivated` bila berubah menjadi nonaktif, + `user_invitation_cancelled`/`user_invitation_sent`/`user_invitation_resent` sesuai transisi).
- Tidak ada route hapus user.

### `POST /admin/users/{user}/invitation` — `admin.users.invitation.resend`

Inertia. Permission: `users.manage`.

- Hanya untuk user `is_active=true` dan `password_set_at=null`; menghapus undangan lama yang belum diterima, membuat token baru 72 jam, mengirim email, activity log `user_invitation_resent`. Sukses redirect back `flash.success = "Undangan dikirim ulang ke email pengguna."`.
- Jika user sudah punya password → redirect back `flash.error`; jika user nonaktif → redirect back `flash.error`; tidak ada email terkirim.

### `POST /admin/users/{user}/two-factor/reset` — `admin.users.two-factor.reset`

Inertia. Permission: `users.manage` (Policy `update` user).

- Menghapus seluruh state 2FA pengguna lain (metode aktif, secret, setup tertunda, recovery code, kode email) dan mencatat activity log `two_factor_reset` (metadata `user_id`, `previous_method` bila ada; tanpa secret/kode/email). Pengguna dengan role wajib harus mengaktifkan ulang 2FA pada login berikutnya.
- Mereset diri sendiri lewat route ini ditolak: redirect back `flash.error = "Gunakan menu Keamanan untuk mengubah autentikasi dua langkah akun Anda sendiri."` Pengguna tanpa `users.manage` → 403.
- Sukses → redirect back `flash.success = "Autentikasi dua langkah pengguna berhasil direset."`; bila pengguna belum mengaktifkan 2FA → redirect back `flash.info = "Pengguna belum mengaktifkan autentikasi dua langkah."`.

### `GET /admin/roles` — `admin.roles.index`

Halaman: `admin/roles/index`. Permission: `roles.manage`.

```ts
props = {
    roles: Array<{
        id: number;
        name: string;
        slug: string;
        description: string | null;
        is_system: boolean;
        users_count: number;
        permissions: string[]; // daftar key permission; role sistem Admin selalu semua key
        updated_at: string;
    }>,
    permissions: Array<{
        key: string;
        group: string;
        label: string;
        description: string;
    }>,
};
```

Urut `is_system` desc lalu `id`. Role Admin sistem tidak dapat diubah/dihapus; role yang masih dipakai pengguna tidak dapat dihapus.

### `POST /admin/roles` — `admin.roles.store`

Inertia. Permission: `roles.manage`. Body: `{ name, description?, permissions? }` (`permissions` array key valid dari katalog). `name` wajib 1–100 unik; slug dibuat otomatis dari nama; role kustom `is_system=false`. Sukses redirect back `flash.success = "Role berhasil dibuat."`; activity log `role_created` (metadata `role_id`, `permission_keys`).

### `PUT /admin/roles/{role}` — `admin.roles.update`

Inertia. Permission: `roles.manage`. Body sama. Role Admin sistem ditolak (error `name`); perubahan permission langsung berlaku untuk pengguna role tersebut. Sukses redirect back `flash.success = "Role berhasil diperbarui."`; activity log `role_updated` (metadata `role_id`, `changed_fields`, `permission_keys`).

### `DELETE /admin/roles/{role}` — `admin.roles.destroy`

Inertia. Permission: `roles.manage`. Role Admin sistem ditolak; role dengan pengguna ditolak (error `role`). Sukses redirect back `flash.success = "Role berhasil dihapus."`; activity log `role_deleted` (metadata `role_id`, `role` slug).

## 7B. Admin - riwayat aktivitas

### `GET /admin/history` — `admin.history.index`

Halaman: `admin/history/index`. Permission: `history.view` (default Admin dan Manager). Hanya internal; tidak pernah tampil di halaman form publik.

Query filter (opsional): `user_id` (exists users), `action` (string aksi), `subject_type` (`form` | `submission` | `user` | `role` | `template`), `date_from`/`date_to` (`YYYY-MM-DD`, inklusif tanggal Asia/Jakarta; `date_from <= date_to`), `page`. Urut `created_at` desc lalu `id` desc, 20 per halaman.

```ts
type ActivityHistoryItem = {
    id: number;
    action: string;
    action_label: string;          // label Indonesia
    summary: string;               // ringkasan aman tanpa jawaban/email/IP
    actor: { id: number | null; name: string }; // null = "Pengunjung publik" (submit tamu) atau "Sistem"
    created_at: string;
    subject_type: 'form' | 'submission' | 'user' | 'role' | 'template' | null;
    subject_type_label: string | null;
    subject_label: string | null;
    subject_url: string | null;    // hanya jika viewer punya permission terkait
};

props = {
    filters: {
        user_id: number | null;
        action: string | null;
        subject_type: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    userOptions: Array<{ id: number; name: string }>;
    actionOptions: Array<{ value: string; label: string }>;
    subjectTypeOptions: Array<{ value: string; label: string }>;
    activities: {
        data: ActivityHistoryItem[];
        meta: { current_page: number; last_page: number; per_page: number; total: number };
        links: { prev: string | null; next: string | null };
    };
};
```

Log yang ditampilkan mencakup aksi form (`form_created`, `form_draft_saved`, `form_category_changed`, `form_asset_uploaded`, `form_published`, `form_archived`), template (`template_created`, `template_used`, `template_updated`, `template_deleted`), submission (`submission_submitted`, `submission_edited`, `submission_recorded`, `submission_unrecorded`, `submission_deleted`, `submission_restored`, `submission_exported`), pengguna/undangan, role, email konfirmasi, sinkronisasi Google Sheets, integrasi Google Tag Manager (`form_gtm_updated`), integrasi Meta Pixel (`form_meta_pixel_updated`), integrasi Telegram (`telegram_bot_updated`, `telegram_bot_status_updated`, `telegram_bot_deleted`, `form_telegram_updated`), integrasi n8n (`form_n8n_updated`), penghapusan form (`form_deleted`), dan 2FA (`two_factor_enabled`, `two_factor_switched`, `two_factor_disabled`, `two_factor_recovery_used`, `two_factor_recovery_regenerated`, `two_factor_reset`, `two_factor_email_failed`). `subject_url` hanya diisi jika viewer punya permission untuk membuka objek tersebut (`forms.manage`, `submissions.view`/`submissions.delete`, `users.manage`, `roles.manage`, `forms.templates.manage`). Migration backfill menambahkan log `form_created` untuk form lama yang belum punya log tersebut dengan waktu pembuatan asli dan `metadata.backfilled=true`.

## 8. Ringkasan route name

```text
home
regions.index
forms.index
forms.submissions.index
forms.fill                 # GET /{form} (URL kanonik)
forms.fill.legacy.main     # GET /forms/{form} -> 301 ke /{form} (query dipertahankan)
forms.fill.legacy          # GET /forms/{form}/fill -> 301 ke /{form} (query dipertahankan)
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
admin.forms.destroy
admin.forms.preview
admin.forms.assets.store

submissions.index
submissions.export
submissions.show
submissions.edit
submissions.update
submissions.destroy
submissions.restore
submissions.recording.update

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
admin.forms.google-sheet.connect
admin.google.callback
admin.google.accounts.disconnect
admin.google.picker-token
admin.google.spreadsheets.sheets
admin.google.spreadsheets.store

admin.forms.google-tag-manager.edit
admin.forms.google-tag-manager.update

admin.forms.meta-pixel.edit
admin.forms.meta-pixel.update

admin.integrations.telegram.edit
admin.integrations.telegram.update
admin.integrations.telegram.status
admin.integrations.telegram.destroy
admin.forms.telegram.edit
admin.forms.telegram.update
admin.forms.telegram.discover
admin.forms.telegram.test

admin.forms.n8n.edit
admin.forms.n8n.update
admin.forms.n8n.test
admin.forms.n8n.secret
admin.forms.n8n.resend

admin.settings.social-media.edit
admin.settings.social-media.update
admin.settings.payment.edit
admin.settings.payment.update

forms.embed.submit
files.embed.store

admin.users.index
admin.users.store
admin.users.update
admin.users.invitation.resend
admin.users.two-factor.reset
admin.roles.index
admin.roles.store
admin.roles.update
admin.roles.destroy
admin.history.index
invitation.accept
invitation.store
two-factor.challenge
two-factor.challenge.store
two-factor.challenge.resend
security.edit
user-password.update
settings.two-factor.setup
settings.two-factor.confirm
settings.two-factor.pending.destroy
settings.two-factor.email-code
settings.two-factor.disable
settings.two-factor.recovery-codes
```
