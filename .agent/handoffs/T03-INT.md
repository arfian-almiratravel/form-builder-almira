# Handoff T03-INT — Integrasi M02 Fill/Draft/Submit

## Status

completed — siap QA manual pengguna (task `review` sampai QA lolos)

## Ringkasan

- Integrasi `T03-BE-FILL` + `T03-FE-FILL` selesai: endpoint `regions.index`, `forms.index`, `forms.fill`, `forms.draft.save`, `forms.submit`, `files.store/show/download`, stub `submissions.show`; halaman `forms/index`, `forms/fill`, `submissions/show` (placeholder P-07) tersedia dan terverifikasi props nyata.
- Master wilayah lengkap ter-seed di DB dev `form_haji`: **38 provinsi / 514 kabupaten-kota / 7.285 kecamatan / 83.762 desa-kelurahan** dari dataset publik `cahyadsn/wilayah` (`db/wilayah.sql`, Kepmendagri No. 300.2.2-2138 Tahun 2025, commit `d68e8d55`, MIT). Seeder idempotent; data disimpan `database/seeders/data/regions/*.tsv.gz`.
- 5 migration T03 `Ran` di DB dev batch 3: master wilayah, `submission_drafts`, `submissions`, `submission_revisions`, `files`.
- `T03-INT-fix-tests` menghapus override `inertia.testing.ensure_pages_exist=false` di `tests/Feature/T03/T03TestCase.php`; seluruh test memverifikasi file halaman nyata.
- Wayfinder diregenerasi resmi (`docker compose exec app php artisan wayfinder:generate --with-form`), diikuti typecheck/check/build.
- Smoke test HTTP runtime lengkap (Admin dev, kredensial tidak dicetak):
    1. Buat form + simpan schema fixture + publish v1.
    2. `/forms` memuat form published; `/forms/{id}/fill` props valid (tanpa draft).
    3. `GET /regions/regency?parent_code=31&search=jakarta pusat` → `31.71` ditemukan.
    4. Upload PNG valid `POST /files` → 201 `FileMeta`; `GET /files/{id}` inline `image/png` + `Cache-Control: no-store, private`; `download` attachment; tolak >4 MB (422 `file`) dan MIME palsu (422).
    5. Simpan draft (termasuk ID file string `["1"]`) → reload fill: draft + `files` termuat.
    6. Simpan draft v2 (tambah field + ubah label) → publish v2 → reload fill: draft dimigrasikan (`version` v2), `upgradeNotice` persis, jawaban lama dipertahankan, field baru tidak ada, file ter-rebind.
    7. Submit final → redirect `submissions/{id}` (stub placeholder), draft terhapus, satu submission + revisi 1, file terikat ke submission; kirim ulang key sama → redirect submission sama + `flash.info` persis; tidak ada submission ganda.
    8. Queue job `SubmissionSubmittedMail` diproses `queue:work --once` → Mailpit menerima 1 email subjek "Konfirmasi pengiriman form" ke email pembuat saja; isi memuat nama form, **tidak** memuat jawaban/nama file.
    9. Data smoke (form 3, submission 1, revisi, file fisik+row, draft, log, job, pesan Mailpit) dibersihkan terarah; DB dev kembali 0 form/submission/file/log dan wilayah tetap lengkap.
- Checklist QA manual M02 disiapkan di `.agent/evidence/T03-INT-checklist.md`.

## File berubah

- `.agent/handoffs/T03-INT.md` — laporan ini.
- `.agent/briefs/T03-INT-fix-tests.md`, `.agent/handoffs/T03-INT-fix-tests.md` — hapus override `ensure_pages_exist=false` di `tests/Feature/T03/T03TestCase.php`.
- `.agent/evidence/T03-INT-checklist.md` — checklist QA M02.
- `.agent/STATE.md`, `tasks/TASKS.md`, `.agent/decisions/BACKLOG.md` (P-07) — status/keputusan.
- (dari worker, terintegrasi) `app/**`, `database/migrations/2026_12_18_000006`–`000010`, `database/seeders/RegionSeeder.php` + data `database/seeders/data/regions/*.tsv.gz`, `resources/views/emails/submission-submitted.blade.php`, `routes/web.php`, `tests/**`, `resources/js/**`, `resources/css/**`, file generated Wayfinder.

## Kontrak / skema / route

- Route terverifikasi `route:list`: `regions.index` (`GET /regions/{level}`), `forms.index` (`GET /forms`), `forms.fill` (`GET /forms/{form}/fill`), `forms.draft.save` (`PUT /forms/{form}/draft`), `forms.submit` (`POST /forms/{form}/submit`), `files.store` (`POST /files`), `files.show` (`GET /files/{file}`), `files.download` (`GET /files/{file}/download`), `submissions.show` (`GET /submissions/{submission}`, stub P-07). Route admin/builder T02 tidak berubah.
- Props terverifikasi sesuai `docs/04-contracts.md` §3/§5/§6 file; `FileMeta` `preview_url`/`download_url`; jawaban `file_upload` = `string[]` ID file (`["1"]`).
- Pesan persis terverifikasi: `"Draft tersimpan."`, `"Form berhasil dikirim."`, `"Form ini sudah dikirim sebelumnya."`, `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."`.
- Email: `SubmissionSubmittedMail` (queued setelah commit) ke email CS pembuat; template hanya form, ID submission, waktu; tanpa jawaban/file.
- `RegionSeeder` dijalankan eksplisit (`php artisan db:seed --class=RegionSeeder`); bukan bagian `DatabaseSeeder`.

## Keputusan teknis / integrasi

- File ID di jawaban disimpan sebagai string (`"1"`) sesuai `docs/03-form-schema.md` §4.2/§6.2; backend me-resolve ke `files.id` integer.
- Migrasi draft v2 me-rebind file draft unbound milik uploader ke `form_version_id` baru; file milik user lain/terikat submission lain dibuang dari draft (tested).
- Email memakai `ShouldQueueAfterCommit`; kegagalan queue dicatat `email_failed` tanpa PII dan tidak membatalkan submit.
- Dataset wilayah tidak menyediakan kode pos; `villages.postal_code` nullable (`null`).
- `submissions.show` masih stub minimal P-07; detail/revisi/export penuh di T04.
- `submissions_count` di `/admin/forms` masih `0` sampai T04.

## Verifikasi

- `docker compose exec -T app composer test` — Pint PASS (130 files), PHPStan level 7 `[OK] No errors` (101 files), **138 passed (2093 assertions)** di DB `form_haji_test`.
- `docker compose exec -T app php artisan test` — 138 passed (dijalankan ulang oleh fix-tests worker dengan pengecekan halaman Inertia aktif).
- `docker compose exec -T app npm run types:check` — lulus.
- `docker compose exec -T app npm run check` — lulus: 131 file terformat, 82 file tanpa lint warning/error.
- `docker compose exec -T app npm run build` — lulus (`✓ built in 12.25s`, 2431 modules).
- `docker compose exec -T app php artisan wayfinder:generate --with-form` — actions/routes generated sukses.
- DB dev: 13 migration `Ran`; wilayah `38/514/7285/83762`; setelah cleanup smoke: form/submission/file/log = 0.
- Smoke HTTP lengkap + Mailpit + queue worker seperti ringkasan di atas.
- Tidak ada browser tool: drag/interaksi UI nyata (combobox wilayah, upload progress, conditional live, sticky action bar, beforeunload guard, visual 360px) belum diuji di browser — masuk checklist QA manual.

## Risiko dan keterbatasan

- Verifikasi visual/interaksi browser belum dilakukan (tidak ada browser tool); perlu QA manual M02 (mobile 360px, combobox, upload, error mapping, guard).
- `submissions.show` stub P-07 menampilkan konfirmasi sukses sederhana; detail submission penuh di T04.
- `submissions_count` masih 0; `SubmissionDiffService` dasar baru (format lengkap T04).
- Region combobox: kode draft di luar 100 hasil pertama bisa sementara tampil sebagai kode; nilai kirim tetap benar; server validasi.
- Input angka negatif tidak dapat diketik lewat input teks (field internal umumnya non-negatif; server tetap otoritatif).
- Dataset wilayah tidak memuat kode pos; seeder tidak menghapus kode lama yang dicabut dataset.
- Build/plugin Wayfinder dapat meregenerasi file generated; jangan edit manual. `npm run check` mencakup markdown `.agent/**`/`tasks/**`.

## Pekerjaan lanjutan

- Pengguna menjalankan checklist QA M02 `.agent/evidence/T03-INT-checklist.md`.
- Jika lolos: tandai `T03-BE-FILL`, `T03-FE-FILL`, `T03-INT` `verified`, M02 selesai.
- Lanjut M03: `T04-BE-SUBMISSIONS` + `T04-FE-SUBMISSIONS` paralel (ganti stub `submissions.show`, implementasi detail/edit/diff/delete/restore/export, `submissions_count`, Laravel Excel dependency perlu persetujuan pengguna).
