# Handoff T04-FE-SUBMISSIONS — Submission list, detail, edit, export

## Status

completed — implementasi frontend selesai dan verifikasi statis lulus; smoke runtime backend tertunda ke `T04-INT` karena endpoint backend T04 yang baru muncul masih error saat diuji.

## Ringkasan

- Mengganti placeholder `pages/submissions/index.tsx` dengan halaman daftar submission nyata: `PageHeader`, `FilterBar` (Form, CS, Dari/Sampai tanggal, Status khusus Admin Aktif/Terhapus/Semua, Terapkan/Reset), filter disimpan di query string lewat `router.get('/submissions', params, {preserveState, preserveScroll, replace})`, validasi client `date_from <= date_to`, error server per field/Alert, loading skeleton, error state + retry, empty state sesuai filter, dan pagination server-side berbasis `meta` + `links.prev/next`.
- Menambah `ExportButtons` (`components/submissions/export-buttons.tsx`): tombol Export Excel/CSV dengan query `form_id` + filter aktif + format, **disabled** + tooltip "Pilih form terlebih dahulu" sampai Form dipilih, memicu unduhan `GET /submissions/export` lewat `window.location` (bukan navigasi Inertia) dengan state menyiapkan; error web ditampilkan lewat redirect + flash error; filter `trashed` hanya dikirim Admin.
- Menambah `SubmissionTable` (`components/submissions/submission-table.tsx`): kolom ID, Form + versi, CS pembuat, Waktu Submit, Revisi (`Rev N`), Terakhir Diedit, Aksi; `Lihat` untuk semua, `Edit` untuk baris aktif, `Hapus` (ConfirmDialog soft delete → `DELETE /submissions/{id}`) dan `Pulihkan` (`POST /submissions/{id}/restore`) hanya Admin; CS tidak melihat aksi Admin; badge `Terhapus` + waktu untuk baris trash; responsive scroll horizontal via `DataTable`.
- Mengganti placeholder `pages/submissions/show.tsx` dengan detail nyata: header `Submission #ID` + nama form + badge Aktif/Terhapus, tombol Edit (tidak tampil saat terhapus), Admin Hapus/Pulihkan, banner sampah destructive + tombol Pulihkan, metadata lengkap (pembuat, waktu Asia/Jakarta, revisi aktif, terakhir diedit, status), jawaban per section sesuai schema versi submission (hanya field answerable yang ada di `answers`; presentasi & hidden tidak ditampilkan), format nilai (opsi select/radio, tanggal, Rupiah, angka, kode wilayah), daftar file dari `files` metadata dengan tombol Lihat/Unduh via `preview_url`/`download_url`, dan `RevisionTimeline` di kolom kedua desktop / satu kolom mobile.
- Menambah `RevisionTimeline` (`components/submissions/revision-timeline.tsx`): urut terbaru di atas, nomor revisi, penanda "Pengiriman awal" untuk revisi 1, pelaku + waktu Asia/Jakarta, `change_reason` bila ada, diff `label: before → after` (nilai kosong ditampilkan `(kosong)`), pesan "Tidak ada perubahan nilai"/"Pengiriman awal" saat changes kosong, empty/loading/error state.
- Menambah halaman `pages/submissions/edit.tsx`: banner info persis kontrak (revisi baru, tidak mengirim email), `FormRenderer` mode `edit` dengan schema versi submission + `formVersionId={submission.form_version_id}` + `submissionId={submission.id}` (upload file baru menyertakan `submission_id`), state jawaban controlled + inisialisasi default tanpa menimpa answers, indikator dirty, textarea alasan perubahan maks 500 + sisa karakter, tombol Simpan Perubahan/Batal, validasi Zod + conditional field terlihat, kirim `PUT /submissions/{id}` `{answers, base_revision_no, change_reason}`, peta error `answers.<fieldId>` / `answers` / `file` / `change_reason` / `submission`, serta Alert destructive menonjol + tombol "Muat Ulang Data Terbaru" untuk konflik `base_revision_no` tanpa menimpa state.
- Menambah helper bersama `lib/inertia-errors.ts` (normalisasi error, pesan status ramah) dan `lib/submission-format.ts` (format jawaban section/file/opsi), serta tipe kontrak `SubmissionShowProps`, `SubmissionEditProps`, `SubmissionRevision`, `SubmissionDetail`, `SubmissionEditSummary` di `types/contracts.ts`.

## File berubah

- `resources/js/types/contracts.ts` — tipe props `SubmissionShowProps`/`SubmissionEditProps`/revisi/detail; `SubmissionsIndexProps` dibuat sesuai kontrak; placeholder P-07 dihapus.
- `resources/js/lib/inertia-errors.ts` (baru) — helper error Inertia/HTTP ramah untuk halaman submission.
- `resources/js/lib/submission-format.ts` (baru) — format nilai jawaban tampilan, file ID/meta, pengelompokan section jawaban.
- `resources/js/components/submissions/submission-table.tsx` (baru) — tabel submission + aksi Lihat/Edit/Hapus/Pulihkan + ConfirmDialog.
- `resources/js/components/submissions/export-buttons.tsx` (baru) — tombol Export Excel/CSV + URL query + tooltip disabled.
- `resources/js/components/submissions/revision-timeline.tsx` (baru) — timeline revisi + diff.
- `resources/js/pages/submissions/index.tsx` — diganti implementasi nyata (filter/pagination/export/table).
- `resources/js/pages/submissions/show.tsx` — diganti detail submission nyata (P-07).
- `resources/js/pages/submissions/edit.tsx` (baru) — halaman edit submission.
- `.agent/handoffs/T04-FE-SUBMISSIONS.md` — laporan ini.

Tidak mengubah backend/routes/database/tests/docs/tasks/STATE/package.json/lockfile/dependency; tidak ada edit manual file generated Wayfinder. Build plugin Wayfinder meregenerasi helper otomatis (route backend T04 yang muncul belum ikut ter-generate pada build ini; regenerasi resmi tetap di `T04-INT`).

## Kontrak / skema / route

- `GET /submissions` (`submissions.index`) → props `{filters, formOptions, userOptions, submissions:{data,meta,links}}`; query `form_id`, `created_by`, `date_from`, `date_to`, `trashed` (Admin-only), `page`; 20 baris/halaman, urut terbaru.
- `GET /submissions/export?form_id=&format=xlsx|csv&created_by=&date_from=&date_to=&trashed=` → dipicu `window.location`; `form_id` wajib (tombol disabled tanpa form); error web/flash dan error validasi filter ditampilkan.
- `GET /submissions/{submission}` → props `{submission, schema, answers, files, revisions}` (tanpa `form_version_no`, tidak ditampilkan).
- `GET /submissions/{submission}/edit` → props `{submission:{...,form_version_id,form_version_no,...}, schema, answers, files, base_revision_no}`.
- `PUT /submissions/{submission}` Inertia `{answers, base_revision_no, change_reason}`; error `answers.<fieldId>`, `answers`, `base_revision_no` (konflik → Alert + Muat Ulang), `change_reason`, `submission`.
- `DELETE /submissions/{submission}` dan `POST /submissions/{submission}/restore` Inertia (Admin-only), sukses mengandalkan redirect + `flash`.
- `POST /files` multipart dengan `submission_id` untuk upload file edit (lewat `FormRenderer` mode edit + `FileUploadField` yang sudah ada).
- Semua endpoint baru memakai path literal kontrak; tidak mengimpor helper Wayfinder baru.

## Keputusan teknis

- **Filter index**: native `<select>`/`<input type="date">` berlabel (pola sama dengan renderer) agar stabil di mobile/tablet; `router.get` dengan `preserveState`/`preserveScroll`/`replace`; loading/error ditangani via callback visit (`onFinish`, `onHttpException`, `onNetworkError`) + toast global untuk error Inertia di luar itu. Error server filter dibaca dari shared props `errors` (Inertia selalu-share) dan dipetakan ke field/Alert.
- **Export**: mengikuti UI spec/brief memakai `window.location.assign(url)` agar tidak ada navigasi Inertia; loading state dipulihkan setelah 1,5 detik karena halaman tetap hidup saat respons attachment; error web mengandalkan redirect + flash error backend, error filter tampil di field/Alert. `trashed` hanya dikirim untuk Admin dan hanya bila bukan Aktif.
- **Admin gating**: `isAdmin` memakai `auth.can.deleteSubmissions || auth.user?.role === 'admin'`; aksi Hapus/Pulihkan/filter Status tidak dirender untuk CS, backend tetap otoritatif.
- **Hapus/Restore**: `router.delete`/`router.post` Inertia dengan `preserveState`/`preserveScroll`; dialog konfirmasi Radix (focus trap, Esc terkunci saat processing), error ditampilkan di dalam dialog/toast; baris tidak dihapus optimistis sebelum respons sukses (refresh dari props).
- **Detail**: jawaban dibangun dari schema versi submission; field presentasi & field tanpa key di `answers` (hidden) dilewati; file memakai `files` map dan URL `preview_url`/`download_url` (fallback `File #ID` tanpa tautan bila metadata absen); `region_select` menampilkan kode wilayah karena props tidak memuat nama wilayah (tidak mengarang nama).
- **Timeline**: komponen menerima `loading`/`error`/`onRetry` (siap bila nanti di-fetch terpisah); saat ini data dari props; urut `revision_no` desc; diff memakai string tampilan backend dan `(kosong)` untuk nilai kosong.
- **Edit**: memakai `answersFromDraft` (kompatibel draft) agar nilai props tidak tertimpa default; `buildFinalAnswers` mengirim jawaban final hanya field terlihat & kanonik sesuai aturan final submit; `change_reason` di-trim → `null` bila kosong; payload upload baru memakai `submission_id` lewat `FileUploadField`. Guard `beforeunload` + `router.on('before')` saat dirty, dengan bypass untuk save/reload. Konflik `base_revision_no` hanya menampilkan Alert + tombol reload penuh (`window.location.reload()` dengan guard bypass), tidak mengirim ulang otomatis. Error `answers.<fieldId>` di-scroll/fokus ke field terlihat pertama; error umum/konflik fokus ke alert atas; `change_reason` fokus ke textarea.

## Verifikasi

- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit`, exit 0, tanpa error).
- `docker compose exec -T app npx vp check resources/js resources/css resources/views/app.blade.php` — lulus: `All 88 files are correctly formatted`, `Found no warnings or lint errors in 87 files`.
- `docker compose exec -T app npm run build` — lulus: `✓ built in 12.44s` (2437 modules); chunk baru `edit-*.js` 15.09 kB, `show-*.js` 20.89 kB, `submissions-*.js` (index) 23.99 kB, `inertia-errors-*.js` 0.86 kB; Wayfinder plugin selesai tanpa error.
- `docker compose exec -T app npm run check` — **gagal hanya pada format 4 file markdown di luar scope**: `.agent/STATE.md`, `.agent/briefs/T04-BE-SUBMISSIONS.md`, `.agent/briefs/T04-FE-SUBMISSIONS.md`, `tasks/TASKS.md`; seluruh file frontend scoped bersih (lihat perintah scoped di atas). File di luar scope tidak diubah.
- Smoke HTTP runtime (login Admin dev via curl di container, kredensial tidak dicetak): login sukses (302), lalu `GET /submissions` → **500** dan `GET /submissions/export?format=csv` → **500** karena error backend T04 yang sedang berjalan: `SubmissionFilterRequest.php:20` memanggil `$this->query->filled()` (InputBag tidak punya `filled`), dan `SubmissionExportRequest::failedValidation` signature tidak kompatibel (`Illuminate\Validation\Validator` vs kontrak `FormValidator`). Tidak ada perubahan backend dilakukan; smoke daftar → detail → edit → konflik → export → delete/restore diserahkan ke `T04-INT` setelah backend diperbaiki. `php artisan route:list --path=submissions` sudah menampilkan 7 route T04 (index/export/show/edit/update/destroy/restore).
- Tidak ada browser tool: verifikasi visual/interaksi (dialog, tooltip, scroll tabel, mobile 360px, fokus error, guard) diserahkan ke QA manual/`T04-INT`.

## Catatan UI

- Token Almira dipakai untuk halaman daftar/detail/edit (card, table, alert, badge, dialog, tooltip); halaman edit memakai `FormRenderer` mode edit sehingga warna form mengikuti `settings.theme` (`--form-*`).
- Daftar submission responsif: `FilterBar` grid 1 kolom di mobile; tabel `DataTable` scroll horizontal dengan header semantik dan caption; detail dua kolom desktop (`lg:grid-cols-[minmax(0,1fr)_360px]`) dan satu kolom di bawahnya; edit satu kolom `max-w-[760px]` nyaman di 360px.
- Aksesibilitas: label/`htmlFor`, `aria-invalid`, `aria-describedby`, error `role="alert"`, dialog Radix focus trap/Esc, tombol aksi berteks/ikon `aria-hidden`, `aria-busy` saat processing, loading `role="status"`, tooltip export dapat difokus lewat wrapper `tabIndex=0` + teks sr-only, `time dateTime`, `dl/dt/dd` untuk metadata & jawaban, `prefers-reduced-motion` dihormati untuk scroll/fokus.
- Tidak memakai `dangerouslySetInnerHTML`, `eval`, `new Function`, atau fixture/mock di jalur produksi.

## Risiko dan keterbatasan

- Smoke runtime dan interaksi browser nyata belum teruji karena endpoint backend T04 masih error saat dicoba dan tidak ada browser tool; perlu `T04-INT` + QA manual.
- Backend T04 yang terdeteksi saat smoke: `app/Http/Requests/SubmissionFilterRequest.php:20` (`$this->query->filled()` seharusnya `$this->query->has(...)`/`$this->filled(...)`) dan `app/Http/Requests/SubmissionExportRequest.php:33` (tipe parameter `failedValidation` harus `Illuminate\Contracts\Validation\Validator`) — perlu diperbaiki backend sebelum `T04-INT`.
- Export memakai `window.location` sesuai UI spec/brief; bila server suatu saat membalas JSON 422 untuk request browser, halaman akan menampilkan JSON di tab baru/current tab, bukan Alert inline. Kontrak web saat ini memakai redirect + flash error; error validasi filter tampil di halaman.
- Nama wilayah tidak tersedia di props `submissions.show` (hanya `schema`, `answers`, `files`, `revisions`), sehingga `region_select` ditampilkan sebagai kode wilayah + keterangan "(kode wilayah)" tanpa memanggil endpoint tambahan. Bila diinginkan nama wilayah di detail, perlu kontrak tambahan.
- `change_reason` memakai `maxLength={500}` native (menghitung unit UTF-16); validasi `charLength` tambahan menjaga batas 500 karakter logis; server tetap otoritatif.
- Loading state export hanya perkiraan 1,5 detik setelah memicu unduhan (karena navigasi download tidak memberi event selesai yang andal); halaman tidak berpindah saat respons attachment.
- `npm run check` penuh masih gagal karena 4 file markdown milik orchestrator (di luar scope frontend).
- `resources/js/routes/submissions` generated belum memuat helper route T04 baru (build berjalan sebelum route backend berubah); regenerasi resmi tetap di `T04-INT`.

## Pekerjaan lanjutan

- `T04-BE-SUBMISSIONS`/orchestrator: perbaiki error backend yang ditemukan smoke di atas, lalu jalankan `T04-INT` (regenerasi Wayfinder resmi, migrasi DB bila perlu, smoke login → daftar/filter/pagination → detail → edit sukses + konflik 2 sesi → timeline diff → export xlsx/csv + error validasi → delete/restore Admin → CS forbidden, cek file & access).
- `T04-INT`: cocokkan props/error nyata dengan tipe `SubmissionShowProps`/`SubmissionEditProps`/`SubmissionsIndexProps`; pastikan `links.prev/next` berisi URL yang dapat dipakai `router.get` dan flash error export tampil.
- Setelah backend stabil: QA manual M03 fokus tabel mobile/tablet, filter Admin vs CS, tooltip export disabled, dialog Hapus, banner sampah, konflik revisi + Muat Ulang, upload file edit dengan `submission_id`, dan region code di detail.
