# Brief T04-BE-SUBMISSIONS — Submission, revisi, diff, soft delete, restore, export

## Tujuan

Backend M03 lengkap: daftar submission dengan filter/pagination, export Excel/CSV per form (termasuk dependency Laravel Excel yang sudah disetujui), detail submission + riwayat revisi & diff, edit submission sebagai revisi baru dengan optimistic lock `base_revision_no` tanpa email, soft delete/restore khusus Admin, akses file mengikuti status, activity log, dan feature test mencapai AC-50–AC-59. Stub `submissions.show` P-07 diganti implementasi penuh.

## Modul dan referensi

- Task: `T04-BE-SUBMISSIONS` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10 (Backend), §11
    - `docs/00-scope.md` §3–§4, §5.4
    - `docs/01-architecture.md` §4, §6.3–6.4, §8, §10
    - `docs/02-data-model.md` §2.7–§2.10
    - `docs/03-form-schema.md` §4, §6.1, §9
    - `docs/04-contracts.md` §1, §6, §8 (urut route: `submissions/export` sebelum `submissions/{submission}`)
    - `docs/06-acceptance.md` AC-50–AC-59, AC-62, AC-65
    - `docs/09-verification.md`
    - Handoff: `.agent/handoffs/T03-BE-FILL.md`, `.agent/handoffs/T03-INT.md`
    - `.agent/STATE.md` (Perintah proyek)
- Acceptance: AC-50–AC-59, AC-62, AC-65.

## Dependency dan konteks state

- M00/M01 verified; M02 (`T03-*`) verified oleh pengguna. `T04-BE-SUBMISSIONS` berjalan paralel dengan `T04-FE-SUBMISSIONS` (scope file disjoint: backend tidak menyentuh `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`).
- **Dependency disetujui pengguna melalui instruksi menjalankan M03**: pasang Laravel Excel `maatwebsite/excel:^4.0` (versi 4.0.8 mendukung `illuminate/support ^13.0`, PHP ^8.3) via container `app`: `docker compose exec app composer require maatwebsite/excel:^4.0 --with-all-dependencies` (jangan mengubah dependency lain; jangan upgrade Laravel). Catat versi terpasang di handoff. Jika gagal, laporkan BLOCKED dengan error; jangan implement xlsx tanpa persetujuan.
- Existing: `Submission` (SoftDeletes, revision relations), `SubmissionRevision`, `File`, `SubmissionDraft`, `Form`, `FormVersion`, `ActivityLogger`, `SubmissionService`, `AnswerValidator`, `AnswerCanonicalizer`, `ConditionalLogicEvaluator`, `SubmissionDiffService` dasar, `FileStorageService`, `FilePolicy`, `FileStorageService`, `SubmissionController@show` stub P-07 (props `{submission:{id}}`), route `submissions.index` masih stub inertia `/submissions` dan `submissions.show` stub; `submissions.export/edit/update/destroy/restore` belum ada.
- Test backend memakai `form_haji_test`; `ensure_pages_exist=true` (halaman `submissions/index`, `show`, `edit` dibuat/diganti paralel oleh FE; test backend tidak boleh bergantung pada detail render FE—assert props/status/redirect).
- Semua perintah di container `app`: `docker compose exec app php artisan migrate`, `... php artisan test`, `... composer test`, `... vendor/bin/pint --test`, `... vendor/bin/phpstan analyse`, `... php artisan route:list`. Jangan `migrate:fresh`/`migrate:reset`/`db:wipe` di DB dev; test hanya `form_haji_test`; jangan commit/push; jangan regenerate Wayfinder (dilakukan orchestrator di `T04-INT`); jangan edit file generated.

## Ruang lingkup

1. **Service & validasi**:
    - `SubmissionRevisionService`: edit submission dalam transaksi + `lockForUpdate` row submission. Cek `base_revision_no` (wajib integer) vs `current_revision_no`: jika beda → error validasi `base_revision_no` pesan persis `"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."` tanpa membuat revisi. Jika submission terhapus → error `submission` (tolak edit). Validasi jawaban memakai **schema `form_version_id` submission** (aturan final yang sama dengan submit), termasuk file binding: file yang sudah terikat ke submission ini boleh dipertahankan/dipakai; file baru dari `POST /files` dengan `submission_id` submission ini boleh; file milik user lain/terikat submission lain/field/versi salah ditolak. Buat baris `submission_revisions` baru `revision_no = current + 1` (tidak pernah menimpa revisi lama), `edited_by` user, `change_reason` (trim/nullable, maks 500; hanya untuk revisi >1), simpan `answers` kanonik; update `submissions.current_revision_no`, `last_edited_by`, `last_edited_at`; activity log `submission_edited` metadata aman (`form_id`, `submission_id`, `revision_no`; tanpa jawaban/PII); commit. **Tidak ada email**. Return/reload.
    - `SubmissionDiffService` lengkap: diff human-readable antar revisi untuk `revisions[].changes` — hanya field yang nilainya berubah, urut field answerable schema; field yang sudah tidak ada di schema saat ini ditaruh di akhir dengan label terbaik yang tersedia; `before`/`after` string siap render; nilai kosong = `""`; format nilai konsisten: `select`/`radio` label opsi (fallback value), `region_select` nama wilayah (fallback kode), `file_upload` daftar nama file asli dipisah `; ` (fallback ID), `date_parts` `YYYY-MM-DD`, currency format rupiah/angka? pilih format tampilan konsisten dan catat di handoff, `number`/`stepper` angka. Revisi 1 → `changes: []`.
    - `SubmissionExporter`: query terfilter (sama dengan index), semua baris (bukan halaman), revisi terbaru (`current_revision_no`) tiap submission. Kolom metadata persis: `submission_id`, `form_version_no`, `created_by`, `submitted_at`, `current_revision_no`, `last_edited_by`, `last_edited_at`; lalu kolom field answerable. Nilai: `select`/`radio` label opsi; `region_select` nama wilayah dari master (fallback kode); `file_upload` nama file asli dipisah `; `; `date_parts` `YYYY-MM-DD`; `currency` angka integer (Excel angka format `Rp #,##0`; CSV integer tanpa pemisah); `number`/`stepper` angka; kosong → string kosong. Nama kolom field memakai `key` (dan header label yang jelas; catat format header di handoff). Tangani submission dengan versi form berbeda dalam satu form: union kolom per `key`, urut field versi terbit terbaru lalu key tambahan dari versi lebih lama; nilai diformat memakai schema `form_version_id` masing-masing submission; label header dari versi terbaru yang punya key tersebut. Catat keputusan di handoff.
    - Excel (`xlsx`) memakai Laravel Excel (`maatwebsite/excel`), CSV memakai stream (UTF-8, delimiter koma, quoting RFC 4180). **Sanitasi formula injection**: string yang diawali `=`, `+`, `-`, `@` (dan tab/CR) di-escape (mis. prefix apostrof `'`) agar tidak dieksekusi sebagai formula di Excel/CSV; numeric asli tetap aman; uji di xlsx & csv. Aktivity log `submission_exported` metadata `{form_id, format, exported_rows, filters_count}` (tanpa jawaban/PII). Nama file `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}`. Header response download sesuai; tidak menyimpan file permanen (pakai stream/temp resmi Laravel Excel, hapus temp).
    - `SubmissionService`/`AnswerValidator`/`AnswerCanonicalizer`: reuse; tambah dukungan edit (file yang sudah terikat ke submission yang sama dianggap valid, tidak boleh double-bind; jawaban kanonik; field tersembunyi dibuang; unknown key ditolak `answers`). **Tidak mengubah perilaku submit T03** (regression test tetap lulus).
    - Update `FormController@index` (`admin.forms.index`) agar `submissions_count` menghitung submission aktif (`deleted_at=null`) per form, bukan hardcode 0 (kontrak §4). Eager/withCount; tidak mengubah props lain.
    - Policy/otorisasi:
        - Semua user login boleh list (kecuali filter `trashed` CS → 403), view detail (kecuali submission terhapus: CS → 404, Admin boleh), edit/update (kecuali terhapus: CS/Admin?), export.
        - `DELETE /submissions/{submission}` dan `restore`: **hanya Admin**; CS 403; guest redirect/401.
        - Submission terhapus: `submissions.show` Admin menampilkan (`deleted_at` terisi); CS 404. `submissions.edit` untuk submission terhapus → redirect ke `submissions.show` dengan `flash.error = "Submission terhapus tidak dapat diedit."` (jika CS terlanjur, redirect show → 404 konsisten). `submissions.update` terhapus → error validasi `submission` (redirect back) tanpa membuat revisi. `destroy` pada sudah terhapus → redirect back + `flash.info` (tidak mengubah data/log duplikat). `restore` mengisi `deleted_at=null`, activity log `submission_restored`, redirect back + `flash.success = "Submission dipulihkan."`.
        - File akses mengikuti T03 `FilePolicy` (draft hanya uploader; file submission aktif semua login; submission terhapus hanya Admin). Pastikan file yang hanya direferensikan revisi lama tetap dapat diakses selama submission tidak terhapus.
    - Route model binding: gunakan `withTrashed()` untuk route submission yang perlu melihat terhapus (show/edit/update/destroy/restore) dengan otorisasi/aturan di atas; parameter numerik dan route `/submissions/export` didaftarkan **sebelum** `/submissions/{submission}` (kontrak §1/§8).
2. **Endpoint** (semua di `routes/web.php`, middleware `web` + `auth` + `EnsureUserIsActive`; nama/path persis):
    - `GET /submissions` — `submissions.index` — ganti stub. Inertia `submissions/index`. Query & validasi:
        - `form_id` opsional integer harus ada di forms;
        - `created_by` opsional integer harus ada di users;
        - `date_from`/`date_to` opsional `YYYY-MM-DD` valid; inklusif Asia/Jakarta; jika keduanya ada `date_from <= date_to` (konversi ke rentang UTC atau query timezone Asia/Jakarta dengan benar; test batas hari);
        - `trashed` opsional `only|with`; **hanya Admin**; CS mengirim → 403; selain itu 422;
        - `page` opsional integer ≥1.
          Default hanya `deleted_at=null`, urut `submitted_at` desc, 20 per halaman. Props persis §6: `filters {form_id,created_by,date_from,date_to,trashed}` (null jika tidak diisi), `formOptions` (semua form yang punya submission + form published; `{id,name}` unik), `userOptions` (`{id,name}`, semua user aktif atau yang punya submission—pilih konsisten dan catat; urut nama), `submissions {data:[{id,form_id,form_name,form_version_no,created_by{id,name},submitted_at,current_revision_no,last_edited_at,last_edited_by{id,name}|null,is_deleted,deleted_at}], meta{current_page,last_page,per_page,total}, links{prev,next}}`. Semua waktu ISO 8601 UTC.
    - `GET /submissions/export` — `submissions.export` — auth semua user. Query filter sama dengan index + `form_id` **wajib** + `format` `xlsx` (default) atau `csv`. Jika invalid: `Accept: application/json` → 422 JSON `{message, errors}`; request web → redirect back dengan `errors`/`flash.error` (mis. `form_id` wajib). Sukses: unduhan `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}`; activity log; seluruh baris terfilter; tidak ada email.
    - `GET /submissions/{submission}` — `submissions.show` — ganti stub P-07. Inertia `submissions/show`. Props persis §6: `submission {id,form_id,form_name,created_by{id,name},submitted_at,current_revision_no,last_edited_by{id,name}|null,last_edited_at,deleted_at}`, `schema` (FormSchema versi `submission.form_version_id`), `answers` (jawaban revisi aktif kanonik), `files: Record<string,FileMeta>` (file yang direferensikan jawaban aktif), `revisions` urut terbaru lebih dulu: `[{revision_no, edited_by{id,name}, created_at, change_reason, changes:[{field_id,label,before,after}]}]`. Revisi 1 `changes: []`. CS terhapus → 404.
    - `GET /submissions/{submission}/edit` — `submissions.edit` — Inertia `submissions/edit`. Auth semua user. Submission terhapus → redirect `submissions.show` + `flash.error = "Submission terhapus tidak dapat diedit."`. Props persis §6: `submission {id,form_id,form_name,form_version_id,form_version_no,current_revision_no,created_by{id,name},submitted_at}`, `schema`, `answers`, `files`, `base_revision_no` (= `current_revision_no`).
    - `PUT /submissions/{submission}` — `submissions.update` — Inertia. Auth semua user. Body `{answers, base_revision_no, change_reason?}`. Validasi & transaksi seperti `SubmissionRevisionService`. Sukses redirect `submissions.show` `flash.success = "Perubahan tersimpan sebagai revisi baru."`. Error redirect back: `answers.<fieldId>`, `answers`, `base_revision_no`, `change_reason`, `submission`. Tidak ada email.
    - `DELETE /submissions/{submission}` — `submissions.destroy` — Inertia; **hanya Admin**. Soft delete; activity log `submission_deleted`; redirect `submissions.index` + `flash.success = "Submission dipindahkan ke sampah."`; sudah terhapus → redirect back + `flash.info`.
    - `POST /submissions/{submission}/restore` — `submissions.restore` — Inertia; **hanya Admin**. Restore soft delete; activity log `submission_restored`; redirect back + `flash.success = "Submission dipulihkan."`.
3. **Test feature** (MySQL `form_haji_test`, `RefreshDatabase`, `Storage::fake('files')`, `Mail::fake()`/`Queue::fake()`):
    - Filter/pagination: default hanya aktif, order `submitted_at` desc, 20/page, meta/links; filter form_id, created_by, date_from/date_to inklusif batas hari Asia/Jakarta & `from <= to`, trashed `only`/`with` Admin, CS `trashed` 403, invalid param 422; props/shared auth; formOptions/userOptions; CS melihat baris sama.
    - Show: props sesuai kontrak; answers revisi aktif; file map; schema versi submission; revisions urut terbaru; revisi 1 changes []; submission terhapus Admin boleh, CS 404.
    - Edit/update: edit props + `base_revision_no`; update membuat revisi baru (revision_no naik, row lama tidak berubah), update pointer/last_edited/*, activity log, redirect/flash, **tidak ada email**; `base_revision_no` usang → error persis, tidak membuat revisi/pointer tetap; edit memakai schema versi submission walau form sudah punya versi published lebih baru (field baru tidak muncul di edit lama); `change_reason` opsional/terisi tersimpan/maks 500; validasi final (required, format, hidden, region, file ownership) dengan file existing submission yang sama diperbolehkan + file baru via POST /files submission_id; file bound submission lain ditolak; submission terhapus → edit redirect dengan flash.error, update error `submission`; CS boleh edit (semua user login).
    - Diff: perubahan nilai tampil `before`→`after` untuk opsi (label), wilayah (nama), file (nama), tanggal, angka, currency; field tidak berubah tidak masuk; field dihapus dari schema tampil di akhir; kosong → `""`.
    - Delete/restore: Admin only; CS 403; delete soft delete + log + hilang dari list default, muncul filter trash; sudah terhapus flash.info/no log ganda; restore + log + muncul kembali; CS tetap 404 untuk submission terhapus; akses file submission terhapus hanya Admin dan kembali untuk CS setelah restore; route `/submissions/export` tidak tertangkap `{submission}`.
    - Export: `form_id` wajib (JSON 422 / web redirect error); format xlsx default & csv; scope scope seluruh baris terfilter bukan halaman; filter sama; revisi terbaru dipakai (setelah edit, nilai terbaru yang diekspor); kolom metadata + field answerable urut schema; label opsi/wilayah/file benar; currency/number nilai benar; multi-versi form (kolom union per key, nilai sesuai versi masing-masing); formula injection (`=`, `+`, `-`, `@` string) tidak menjadi formula di xlsx/csv (cek nilai sel/CSV); CSV UTF-8 delimiter koma quoting benar; activity log `submission_exported` metadata tanpa jawaban/PII; CS & Admin boleh export; tidak ada email.
    - Admin forms `submissions_count` menghitung submission aktif (bukan terhapus), updating after delete/restore.
    - Otorisasi semua route: guest redirect login/JSON 401; CS 403 delete/restore/trashed filter; user nonaktif ditolak middleware; tidak ada route lain yang berubah.
    - Regression full suite lama tetap lulus (138+ test). Test tidak di-skip; tidak ada secret/PII/jawaban nyata di test/fixture/log.

## Di luar ruang lingkup

- Frontend `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (milik `T04-FE-SUBMISSIONS`).
- Manajemen user `/admin/users` (T05), fitur builder/fill T02/T03 selain penyesuaian `submissions_count` & reuse.
- Dependency selain `maatwebsite/excel:^4.0`; perubahan kontrak docs; edit file generated Wayfinder.
- Perubahan migration lama; `migrate:fresh`/`db:wipe`; commit/push.

## File yang boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**` (migration baru bila perlu; kemungkinan tidak perlu), `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**` (tidak perlu), `composer.json`/`composer.lock` **hanya untuk `maatwebsite/excel:^4.0`**, `.env.example` bila perlu config export (jangan menaruh secret).
- `.agent/handoffs/T04-BE-SUBMISSIONS.md`

## File yang tidak boleh diubah

- `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php` (termasuk generated Wayfinder)
- `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`
- Migration yang sudah dijalankan; project Docker lain.

## Kontrak/spesifikasi kunci (ringkas)

- Route/name persis `docs/04-contracts.md` §6/§8; `/submissions/export` sebelum `/submissions/{submission}`.
- Pesan persis: konflik `"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."`; sukses update `"Perubahan tersimpan sebagai revisi baru."`; delete `"Submission dipindahkan ke sampah."`; restore `"Submission dipulihkan."`; edit terhapus `"Submission terhapus tidak dapat diedit."`.
- Props §6 persis; waktu ISO 8601 UTC di props/JSON; filter tanggal Asia/Jakarta inklusif.
- Export: nama file `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}`; metadata kolom tetap; sanitasi formula injection; activity log `submission_exported` tanpa jawaban/PII.
- Revisi immutable; edit selalu baris baru; tidak ada email saat edit/delete/restore/export; hapus/restore hanya Admin; soft delete.

## Acceptance criteria

1. AC-50 `/submissions` menampilkan semua submission aktif untuk CS & Admin; filter form/CS/tanggal bekerja; pagination 20; urutan terbaru dulu; trashed hanya Admin.
2. AC-51 Semua CS dapat membuka detail submission siapa pun; menampilkan jawaban sesuai schema versi submission, file, metadata, riwayat revisi.
3. AC-52 Edit membuat revisi baru (revision_no naik), tidak menimpa revisi lama; pointer/last edited diperbarui; activity log `submission_edited`; tidak ada email.
4. AC-53 Edit `base_revision_no` usang ditolak tanpa revisi; pesan konflik jelas; UI akan sediakan reload.
5. AC-54 Edit memakai schema versi submission walau form sudah punya versi published lebih baru.
6. AC-55 `change_reason` opsional tersimpan/tampil; diff `before → after` benar (opsi, wilayah, file, angka, tanggal).
7. AC-56 CS tidak dapat hapus (403) & tidak melihat submission terhapus (404); Admin soft delete & restore; hilang dari daftar default, muncul di trash, muncul kembali setelah restore.
8. AC-57 Export tanpa `form_id` ditolak; CS & Admin xlsx/csv dengan filter sama; seluruh baris terfilter; kolom sesuai versi form; metadata lengkap; nilai opsi/wilayah/file terformat; activity log tanpa jawaban.
9. AC-58 Export aman formula injection (`=`, `+`, `-`, `@` tidak dieksekusi); CSV UTF-8 delimiter koma quoting benar.
10. AC-59 File submission terhapus hanya Admin; setelah restore CS dapat akses; URL file selalu via route berizin.
11. AC-62 `php artisan test` lulus di DB test; Pint & PHPStan lulus; `submissions_count` di daftar form admin akurat.
12. AC-65 Tidak ada secret/PII/jawaban nyata di log/metadata/fixture/test.

## Verifikasi wajib

- `docker compose exec app composer require maatwebsite/excel:^4.0 --with-all-dependencies` — versi terpasang; catat di handoff.
- `docker compose exec app php artisan migrate` (jika ada migration baru) — output.
- `docker compose exec app php artisan test` — jumlah lulus/gagal + nama test penting T04.
- `docker compose exec app composer test` (Pint + PHPStan + test) — hasil.
- `docker compose exec app php artisan route:list --path=submissions` — urutan route (export sebelum `{submission}`), nama persis.
- Bukti export xlsx/csv (baca ulang file hasil, cek formula injection & kolom/nilai) tersanitasi; jangan menaruh jawaban nyata/PII.
- Sanitasi bukti (tanpa secret/PII).

## Laporan wajib

Tulis `.agent/handoffs/T04-BE-SUBMISSIONS.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, file berubah, kontrak/route/props/migration, keputusan teknis (format header export, union kolom multi-versi, format waktu export, sanitasi formula, pesan flash.info destroy), verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked tulis bagian terhenti dan keputusan dibutuhkan.
