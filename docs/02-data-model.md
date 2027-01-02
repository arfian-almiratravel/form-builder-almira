# 02 — Data Model

Database: MySQL 8.x, InnoDB, utf8mb4. Semua waktu disimpan dalam UTC dan ditampilkan Asia/Jakarta. Jawaban, schema, dan metadata memakai kolom JSON.

## 1. ERD ringkas

```text
users 1──* forms (created_by)
users 1──* form_templates (created_by)
forms 1──* form_versions
forms 1──* form_assets
forms 1──* submissions
form_versions 1──* submissions
forms 1──* submission_imports
form_versions 1──* submission_imports
submission_imports 1──* submission_import_errors
submission_imports 1──* submissions
form_versions 1──* files
users 1──* submission_drafts
forms 1──* submission_drafts
form_versions 1──* submission_drafts

submissions 1──* submission_revisions
submissions 1──* files
users 1──* submissions (created_by, last_edited_by, recorded_by)
users 1──* submission_revisions (edited_by)
users 1──* files (uploaded_by)
users 1──* activity_logs
users 1──* social_media_settings (updated_by)
users 1–* payment_settings (updated_by)
roles 1──* users (role_id)
roles *──* permissions (permission_role)
users 1──* user_invitations

provinces 1──* regencies 1──* districts 1──* villages
```

## 2. Tabel

### 2.1 `users`

| Kolom                              | Tipe                       | Aturan                                                                                         |
| ---------------------------------- | -------------------------- | ---------------------------------------------------------------------------------------------- |
| `id`                               | bigint unsigned PK         |                                                                                                |
| `name`                             | varchar(255)               | wajib                                                                                          |
| `email`                            | varchar(255)               | unique, wajib                                                                                  |
| `email_verified_at`                | timestamp nullable         | terisi saat undangan diterima (verifikasi email tidak diwajibkan untuk login)                  |
| `password`                         | varchar(255)               | hashed; untuk user undangan berisi nilai acak sampai password dibuat                           |
| `role_id`                          | FK `roles.id`              | wajib; restrict on delete                                                                      |
| `password_set_at`                  | timestamp nullable         | `null` = belum membuat password (masih diundang); backfill user lama                           |
| `is_active`                        | boolean                    | default `true`                                                                                 |
| `two_factor_method`                | varchar(20) nullable       | metode 2FA aktif: `totp` (Google Authenticator) atau `email` (OTP Email); `null` = belum aktif |
| `two_factor_secret`                | text nullable              | secret TOTP aktif, terenkripsi (cast `encrypted`)                                              |
| `two_factor_pending_method`        | varchar(20) nullable       | metode yang sedang diaktivasi/diganti sebelum konfirmasi kode                                  |
| `two_factor_pending_secret`        | text nullable              | secret TOTP sementara, terenkripsi                                                             |
| `two_factor_confirmed_at`          | timestamp nullable         | terisi saat aktivasi 2FA terkonfirmasi                                                         |
| `two_factor_recovery_codes`        | text nullable              | JSON array hash bcrypt 8 recovery code sekali pakai, terenkripsi (cast `encrypted:array`)      |
| `two_factor_email_code_hash`       | varchar(255) nullable      | hash bcrypt OTP email 6 digit yang sedang berlaku                                              |
| `two_factor_email_code_expires_at` | timestamp nullable         | kedaluwarsa kode email (5 menit)                                                               |
| `two_factor_email_code_sent_at`    | timestamp nullable         | waktu kirim terakhir untuk cooldown kirim ulang 60 detik                                       |
| `two_factor_email_code_attempts`   | unsigned tinyint default 0 | jumlah percobaan salah; kode ditolak setelah 5 percobaan                                       |
| `remember_token`, `timestamps`     |                            | standar Laravel                                                                                |

Aturan:

- Registrasi publik tidak tersedia. User dibuat Admin di `/admin/users` (atau seeder lokal) tanpa input password; user aktif menerima email undangan membuat password sendiri.
- Akun `is_active=false` tidak dapat login; sesi aktif ditolak di route berikutnya.
- Role Admin adalah role sistem (`is_system=true`) dengan semua permission; role lain dinamis dari tabel `roles`/`permissions`.
- Admin tidak dapat menonaktifkan atau mengubah role dirinya sendiri, dan perubahan yang menghilangkan Admin aktif terakhir ditolak.
- Email unik case-insensitive (normalisasi lowercase saat simpan).
- User dengan `password_set_at=null` yang masih aktif dianggap `invited`/`expired` sesuai undangan; mengganti email/role atau mengaktifkan kembali mengirim undangan baru; menonaktifkan membatalkan undangan yang belum diterima.
- Reset password setelah akun aktif memakai alur lupa password yang sudah ada.
- **2FA**: role Admin dan Manager wajib mengaktifkan 2FA (`two_factor_confirmed_at` + metode valid); role lain opsional. Satu metode aktif per user (`totp` atau `email`); pengguna dapat berganti metode dengan verifikasi password saat ini + kode metode aktif (atau recovery code), dan metode email mengirim OTP ke email terdaftar. 8 recovery code dibuat saat aktivasi/penggantian/regenerasi dan hanya ditampilkan sekali. Role wajib tidak dapat menonaktifkan 2FA. Admin dengan `users.manage` dapat mereset 2FA pengguna lain (bukan diri sendiri lewat menu Pengguna). Secret, kode OTP, recovery code, dan hash tidak pernah masuk log/metadata aktivitas.

### 2.1b `roles`, `permissions`, `permission_role`

| Tabel             | Kolom                                                                                                | Aturan                                                                              |
| ----------------- | ---------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `permissions`     | `id`, `key` unique (100), `group` (50), `label` (100), `description` nullable, timestamps            | katalog permission tetap di `App\Support\PermissionCatalog`                         |
| `roles`           | `id`, `name` unique (100), `slug` unique (100), `description` nullable, `is_system` bool, timestamps | role Admin sistem tidak dapat diubah/dihapus; role dipakai user tidak dapat dihapus |
| `permission_role` | `role_id` FK cascade, `permission_id` FK cascade, primary key gabungan                               | pemetaan permission per role                                                        |

Permission default: `forms.manage`, `forms.publish`, `forms.categories.manage`, `forms.templates.manage`, `submissions.view`, `submissions.export`, `submissions.edit`, `submissions.delete`, `submissions.import`, `users.manage`, `roles.manage`, `google_sheets.manage`, `google_tag_manager.manage`, `meta_pixel.manage`, `telegram.manage`, `history.view`. Permission `submissions.import` berada di grup Submission dan default hanya dimiliki role Admin (dapat diberikan ke role kustom lewat `/admin/roles`); `google_tag_manager.manage`, `meta_pixel.manage`, dan `telegram.manage` berada di grup Integrasi dan default hanya dimiliki role Admin.

Role seed: Admin (sistem, semua permission), CS (`submissions.view`, `submissions.export`, `submissions.edit`), Operasional (`forms.manage`, `forms.publish`, `submissions.view`, `submissions.export`, `submissions.edit`, `submissions.delete`), Manager (permission Operasional + `forms.categories.manage`, `forms.templates.manage`, `history.view`). User lama dipetakan `admin` → Admin dan `cs` → CS tanpa kehilangan data.

### 2.1c `user_invitations`

| Kolom                      | Tipe                   | Aturan                                              |
| -------------------------- | ---------------------- | --------------------------------------------------- |
| `id`                       | bigint unsigned PK     |                                                     |
| `user_id`                  | FK `users.id` cascade  | pengguna yang diundang                              |
| `token_hash`               | char(64) unique        | SHA-256 token; token mentah hanya dikirim via email |
| `expires_at`               | timestamp, index       | kedaluwarsa 72 jam sejak dibuat                     |
| `accepted_at`              | timestamp nullable     | terisi saat password berhasil dibuat (single-use)   |
| `created_by`               | FK `users.id` nullable | Admin pengirim undangan                             |
| `created_at`, `updated_at` | timestamp              |                                                     |

Aturan: pengiriman ulang/perubahan email/role membuat token baru dan menghapus undangan lama yang belum diterima; undangan kedaluwarsa/diterima tidak dapat dipakai lagi; token mentah tidak pernah disimpan di DB/log/activity metadata.

### 2.1a `form_categories`

| Kolom                      | Tipe               | Aturan                                                              |
| -------------------------- | ------------------ | ------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK |                                                                     |
| `name`                     | varchar(100)       | wajib, unik (case-insensitive collation)                            |
| `sort_order`               | unsigned int       | default 0; urut tampilan                                            |
| `is_active`                | boolean            | default true; kategori nonaktif tidak dapat dipilih untuk form baru |
| `created_at`, `updated_at` | timestamp          |                                                                     |

Tidak ada hard delete; minimal satu kategori aktif harus tersedia. Kategori awal: `Umum`, `Haji`, `Umroh`.

### 2.2 `forms`

| Kolom                      | Tipe                                           | Aturan                                                                                                                                                                                                                                                                             |
| -------------------------- | ---------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                             |                                                                                                                                                                                                                                                                                    |
| `category_id`              | FK `form_categories.id` restrict               | wajib; satu form satu kategori                                                                                                                                                                                                                                                     |
| `slug`                     | varchar(120), unique                           | wajib; dibuat otomatis dari `name` saat form dibuat (lowercase, huruf/angka/tanda hubung; duplikat diberi akhiran `-2`, `-3`, dst; nama yang bentrok dengan segmen root aplikasi seperti `login`/`admin`/`forms` mendapat akhiran `-form`); identitas URL publik kanonik `/{slug}` |
| `name`                     | varchar(255)                                   | wajib                                                                                                                                                                                                                                                                              |
| `description`              | text nullable                                  |                                                                                                                                                                                                                                                                                    |
| `status`                   | enum/varchar                                   | `draft`, `published`, `archived`; default `draft`                                                                                                                                                                                                                                  |
| `gtm_enabled`              | boolean                                        | default `false`; aktif/nonaktif integrasi Google Tag Manager untuk form ini                                                                                                                                                                                                        |
| `gtm_container_id`         | varchar(20) nullable                           | Container ID GTM tervalidasi format `GTM-XXXXXXX` (uppercase); bukan bagian schema/versi dan tidak disalin saat membuat form dari template                                                                                                                                         |
| `meta_pixel_enabled`       | boolean                                        | default `false`; aktif/nonaktif integrasi Meta Pixel untuk form ini                                                                                                                                                                                                                |
| `meta_pixel_id`            | varchar(20) nullable                           | Pixel ID Meta tervalidasi hanya angka 10-20 digit; bukan bagian schema/versi dan tidak disalin saat membuat form dari template                                                                                                                                                     |
| `meta_pixel_submit_event`  | varchar(50)                                    | default `Almira.FormSubmitted`; event Meta Pixel saat submit berhasil (custom `Almira.FormSubmitted` atau event standar Meta selain `PageView`); bukan schema/versi dan tidak disalin template                                                                                     |
| `telegram_enabled`         | boolean                                        | default `false`; aktif/nonaktif notifikasi Telegram untuk form ini; bukan schema/versi dan tidak disalin template                                                                                                                                                                  |
| `telegram_recipients`      | JSON nullable                                  | daftar chat tujuan `[{chat_id, title, type}]` (maks 20; `chat_id` string angka boleh negatif untuk grup); bukan schema/versi dan tidak disalin template                                                                                                                            |
| `n8n_enabled`              | boolean                                        | default `false`; aktif/nonaktif pengiriman webhook n8n untuk form ini; bukan schema/versi dan tidak disalin template                                                                                                                                                               |
| `n8n_webhook_url`          | varchar(2048) nullable                         | URL Webhook Trigger n8n (wajib `https://` publik saat aktif, tanpa userinfo/localhost/IP privat); bukan schema/versi dan tidak disalin template                                                                                                                                    |
| `n8n_secret`               | text nullable                                  | secret header `X-Almira-Token`; disimpan terenkripsi (cast `encrypted`), tidak pernah dikirim balik ke browser setelah ditampilkan sekali, tidak ditulis ke log/activity metadata; bukan schema/versi dan tidak disalin template                                                   |
| `current_version_id`       | bigint unsigned nullable FK `form_versions.id` | versi published yang sedang aktif                                                                                                                                                                                                                                                  |
| `created_by`               | FK `users.id`                                  |                                                                                                                                                                                                                                                                                    |
| `created_at`, `updated_at` | timestamp                                      |                                                                                                                                                                                                                                                                                    |

Index: `status`, `current_version_id`, `slug` (unique).

Aturan tambahan: konfigurasi Google Tag Manager disimpan di kolom `forms.gtm_enabled` dan `forms.gtm_container_id`, tidak ikut di `form_versions.schema` (tidak berubah saat publish/versi baru), tidak disalin saat membuat form dari template, dan hanya dimuat di halaman publik `/{slug}` untuk pengunjung tamu saat form `published` serta integrasi aktif. Validasi Container ID ketat `^GTM-[A-Z0-9]{7}$`. Konfigurasi Meta Pixel mengikuti pola yang sama di `forms.meta_pixel_enabled`, `forms.meta_pixel_id`, dan `forms.meta_pixel_submit_event` dengan validasi `^[0-9]{10,20}$`; base code Pixel hanya dimuat untuk tamu di halaman publik `/{slug}` saat form `published` dan integrasi aktif. Pilihan event submit disimpan di `forms.meta_pixel_submit_event` (default `Almira.FormSubmitted`) dan divalidasi terhadap daftar tetap: `Almira.FormSubmitted`, `ViewContent`, `AddToCart`, `InitiateCheckout`, `AddCustomerInfo`, `AddPaymentInfo`, `Purchase`, `AddToWishlist`, `Lead`, `CompleteRegistration`, `Contact`, `CustomizeProduct`, `Donate`, `FindLocation`, `Schedule`, `Search`, `StartTrial`, `Subscribe` (semua event standar dari Opsi B; `PageView` tetap event page load terpisah).

Penghapusan permanen form: **semua form dapat dihapus permanen dalam status apa pun (`draft`, `published`, `archived`), termasuk yang sudah memiliki submission/responden**, tanpa perlu diarsipkan terlebih dahulu, oleh pengguna dengan permission `forms.manage`; konfirmasi wajib mengetik nama form yang sama persis. Penghapusan dalam satu transaksi menghapus form, seluruh `form_versions` (termasuk published/archived), `submission_drafts`, `form_assets` + file fisiknya, seluruh `submissions` (aktif maupun soft-deleted) beserta `submission_revisions`, `telegram_notification_logs`, `n8n_deliveries`, `form_sheet_sync_logs`, `files` + file fisiknya, `form_sheet_integrations`, serta `submission_imports`/`submission_import_errors` + file import privatnya; file fisik dihapus setelah commit. Log aktivitas lama dan `form_deleted` tetap disimpan untuk audit.

Catatan slug: form lama di-backfill dari `name` saat migration; slug tidak berubah saat kategori, isi form, atau nomor revisi berubah. Slug yang sama dengan segmen root aplikasi (daftar reserved di `Form::RESERVED_SLUGS`, mis. `login`, `admin`, `settings`, `forms`, `submissions`, `embed`, `files`, `form-assets`, `regions`, `guest-files`, `up`, `build`, `storage`, `api`) tidak dibuat untuk form baru dan otomatis memakai akhiran `-form`; route root `GET /{form}` memakai pola yang mengecualikan segmen reserved tersebut sehingga route statis tetap menang.

Catatan siklus FK: migration membuat `forms` lebih dulu tanpa FK `current_version_id`, lalu `form_versions`, lalu menambahkan FK (atau constraint ditambahkan di migration terpisah).

### 2.3 `form_versions`

| Kolom                      | Tipe                   | Aturan                                                                                                                                                      |
| -------------------------- | ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK     |                                                                                                                                                             |
| `form_id`                  | FK `forms.id` cascade  |                                                                                                                                                             |
| `version_no`               | unsigned int           | unique per form; mulai 1; snapshot internal (naik setiap publish)                                                                                           |
| `revision_no`              | unsigned int nullable  | nomor revisi bisnis yang ditampilkan; diisi saat published (aturan: v1 sampai ada submission; setelah itu naik hanya untuk perubahan struktur/aturan field) |
| `status`                   | enum/varchar           | `draft`, `published`, `archived`                                                                                                                            |
| `schema`                   | JSON                   | dokumen schema form (`docs/03-form-schema.md`)                                                                                                              |
| `published_at`             | timestamp nullable     | terisi saat published                                                                                                                                       |
| `published_by`             | FK `users.id` nullable |                                                                                                                                                             |
| `created_at`, `updated_at` | timestamp              |                                                                                                                                                             |

Unique: `(form_id, version_no)`. Index: `(form_id, status)`.

Siklus versi:

1. Form baru dibuat → `forms.status=draft`, `current_version_id=null`, satu `form_versions` v1 `status=draft`.
2. Builder selalu mengedit versi `draft` milik form. Hanya ada satu versi `draft` per form.
3. Publish:
    - Validasi penuh schema draft.
    - Versi published lama (jika ada) → `archived`.
    - Versi draft → `published`, isi `published_at`, `published_by`.
    - `forms.current_version_id` = versi yang baru published; `forms.status=published`.
    - Buat versi draft baru `version_no = published.version_no + 1` dengan salinan schema published.
    - Semua dalam satu transaksi.
4. Versi `published` dan `archived` tidak boleh diubah schema-nya.
5. Arsip form (`POST /admin/forms/{form}/archive`): `forms.status=archived`; form hilang dari daftar CS; submission dan versi tetap. Publish/arsip ulang di luar scope MVP.

### 2.4 `form_assets`

| Kolom                      | Tipe                  | Aturan            |
| -------------------------- | --------------------- | ----------------- |
| `id`                       | bigint unsigned PK    |                   |
| `form_id`                  | FK `forms.id` cascade |                   |
| `uploaded_by`              | FK `users.id`         |                   |
| `original_name`            | varchar(255)          | nama asli file    |
| `disk`                     | varchar(50)           | nama disk Laravel |
| `path`                     | varchar(500)          | path privat       |
| `mime_type`                | varchar(100)          | jpeg/png/webp     |
| `size_bytes`               | unsigned bigint       | maks 4 MB         |
| `created_at`, `updated_at` | timestamp             |                   |

Aset yang direferensikan schema draft/published tidak dihapus otomatis. Jika aset dihapus dari schema, file fisik boleh dibiarkan (MVP).

### 2.4a `form_templates`

| Kolom                      | Tipe                   | Aturan                                                                                                                  |
| -------------------------- | ---------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK     |                                                                                                                         |
| `name`                     | varchar(150), unique   | wajib; nama template unik                                                                                               |
| `description`              | varchar(500) nullable  | deskripsi opsional                                                                                                      |
| `schema`                   | JSON                   | salinan draft kerja terbaru form saat dijadikan template (sections, fields, options, validation, visibleWhen, settings) |
| `created_by`               | FK `users.id` restrict | Admin pembuat template                                                                                                  |
| `created_at`, `updated_at` | timestamp              |                                                                                                                         |

Aturan:

- Template hanya dapat dibuat, dipakai, diubah, dan dihapus oleh Admin; CS dan guest ditolak.
- Schema template adalah snapshot mandiri: perubahan pada form sumber setelahnya tidak mengubah template.
- `assetId` di schema template menunjuk aset milik form sumber. Saat template dipakai membuat form baru, setiap aset yang direferensikan disalin ke `form_assets` milik form baru (file disalin ke `forms/{newFormId}/...`) dan semua `assetId` di schema di-remap ke ID aset baru. Jika aset sumber tidak ditemukan, `assetId` menjadi `null`.
- `settings.header.title` form baru diganti dengan nama form baru; pengaturan lain disalin dari template.
- Template dapat dihapus permanen; form yang pernah dibuat darinya tidak terpengaruh.

### 2.4b `form_sheet_integrations`

| Kolom                      | Tipe                                           | Aturan                                                                  |
| -------------------------- | ---------------------------------------------- | ----------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                             |                                                                         |
| `form_id`                  | FK `forms.id` cascade, index                   | satu form dapat memiliki beberapa koneksi Google Sheets                 |
| `name`                     | varchar(100) nullable                          | nama koneksi yang tampil di UI; data lama diisi `Spreadsheet Utama`     |
| `auth_type`                | varchar(20) default `service_account`          | `service_account` (legacy) atau `oauth` (akun Google Admin)             |
| `google_account_id`        | FK `google_accounts.id` nullable, nullOnDelete | akun Google pemilik token untuk koneksi `oauth`                         |
| `spreadsheet_id`           | varchar(255)                                   | ID spreadsheet Google (dinormalisasi dari link/ID)                      |
| `sheet_name`               | varchar(100)                                   | nama tab; karakter `[ ] : * ? / \` tidak diizinkan                      |
| `is_active`                | boolean default false                          | jika aktif, event submission disinkronkan otomatis lewat queue          |
| `export_existing`          | boolean default true                           | saat aktivasi/perubahan spreadsheet-tab, submission lama di-backfill    |
| `sheet_id`                 | unsigned bigint nullable                       | numeric sheetId Google untuk hapus baris                                |
| `field_columns`            | JSON nullable                                  | daftar field aplikasi yang dikenal di sheet (`[{key,label}]`)           |
| `app_columns_count`        | unsigned int default 0                         | jumlah kolom aplikasi yang ditemukan di header sheet saat sync terakhir |
| `last_synced_at`           | timestamp nullable                             | terakhir sinkronisasi sukses                                            |
| `sync_status`              | varchar(20) default `idle`                     | `idle`/`queued`/`running`/`completed`/`failed`                          |
| `sync_total`               | unsigned int default 0                         | total submission aktif saat Sync semua dimulai                          |
| `sync_processed`           | unsigned int default 0                         | jumlah submission yang sudah diproses pada Sync semua                   |
| `sync_started_at`          | timestamp nullable                             |                                                                         |
| `sync_finished_at`         | timestamp nullable                             |                                                                         |
| `last_error`               | text nullable                                  | pesan error aman terakhir (tanpa PII)                                   |
| `last_error_at`            | timestamp nullable                             |                                                                         |
| `created_by`               | FK `users.id` restrict                         | Admin pembuat                                                           |
| `updated_by`               | FK `users.id` nullable                         | Admin terakhir yang mengubah                                            |
| `created_at`, `updated_at` | timestamp                                      |                                                                         |

Aturan: satu form boleh punya banyak koneksi (kombinasi `form_id + spreadsheet_id + sheet_name` unik, dicek di aplikasi). Kolom aplikasi dikenali dari nama header sehingga boleh dipindah; kolom field yang dihapus tidak ditulis ulang, kolom field baru ditambahkan di ujung kanan, dan kolom manual Admin dipertahankan. Kolom `submission_id` wajib ada sebagai kunci baris. Soft delete menghapus baris dari sheet; restore menambahkan kembali. Sync semua melakukan rekonsiliasi baris stale dan berjalan per-chunk lewat queue. Kredensial Service Account tidak disimpan di database.

### 2.4c `google_accounts`

| Kolom                      | Tipe                  | Aturan                                                                  |
| -------------------------- | --------------------- | ----------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK    |                                                                         |
| `user_id`                  | FK `users.id` cascade | Admin yang menghubungkan akun Google                                    |
| `google_user_id`           | varchar(191)          | ID unik akun Google (`sub`)                                             |
| `email`                    | varchar(255)          | email akun Google                                                       |
| `name`                     | varchar(255) nullable | nama profil Google                                                      |
| `avatar_url`               | varchar(500) nullable | URL foto profil Google                                                  |
| `access_token`             | text nullable         | token akses, disimpan terenkripsi (cast `encrypted`)                    |
| `refresh_token`            | text nullable         | refresh token, disimpan terenkripsi (cast `encrypted`)                  |
| `token_expires_at`         | timestamp nullable    | waktu kedaluwarsa access token                                          |
| `scopes`                   | text nullable         | scope OAuth yang diberikan                                              |
| `needs_reconnect_at`       | timestamp nullable    | diisi saat refresh token gagal/izin dicabut; UI meminta hubungkan ulang |
| `last_used_at`             | timestamp nullable    | terakhir token dipakai                                                  |
| `created_at`, `updated_at` | timestamp             |                                                                         |

Unique: `(user_id, google_user_id)`. Index: `email`. Aturan: token tidak pernah disimpan plaintext; disconnect akun menonaktifkan koneksi `oauth` yang memakainya dan menghapus akun. OAuth client ID/secret dan Google Picker API key disimpan di env server, bukan database.

### 2.4d `form_sheet_sync_logs`

| Kolom                       | Tipe                                    | Aturan                                   |
| --------------------------- | --------------------------------------- | ---------------------------------------- |
| `id`                        | bigint unsigned PK                      |                                          |
| `form_sheet_integration_id` | FK `form_sheet_integrations.id` cascade | koneksi pemilik log                      |
| `submission_id`             | FK `submissions.id` cascade             | submission yang disinkronkan             |
| `status`                    | varchar(20) default `pending`           | `pending`/`delivered`/`failed`/`deleted` |
| `attempts`                  | unsigned int default 0                  | jumlah percobaan sinkronisasi            |
| `last_error`                | text nullable                           | pesan error aman terakhir                |
| `last_attempt_at`           | timestamp nullable                      | terakhir dicoba                          |
| `delivered_at`              | timestamp nullable                      | terakhir sukses dikirim ke sheet         |
| `created_at`, `updated_at`  | timestamp                               |                                          |

Aturan: satu baris log per `(koneksi, submission)`, di-update setiap percobaan. Log dipakai untuk UI status per submission dan tombol **Kirim ulang**; log ikut terhapus saat koneksi atau submission dihapus permanen.

### 2.5 Master wilayah

Empat tabel dengan kode wilayah sebagai primary key string:

- `provinces`: `code` varchar(10) PK, `name` varchar(100).
- `regencies`: `code` varchar(10) PK, `province_code` FK `provinces.code`, `name` varchar(100). Index `province_code`, `name`.
- `districts`: `code` varchar(10) PK, `regency_code` FK `regencies.code`, `name` varchar(100). Index `regency_code`, `name`.
- `villages`: `code` varchar(15) PK, `district_code` FK `districts.code`, `name` varchar(150), `postal_code` varchar(10) nullable. Index `district_code`, `name`.

Aturan:

- Kode memakai kode resmi dataset yang dipilih (BPS/Kemendagri), disimpan sebagai string.
- Seeder idempotent (updateOrCreate/upsert). Dataset dicatat sumbernya di handoff T03-BE-FILL.
- Bentuk jawaban wilayah adalah kode wilayah; nama wilayah di-resolve dari tabel saat menampilkan/mengekspor.

### 2.6 `submission_drafts`

| Kolom                      | Tipe                  | Aturan                                         |
| -------------------------- | --------------------- | ---------------------------------------------- |
| `id`                       | bigint unsigned PK    |                                                |
| `form_id`                  | FK `forms.id` cascade |                                                |
| `form_version_id`          | FK `form_versions.id` | versi published saat draft dibuat/dimigrasikan |
| `user_id`                  | FK `users.id` cascade | pemilik draft                                  |
| `answers`                  | JSON                  | objek parsial; lihat `docs/03-form-schema.md`  |
| `created_at`, `updated_at` | timestamp             |                                                |

Unique: `(form_id, user_id)`. Index: `user_id`.

Aturan:

- Satu draft per user per form. Disimpan manual oleh pemilik.
- Draft hanya dapat dibaca/diubah pemiliknya. Admin dan CS lain tidak dapat melihat draft orang lain.
- Draft tidak wajib valid lengkap; hanya struktur dasar.
- Saat form menerbitkan versi published baru, draft lama dimigrasikan ketika pemilik membuka/menyimpan draft:
    - `form_version_id` diganti ke versi published terbaru.
    - Jawaban dipertahankan untuk field ID yang ada di versi baru **dan tipe field sama**; nilai yang tidak lagi valid bentuknya dibuang.
    - Field baru mulai kosong; field yang dihapus dibuang.
    - UI menampilkan notice bahwa form telah diperbarui.
- Submit sukses menghapus draft user untuk form tersebut.

### 2.7 `submissions`

| Kolom                      | Tipe                                              | Aturan                                                                                                        |
| -------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                                |                                                                                                               |
| `form_id`                  | FK `forms.id`                                     |                                                                                                               |
| `form_version_id`          | FK `form_versions.id`                             | versi saat submit pertama; tidak berubah saat edit                                                            |
| `created_by`               | FK `users.id` nullable                            | CS/Admin yang submit; `null` untuk pengisi publik (tanpa login)                                               |
| `guest_token`              | char(36) nullable                                 | token browser tamu untuk idempotency dan kepemilikan file                                                     |
| `submitter_ip`             | varchar(45) nullable                              | IP pengirim saat submit (IPv4/IPv6); `null` untuk data lama                                                   |
| `submitter_user_agent`     | varchar(512) nullable                             | User-Agent browser saat submit (dipotong maks 512); `null` data lama                                          |
| `submitter_page_url`       | varchar(2048) nullable                            | URL halaman pengiriman (landing page untuk embed, halaman form standalone); `null` jika tidak valid/data lama |
| `submitted_at`             | timestamp                                         | waktu submit final pertama                                                                                    |
| `current_revision_no`      | unsigned int                                      | default 1; menunjuk revisi aktif                                                                              |
| `last_edited_by`           | FK `users.id` nullable                            |                                                                                                               |
| `last_edited_at`           | timestamp nullable                                |                                                                                                               |
| `recorded_at`              | timestamp nullable                                | waktu ditandai **Sudah Dicatat**; `null` = **Belum Dicatat**                                                  |
| `recorded_by`              | FK `users.id` nullable                            | pengguna yang menandai Sudah Dicatat; `null` untuk data baseline                                              |
| `submission_import_id`     | FK `submission_imports.id` nullable, nullOnDelete | batch import asal bila submission hasil import historis                                                       |
| `import_source_id`         | varchar(191) nullable                             | kunci duplikat import per form: ID submission lama atau `hash:<sha256>`; unique `(form_id, import_source_id)` |
| `idempotency_key`          | char(36)                                          | unique; dikirim frontend saat submit                                                                          |
| `deleted_at`               | timestamp nullable                                | soft delete (hanya Admin)                                                                                     |
| `created_at`, `updated_at` | timestamp                                         |                                                                                                               |

Index: `(form_id, submitted_at)`, `created_by`, `deleted_at`, `form_version_id`, `guest_token`, `recorded_at`.

Aturan:

- Tidak menyimpan jawaban di tabel ini; jawaban ada di `submission_revisions`.
- `form_version_id` tidak pernah berubah. Edit setelah form punya versi baru tetap memakai versi submission ini.
- Soft delete hanya Admin; restore mengisi `deleted_at=null`. CS tidak dapat melihat/mengakses submission terhapus.
- `idempotency_key` mencegah submission ganda dari double click/retry. Key yang sama oleh user yang sama (atau tamu dengan `guest_token` yang sama) mengembalikan submission yang sudah ada; key milik user/tamu lain ditolak.
- **Status pencatatan** bersifat global per submission: `recorded_at = null` berarti **Belum Dicatat** (default untuk submission baru setelah fitur aktif), `recorded_at` terisi berarti **Sudah Dicatat**. Semua user aktif dengan permission `submissions.view` atau `submissions.delete` dapat mengubah status; perubahan mengisi/mengosongkan `recorded_at` dan `recorded_by`, dicatat di activity log (`submission_recorded`/`submission_unrecorded`). Migration mengisi `recorded_at = submitted_at` untuk data lama sebagai baseline Sudah Dicatat (`recorded_by = null`). Melihat detail/edit tidak mengubah status; edit tidak mengubah status; soft delete/restore tidak mengubah status; submission terhapus tidak dihitung di badge `submissionUnrecordedCount`.
- **Info pengiriman** disimpan pada submission saat dibuat (`status=created`) untuk semua submission (tamu maupun user login): `submitter_ip` dari `$request->ip()`, `submitter_user_agent` dari `User-Agent` (trim, maks 512 karakter), dan `submitter_page_url` dari field `page_url` yang dikirim frontend (standalone: URL halaman form; embed: URL halaman landing induk dari snippet WordPress via `postMessage`). URL hanya diterima jika `http`/`https` valid dan maks 2048 karakter; URL tidak valid/terlalu panjang diabaikan (`null`) tanpa menggagalkan submit. Retry idempotent/ edit tidak menimpa info pengiriman; data lama bernilai `null`. IP/UA/URL tidak masuk metadata activity log dan tidak ditambahkan ke kolom export.
- Tabel `submission_reads` dan kolom `users.submissions_new_since` dari fitur penanda baca per-user sudah dihapus oleh migration `2026_12_24_000016`.
- **Submission hasil import historis**: `submission_import_id` menunjuk batch `submission_imports`, `import_source_id` menyimpan ID submission lama (bila kolomnya dipetakan dan terisi) atau `hash:<sha256>` dari Waktu + pasangan label/nilai (atau seluruh kolom untuk mode kolom standar) sebagai kunci duplikat per form; unique `(form_id, import_source_id)` juga menghitung submission terhapus (soft delete). Baris duplikat dilewati. Nilai default: `created_by=null` (tampil Publik), `guest_token=null`, `submitter_ip`/`submitter_user_agent`/`submitter_page_url=null`, `recorded_at=submitted_at` (Sudah Dicatat), `recorded_by=null`, revisi 1 `edited_by=null`, `submitted_at` dari kolom Tanggal Submit Lama (Asia/Jakarta -> UTC) atau waktu import. Answers berisi seluruh field answerable (file upload `[]`, field tanpa mapping `null`) tanpa menegakkan required/min/max/conditional logic saat ini; tidak memicu email/Telegram/Google Sheets/Meta Pixel/GTM.

### 2.7a `telegram_bot_settings`

Konfigurasi satu bot Telegram global (satu baris; dibuat saat token pertama disimpan).

| Kolom                      | Tipe                                 | Aturan                                                                                                    |
| -------------------------- | ------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                   |                                                                                                           |
| `bot_token`                | text nullable                        | token bot dari @BotFather; disimpan terenkripsi (cast `encrypted`), tidak pernah dikirim ke browser/log   |
| `bot_username`             | varchar(64) nullable                 | username bot hasil verifikasi `getMe`                                                                     |
| `bot_name`                 | varchar(255) nullable                | nama bot hasil `getMe`                                                                                    |
| `is_active`                | boolean default `true`               | status bot global; `false` = dinonaktifkan sementara (token tetap, pengiriman berhenti sampai diaktifkan) |
| `updated_by`               | FK `users.id` nullable, nullOnDelete | Admin yang terakhir menyimpan token/mengubah status                                                       |
| `created_at`, `updated_at` | timestamp                            |                                                                                                           |

### 2.7b `telegram_notification_logs`

Riwayat pengiriman notifikasi Telegram per submission per chat tujuan.

| Kolom                      | Tipe                          | Aturan                                                                                 |
| -------------------------- | ----------------------------- | -------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK            |                                                                                        |
| `form_id`                  | FK `forms.id` cascade         |                                                                                        |
| `submission_id`            | FK `submissions.id` cascade   | satu baris per chat tujuan per submission (unique `submission_id, chat_id`)            |
| `chat_id`                  | varchar(64)                   | chat ID tujuan (angka, bisa negatif untuk grup)                                        |
| `chat_title`               | varchar(255) nullable         | nama grup/akun saat tujuan dipilih                                                     |
| `status`                   | varchar(20) default `pending` | `pending`, `sent`, `failed`, `cancelled` (dibatalkan karena bot dinonaktifkan/dihapus) |
| `attempts`                 | unsigned int default 0        | jumlah percobaan pengiriman                                                            |
| `error_message`            | text nullable                 | pesan error aman (tanpa token bot); `null` saat sukses                                 |
| `sent_at`                  | timestamp nullable            | waktu terkirim sukses                                                                  |
| `created_at`, `updated_at` | timestamp                     |                                                                                        |

Aturan Telegram:

- Token bot bersifat rahasia; disimpan terenkripsi dan tidak pernah muncul di props, log, pesan error, atau metadata activity log. Verifikasi token memakai `getMe`.
- `telegram_enabled=true` mensyaratkan minimal satu chat tujuan dan bot global tersimpan serta **aktif** (`is_active=true`).
- Notifikasi hanya dibuat untuk submission baru (`status=created`), untuk semua pengisi (tamu maupun user login); edit/delete/restore tidak membuat notifikasi.
- Job queue `SendTelegramSubmissionNotification` mengirim pesan ke tiap chat tujuan (diproses per baris log; baris `sent`/`cancelled` tidak dikirim ulang saat retry); kegagalan retryable (jaringan/429/5xx) di-retry dengan backoff; kegagalan tidak membatalkan submission dan tidak mengubah data jawaban. Jika bot nonaktif/tidak tersedia saat job berjalan, log `pending`/`failed` ditandai `cancelled` dengan alasan aman dan tidak ada pesan dikirim.
- **Nonaktifkan bot** (`PATCH /admin/integrations/telegram/status`): `is_active=false`; token, username/nama, konfigurasi per form (termasuk `telegram_enabled` dan `telegram_recipients`), serta log tetap; log `pending`/`failed` ditandai `cancelled` (`"Bot Telegram dinonaktifkan."`), log `sent` tidak berubah; submission baru tidak membuat notifikasi; aktifkan kembali melanjutkan notifikasi baru tanpa mengirim ulang log lama.
- **Hapus bot** (`DELETE /admin/integrations/telegram`, konfirmasi username bot): dalam transaksi menghapus baris `telegram_bot_settings` (token terenkripsi hilang), menonaktifkan `forms.telegram_enabled=false` pada semua form (daftar `telegram_recipients` dipertahankan), menandai log `pending`/`failed` menjadi `cancelled` (`"Bot Telegram dihapus."`), mempertahankan `telegram_notification_logs` dan log aktivitas `telegram_bot_deleted` (metadata aman `bot_username`, `bot_name`, `disabled_forms_count`). Bot di Telegram tidak ikut terhapus; pencabutan token dilakukan lewat @BotFather.
- Pesan Telegram memuat nama form, ID submission, waktu WIB, pengisi, dan seluruh jawaban terisi (label + nilai terformat, termasuk nama file); tanpa link detail; pesan dibatasi aman di bawah batas 4096 karakter Telegram; tidak ada token/URL bertanda tangan file.

### 2.7c `n8n_deliveries`

Riwayat pengiriman webhook n8n per event submission per form. Payload jawaban tidak disimpan di tabel ini.

| Kolom                      | Tipe                                 | Aturan                                                                                  |
| -------------------------- | ------------------------------------ | --------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                   |                                                                                         |
| `form_id`                  | FK `forms.id` cascade                |                                                                                         |
| `submission_id`            | FK `submissions.id` cascade nullable | null hanya untuk event non-submission (saat ini tidak dipakai; test ping tidak dicatat) |
| `event`                    | varchar(64)                          | `submission.created`                                                                    |
| `event_id`                 | uuid unique                          | idempotency/dedup untuk workflow n8n; retry otomatis memakai id yang sama               |
| `status`                   | varchar(20) default `pending`        | `pending`, `sent`, `failed`, `cancelled`                                                |
| `attempts`                 | unsigned int default 0               | jumlah percobaan pengiriman                                                             |
| `response_status`          | unsigned smallint nullable           | status HTTP terakhir dari webhook n8n                                                   |
| `error_message`            | text nullable                        | pesan error aman (tanpa token/secret/URL query); `null` saat sukses                     |
| `sent_at`                  | timestamp nullable                   | waktu terkirim sukses                                                                   |
| `created_at`, `updated_at` | timestamp                            |                                                                                         |

Aturan n8n:

- Integrasi bersifat outbound satu arah (Almira → n8n Webhook Trigger), tanpa API publik/inbound dan tanpa dependency baru. Permission `n8n.manage` (grup Integrasi; default hanya Admin; dapat diberikan ke role kustom).
- Konfigurasi per form: `n8n_enabled`, `n8n_webhook_url`, `n8n_secret` (terenkripsi). URL wajib `https://` publik valid maks 2048 karakter, tanpa userinfo, localhost, atau IP privat/reserved; pengiriman tidak mengikuti redirect dan timeout 10 detik. Secret dibuat otomatis saat URL/aktivasi pertama kali disimpan, ditampilkan sekali, dapat dibuat ulang, dan dikirim lewat header `X-Almira-Token`; nilai penuh tidak pernah muncul di log, props setelah ditampilkan sekali, atau metadata activity log.
- Event hanya untuk submission final baru (`status=created`, semua pengisi tamu maupun user login) setelah commit. Retry idempotent, edit, hapus/restore, import, dan test ping tidak membuat delivery submission.
- Payload `submission.created` memuat `event`, `event_id` (UUID), `sent_at` (ISO UTC), `form` (`id`, `slug`, `name`, `form_version_no` = nomor revisi bisnis), `submission` (`id`, `submitted_at`, `current_revision_no`, `respondent`, `respondent_user_id`, `is_guest`, `page_url`), `answers` (field terlihat saja: `field_id`, `key`, `label`, `type`, `value` kanonik, `display` hasil formatter export), dan `files` (metadata `field_id`, `file_id`, `original_name`, `mime_type`, `size_bytes`; tanpa isi file/URL unduhan). Field tersembunyi tidak dikirim; payload tidak disimpan di database.
- Job queue `SendN8nWebhook` (`tries=3`, backoff `[10, 60, 180]`) mengirim setelah commit. 2xx = `sent`; `408`/`429`/5xx/timeout/koneksi = retryable; 4xx lain = gagal permanen (`failed`); baris `sent`/`cancelled` tidak dikirim ulang. Jika integrasi dinonaktifkan atau konfigurasi tidak lengkap saat job berjalan, delivery `pending`/`failed` menjadi `cancelled` dengan alasan aman tanpa memanggil n8n; menonaktifkan integrasi juga membatalkan delivery `pending` form tersebut. Kegagalan n8n tidak pernah menggagalkan submission.
- `POST .../deliveries/{delivery}/resend` membuat baris delivery baru dengan `event_id` baru untuk submission yang sama (hanya saat integrasi aktif & terkonfigurasi), lalu meng-enqueue job; test ping (`event=test.ping`) dikirim sinkron dan tidak dicatat di `n8n_deliveries`.
- Log `form_n8n_updated` (metadata aman `form_id`, `n8n_enabled`, `webhook_configured`, `secret_generated`/`secret_rotated`; tanpa URL/secret) dicatat untuk perubahan konfigurasi/rotasi secret.

### 2.7c2 `social_media_settings`

Tautan akun sosial media resmi Almira Travel yang tampil global di halaman form publik. Satu baris singleton (dibuat oleh migration dengan tautan awal resmi; tidak disalin ke schema/versi form dan tidak memengaruhi submission).

| Kolom                      | Tipe                                 | Aturan                                                            |
| -------------------------- | ------------------------------------ | ----------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                   |                                                                   |
| `instagram_url`            | varchar(2048) nullable               | URL `https://` publik valid; kosong/null = ikon tidak ditampilkan |
| `tiktok_url`               | varchar(2048) nullable               | URL `https://` publik valid; kosong/null = ikon tidak ditampilkan |
| `facebook_url`             | varchar(2048) nullable               | URL `https://` publik valid; kosong/null = ikon tidak ditampilkan |
| `youtube_url`              | varchar(2048) nullable               | URL `https://` publik valid; kosong/null = ikon tidak ditampilkan |
| `linkedin_url`             | varchar(2048) nullable               | URL `https://` publik valid; kosong/null = ikon tidak ditampilkan |
| `updated_by`               | FK `users.id` nullable, nullOnDelete | Admin terakhir yang menyimpan pengaturan                          |
| `created_at`, `updated_at` | timestamp                            |                                                                   |

Aturan sosial media:

- Urutan tampilan platform: Instagram, TikTok, Facebook, YouTube, LinkedIn. Hanya platform dengan URL terisi yang dikirim/ditampilkan; tautan dibuka di tab baru dengan `rel="noopener noreferrer"`.
- Tampil di sisi kanan footer form (bar footer `settings.footer` yang sama dengan teks `PT. Almira Berkah Abadi`, memakai warna latar dan warna teks kontras footer) pada halaman form mandiri (`GET /{slug}`), dengan layout grid 3 kolom: teks footer tetap di tengah dan ikon di pojok kanan. Bila teks footer kosong tetapi ada URL aktif, footer tetap dirender dengan ikon di kanan. Tampil juga sebagai bar footer di layar sukses setelah submit. Tidak ditampilkan pada mode embed (`?embed=1`) karena landing page induk sudah memiliki footer sendiri.
- Validasi URL memakai aturan `https://` publik yang sama dengan webhook n8n: maksimal 2048 karakter, tanpa spasi/userinfo, menolak `http://`, `localhost`, IP privat/reserved. String kosong dinormalisasi menjadi `null`.
- Permission `social_media.manage` (grup Administrasi; default hanya Admin; dapat diberikan ke role kustom). Perubahan mencatat activity log `social_media_updated` dengan metadata aman `{configured_platforms, configured_count}` tanpa URL.

### 2.7c3 `payment_settings`

Informasi pembayaran resmi Almira Travel (rekening bank dan panduan pembayaran) yang tampil global pada blok presentasi `payment_info`. Satu baris singleton (dibuat oleh migration dengan 13 rekening awal; tidak disalin ke schema/versi form dan tidak memengaruhi submission).

| Kolom                      | Tipe                                 | Aturan                                                                                         |
| -------------------------- | ------------------------------------ | ---------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                   |                                                                                                |
| `accounts`                 | json nullable                        | array rekening maks 30; setiap item `{bank, branch, currency, account_number, account_holder}` |
| `guide`                    | text nullable                        | panduan pembayaran teks biasa, maks 5000 karakter; kosong dinormalisasi menjadi `null`         |
| `updated_by`               | FK `users.id` nullable, nullOnDelete | Admin terakhir yang menyimpan pengaturan                                                       |
| `created_at`, `updated_at` | timestamp                            |                                                                                                |

Aturan informasi pembayaran:

- Setiap rekening: `bank` wajib string 1–80 karakter; `branch` opsional string maks 80 karakter; `currency` opsional `IDR` atau `USD` (disimpan uppercase); `account_number` wajib 4–30 digit angka setelah spasi dan tanda hubung dihapus; `account_holder` wajib string 1–100 karakter. String di-trim, string kosong pada field opsional disimpan `null`.
- Urutan array `accounts` adalah urutan tampil. Maksimal 30 rekening; daftar kosong diperbolehkan.
- Migration awal mengisi 13 rekening resmi (6 rekening IDR dengan cabang, 1 rekening IDR tanpa cabang, dan 6 rekening USD tanpa cabang) dengan pemilik `PT. Almira Berkah Abadi`; nomor rekening BRI disimpan ternormalisasi `187101000038306`; `guide` awal `null`.
- Payload publik `{accounts: [{bank, branch, currency, account_number, account_holder}], guide: string|null}` dikirim langsung ke halaman form. Bila `accounts` kosong dan `guide` null, blok presentasi disembunyikan di halaman publik (mode preview menampilkan placeholder).
- Permission `payment.manage` (grup Administrasi; default hanya Admin; dapat diberikan ke role kustom). Perubahan mencatat activity log `payment_settings_updated` dengan metadata aman `{accounts_count, has_guide}` tanpa nomor rekening atau isi panduan.

### 2.7d `submission_imports`

Batch upload file CSV/XLSX form builder lama untuk diimpor sebagai submission historis ke satu form published.

| Kolom                                                                          | Tipe                           | Aturan                                                                                                            |
| ------------------------------------------------------------------------------ | ------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| `id`                                                                           | bigint unsigned PK             |                                                                                                                   |
| `form_id`                                                                      | FK `forms.id` cascade          | form tujuan (harus `published` saat upload/mapping/start; mapping disimpan ke versi current published)            |
| `form_version_id`                                                              | FK `form_versions.id` cascade  | versi published yang dipakai saat mapping disimpan / job berjalan                                                 |
| `created_by`                                                                   | FK `users.id` nullable         | Admin pengunggah; `null` bila user dihapus                                                                        |
| `original_name`                                                                | varchar(255)                   | nama file asli                                                                                                    |
| `disk`, `file_path`                                                            | varchar(30), varchar(255)      | lokasi file privat (disk `imports`, root `storage/app/private/imports`)                                           |
| `file_size`, `file_extension`                                                  | unsigned bigint, varchar(10)   | ukuran byte; ekstensi `csv`/`txt`/`xlsx`                                                                          |
| `source_mode`                                                                  | varchar(20)                    | `columns` (header = field) atau `pairs` (metadata + pasangan `Nama n`/`Nilai n` termasuk pasangan di luar header) |
| `source_columns`                                                               | JSON nullable                  | daftar kolom sumber terdeteksi `[{key, label, kind}]`; `kind`: `column`/`metadata`/`pair`                         |
| `status`                                                                       | varchar(30) default `uploaded` | `uploaded`, `queued`, `processing`, `completed`, `completed_with_errors`, `failed`                                |
| `mapping`                                                                      | JSON nullable                  | peta `source key => target field ID / __ignore / __old_id / __submitted_at`                                       |
| `total_rows`, `processed_rows`, `imported_rows`, `skipped_rows`, `failed_rows` | unsigned int default 0         | jumlah baris data, diproses, berhasil, duplikat dilewati, gagal                                                   |
| `error_message`                                                                | text nullable                  | pesan kegagalan fatal yang aman ditampilkan (tanpa data mentah)                                                   |
| `started_at`, `finished_at`                                                    | timestamp nullable             | waktu mulai/selesai job                                                                                           |
| `created_at`, `updated_at`                                                     | timestamp                      |                                                                                                                   |

Index: `(form_id, status)`, `created_at`. Job `ProcessSubmissionImportJob` (queue database, tries 1, timeout 1800 detik) memproses baris secara streaming (CSV) atau per chunk (XLSX), membungkus tiap baris dalam transaksi, memperbarui counter berkala, dan mencatat error per baris di `submission_import_errors`. Form/tujuan yang berubah versi/status setelah mapping disimpan membuat job gagal dengan pesan aman. Wizard **Buat Form dari Import Data** tidak menambah tabel: file sementara disimpan di disk `imports` pada `form-wizard/{uuid}.{ext}` + metadata `form-wizard/{uuid}.json` (dibersihkan otomatis setelah 24 jam atau segera setelah form draft dibuat / file disalin ke path final `SubmissionImport`).

### 2.7e `submission_import_errors`

Laporan baris gagal per batch import.

| Kolom                      | Tipe                               | Aturan                                                                                            |
| -------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------------- |
| `id`                       | bigint unsigned PK                 |                                                                                                   |
| `submission_import_id`     | FK `submission_imports.id` cascade | batch import asal                                                                                 |
| `row_number`               | unsigned int                       | nomor baris sumber (1-based, termasuk baris header)                                               |
| `errors`                   | JSON                               | daftar `[{field: string, message: string}]`; hanya label field dan pesan aman, tanpa nilai mentah |
| `created_at`, `updated_at` | timestamp                          |                                                                                                   |

Index: `(submission_import_id, row_number)`.

### 2.8 `submission_revisions`

| Kolom           | Tipe                        | Aturan                                                             |
| --------------- | --------------------------- | ------------------------------------------------------------------ |
| `id`            | bigint unsigned PK          |                                                                    |
| `submission_id` | FK `submissions.id` cascade |                                                                    |
| `revision_no`   | unsigned int                | mulai 1; unique per submission                                     |
| `answers`       | JSON                        | jawaban kanonik final untuk revisi ini                             |
| `change_reason` | varchar(500) nullable       | hanya revisi > 1; opsional                                         |
| `edited_by`     | FK `users.id` nullable      | revisi 1 = pembuat submission; `null` untuk pengiriman tamu publik |
| `created_at`    | timestamp                   | immutable; tidak ada `updated_at`                                  |

Unique: `(submission_id, revision_no)`. Index: `submission_id`.

Aturan:

- Revisi tidak pernah diupdate atau dihapus.
- Revisi 1 dibuat saat submit final.
- Edit membuat baris baru `revision_no = current + 1`; update `submissions.current_revision_no`, `last_edited_by`, `last_edited_at` dalam transaksi yang mengunci row submission.
- `answers` hanya berisi field answerable yang terlihat, dikanonikalisasi sesuai `docs/03-form-schema.md`. Field tersembunyi tidak disimpan.
- Alasan perubahan (`change_reason`) di-trim, nullable; maks 500 karakter.

### 2.9 `files`

| Kolom                      | Tipe                         | Aturan                                            |
| -------------------------- | ---------------------------- | ------------------------------------------------- |
| `id`                       | bigint unsigned PK           |                                                   |
| `form_version_id`          | FK `form_versions.id`        | versi form tempat field berada                    |
| `field_id`                 | varchar(64)                  | ID field di schema                                |
| `uploaded_by`              | FK `users.id` nullable       | pengunggah; `null` untuk pengisi publik           |
| `guest_token`              | char(36) nullable            | token browser tamu pemilik file draft             |
| `submission_id`            | FK `submissions.id` nullable | terisi saat file terkait submission (submit/edit) |
| `original_name`            | varchar(255)                 | nama asli (sanitasi)                              |
| `disk`                     | varchar(50)                  | disk privat                                       |
| `path`                     | varchar(500)                 | path acak                                         |
| `mime_type`                | varchar(100)                 | MIME terdeteksi server                            |
| `size_bytes`               | unsigned bigint              | maks 4 MB = 4.194.304 byte                        |
| `checksum_sha256`          | char(64) nullable            | hash isi file                                     |
| `created_at`, `updated_at` | timestamp                    |                                                   |

Index: `submission_id`, `(uploaded_by, submission_id)`, `(form_version_id, field_id)`, `guest_token`.

Aturan:

- Upload file memerlukan `field_id` + `form_version_id` yang valid dan field bertipe `file_upload`; server memeriksa `accept`, ukuran maks 4 MB, MIME asli. Tamu wajib mengirim `guest_token` (UUID) dan tidak boleh mengisi `submission_id`; user login memakai akun.
- File draft user login: `submission_id=null`; hanya `uploaded_by` yang boleh preview/download. File draft tamu: hanya dapat diakses lewat signed URL sementara dari respons upload.
- File submission: `submission_id` terisi; semua user login (CS/Admin) boleh preview/download, termasuk file yang hanya direferensikan revisi lama. Submission terhapus: CS ditolak, Admin boleh (mengikuti policy submission).
- Saat submit: file ID di jawaban harus milik uploader (user yang sama atau `guest_token` tamu yang sama) dan belum terikat submission (atau sudah terikat ke submission yang sama saat edit); backend mengisi `submission_id`.
- File yang diganti saat edit tetap tersimpan dan tetap terkait submission agar histori revisi valid.
- File yatim (draft dibatalkan/tidak direferensikan) boleh dibersihkan oleh command terjadwal setelah 7 hari; command opsional, tidak wajib MVP.
- MIME default: `image/jpeg`, `image/png`, `image/webp`, `application/pdf`.

### 2.10 `activity_logs`

| Kolom          | Tipe                     | Aturan                                 |
| -------------- | ------------------------ | -------------------------------------- |
| `id`           | bigint unsigned PK       |                                        |
| `user_id`      | FK `users.id` nullable   | pelaku (null untuk job/sistem)         |
| `action`       | varchar(100)             | enum string, lihat bawah               |
| `subject_type` | varchar(100) nullable    | morph type                             |
| `subject_id`   | bigint unsigned nullable |                                        |
| `metadata`     | JSON nullable            | hanya metadata aman; tanpa jawaban/PII |
| `ip_address`   | varchar(45) nullable     |                                        |
| `created_at`   | timestamp                |                                        |

Index: `action`, `(subject_type, subject_id)`, `created_at`.

Action minimum: `form_created`, `form_draft_saved`, `form_category_changed`, `form_asset_uploaded`, `form_published`, `form_archived`, `form_deleted`, `template_created`, `template_used`, `template_updated`, `template_deleted`, `submission_submitted`, `submission_edited`, `submission_recorded`, `submission_unrecorded`, `submission_deleted`, `submission_restored`, `submission_exported`, `email_queued`, `email_sent`, `email_failed`, `user_created`, `user_updated`, `user_deactivated`, `user_invitation_sent`, `user_invitation_resent`, `user_invitation_accepted`, `user_invitation_cancelled`, `user_invitation_email_failed`, `role_created`, `role_updated`, `role_deleted`, `two_factor_enabled`, `two_factor_switched`, `two_factor_disabled`, `two_factor_recovery_used`, `two_factor_recovery_regenerated`, `two_factor_reset`, `two_factor_email_failed`, `form_gtm_updated`, `form_meta_pixel_updated`, `telegram_bot_updated`, `telegram_bot_status_updated`, `telegram_bot_deleted`, `form_telegram_updated`, `form_n8n_updated`, `social_media_updated`, `payment_settings_updated`. Riwayat aktivitas (`GET /admin/history`, permission `history.view`) menampilkan aktor, waktu, aksi, objek, dan ringkasan aman; seluruhnya internal dan tidak pernah tampil di halaman form publik. Metadata aksi 2FA hanya berisi `user_id`, `method`/`previous_method` (`totp`/`email`), tanpa secret, kode, recovery code, atau email pengguna. Metadata `form_gtm_updated` hanya berisi `form_id`, `gtm_enabled`, dan `gtm_container_id`. Metadata `form_meta_pixel_updated` hanya berisi `form_id`, `meta_pixel_enabled`, `meta_pixel_id`, dan `meta_pixel_submit_event`. Metadata `telegram_bot_updated` hanya berisi `bot_username` dan `bot_name` (tanpa token); metadata `telegram_bot_status_updated` berisi `active` dan `bot_username`; metadata `telegram_bot_deleted` berisi `bot_username`, `bot_name`, dan `disabled_forms_count`; metadata `form_n8n_updated` berisi `form_id`, `n8n_enabled`, `webhook_configured`, dan `secret_generated`/`secret_rotated` (tanpa URL webhook atau secret); metadata `form_telegram_updated` hanya berisi `form_id`, `telegram_enabled`, dan `recipients_count` (tanpa chat ID); metadata `payment_settings_updated` hanya berisi `accounts_count` dan `has_guide` (tanpa nomor rekening atau isi panduan).

Metadata aman contoh: `form_id`, `submission_id`, `revision_no`, `format`, `filters_count`, `exported_rows`, `email_to_user_id`. Jangan pernah menaruh jawaban, nama file asli berisi PII? Nama file bisa PII; cukup file ID.

## 3. Relasi dan penghapusan

- User tidak dihapus di MVP; hanya dinonaktifkan. FK user memakai restrict/nullOnDelete sesuai konteks.
- Role tidak dapat dihapus selama masih dipakai `users.role_id` (restrict); `permission_role` cascade saat role/permission dihapus; `user_invitations` cascade saat user dihapus secara teknis.
- Form tidak dihapus pada alur normal; form published hanya diarsipkan. Semua form (status `draft`/`published`/`archived`) dapat dihapus permanen kapan pun meskipun memiliki submission/responden (hard delete submission + cascade revisi, log Telegram, log sinkronisasi, file, aset, draft, versi, integrasi Sheets; record `submission_imports`/`submission_import_errors` + file import privat ikut dibersihkan; log `form_deleted` tetap ada).
- `submission_imports` cascade saat form/versi dihapus; `submission_import_errors` cascade saat batch import dihapus; `submissions.submission_import_id` nullOnDelete bila batch dihapus.
- Template tidak memiliki FK ke form; `created_by` restrict. Menghapus template tidak mengubah form yang pernah dibuat darinya.
- Submission soft delete; `submission_revisions` dan `files` tidak ikut terhapus.
- Draft cascade saat user/form dihapus secara teknis.
- Master wilayah tidak diubah lewat UI.

## 4. Invariant data

1. Satu form memiliki tepat satu versi `draft` (setelah dibuat dan setelah publish); versi published maksimal satu.
2. `forms.current_version_id` selalu menunjuk versi `published` milik form itu, atau null jika belum pernah publish.
3. `submissions.form_version_id` selalu menunjuk versi `published`/`archived` (bukan draft).
4. `submission_drafts.form_version_id` selalu menunjuk versi `published` terbaru pada saat akses/simpan.
5. `submission_revisions.revision_no` berurutan tanpa celah mulai 1; `submissions.current_revision_no` menunjuk revisi terbaru.
6. Tidak ada dua submission dengan `idempotency_key` sama.
7. Tidak ada dua draft dengan `(form_id, user_id)` sama.
8. File yang direferensikan jawaban final selalu milik submission yang sama (atau baru diikat saat submit) dan berada di disk privat.
9. Region child yang tersimpan harus punya rantai induk yang valid sampai provinsi.
10. Published schema tidak boleh diubah; perubahan hanya lewat publish versi draft baru.
11. Template adalah snapshot mandiri; form yang dibuat dari template memiliki aset gambar sendiri (bukan berbagi `assetId` dengan form sumber).
12. Setiap user memiliki tepat satu `role_id` valid; role Admin sistem selalu memiliki semua permission; maksimal satu undangan belum diterima (`accepted_at=null`) per user dan hanya untuk user dengan `password_set_at=null`.
13. `submissions.idempotency_key` unik; `(form_id, import_source_id)` unik bila `import_source_id` terisi; setiap baris import yang berhasil memiliki tepat satu revisi awal (`revision_no=1`) dan status Sudah Dicatat (`recorded_at` terisi).
