# Brief T04-FE-SUBMISSIONS — Submission list, detail, edit, export

## Tujuan

Frontend M03 lengkap: halaman daftar submission dengan filter/pagination/export, halaman detail submission dengan metadata + jawaban sesuai schema versi + file + timeline revisi/diff + aksi Admin, halaman edit submission memakai `FormRenderer` mode edit + optimistic lock. Mengganti placeholder `submissions/index` dan `submissions/show` (P-07) dengan implementasi nyata. Typecheck/check/build lulus, responsif & aksesibel.

## Modul dan referensi

- Task: `T04-FE-SUBMISSIONS` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10 (Frontend)
    - `docs/03-form-schema.md` §4, §5, §6, §9
    - `docs/04-contracts.md` §1, §6 (props/payload/error/route), §8
    - `docs/05-ui-spec.md` §1.1, §2, §3.4–3.6, §4, §5, §6, §7
    - `docs/06-acceptance.md` AC-50–AC-59, AC-60, AC-61, AC-63, AC-64
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff: `.agent/handoffs/T03-FE-FILL.md`, `.agent/handoffs/T03-INT.md`, `.agent/handoffs/T02-FE-BUILDER.md`
- Acceptance: AC-50–AC-59, AC-60, AC-61, AC-63, AC-64.

## Dependency dan konteks state

- M00–M02 verified. `T04-FE-SUBMISSIONS` berjalan paralel dengan `T04-BE-SUBMISSIONS` (backend). Backend sedang menambah endpoint `submissions.index` real, `submissions.export`, `submissions.show` real, `submissions.edit`, `submissions.update`, `submissions.destroy`, `submissions.restore`; jangan bergantung backend selesai lebih dulu.
- Frontend scope: `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `.agent/handoffs/T04-FE-SUBMISSIONS.md`. **Jangan** ubah backend/routes/database/tests/docs/tasks/STATE/package.json/lockfile; jangan tambah dependency.
- Komponen/helper T01–T03 yang tersedia:
    - `components/app/`: `PageHeader`, `EmptyState`, `DataTable` (loading/empty/error), `StatusBadge`/`FormStatusBadge`/`VersionBadge`/`RoleBadge`, `ConfirmDialog`, `FilterBar`, `FlashToaster`.
    - `lib/format.ts` (tanggal Asia/Jakarta, rupiah, angka, ukuran file, role), `lib/http.ts` (`apiJson`, `ApiError`, `firstError`, `flattenApiErrors`, `apiUpload`), `lib/conditional-logic.ts`, `lib/field-zod.ts`, `lib/field-registry.ts`, `lib/form-answers.ts`.
    - `components/form-renderer/form-renderer.tsx` mode `fill|edit|preview`, `file-upload-field.tsx` sudah menerima `submissionId` opsional; `region-select.tsx`; `components/ui/*` (button, card, table? check existing; badge, alert, dialog, sheet, select, input, textarea, tabs, progress, etc.).
    - `types/contracts.ts` & `types/form-schema.ts`: tipe props `FormsIndex`, `AdminFormsIndex`, `SubmissionsIndex` stub, `FormFillProps`, `SubmissionShowPlaceholderProps`, `FormRendererMode`, `FileMeta`, `FormSchema`, `Answers`, `AnswerValue`.
- Existing `pages/submissions/index.tsx` placeholder, `pages/submissions/show.tsx` placeholder P-07; `pages/forms/fill.tsx` offers pattern for Inertia form/draft/submit; `components/form-renderer` already handles upload with `submissionId`.
- Gunakan path literal kontrak untuk endpoint baru (cegah import helper Wayfinder yang belum ada). Backend T04 mengubah route; regenerasi Wayfinder resmi dilakukan orchestrator di `T04-INT`. Jangan edit manual `resources/js/actions/**`, `routes/**`, `wayfinder/**`.
- Semua perintah di container `app`: `docker compose exec app npm run types:check`, `... npm run check`, `... npm run build`, `... npx vp check ...`. Jangan npm di host. `npm run check` mencakup markdown `.agent/**`/`tasks/**`; jangan ubah file di luar scope—catat jika full check gagal hanya karena markdown orchestrator.

## Ruang lingkup

1. **Tipe props kontrak** (`resources/js/types/contracts.ts` atau setara):
    - `SubmissionsIndexProps`: `{filters:{form_id:number|null, created_by:number|null, date_from:string|null, date_to:string|null, trashed:'only'|'with'|null}, formOptions:Array<{id,name}>, userOptions:Array<{id,name}>, submissions:{data:Array<SubmissionRow>, meta:{current_page,last_page,per_page,total}, links:{prev:string|null,next:string|null}}}`; `SubmissionRow` persis `docs/04-contracts.md` §6.
    - `SubmissionShowProps`: `{submission:{id,form_id,form_name,created_by:{id,name},submitted_at,current_revision_no,last_edited_by:{id,name}|null,last_edited_at:string|null,deleted_at:string|null}, schema:FormSchema, answers:Record<string,unknown>, files:Record<string,FileMeta>, revisions:Array<{revision_no, edited_by:{id,name}, created_at, change_reason:string|null, changes:Array<{field_id,label,before,after}>}>}`.
    - `SubmissionEditProps`: `{submission:{id,form_id,form_name,form_version_id,form_version_no,current_revision_no,created_by:{id,name},submitted_at}, schema:FormSchema, answers:Record<string,unknown>, files:Record<string,FileMeta>, base_revision_no:number}`.
    - Respons export/download & action JSON jika perlu.
2. **Halaman `submissions/index`** (ganti placeholder; props `SubmissionsIndexProps`):
    - `PageHeader` "Submission" + deskripsi singkat.
    - **FilterBar** (nilai awal dari props `filters`): select Form (`formOptions`, placeholder "Semua form" tetapi export butuh dipilih), select CS (`userOptions`), input tanggal "Dari" (`date_from`, type date) & "Sampai" (`date_to`), select Status khusus Admin (`Aktif` → trashed null, `Terhapus` → `only`, `Semua` → `with`) menggunakan `auth.can.deleteSubmissions`/role admin; CS tidak melihat filter status. Tombol **Terapkan** & **Reset**. Filter disimpan di query string halaman (Inertia `router.get('/submissions', params, {preserveState:true, preserveScroll:true, replace:true})` atau setara); validasi ringan client (`date_from <= date_to`); error server filter (`form_id`, `created_by`, `date_from`, `date_to`, `trashed`) tampil di field terkait/Alert; state loading/error/empty; retry.
    - **ExportButtons** (`components/submissions/export-buttons.tsx`): tombol **Export Excel** & **Export CSV**; **disabled** dengan tooltip/pesan "Pilih form terlebih dahulu" sampai filter Form dipilih (P-05); klik memicu unduhan `GET /submissions/export?form_id=...&format=xlsx|csv` + filter aktif (created_by/date_from/date_to/trashed jika Admin & aktif) via `window.location`/tab baru (tanpa navigasi Inertia); loading state saat dipicu; error 422 (jika JSON) atau flash error ditampilkan. Jangan mengaktifkan export tanpa `form_id`.
    - **SubmissionTable** (`components/submissions/submission-table.tsx`): kolom ID, Form (nama + `vN`), CS pembuat, Waktu Submit (Asia/Jakarta), Revisi (`Rev N`), Terakhir Diedit (nama + waktu atau `—`), Aksi:
        - **Lihat** → link/Inertia ke `/submissions/{id}` (semua user).
        - **Edit** → link ke `/submissions/{id}/edit` (semua user; tidak tampil/tidak aktif untuk baris `is_deleted`).
        - Admin (`auth.can.deleteSubmissions`/role admin) baris terhapus: **Pulihkan** (`POST /submissions/{id}/restore` Inertia `router.post` dengan preserve state/scroll, processing/disabled; toast/error).
        - Admin baris aktif: **Hapus** → buka `ConfirmDialog` (menyebut soft delete/sampah; "Ya, hapus" / "Batal"); konfirmasi mengirim `DELETE /submissions/{id}` via Inertia (`router.delete`); state processing; sukses refresh list (flash/toast); error ditampilkan, jangan hapus baris sebelum sukses.
        - CS tidak pernah melihat aksi Hapus/Pulihkan/status filter.
    - Pagination server-side 20: gunakan `meta` & `links.prev/next` (atau prev/next URL + nomor halaman), pertahankan filter; scroll/preserve state; tidak fetch di client.
    - Empty state sesuai filter (default: belum ada submission; trash kosong; filter tanpa hasil); loading skeleton; error state + retry; tabel responsif (scroll horizontal di tablet/mobile atau kartu; tetap aksesibel header semantik, tombol berlabel).
3. **Halaman `submissions/show`** (ganti placeholder P-07; props `SubmissionShowProps`):
    - `PageHeader`/header: `Submission #ID`, nama form + badge versi `v{form_version_no}`? Contract show props doesn't include `form_version_no`! Wait §6 show props has `submission {id,form_id,form_name,created_by,submitted_at,current_revision_no,last_edited_by,last_edited_at,deleted_at}` — **tidak ada `form_version_no`**. Tampilkan versi dari schema? schema tidak memuat version_no. Jangan mengarang; tampilkan nama form + badge status (Aktif/Terhapus berdasarkan `deleted_at`), tombol **Edit** (link `/submissions/{id}/edit`, tidak tampil bila terhapus), Admin: tombol **Hapus** (jika aktif; confirm dialog → DELETE) atau **Pulihkan** (jika terhapus; POST restore); CS tidak melihat Hapus/Pulihkan (backend 403).
    - Banner terhapus (Admin): Alert destructive "Submission ini ada di sampah..." + tombol Pulihkan.
    - Metadata card: ID, pembuat (`created_by.name`), waktu submit (format Asia/Jakarta + waktu lokal), revisi aktif (`Rev N`), terakhir diedit oleh + waktu atau `—`, status.
    - **Jawaban**: gunakan `schema` (versi submission) — render section berurutan, judul section, hanya field answerable (presentasi tidak ditampilkan sebagai jawaban), urut field; label field + nilai terformat + file. Format nilai: `select`/`radio` label opsi dari schema (fallback value), `date_parts` `YYYY-MM-DD`, `currency` `Rp` format, `number`/`stepper` angka, `file_upload` daftar file dari `files[id]` (nama + tombol Lihat/Unduh via `preview_url`/`download_url`, fallback ID jika tidak ada metadata), `region_select` kode wilayah (fallback: tampilkan kode; tidak ada endpoint nama di props—catat keterbatasan; jangan mengarang nama), kosong → `—`/`Tidak diisi`; field tersembunyi (tidak ada di answers) tidak ditampilkan.
    - **File**: pastikan file yang direferensikan jawaban bisa diakses via `files` map; tombol Lihat/Unduh route berizin; jangan hardcode disk.
    - **RevisionTimeline** (`components/submissions/revision-timeline.tsx`): card/timeline daftar `revisions` terbaru di atas: nomor revisi (`Revisi N`), pelaku (`edited_by.name`), waktu (Asia/Jakarta), `change_reason` jika ada, daftar `changes`: `label: before → after` (tampilkan `""` sebagai `(kosong)` atau `—`); revisi 1 ditandai "Pengiriman awal"; jika `changes` kosong tulis "Tidak ada perubahan nilai" (untuk revisi >1) atau "Pengiriman awal" untuk revisi 1; kosong/error state.
    - Desain sesuai `docs/05-ui-spec.md` §3.5: dua kolom desktop (jawaban + riwayat) atau susunan rapi, satu kolom tablet/mobile; responsif, aksesibel.
4. **Halaman `submissions/edit`** (halaman baru `resources/js/pages/submissions/edit.tsx`; props `SubmissionEditProps`):
    - Banner info: "Mengubah Submission #ID. Perubahan disimpan sebagai revisi baru dan tidak mengirim email." (sebut nomor submission; jangan menjanjikan email).
    - Render `FormRenderer` mode `edit` dengan `schema`, answers dari props, `files`, `submissionId={submission.id}`, `formVersionId={submission.form_version_id}` untuk upload file baru via `POST /files` dengan `submission_id`; file yang sudah ada di jawaban/`files` tetap tampil; upload/hapus dari jawaban berfungsi; field conditional/hidden/validasi client sama seperti fill.
    - State jawaban di halaman (controlled), initial dari props; inisialisasi default value schema bila perlu tanpa menimpa answers; dirty indicator.
    - Textarea "Alasan perubahan (opsional)" maks 500 karakter (hitung/tampilkan sisa; `change_reason` nullable/kirim "" → null).
    - Action: tombol **Simpan Perubahan** (primary) dan **Batal** (kembali ke detail). Simpan: validasi client Zod 4 + conditional (hanya field terlihat), kirim Inertia `PUT /submissions/{submission}` body `{answers, base_revision_no: props.base_revision_no, change_reason}`; disable saat processing; jangan reset state saat error; map error server:
        - `answers.<fieldId>` ke field (hanya terlihat; scroll/fokus error pertama),
        - `answers`/`file` → Alert,
        - `base_revision_no` → **Alert destructive menonjol** dengan pesan server (konflik) + tombol **Muat Ulang Data Terbaru** (`router.reload({only:['submission','schema','answers','files','base_revision_no']})` atau reload halaman penuh) — jangan menimpa diam-diam, jangan kirim ulang otomatis;
        - `change_reason` di textarea; `submission` (submission terhapus) → Alert/redirect sesuai pesan.
    - Sukses: redirect detail + toast (flash global); jangan mengirim email (hanya panggil endpoint update).
    - Loading/error/disabled; guard beforeunload bila dirty (opsional konsisten dengan fill); aksesibilitas.
5. **Kualitas & integrasi**
    - Tidak ada mock/fixture dijalur produksi; tidak ada endpoint/import di luar kontrak; jangan memanggil `eval`/`dangerouslySetInnerHTML`.
    - Gunakan komponen reusable & token; jangan menambah hex mentah berulang.
    - Aksesibilitas: label/error terhubung, dialog focus trap, tombol ikon aria-label, tabel header semantik, keyboard, kontras.
    - Responsif: daftar submission usable di tablet/mobile (scroll/card), detail satu kolom di mobile, edit nyaman 360px.
    - Pertahankan halaman T01–T03 lain (jangan regresi `forms/fill`, builder, dll.). `submissions/show` placeholder P-07 diganti—pastikan halaman tetap dapat menerima props penuh saat backend T04 selesai; jika backend belum selesai saat verifikasi, typecheck/build tetap lulus dengan tipe kontrak.

## Di luar ruang lingkup

- Backend/routes/database/tests/export writer/Laravel Excel (milik `T04-BE-SUBMISSIONS`).
- Manajemen user `/admin/users` (T05); perubahan builder/fill di luar yang diperlukan `FormRenderer` mode edit (jika perlu penyesuaian kecil, tetap dalam scope FE).
- Dependency baru; edit manual file generated Wayfinder; ubah kontrak docs; commit/push.

## File yang boleh diubah

- `resources/js/**` (jangan edit manual `resources/js/actions/**`, `routes/**`, `wayfinder/**`)
- `resources/css/**`
- `resources/views/app.blade.php`
- `.agent/handoffs/T04-FE-SUBMISSIONS.md`

## File yang tidak boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`
- `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`, `composer.json`
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`

## Kontrak/spesifikasi kunci (ringkas)

- Route/name: `submissions.index` `GET /submissions`; `submissions.export` `GET /submissions/export`; `submissions.show` `GET /submissions/{submission}`; `submissions.edit` `GET /submissions/{submission}/edit`; `submissions.update` `PUT /submissions/{submission}`; `submissions.destroy` `DELETE /submissions/{submission}`; `submissions.restore` `POST /submissions/{submission}/restore`.
- Props index/show/edit persis §6 (lihat tipe di Ruang lingkup; show tidak punya `form_version_no`).
- Error update: `answers.<fieldId>`, `answers`, `base_revision_no`, `change_reason`, `submission`. Konflik `base_revision_no` wajib Alert + tombol muat ulang.
- Export wajib `form_id`; tombol disabled sampai Form dipilih (P-05). `trashed` Admin-only (`auth.can.deleteSubmissions`).
- Hapus/restore hanya Admin; CS tidak melihat aksi. Soft delete ke sampah.
- Edit tidak mengirim email; perubahan tersimpan sebagai revisi baru.

## Acceptance criteria

1. AC-50 `/submissions` menampilkan props nyata, filter form/CS/tanggal/status Admin, pagination 20, urutan terbaru; CS tidak melihat filter status/aksi Admin; state loading/empty/error.
2. AC-51 Semua CS dapat membuka detail submission siapa pun; jawaban sesuai schema versi submission, metadata, file, riwayat revisi & diff tampil.
3. AC-52 Form edit mengirim `{answers, base_revision_no, change_reason}`; sukses redirect detail; tidak memicu email; info revisi baru terlihat di timeline.
4. AC-53 Konflik `base_revision_no` ditampilkan sebagai Alert menonjol dengan tombol Muat Ulang; state lama tidak ditimpa.
5. AC-54 Halaman edit memakai schema versi submission (bukan schema published terbaru) sehingga field/opsi baru tidak muncul pada edit lama.
6. AC-55 `change_reason` opsional tampil di timeline; diff `before → after` dirender benar.
7. AC-56 CS tidak melihat/menjalankan Hapus/Pulihkan; Admin dapat Hapus (dialog konfirmasi) dan Pulihkan (baris trash/detail); status terhapus/aktif terlihat.
8. AC-57 Tombol Export Excel/CSV disabled tanpa Form; aktif dengan filter, memicu unduhan endpoint export (bukan navigasi Inertia); error server ditampilkan.
9. AC-59 File di detail/edit memakai `files` metadata + URL route berizin (preview/download); upload edit menyertakan `submission_id`.
10. AC-60/61 Tidak ada mock/fixture di produksi; tidak ada import yang tidak ada di kontrak; typecheck/build lulus; Wayfinder sinkron setelah regenerasi orchestrator.
11. AC-63/64 Keyboard/focus/dialog/label/error & tampilan mobile/tablet berfungsi.
12. `npm run types:check`, `npm run check` (atau scoped + catat markdown di luar scope), `npm run build` lulus.

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npx vp check resources/js resources/css resources/views/app.blade.php` — hasil; catat jika `npm run check` penuh tertahan markdown orch.
- `docker compose exec app npm run build` — hasil ringkas.
- Bila memungkinkan setelah backend T04 tersedia: smoke HTTP/runtime (curl/session) daftar → detail → edit → konflik/aksi; jika belum tersedia, catat batasannya untuk `T04-INT`.
- Browser tool tidak tersedia: verifikasi visual/interaksi diserahkan QA/T04-INT.
- Pastikan tidak ada file di luar scope berubah.

## Laporan wajib

Tulis `.agent/handoffs/T04-FE-SUBMISSIONS.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, file berubah/komponen, kontrak/route/props, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked tulis bagian terhenti/keputusan dibutuhkan.
