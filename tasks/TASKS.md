# TASKS — Backlog Operasional

Status: `planned | ready | in_progress | review | blocked | verified`. Perbarui file ini setiap kali task berpindah status. Ringkasan kondisi ada di `.agent/STATE.md`.

## Ringkasan

| Task                 | Modul | Owner                   | Status     | Dependency     | Inti                                                                                                               |
| -------------------- | ----- | ----------------------- | ---------- | -------------- | ------------------------------------------------------------------------------------------------------------------ |
| `T00-BE-SCAFFOLD`    | M00   | backend                 | `verified` | —              | Scaffold Laravel + Inertia React, auth internal, role, MySQL, test DB, perintah proyek                             |
| `T01-FE-SHELL`       | M00   | frontend                | `verified` | T00            | Token, shell, navigasi role, halaman placeholder, pembersihan auth UI                                              |
| `T02-BE-BUILDER`     | M01   | backend                 | `verified` | T00            | Tabel form/versi/asset, schema validator, builder endpoints, publish, preview, asset                               |
| `T02-FE-DEPS`        | M01   | backend                 | `verified` | —              | Tambah dependency FE yang disetujui: dnd-kit, react-hook-form, zod, @hookform/resolvers (prasyarat T02-FE-BUILDER) |
| `T02-FE-BUILDER`     | M01   | frontend                | `verified` | T01, deps      | Field registry, builder 3 panel + dnd-kit, inspector, pengaturan form, preview, daftar form admin                  |
| `T02-INT`            | M01   | orchestrator            | `verified` | T02-BE, T02-FE | Integrasi builder, Wayfinder, smoke test, checklist QA                                                             |
| `T03-BE-FILL`        | M02   | backend                 | `verified` | T02-INT        | Wilayah, draft, file, conditional logic server, submit transaksi + email, endpoint region/file                     |
| `T03-FE-FILL`        | M02   | frontend                | `verified` | T02-INT        | Halaman daftar form CS, renderer lengkap, conditional, wilayah, upload, draft, submit                              |
| `T03-INT`            | M02   | orchestrator            | `verified` | T03-BE, T03-FE | Integrasi fill/draft/submit/file/email, regresi, checklist QA                                                      |
| `T04-BE-SUBMISSIONS` | M03   | backend                 | `verified` | T03-INT        | List/detail/edit revisi/diff/soft delete/restore/export                                                            |
| `T04-FE-SUBMISSIONS` | M03   | frontend                | `verified` | T03-INT        | Halaman daftar, detail + timeline revisi, edit submission, export                                                  |
| `T04-INT`            | M03   | orchestrator            | `verified` | T04-BE, T04-FE | Integrasi submission/revisi/export, regresi, checklist QA                                                          |
| `T05-BE-USERS`       | M04   | backend                 | `review`   | T04-INT        | Manajemen pengguna Admin, guard self/last-admin, test                                                              |
| `T05-FE-USERS`       | M04   | frontend                | `review`   | T04-INT        | Halaman pengguna, polish navigasi/role, finalisasi UI                                                              |
| `T05-INT`            | M04   | orchestrator            | `review`   | T05-BE, T05-FE | Integrasi user management, final regression otomatis, checklist QA                                                 |
| `T06-QA`             | M05   | orchestrator + pengguna | `planned`  | T05-INT        | QA manual menyeluruh, perbaikan bug, verifikasi akhir                                                              |

---

## T00-BE-SCAFFOLD — Fondasi proyek (gate berurutan)

**Owner:** `backend` (scaffold exception). **Dependency:** tidak ada. **Status:** `verified` — selesai, terverifikasi otomatis, dan diterima pengguna (`.agent/evidence/T00-BE-SCAFFOLD-checklist.md`, handoff `.agent/handoffs/T00-BE-SCAFFOLD.md`).

**Tujuan:** menyiapkan aplikasi Laravel + Inertia React/TypeScript + Tailwind + shadcn/ui di root `D:\form-haji` tanpa menimpa dokumen proyek, dengan auth internal, role, database, dan test DB siap.

**Ruang lingkup:**

- Scaffold Laravel 13 + starter kit resmi React/Inertia di root, pertahankan `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/**`, `.opencode/**`. Jika direktori tidak kosong, scaffold di lokasi sementara lalu salin tanpa menimpa dokumen proyek.
- Konfigurasi `.env.example`, `.env`, database dev `form_haji`, database test `form_haji_test` di `phpunit.xml`/`.env.testing`; jangan memakai SQLite untuk test fitur utama.
- Hapus registrasi publik (`/register` 404, tautan register di UI dihapus T01), verifikasi email tidak diwajibkan, hapus akun sendiri dinonaktifkan; pertahankan login/logout/reset password/profil/ubah password.
- Migration penyesuaian `users`: kolom `role` (`admin`/`cs`, default `cs`) dan `is_active` (default true); enum `App\Enums\Role`; middleware `EnsureUserIsActive` pada semua route `auth`; listener login menolak akun nonaktif dengan pesan persis `"Akun Anda dinonaktifkan. Hubungi Admin."`.
- Shared props Inertia `auth.user {id,name,email,role}`, `auth.can {manageForms,manageUsers,deleteSubmissions}`, `flash {success,error,info}`.
- Root `/`: auth → `/forms`, guest → `/login`.
- Route stub terautentikasi yang merender halaman Inertia (props minimal): `GET /forms` → `forms/index`; `GET /submissions` → `submissions/index`; `GET /admin/forms` → `admin/forms/index` (Admin); `GET /admin/users` → `admin/users/index` (Admin). Route nyata akan menggantikan stub di task berikutnya.
- Seeder Admin lokal/testing idempotent dari env (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`), tanpa password nyata di repo/log. Placeholder kosong di `.env.example`.
- Konfigurasi disk privat `files` dan `form_assets`; queue `database`; pastikan limit upload PHP ≥ 4 MB; catat port bebas yang dipilih (jangan memakai port proyek lain).
- Test dasar: login user aktif/nonaktif, root redirect, register 404, CS tidak boleh akses stub `/admin/*`, shared props.
- Catat perintah proyek final (host/container, service, port, DB test) di `.agent/STATE.md`.
- Handoff mencatat versi Laravel/Inertia/React/Tailwind/shadcn aktual, lokasi file, dan bahwa placeholder UI akan dibuat T01.

**Di luar scope:** fitur form/builder/submission, halaman UI final, tabel wilayah, dependency tambahan di luar starter kit.

**Verifikasi:** `php artisan migrate`, `php artisan test` (minimal test baru), typecheck/build frontend baseline (jika script tersedia), handoff dengan output ringkas.

**Referensi:** `AGENTS.md`, `docs/00-scope.md`, `docs/01-architecture.md`, `docs/04-contracts.md` §1–2, `docs/08-decisions.md`, `docs/09-verification.md`.

---

## T01-FE-SHELL — Token, shell, navigasi, placeholder

**Owner:** `frontend`. **Dependency:** T00 accepted. **Status:** `verified` — selesai, terverifikasi otomatis, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T01-FE-SHELL.md`).

**Ruang lingkup:**

- Terapkan token warna/typography di `resources/css/app.css` sesuai `docs/05-ui-spec.md`; light mode; focus ring.
- Sesuaikan shell starter kit: sidebar/navigasi berbasis `auth.user.role` dan `auth.can`, brand teks "Form Builder Almira", menu pengguna, toast flash (sonner).
- Hapus tautan registrasi dari halaman login; hapus UI hapus akun/appearance yang tidak dipakai; pertahankan profil & ubah password.
- Buat halaman placeholder bertipe props kosong sesuai kontrak: `forms/index`, `submissions/index`, `admin/forms/index`, `admin/users/index` (boleh memakai komponen `PageHeader`/`EmptyState`). Halaman ini akan diganti task berikutnya.
- Komponen reusable awal: `PageHeader`, `EmptyState`, `DataTable`/table state, variasi `Badge` status, `ConfirmDialog`, `FilterBar` dasar.
- Pastikan tidak ada impor endpoint/route yang belum ada di luar stub T00.

**Verifikasi:** `npm run types:check`, `npm run build` di environment proyek (catat jika script berbeda); cek tampilan desktop/mobile; handoff.

**Referensi:** `docs/05-ui-spec.md` §1–3.2, `docs/04-contracts.md` §1–2, `docs/06-acceptance.md` AC-04, AC-63–64.

---

## T02-BE-BUILDER — Backend form builder, versi, publish, preview, asset

**Owner:** `backend`. **Dependency:** T00 accepted. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T02-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T02-BE-BUILDER.md`).

**Ruang lingkup:**

- Migration & model: `forms`, `form_versions`, `form_assets`, `activity_logs`; enum status/role/field type; relasi; casts JSON.
- `FormSchemaValidator` (validasi simpan draft §7.1 dan publish §7.2), `FormVersionService`, `FormPublisher` (transaksi + arsip + draft kerja baru), `ActivityLogger`, `FormAssetService`.
- Endpoint admin form sesuai `docs/04-contracts.md` §4:
    - Inertia: `admin.forms.index`, `admin.forms.store`, `admin.forms.builder`, `admin.forms.preview`.
    - JSON: `admin.forms.builder.save`, `admin.forms.publish`, `admin.forms.archive`, `admin.forms.assets.store`; `form-assets.show`.
- Policy form (hanya Admin); validasi request; error schema 422; form archived read-only; asset privat + validasi MIME/ukuran.
- Ganti stub `GET /admin/forms` dari T00 dengan implementasi nyata. Jangan menyentuh `/forms` stub milik T03.
- Feature test: CRUD form/versi, save draft valid/invalid, publish sukses/gagal, versi immutable, draft kerja baru, preview tanpa persistensi, asset ownership, otorisasi CS/guest, route JSON errors.

**Verifikasi:** `php artisan test` relevan, format/static analysis jika tersedia; handoff dengan daftar route dan hasil test.

**Referensi:** `docs/02-data-model.md` §2.2–2.4, `docs/03-form-schema.md`, `docs/04-contracts.md` §1, §4, `docs/06-acceptance.md` AC-10–20.

---

## T02-FE-BUILDER — Frontend builder + preview + daftar form admin

**Owner:** `frontend`. **Dependency:** T01-FE-SHELL selesai, dependency FE terpasang (`T02-FE-DEPS`), T02-BE-BUILDER tersedia. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T02-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T02-FE-BUILDER.md`).

**Ruang lingkup:**

- `field-registry` TypeScript: semua tipe field, default config, ikon, Zod schema, komponen inspector config, komponen renderer read-only, aturan `visibleWhen` (client evaluator untuk preview).
- `FormRenderer` read-only (mode preview) mendukung semua tipe field + header/tema/footer, upload nonaktif, radio grid, grid 12 kolom.
- Halaman `admin/forms/index`: daftar form, tombol Buat Form (dialog), aksi buka builder/arsipkan.
- Halaman `admin/forms/builder`: layout 3 panel; palette; canvas grid 12 kolom; section + field sortable dengan dnd-kit (drag handle, DragOverlay, sensor pointer+keyboard), pindah antar-section, duplikat/hapus field, fallback menu naik/turun/pindah; inspector tab Field/Form (semua konfigurasi tipe, conditional logic, tema/header/footer); tombol Simpan Draft (PUT JSON), Preview (simpan dulu bila dirty), Publish (dialog konfirmasi, tampilkan `errors.schema`); state dirty/saving/error/sukses; form archived read-only.
- Upload asset form (logo/gambar) via `POST /admin/forms/{form}/assets`; pilih aset untuk header/image block.
- Halaman `admin/forms/preview`: render schema draft tersimpan, banner preview, upload nonaktif.
- Gunakan tipe props kontrak; fixture test bila perlu; tidak ada mock di jalur produksi.

**Verifikasi:** typecheck, lint (jika ada), build; test komponen/unit untuk field registry, conditional evaluator, transform schema (jika test runner tersedia); handoff + daftar komponen.

**Referensi:** `docs/03-form-schema.md`, `docs/04-contracts.md` §4, `docs/05-ui-spec.md` §3.7–3.9, `docs/06-acceptance.md` AC-10–20, AC-63–64.

---

## T02-INT — Integrasi M01 Builder

**Owner:** orchestrator (perbaikan via brief FE/BE). **Dependency:** T02-BE-BUILDER dan T02-FE-BUILDER selesai. **Status:** `verified` — integrasi selesai, terverifikasi otomatis, QA/acceptance pengguna lulus (`.agent/evidence/T02-INT-checklist.md`, handoff `.agent/handoffs/T02-INT.md`).

**Checklist:** cocokkan route/props/halaman; regenerasi Wayfinder; hapus mock produksi; migrasi DB dev; test backend penuh; typecheck+build; smoke test buat form → tambah field → atur logika → simpan → preview → publish → versi draft baru → arsipkan; siapkan checklist QA pengguna; update STATE/TASKS; handoff `T02-INT`.

---

## T03-BE-FILL — Backend wilayah, file, draft, submit, email

**Owner:** `backend`. **Dependency:** T02-INT selesai. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T03-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T03-BE-FILL.md`).

**Ruang lingkup:**

- Migration & model: master wilayah (`provinces`, `regencies`, `districts`, `villages`) + seeder dataset Indonesia (catat sumber di handoff); `submission_drafts`, `submissions`, `submission_revisions`, `files`.
- Service: `RegionService`; `ConditionalLogicEvaluator`; `AnswerValidator`; `AnswerCanonicalizer`; `DraftService` (upsert, replace, migrasi versi); `SubmissionService` (transaksi, lock draft, idempotency key, revisi 1, attach file, activity log, afterCommit email); `FileStorageService`; `SubmissionDiffService` dasar untuk revisi 1 (kosong) atau siapkan untuk T04.
- Mail: `SubmissionSubmittedMail` (ShouldQueue) + template di `resources/views/emails/**`, dikirim ke email CS pembuat submission; konfigurasi queue database.
- Endpoint sesuai `docs/04-contracts.md` §3, §5, §6 (file):
    - `GET /regions/{level}` JSON.
    - `GET /forms` real (ganti stub T00), `GET /forms/{form}/fill`, `PUT /forms/{form}/draft`, `POST /forms/{form}/submit`.
    - `POST /files`, `GET /files/{file}`, `GET /files/{file}/download`.
- Validasi final lengkap sesuai `docs/03-form-schema.md` §6.3; draft parsial §6.2; migrasi draft §8; region parent-child; file ownership/count/MIME/size; hidden field stripping; canonical values.
- Policy: draft hanya pemilik; file aturan; form published untuk fill.
- Test: region, draft, migrasi draft, conditional logic, semua tipe jawaban, file, submit idempotent, transaksi, email queued tepat sekali, hidden fields, error mapping.

**Verifikasi:** `php artisan test` relevan; seeder wilayah idempotent; handoff dengan sumber dataset dan hasil test.

**Referensi:** `docs/02-data-model.md` §2.5–2.9, `docs/03-form-schema.md` §4–§8, `docs/04-contracts.md` §3, §5, §6 file, `docs/06-acceptance.md` AC-30–41.

---

## T03-FE-FILL — Frontend daftar form CS + renderer, draft, submit

**Owner:** `frontend`. **Dependency:** T02-INT selesai. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T03-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T03-FE-FILL.md`).

**Ruang lingkup:**

- Halaman `forms/index`: daftar form published + indikator draft + tombol Isi/Lanjutkan; empty/loading/error.
- Renderer lengkap `FormRenderer` mode `fill`: header/tema/footer, section, grid 12 kolom, semua field, radio grid, date_parts, currency, stepper; komponen `RegionSelect` dependent (fetch `GET /regions/{level}`, reset anak, searchable combobox), `FileUploadField` (upload `POST /files`, progress, preview/download, hapus, validasi client 4 MB/accept), conditional logic client (semantik sama dengan backend, evaluasi topologis, field tersembunyi tidak divalidasi), validasi Zod per field.
- Halaman `forms/fill`: load draft + files + upgradeNotice; simpan draft (PUT Inertia, preserve state/scroll, status tersimpan, dirty indicator, beforeunload guard); submit (dialog konfirmasi, UUID idempotency_key per sesi halaman, error mapping `answers.<fieldId>`, scroll ke error pertama); upload file; design mengikuti `docs/05-ui-spec.md` §1.2, §3.3; mobile-first.
- Siapkan `FormRenderer` agar dapat dipakai mode `edit` dan `preview` (props mode), komponen file upload menerima `submissionId` opsional untuk T04.
- Fixture test; tidak ada mock di jalur produksi.

**Verifikasi:** typecheck, lint (jika ada), build; unit test conditional evaluator/validasi/format jika tersedia; handoff.

**Referensi:** `docs/03-form-schema.md`, `docs/04-contracts.md` §3, §5, §6 file, `docs/05-ui-spec.md` §1.2, §3.2–3.3, §4, `docs/06-acceptance.md` AC-30–41, AC-63–64.

---

## T03-INT — Integrasi M02 Fill/Draft/Submit

**Owner:** orchestrator. **Dependency:** T03-BE-FILL dan T03-FE-FILL selesai. **Status:** `verified` — integrasi selesai, terverifikasi otomatis, QA/acceptance pengguna lulus (`.agent/evidence/T03-INT-checklist.md`, handoff `.agent/handoffs/T03-INT.md`).

**Checklist:** cocokkan endpoint/props/error mapping; regenerasi Wayfinder; migrasi + seed wilayah di DB dev; test backend penuh; typecheck+build; smoke test form published → upload → draft → reload → migrasi draft setelah publish versi baru → submit → email di Mailpit/queue → file access; cek 4 MB/tolak file; siapkan checklist QA; update STATE/TASKS; handoff `T03-INT`.

---

## T04-BE-SUBMISSIONS — Submission, revisi, diff, soft delete, export

**Owner:** `backend`. **Dependency:** T03-INT selesai. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T04-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T04-BE-SUBMISSIONS.md`).

**Ruang lingkup:**

- Service: `SubmissionRevisionService` (lock, optimistic `base_revision_no`, revisi baru, update pointer), `SubmissionDiffService` (diff human-readable per field, termasuk opsi/wilayah/file), `SubmissionExporter` (xlsx via Laravel Excel + csv stream, kolom dinamis per form, revisi terbaru, filter sama, metadata, formula injection sanitization, audit log).
- Endpoint sesuai `docs/04-contracts.md` §6: `submissions.index`, `submissions.export`, `submissions.show`, `submissions.edit`, `submissions.update`, `submissions.destroy`, `submissions.restore`.
- Policy: semua user login view/edit/export; delete/restore Admin; trashed hanya Admin; edit submission terhapus ditolak; akses file mengikuti status submission.
- Activity log untuk edit/delete/restore/export.
- Pastikan export route terdaftar sebelum route show.
- Test: filter/pagination, detail props & schema versi, revisi baru & konflik, diff, soft delete/restore/otorisasi, akses file, export xlsx/csv (kolom, nilai, formula injection, filter, form_id wajib), tidak ada email saat edit.

**Verifikasi:** `php artisan test` relevan; handoff.

**Referensi:** `docs/02-data-model.md` §2.7–2.10, `docs/03-form-schema.md` §9, `docs/04-contracts.md` §6, `docs/06-acceptance.md` AC-50–59.

---

## T04-FE-SUBMISSIONS — Halaman submission, detail, edit, export

**Owner:** `frontend`. **Dependency:** T03-INT selesai. **Status:** `verified` — selesai, terverifikasi otomatis, terintegrasi di `T04-INT`, QA/acceptance pengguna lulus (handoff `.agent/handoffs/T04-FE-SUBMISSIONS.md`).

**Ruang lingkup:**

- Halaman `submissions/index`: filter bar (Form, CS, date from/to, status trash Admin-only), pagination, tombol Export Excel/CSV (disabled sampai Form dipilih), tabel aksi Lihat/Edit/Hapus(Admin)/Pulihkan(Admin untuk trash), dialog konfirmasi delete, empty/loading/error.
- Halaman `submissions/show`: metadata, jawaban terkelompok per section sesuai schema versi submission, file preview/download, timeline revisi + diff (before → after), banner terhapus + restore (Admin), tombol Edit/Hapus sesuai izin.
- Halaman `submissions/edit`: `FormRenderer` mode edit + textarea alasan opsional; upload file dengan `submission_id`; kirim `{answers, base_revision_no, change_reason}`; tangani error `base_revision_no` dengan Alert + tombol muat ulang; jangan kirim email; tampilkan info revisi.
- Komponen `RevisionTimeline`, `SubmissionTable`, `ExportButtons`; sesuai `docs/05-ui-spec.md` §3.4–3.6; responsif dan aksesibel.

**Verifikasi:** typecheck, lint (jika ada), build; test komponen/util bila tersedia; handoff.

**Referensi:** `docs/04-contracts.md` §6, `docs/05-ui-spec.md` §3.4–3.6, `docs/06-acceptance.md` AC-50–59, AC-63–64.

---

## T04-INT — Integrasi M03 Submission

**Owner:** orchestrator. **Dependency:** T04-BE-SUBMISSIONS dan T04-FE-SUBMISSIONS selesai. **Status:** `verified` — integrasi selesai, terverifikasi otomatis, QA/acceptance pengguna lulus (`.agent/evidence/T04-INT-checklist.md`, handoff `.agent/handoffs/T04-INT.md`).

**Checklist:** cocokkan filter/pagination/props/export; regenerasi Wayfinder; test backend penuh; typecheck+build; smoke test lihat → edit (2 sesi konflik) → diff → export xlsx/csv → delete/restore (Admin) → CS forbidden; siapkan checklist QA; update STATE/TASKS; handoff `T04-INT`.

---

## T05-BE-USERS — Backend manajemen pengguna

**Owner:** `backend`. **Dependency:** T04-INT selesai. **Status:** `review` — selesai, terverifikasi otomatis, terintegrasi di `T05-INT` (handoff `.agent/handoffs/T05-BE-USERS.md`).

**Ruang lingkup:**

- Ganti stub `/admin/users` dengan implementasi nyata: `admin.users.index`, `admin.users.store`, `admin.users.update` sesuai `docs/04-contracts.md` §7.
- Policy Admin; validasi nama/email unik/password (`Password::defaults()`)/role/is_active; password opsional saat update; hash; activity log.
- Guard: tidak dapat menonaktifkan/menurunkan diri sendiri; tidak dapat menghilangkan Admin aktif terakhir; user nonaktif tidak bisa login & sesi ditolak (pastikan test regresi).
- Test: CRUD user, otorisasi CS/guest, validasi, guard, password rules, aktivasi/nonaktivasi.

**Verifikasi:** `php artisan test` relevan; handoff.

**Referensi:** `docs/04-contracts.md` §7, `docs/02-data-model.md` §2.1, `docs/06-acceptance.md` AC-05–06.

---

## T05-FE-USERS — Halaman pengguna + finalisasi shell

**Owner:** `frontend`. **Dependency:** T04-INT selesai. **Status:** `review` — selesai, terverifikasi otomatis, terintegrasi di `T05-INT` (handoff `.agent/handoffs/T05-FE-USERS.md`).

**Ruang lingkup:**

- Ganti halaman placeholder `admin/users/index` dengan halaman nyata: tabel pengguna, dialog tambah/edit (nama, email, role, aktif, password + konfirmasi), error server per field, petunjuk perlindungan self/last-admin.
- Finalisasi shell: pastikan semua tautan navigasi mengarah ke route nyata, empty/loading/error state konsisten, penghapusan sisa halaman starter kit yang tidak dipakai (tanpa merusak auth/profil/password), cek mobile.
- Pastikan tidak ada tautan registrasi/hapus akun/appearance yang tertinggal.

**Verifikasi:** typecheck, lint (jika ada), build; handoff.

**Referensi:** `docs/04-contracts.md` §7, `docs/05-ui-spec.md` §2, §3.10, `docs/06-acceptance.md` AC-04–06, AC-63–64.

---

## T05-INT — Integrasi M04 + regresi akhir

**Owner:** orchestrator. **Dependency:** T05-BE-USERS dan T05-FE-USERS selesai. **Status:** `review` — integrasi selesai & terverifikasi otomatis; menunggu QA manual pengguna (`.agent/evidence/T05-INT-checklist.md`, handoff `.agent/handoffs/T05-INT.md`).

**Checklist:** cocokkan route/props; regenerasi Wayfinder; hapus sisa placeholder/mock; test backend lengkap; typecheck+lint+build; smoke test user management + guard; regresi cepat alur inti; siapkan checklist QA final; update STATE/TASKS; handoff `T05-INT`.

---

## T06-QA — QA manual pengguna dan verifikasi rilis

**Owner:** orchestrator + pengguna. **Dependency:** T05-INT selesai. **Status:** `planned`.

**Langkah:**

1. Orchestrator menyiapkan checklist QA final berdasarkan `docs/06-acceptance.md` §G.
2. Pengguna menguji manual seluruh alur (Admin dan CS, builder, draft, submit + email, versi baru, edit + konflik + diff, delete/restore, export, file access, mobile, aksesibilitas).
3. Bug dicatat dan diperbaiki lewat brief perbaikan ke pemilik area; setelah itu pengguna menguji ulang.
4. Orchestrator mencatat bukti QA (tersanitasi) di `.agent/evidence/`, memperbarui STATE/TASKS, dan menandai modul/task `verified`.
5. Catat risiko residual dan open decision (deployment, SMTP final, aset logo) di STATE.
