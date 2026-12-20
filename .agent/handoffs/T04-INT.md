# Handoff T04-INT — Integrasi M03 Submission

## Status

completed — siap QA manual pengguna (task `review` sampai QA lolos)

## Ringkasan

- Integrasi `T04-BE-SUBMISSIONS` + `T04-FE-SUBMISSIONS` selesai: 7 route submission nyata (`submissions.index/export/show/edit/update/destroy/restore`), `submissions.export` terdaftar sebelum `/submissions/{submission}`; stub P-07 diganti halaman detail/daftar/edit nyata.
- Laravel Excel `maatwebsite/excel:^4.0` terpasang **4.0.8** (disetujui pengguna via instruksi M03); transitif `nesbot/carbon 3.16.0`, `league/commonmark 2.10.15`, `phpoffice/phpspreadsheet 5.13.0`; Laravel tetap 13.x.
- Wayfinder diregenerasi resmi (`php artisan wayfinder:generate --with-form`) setelah route T04 tersedia; typecheck/check/build lulus.
- `FormController@index` menghitung `submissions_count` dari submission aktif; `submission` route binding `withTrashed()` + otorisasi; `SubmissionRevisionService`, `SubmissionDiffService`, `SubmissionExporter`, `SubmissionExport`, `SubmissionPolicy` terpasang.
- Smoke test HTTP runtime lengkap (Admin dev, kredensial tidak dicetak):
    1. Buat form + simpan schema fixture + publish v1; upload PNG; simpan draft; submit final → `submissions/{id}` props nyata (`revisions` 1, `changes: []`, `files` map, schema versi submission).
    2. Edit props `base_revision_no=1`; update `fld_nama_anak` Ahmad→Budi, `fld_alamat` `=SUM(A1:A2)`, `change_reason` "Koreksi nama" → revisi 2 dibuat, revisi 1 tetap, pointer `current_revision_no=2`, `last_edited_by`, diff `before → after` benar.
    3. Konflik: update dengan `base_revision_no=1` usang → error `base_revision_no` pesan persis `"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."`; tidak membuat revisi/tidak mengubah data.
    4. Filter index `form_id/created_by/date_from/date_to` (Asia/Jakarta) → props/tabel benar; `submissions_count` `/admin/forms` = 1.
    5. Export CSV: filename `submissions-form-4-*.csv`, 7 kolom metadata + kolom field, nilai `Budi`, opsi `Premium`, wilayah `Kota Administrasi Jakarta Pusat`, file `ktp.png`, currency integer `10000000`, formula injection `=SUM(A1:A2)` menjadi `'=SUM(`; export xlsx: 200, file PK zip valid, filename `.xlsx`; tanpa `form_id` (JSON) → 422 `errors.form_id`.
    6. Delete Admin → hilang dari default, muncul `trashed=only` (`is_deleted=true`), show Admin 200 `deleted_at` terisi, `submissions_count` = 0, file tetap dapat diakses Admin; restore → muncul kembali, `deleted_at=null`, count = 1, file CS/Admin dapat diakses.
    7. Tidak ada email dari edit/delete/restore/export (job queue tetap 1 job submit awal; setelah smoke, job + seluruh data smoke + file fisik + log dibersihkan; DB dev kembali 0 form/submission/revision/file/log; Mailpit 0; wilayah 38/514/7285/83762 tetap utuh).
- Bukti otomatis backend: **167 passed (2801 assertions)**; 29 test T04 baru mencakup AC-50–59, AC-62, AC-65 termasuk export xlsx/csv dibaca ulang, formula injection, multi-versi, role CS/Admin/guest, conflict, soft delete/restore, file access, activity log aman.
- Checklist QA manual M03: `.agent/evidence/T04-INT-checklist.md`.

## File berubah

- `.agent/handoffs/T04-INT.md` — laporan ini.
- `.agent/evidence/T04-INT-checklist.md` — checklist QA M03.
- `.agent/STATE.md`, `tasks/TASKS.md`, `.agent/decisions/BACKLOG.md` (P-07 ditutup/dihapus).
- (dari worker, terintegrasi) `app/**`, `routes/web.php`, `tests/**`, `composer.json`, `composer.lock`, `resources/js/**`, file generated Wayfinder.

## Kontrak / skema / route

- Route terverifikasi `route:list --path=submissions` (urutan): `submissions.index` `GET /submissions`, `submissions.export` `GET /submissions/export`, `submissions.show` `GET /submissions/{submission}`, `submissions.update` `PUT /submissions/{submission}`, `submissions.destroy` `DELETE /submissions/{submission}`, `submissions.edit` `GET /submissions/{submission}/edit`, `submissions.restore` `POST /submissions/{submission}/restore`.
- Props index/show/edit persis `docs/04-contracts.md` §6; props index filter/tanggal/meta/links; show `{submission,schema,answers,files,revisions}`; edit `{submission,schema,answers,files,base_revision_no}`. Props divalidasi runtime smoke (show/edit/index).
- Pesan persis terverifikasi: konflik `"Submission telah diubah oleh pengguna lain. Muat ulang halaman sebelum menyimpan."`, update sukses `"Perubahan tersimpan sebagai revisi baru."`, delete `"Submission dipindahkan ke sampah."`, restore `"Submission dipulihkan."`, edit terhapus `"Submission terhapus tidak dapat diedit."`.
- Export: nama file `submissions-form-{form_id}-{Ymd-His}.{xlsx|csv}`; metadata kolom tetap; header field `Label (key)`; nilai opsi/wilayah/nama file; currency numeric `Rp #,##0` di xlsx dan integer di CSV; sanitasi `'` untuk `= + - @`; waktu export Asia/Jakarta `Y-m-d H:i:s`; log `submission_exported {form_id, format, exported_rows, filters_count}` tanpa jawaban/PII.
- Otorisasi: CS 403 delete/restore/filter `trashed`; CS 404 show submission terhapus; Admin boleh; guest redirect/401; user nonaktif ditolak middleware.
- `submissions_count` `/admin/forms` = jumlah submission aktif (`deleted_at=null`), terupdate setelah delete/restore.

## Keputusan teknis / integrasi

- Laravel Excel 4.0.8 dipakai untuk xlsx; CSV stream `fputcsv`; import/test membaca ulang file untuk verifikasi.
- Multi-versi export: union kolom per field `key`, urut field versi terbaru lalu key versi lama di akhir; nilai diformat sesuai schema `form_version_id` tiap submission; header label dari versi terbaru. Tested.
- Diff: format tampilan (opsi label, wilayah nama, file nama, tanggal ISO, currency `Rp 1.234.567`, field tak dikenal di akhir); revisi 1 `changes: []`.
- Detail show FE menampilkan `region_select` sebagai kode wilayah karena props show tidak memuat nama wilayah (tidak ada endpoint tambahan; backend export/diff memakai nama dari master). Catat risiko di QA.
- Badge versi form di detail tidak ditampilkan karena props show tidak memuat `form_version_no` (kontrak §6); edit props memuat versi.
- P-07 (stub `submissions.show`) selesai/diganti; placeholder dihapus.
- `SubmissionDiffService`/`SubmissionPolicy`/`FilePolicy` sinkron dengan T03; tidak ada email untuk edit/delete/restore/export.

## Verifikasi

- `docker compose exec -T app composer test` — Pint PASS (147 files), PHPStan level 7 `[OK] No errors`, **167 passed (2801 assertions)** di `form_haji_test`; exit 0.
- `docker compose exec -T app php artisan route:list --path=submissions` — 7 route urut benar.
- `docker compose exec -T app php artisan wayfinder:generate --with-form` — sukses.
- `docker compose exec -T app npm run types:check` — lulus.
- `docker compose exec -T app npm run check` — lulus: 143 file terformat, 88 file tanpa lint warning/error.
- `docker compose exec -T app npm run build` — lulus (`✓ built in 12.26s`, 2437 modules).
- Smoke HTTP runtime lengkap seperti ringkasan; DB dev setelah cleanup: form/version/submission/revision/file/log/job = 0, Mailpit 0, wilayah utuh.
- Tidak ada browser tool: drag tidak relevan; interaksi UI (filter, table scroll, dialog hapus, tooltip export, timeline, konflik reload, upload edit, mobile 360px) belum diuji browser — QA manual.

## Risiko dan keterbatasan

- Verifikasi browser visual/interaksi belum dilakukan (tidak ada browser tool) — QA manual M03 wajib.
- Detail submission menampilkan kode wilayah (nama wilayah tidak ada di props show); export dan diff menampilkan nama wilayah.
- Sel kosong xlsx dibaca `null`/blank (perilaku PhpSpreadsheet), CSV string kosong; header field `Label (key)`; `filters_count` termasuk `form_id`; format waktu export Asia/Jakarta — terdokumentasi.
- `userOptions` mencakup user aktif + user yang punya submission terhapus; `formOptions` = form published + form yang punya submission.
- `composer require --with-all-dependencies` mengubah transitif carbon/commonmark (tidak mengubah Laravel); test penuh lulus.
- Edit submission memakai schema versi submission; field baru dari versi published lebih baru tidak muncul (sesuai kontrak).
- `npm run check` mencakup markdown `.agent/**`/`tasks/**`; setiap edit orchestrator diformat.

## Pekerjaan lanjutan

- Pengguna menjalankan checklist QA M03 `.agent/evidence/T04-INT-checklist.md`.
- Jika lolos: tandai `T04-BE-SUBMISSIONS`, `T04-FE-SUBMISSIONS`, `T04-INT` `verified`, M03 selesai.
- Lanjut M04: `T05-BE-USERS` + `T05-FE-USERS` paralel (manajemen pengguna Admin, guard self/last-admin, halaman pengguna, finalisasi shell), lalu `T05-INT`, lalu `T06-QA` (QA manual final + verifikasi rilis).
