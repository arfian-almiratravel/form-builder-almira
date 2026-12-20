# Brief T03-FE-FILL — Frontend daftar form CS + renderer, wilayah, file, draft, submit

## Tujuan

Frontend M02 lengkap: halaman `/forms` nyata, halaman `/forms/{form}/fill` dengan `FormRenderer` mode `fill` lengkap semua tipe field + conditional logic client + `RegionSelect` dependent + `FileUploadField`, simpan draft, validasi Zod 4, submit dengan konfirmasi + idempotency key + error mapping, banner upgrade draft, sebelum-unload guard, desain sesuai `docs/05-ui-spec.md` §1.2/§3.3, mobile-first. Placeholder `submissions/show` dibuat agar redirect submit berfungsi sampai T04. Typecheck/check/build lulus.

## Modul dan referensi

- Task: `T03-FE-FILL` (lihat `tasks/TASKS.md`)
- Dokumen acuan:
    - `AGENTS.md` §2, §3, §6, §9, §10 (Frontend)
    - `docs/03-form-schema.md` §1–§6 (terutama §4 tipe field, §5 conditional, §6 answers/draft/final), §8
    - `docs/04-contracts.md` §1, §3 (region), §5 (forms/fill/draft/submit), §6 file
    - `docs/05-ui-spec.md` §1.1–1.2, §3.2–3.3, §4, §5, §6, §7
    - `docs/06-acceptance.md` AC-30–AC-41, AC-60, AC-61, AC-63, AC-64
    - Fixture: `docs/fixtures/form-schema.sample.json`, `docs/fixtures/answers.sample.json`
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff: `.agent/handoffs/T02-FE-BUILDER.md`, `.agent/handoffs/T01-FE-SHELL.md`, `.agent/handoffs/T02-INT.md`
- Acceptance: AC-30–AC-41, AC-60, AC-61, AC-63, AC-64.

## Dependency dan konteks state

- T00/T01/T02 `verified` oleh pengguna; M01 selesai. `T03-FE-FILL` berjalan paralel dengan `T03-BE-FILL` (backend).
- Frontend scope file: `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `.agent/handoffs/T03-FE-FILL.md`. **Jangan** ubah backend/config/database/route/docs/tasks/STATE/package.json/lockfile. Tidak ada dependency baru (gunakan yang terpasang: React 19, Inertia 3, `react-hook-form@7.93`, `zod@4.6.7`, `@hookform/resolvers@7.0.22`, dnd-kit tidak diperlukan di fill).
- Modul FE T02 sudah tersedia: `types/form-schema.ts` (`AnswerValue = string | number | string[] | null`, `Answers`, `FileMeta`, `FormSchema`), `lib/field-registry.ts`, `lib/field-zod.ts` (`fieldZodSchema`, `validateFieldAnswer`), `lib/conditional-logic.ts` (`computeVisibility`, operator, siklus), `lib/schema-utils.ts` (`isAnswerableField`, `settingsFromSchema`, dll.), `lib/http.ts` (`apiUpload`, `apiJson`, `ApiError`, `firstError`, `flattenApiErrors`), `components/form-renderer/form-renderer.tsx` (mode `fill|edit|preview`, props `schema/mode/answers/assets/files/errors/disabled/onChange/onSubmit`), komponen app T01 (`PageHeader`, `EmptyState`, `DataTable`, `ConfirmDialog`, `StatusBadge`, `lib/format.ts`) dan komponen UI (`button`, `input`, `textarea`, `tabs`, `progress`, `select`, `dialog`, `sheet`, `alert`, `badge`, `card`, `label`, `spinner`, `skeleton`, `sonner`, dll.).
- Backend T03-BE paralel sedang mengimplementasikan endpoint; gunakan path literal sesuai kontrak (jangan impor helper Wayfinder yang belum tentu ada). Setelah backend selesai, `T03-INT` akan meregenerasi Wayfinder resmi (`php artisan wayfinder:generate --with-form`). Jangan edit manual file generated.
- Halaman `forms/index` saat ini placeholder T01 (tombol disabled); `submissions/show.tsx` belum ada; `form-renderer` saat ini mode preview/fill kerangka (`onChange` dasar) — perluas.
- Semua perintah di container `app`: `docker compose exec app npm run types:check`, `... npm run check`, `... npm run build`, `... npx vp check ...`, `... npx vp check --fix ...`. Jangan jalankan npm di host. `npm run check` mencakup markdown `.agent/**`/`tasks/**`; jika file di luar scope belum terformat, jangan ubah—laporkan scoped check.

## Ruang lingkup

1. **Halaman `forms/index` (ganti placeholder)**
    - Props `{forms:[{id,name,description,published_version_no,draft:{updated_at}|null}]}`.
    - Kartu/daftar form published: nama, deskripsi, badge versi `vN`, badge "Draft tersimpan" + waktu (format Asia/Jakarta `formatDateTime`) jika draft milik user ada; tombol **Isi Form** atau **Lanjutkan Draft** → link Inertia ke `/forms/{id}/fill`.
    - Empty state `"Belum ada form yang dipublikasikan."`, loading state, error state; tidak ada deretan aksi admin.
2. **`FormRenderer` mode `fill` lengkap** (perluas komponen T02; pertahankan mode `preview`/`edit` tetap bekerja):
    - Header (logo/aset via `assets`, judul, subjudul), section (judul/deskripsi), grid 12 kolom (`width`; <768px full width), footer (warna latar + teks; tidak tampil bila teks kosong), tema via CSS variable `--form-*` dari `settings.theme` (token yang sudah dibuat), tombol submit memakai `submitLabel` dan warna primary/button text schema.
    - Semua tipe field fungsional: `text`, `textarea`, `email`, `phone`, `number`, `currency` (tampil `Rp` + pemisah ribuan, kirim integer), `stepper` (tombol − / input / +, batas min/max), `date_parts` (3 dropdown hari/bulan/tahun urutan Indonesia, validasi jumlah hari per bulan/tahun, nilai `YYYY-MM-DD`), `select`, `radio` (grid 1–3 kolom dari `layout.optionColumns`), `region_select`, `file_upload`, blok presentasi `heading`, `paragraph`, `image` (via `assets[assetId].url`). Nilai default schema (`defaultValue`) dipakai untuk field yang belum punya jawaban draft (jangan menimpa nilai draft).
    - Label, required (visual + semantik), help text, error `aria-describedby`/`aria-invalid`; pesan error dari server `errors.answers.<fieldId>` ditampilkan di field serta error umum `errors.answers`; error field tersembunyi diabaikan.
    - Conditional logic client: evaluasi `visibleWhen` dengan semantik §5 identik backend (topologis, field tersembunyi dianggap kosong, rantai dependency), field tersembunyi tidak dirender, tidak divalidasi (termasuk required), nilainya boleh disimpan sementara di state agar muncul kembali; nilai field tersembunyi tidak dikirim/diabaikan saat final (backend tetap otoritatif).
    - Dukung mode `edit` (props sama, `submissionId` opsional untuk upload file) agar siap T04; jangan implementasikan alur edit submission di task ini.
3. **`RegionSelect`** (komponen baru di `components/form-renderer/` atau setara):
    - Props level (`province|regency|district|village`), `value`, `onChange`, `dependsOn`, nilai jawaban field induk, `errors`, disabled/readOnly, `formVersionId`/field context bila perlu.
    - Fetch `GET /regions/{level}?parent_code=...&search=...&limit=...` (JSON `{data:[{code,name}]}`); untuk `province` tanpa `parent_code`; level lain memakai kode jawaban field `dependsOn`.
    - Memilih induk baru mengosongkan nilai field ini dan seluruh turunan (reset anak/cucu yang sudah terisi); jika induk kosong/tersembunyi, field anak kosong/disabled.
    - Searchable combobox/Select (gunakan primitif yang ada tanpa dependency baru; jika daftar panjang, search input + debounce/enter/klik, atau native select dengan pencarian sesuai komponen tersedia); tampilkan loading/empty/error state, pesan error server; tangani race response (AbortController/request id). Kode/nama sesuai response; nilai disimpan sebagai kode string.
4. **`FileUploadField`** (komponen baru):
    - Props field (`multiple`, `maxFiles`, `accept`), value array ID file string, onChange, files map `Record<string, FileMeta>` (dari props + hasil upload), `formVersionId`, `submissionId` opsional (T04), disabled.
    - Tombol upload memakai input file (`accept` dari field, multiple sesuai field); validasi client ukuran ≤ 4 MB (`4 * 1024 * 1024` byte) dan MIME/accept serta jumlah maks `maxFiles` (maks 5); pesan error ramah.
    - Upload via `POST /files` multipart dengan `file`, `field_id`, `form_version_id` (dan `submission_id` bila props ada) memakai `apiUpload`/XHR yang ada (progress bar); response `{data:{file: FileMeta}}`; tambahkan `String(file.id)` ke array jawaban (jawaban file selalu **array ID file string** sesuai kontrak `string[]`); simpan metadata file untuk preview/download.
    - Daftar file terunggah: nama asli, ukuran (helper `formatFileSize` bila ada), tombol preview (`preview_url`, buka tab/lihat) dan download (`download_url`), tombol hapus dari jawaban (bukan hapus file fisik). Tampilkan error server `file`/`field_id`/`form_version_id`/`submission_id`.
    - Tidak ada URL hardcoded disk; selalu pakai `preview_url`/`download_url` dari props/respons.
5. **Halaman `forms/fill`** (halaman baru `resources/js/pages/forms/fill.tsx`, props persis kontrak §5):
    - Props `{form:{id,name}, version:{id,version_no,schema}, draft:{answers,updated_at}|null, files:Record<string,FileMeta>, upgradeNotice:string|null}`.
    - Inisialisasi jawaban dari `draft.answers` + `defaultValue` schema untuk field yang belum ada; simpan `draft.updated_at` untuk label "Draft terakhir disimpan <waktu>".
    - Banner `upgradeNotice` (Alert info) jika terisi.
    - Render `FormRenderer` mode `fill`; simpan state jawaban di halaman (bukan di komponen anak) agar tidak hilang saat conditional/panel berubah.
    - **Simpan Draft**: tombol Simpan Draft memanggil Inertia `PUT /forms/{form}/draft` dengan `{answers}` (`preserveState: true`, `preserveScroll: true`, jangan reset form); loading/disabled saat request; sukses → toast/status "Draft tersimpan", update status waktu dari props `draft.updated_at`/opsional; error validasi → petakan `answers.<fieldId>` ke field / `answers`/`file` ke alert; state tidak hilang. Perubahan menandai dirty ("Perubahan belum disimpan"); setelah sukses dirty false. Jangan menampilkan sukses sebelum respons server.
    - **Kirim**: tombol Kirim validasi client (Zod 4 `fieldZodSchema` + conditional) hanya field terlihat; jika valid buka **Dialog konfirmasi** (`ConfirmDialog`/Dialog) "Kirim jawaban final? Setelah dikirim, perubahan berikutnya akan tercatat sebagai revisi."; buat **satu `idempotency_key` UUID v4 per sesi halaman** (`crypto.randomUUID()` fallback yang valid UUID v4) dan pakai ulang untuk retry; kirim Inertia `POST /forms/{form}/submit` `{answers, idempotency_key}`; disable saat processing; double click tidak mengirim dua kali. Error server → tetap di halaman, state tidak hilang, petakan `errors.answers.<fieldId>`/`answers`/`idempotency_key`, scroll ke error pertama; sukses redirect ke detail submission (flash toast global).
    - **Unsaved changes guard**: `beforeunload` bila dirty; gunakan pola Inertia yang ada/standar; jangan memblokir navigasi setelah submit sukses.
    - Action bar bawah: sticky di mobile, normal desktop; status "Perubahan belum disimpan"/"Draft terakhir disimpan <waktu>", tombol Simpan Draft (secondary) dan Kirim (primary) mengikuti tema form; mobile-first.
    - Desain mengikuti `docs/05-ui-spec.md` §1.2 & §3.3: satu kolom `max-width: 720px` di tengah, header form, section, footer, tombol submit lebar penuh; halaman tidak terasa seperti dashboard admin (gunakan layout minimal, mis. komponen sendiri di dalam halaman/auth layout atau `AppLayout` sesuai keputusan UX—jangan menampilkan sidebar admin bila mengganggu pengalaman form; pastikan navigasi kembali ke daftar form tersedia).
    - Error handling server lain (403/404/419/500) ramah; jangan stack trace.
6. **Placeholder `submissions/show`**:
    - Buat `resources/js/pages/submissions/show.tsx` minimal dan aman props (mis. props `{submission?:{id:number}}`) untuk menerima redirect sukses submit dari stub backend `submissions.show`; tampilkan judul "Submission #ID", pesan berhasil dikirim, dan tautan kembali ke `/forms`/`/submissions`. **T04-FE akan mengganti** dengan detail penuh; jangan implementasikan detail/revisi/export di task ini.
7. **Kualitas**:
    - Tidak ada mock/fixture diimpor ke jalur produksi; tidak ada endpoint di luar kontrak; jangan memanggil API publik; tidak ada `eval`/`new Function`/`dangerouslySetInnerHTML`.
    - Aksesibilitas: label/error terhubung, focus visible, keyboard dapat menyelesaikan form, dialog focus trap, `aria` pada combobox/upload/progress.
    - Responsif: mobile 360px/390px dapat menyelesaikan form; field grid penuh <768px; action bar terjangkau.
    - Pertahankan perilaku mode preview builder T02 (jangan regresi).

## Di luar ruang lingkup

- Halaman submission list/detail/edit/export (T04-FE); jangan isi detail submission.
- Backend/route/migration/seeder/database/tests backend; dependency baru; perubahan `package.json`/lockfile; edit manual Wayfinder.
- Mengubah kontrak `docs/**`; perbaikan halaman admin builder (kecuali dukungan mode renderer yang diperlukan).
- Mock/fixture di produksi; commit/push.

## File yang boleh diubah

- `resources/js/**` (jangan edit manual `resources/js/actions/**`, `routes/**`, `wayfinder/**`)
- `resources/css/**`
- `resources/views/app.blade.php`
- `.agent/handoffs/T03-FE-FILL.md`

## File yang tidak boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`
- `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`, `composer.json`
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`

## Kontrak/spesifikasi kunci (ringkas)

- `GET /regions/{level}` → `{data:[{code,name}]}`; query `parent_code` (wajib selain province), `search`, `limit`; parent dipilih → reset anak/cucu.
- `GET /forms` props `{forms:[{id,name,description,published_version_no,draft:{updated_at}|null}]}`.
- `GET /forms/{form}/fill` props `{form:{id,name}, version:{id,version_no,schema}, draft:{answers,updated_at}|null, files:Record<string,FileMeta>, upgradeNotice:string|null}`.
- `PUT /forms/{form}/draft` Inertia `{answers}` → redirect back `flash.success = "Draft tersimpan."`; error `answers`, `answers.<fieldId>`, `file`.
- `POST /forms/{form}/submit` Inertia `{answers, idempotency_key}` (UUID v4 unik per sesi halaman) → redirect `submissions.show`; error `answers.<fieldId>`, `answers`, `idempotency_key`; idempotent same-user redirect dengan flash info.
- `POST /files` multipart `file`, `field_id`, `form_version_id`, `submission_id?` → 201 `{data:{file:FileMeta}}`; error key `file`/`field_id`/`form_version_id`/`submission_id`.
- `FileMeta` = `{id:number, original_name, mime_type, size_bytes, preview_url:'/files/{id}', download_url:'/files/{id}/download'}`; jawaban `file_upload` = `string[]` ID file (konversi `String(file.id)`), `[]` jika kosong.
- Batas upload client: 4 MB per file (`4 * 1024 * 1024` byte), MIME/accept dari field, maks file per field `maxFiles`/5. Server tetap otoritatif.
- Nilai jawaban: string di-trim; number/currency/stepper integer; currency tampilan `Rp`; date_parts `YYYY-MM-DD`; region kode string; select/radio option value.
- `visibleWhen` §5: hidden tidak dirender/dinilai/dikirim; topologis.

## Acceptance criteria

1. `/forms` menampilkan hanya form published dari props, indikator draft milik user, tombol Isi Form/Lanjutkan Draft mengarah ke `/forms/{id}/fill`; empty/loading/error state (AC-30).
2. `/forms/{form}/fill` merender header/tema/footer, section, grid 12 kolom, semua tipe field, radio grid, date_parts 3 dropdown, currency Rupiah, stepper; mobile 360px dapat diselesaikan (AC-31, AC-64).
3. Conditional logic client konsisten §5 untuk semua operator & all/any, dependency berantai; field tersembunyi tidak divalidasi/dikirim; berubah kembali saat kondisi berubah (AC-32).
4. `RegionSelect` memanggil endpoint region dengan parent yang benar, memilih induk mereset anak/cucu, menampilkan loading/empty/error, mendukung pencarian (AC-33, AC-63).
5. `FileUploadField` upload via `POST /files` dengan progress, menampilkan file, preview/download/remove; menolak client >4 MB / MIME di luar accept; error server tampil; jawaban berisi string ID file (AC-34).
6. Simpan Draft mengirim `{answers}` via PUT Inertia tanpa reset state, status tersimpan/dirty/guard beforeunload bekerja, error field terpetakan (AC-35, AC-36).
7. Banner upgradeNotice tampil bila draft dimigrasikan (AC-37).
8. Kirim: validasi client Zod 4 + conditional, dialog konfirmasi, UUID idempotency per sesi halaman dipakai ulang saat retry, tombol disabled saat processing, double click aman, error server `answers.<fieldId>` dipetakan ke field + scroll error pertama, state tidak hilang (AC-38, AC-39, AC-41).
9. Placeholder `submissions/show` dapat dirender dengan props minimal dan menampilkan konfirmasi sukses + tautan kembali (siap diganti T04).
10. Mode preview T02 tidak regresi; tidak ada mock/fixture di jalur produksi; tidak ada import yang tidak ada di kontrak (AC-60, AC-61).
11. Aksesibilitas dasar: label/error terhubung, focus ring, dialog focus trap, keyboard; responsif mobile/tablet (AC-63, AC-64).
12. `npm run types:check`, `npm run check` (scoped/full catat batasan markdown), `npm run build` lulus di container `app`.

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npx vp check resources/js resources/css resources/views/app.blade.php` — hasil (jika `npm run check` penuh gagal hanya karena markdown `.agent/**` di luar scope, catat).
- `docker compose exec app npm run build` — hasil ringkas.
- Smoke/runtime bila backend sudah tersedia: gunakan halaman/curl atau test jika ada; catat batasan browser tool (drag/visual manual diserahkan QA/T03-INT).
- Unit test bila test runner tersedia (starter kit tidak punya vitest; jangan tambah dependency; jika tidak ada, catat).
- Pastikan tidak ada file du luar scope berubah.

## Laporan wajib

Tulis `.agent/handoffs/T03-FE-FILL.md` mengikuti `.agent/templates/HANDOFF.md`: status, ringkasan, daftar file/komponen, kontrak/route yang dipakai, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step. Jangan mengklaim selesai tanpa bukti; jika blocked, tulis bagian terhenti/keputusan yang dibutuhkan.
