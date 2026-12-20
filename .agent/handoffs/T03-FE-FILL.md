# Handoff T03-FE-FILL — Frontend daftar form CS + renderer, wilayah, file, draft, submit

## Status

completed

## Ringkasan

- Mengganti placeholder `forms/index` dengan daftar form published nyata: kartu nama/deskripsi/badge versi `vN`, badge + waktu "Draft tersimpan" (Asia/Jakarta), tombol **Isi Form** / **Lanjutkan Draft** ke `/forms/{form}/fill`, empty state `"Belum ada form yang dipublikasikan."`, loading skeleton saat navigasi via event router Inertia, dan error state dengan tombol "Coba lagi".
- Memperluas `FormRenderer` (`mode` `fill`/`edit`/`preview`) menjadi controlled penuh: header/logo, section, grid 12 kolom, footer, tema CSS variable `--form-*`, semua tipe field MVP fungsional (termasuk currency Rupiah integer, stepper min/max, date_parts 3 dropdown dengan jumlah hari per bulan/tahun, radio grid 1–3 kolom, region combobox, file upload), label/help/error `aria-*`, dan conditional logic client `computeVisibility` dengan field tersembunyi tidak dirender/dinilai.
- Menambah `RegionSelect` searchable combobox aksesibel (keyboard Arrow/Enter/Escape, `role="combobox"/"listbox"`, debounce 250ms, AbortController + request id, loading/empty/error + retry, `limit=100`) ke `GET /regions/{level}`; memilih induk baru mengosongkan jawaban field dan seluruh turunan; field anak disabled/kosong bila induk kosong/tersembunyi.
- Menambah `FileUploadField`: input file dengan `accept`/`multiple`, validasi client 4 MB/MIME/`maxFiles` (maks 5), upload multipart ke `POST /files` (`file`, `field_id`, `form_version_id`, `submission_id` opsional) memakai `apiUpload` + progress bar, menambah string ID file ke jawaban, menyimpan metadata via callback, daftar file dengan Lihat/Unduh/Hapus dari jawaban, error server `file`/`field_id`/`form_version_id`/`submission_id`.
- Menambah halaman `forms/fill` (props persis kontrak §5): inisialisasi draft + `defaultValue` tanpa menimpa draft, banner `upgradeNotice`, state jawaban di halaman, **Simpan Draft** (`PUT /forms/{form}/draft` Inertia, `preserveState`+`preserveScroll`, error mapping), status dirty/"Draft terakhir disimpan <waktu>", **Kirim** (validasi Zod 4 + conditional hanya field terlihat, dialog konfirmasi, satu UUID v4 idempotency per sesi halaman dipakai ulang retry, anti double click, mapping error `answers.<fieldId>`/`answers`/`idempotency_key` + scroll/fokus error pertama), guard `beforeunload` + `router.on('before')`, dan action bar sticky di mobile/normal di desktop dengan tombol mengikuti tema form.
- Menambah layout minimal `FormFillLayout` (tanpa sidebar admin, tautan kembali ke `/forms`, `FlashToaster`) yang dipakai khusus halaman `forms/fill` lewat resolver `app.tsx`; serta placeholder `pages/submissions/show.tsx` (P-07) untuk tujuan redirect sukses submit.

## File berubah

- `resources/js/types/form-schema.ts` — menambah `RegionOption`, `RegionListResponse`, `UploadFileResponse`.
- `resources/js/types/contracts.ts` — menambah `FormFillProps`, `SubmissionShowPlaceholderProps`.
- `resources/js/lib/http.ts` — menambah `apiGet<T>(url, signal)` untuk region JSON GET dengan penanganan error/abort ramah.
- `resources/js/lib/field-zod.ts` — default rentang currency/stepper (`0..999999999999`, `0..9999`), pesan `"Wajib diisi."` untuk required kosong non-file.
- `resources/js/lib/form-answers.ts` (baru) — inisialisasi draft + default, payload draft, validasi jawaban terlihat (Zod + conditional + region efektif), kanonikalisasi jawaban final (hanya field terlihat), `createUuidV4`, serialisasi stabil dirty.
- `resources/js/components/form-renderer/form-renderer.tsx` — renderer fill/edit/preview lengkap, controlled, actions slot, region reset turunan, fallback URL aset `/form-assets/{id}` untuk fill/edit, error field tersembunyi diabaikan.
- `resources/js/components/form-renderer/field-controls.tsx` (baru) — `CurrencyField`, `IntegerField`, `StepperField`, `DatePartsField`, kelas kontrol form bersama.
- `resources/js/components/form-renderer/region-select.tsx` (baru) — combobox wilayah searchable + dependent.
- `resources/js/components/form-renderer/file-upload-field.tsx` (baru) — upload file + progress + daftar/preview/download/hapus.
- `resources/js/layouts/form-fill-layout.tsx` (baru) — layout minimal halaman isi form + flash toast.
- `resources/js/app.tsx` — memetakan halaman `forms/fill` ke `FormFillLayout`.
- `resources/js/pages/forms/index.tsx` — implementasi daftar form CS nyata (loading/empty/error, link ke fill).
- `resources/js/pages/forms/fill.tsx` (baru) — halaman isi form lengkap (draft, submit, guard, error, action bar).
- `resources/js/pages/submissions/show.tsx` (baru) — placeholder P-07 "Submission #ID" + konfirmasi sukses + tautan `/forms`/`/submissions`.
- `resources/css/app.css` — focus ring `.form-renderer` memakai `--form-primary`.
- `resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**` — hanya diregenerasi otomatis oleh plugin `@laravel/vite-plugin-wayfinder` saat build; tidak ada edit manual.
- `.agent/handoffs/T03-FE-FILL.md` — laporan ini.

Tidak mengubah backend/routes/database/tests/docs/tasks/STATE/package.json/lockfile/dependency. `resources/views/app.blade.php` tidak perlu diubah.

## Kontrak / skema / route

- `GET /forms` props `{forms:[{id,name,description,published_version_no,draft:{updated_at}|null}]}` — dipakai `forms/index`.
- `GET /forms/{form}/fill` props `{form:{id,name}, version:{id,version_no,schema}, draft:{answers,updated_at}|null, files:Record<string,FileMeta>, upgradeNotice:string|null}` — dipakai `forms/fill`.
- `PUT /forms/{form}/draft` Inertia `{answers}` — payload jawaban lengkap (replace), `preserveState`/`preserveScroll`; sukses mengandalkan redirect back + `flash.success = "Draft tersimpan."` (toast via `FlashToaster`); error `answers`, `answers.<fieldId>`, `file`.
- `POST /forms/{form}/submit` Inertia `{answers, idempotency_key}` — jawaban final hanya field terlihat & kanonik; error `answers.<fieldId>`, `answers`, `idempotency_key`.
- `POST /files` multipart `{file, field_id, form_version_id, submission_id?}` → `{data:{file:FileMeta}}`; error key `file`/`field_id`/`form_version_id`/`submission_id`; jawaban `file_upload` = `string[]` ID file (`String(file.id)`).
- `GET /regions/{level}?parent_code=&search=&limit=100` → `{data:[{code,name}]}`; level `province` tanpa `parent_code`.
- Path aset gambar/logo fill memakai fallback literal `/form-assets/{assetId}` (kontrak §4) karena props `forms/fill` tidak membawa `assets`; mode preview tetap memakai props `assets` yang ada.
- `FileMeta` `preview_url`/`download_url` dipakai apa adanya (tidak ada URL disk hardcoded).
- Semua endpoint memakai path literal kontrak; tidak mengimpor helper Wayfinder baru (helper belum ada sampai backend T03 selesai). Note: build plugin Wayfinder sudah meregenerasi helper dari route yang ada saat ini.

## Keputusan teknis

- **Renderer controlled + conditional**: `values = answersWithDefaults(schema, answers)`; `computeVisibility(schema, values)` dari T02; field tersembunyi tidak dirender/dinilai/dikirim; `handleChange` halaman menyimpan jawaban di state halaman. Field tersembunyi yang punya error field dibersihkan dari state error saat visibility berubah.
- **Region reset berantai**: `FormRenderer` membangun peta `dependsOn → children` dan saat nilai `region_select` berubah, memanggil `onChange(child, null)` untuk seluruh turunan yang terisi. `RegionSelect` menampilkan nilai efektif null dan disabled bila induk kosong/tersembunyi; validasi/finalisasi juga menganggap nilai anak kosong bila induk kosong/tersembunyi.
- **Jawaban final**: `buildFinalAnswers` hanya menyertakan field terlihat, trim string, integer untuk number/currency/stepper, `YYYY-MM-DD` untuk date_parts, unique `string[]` untuk file, `[]` file kosong. Draft mengirim seluruh field answerable (termasuk nilai field tersembunyi sementara) agar bisa muncul kembali; server tetap otoritatif.
- **Idempotency**: `createUuidV4()` (`crypto.randomUUID` + fallback `crypto.getRandomValues` bit v4) dibuat sekali via `useState` initializer per mount halaman, dipakai ulang saat retry submit. Submit dicegah dobel via ref sinkron + `processing` `ConfirmDialog`.
- **Guard navigasi**: `beforeunload` untuk reload/close; `router.on('before')` + `window.confirm` untuk navigasi Inertia; request draft/submit sendiri melewati guard via `bypassGuardRef`; tautan kembali di layout memakai `<a href="/forms">` sehingga memicu guard `beforeunload`. Submit sukses menandai `submittedRef` dan memperbarui snapshot agar tidak memblokir navigasi.
- **Error & scroll**: error server dinormalisasi ke `Record<string, string[]>`; field error dipetakan ke `answers.<fieldId>` (hanya dirender untuk field terlihat); key `answers`/`file`/`idempotency_key`/field tak dikenal tampil di Alert umum. Setelah error validasi server/client, `requestAnimationFrame` menggulir ke `[data-field-id]` terlihat pertama dan memfokuskan kontrol (atau alert bila error umum). `router.on('httpException'/'networkError')` di halaman fill/index menampilkan toast ramah tanpa stack trace.
- **Tema & action bar**: halaman fill memakai `FormFillLayout` minimal (bukan dashboard admin), wrapper `--form-*`, `FormRenderer` menerima `actions` berisi action bar status + **Simpan Draft** + **Kirim** (`submitLabel`, warna primary/button-text schema) dan tombol submit form tetap memicu validasi yang sama. Mode preview tidak berubah: tombol submit disabled + keterangan preview, upload/region statis disabled.
- **Loading/error `forms/index`**: skeleton saat event `start` router dan error state dengan retry via `router.reload({ only: ['forms'] })`; empty state tetap sesuai spesifikasi.
- **Komponen tanpa dependency baru**: combobox wilayah dan upload dibangun dengan Radix/komponen UI yang ada + HTML native; `useForm`/`react-hook-form` tidak diperlukan untuk state jawaban dinamis ini karena validasi memakai `fieldZodSchema`/`validateFieldAnswer` dari registry.

## Verifikasi

- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit`, exit 0, tanpa error).
- `docker compose exec -T app npx vp check resources/js resources/css resources/views/app.blade.php` — lulus: `All 82 files are correctly formatted`, `Found no warnings or lint errors in 81 files`.
- `docker compose exec -T app npm run check` — **gagal hanya karena format 4 file markdown di luar scope**: `.agent/STATE.md`, `.agent/briefs/T03-BE-FILL.md`, `.agent/briefs/T03-FE-FILL.md`, `tasks/TASKS.md` ("Found formatting issues in 4 files"). Semua file frontend scoped bersih (lihat perintah scoped di atas); file di luar scope tidak diubah.
- `docker compose exec -T app npm run build` — lulus: `✓ built in 25.32s`; plugin Wayfinder meregenerasi types; chunk baru `fill-*.js` (13.37 kB, gzip 5.63 kB), `form-renderer-*.js` (45.08 kB, gzip 15.75 kB), `forms-*.js` index (4.86 kB), `show-*.js` (2.15 kB); `app-*.css` (87.99 kB).
- Smoke HTTP/curl & browser runtime **belum dapat dijalankan**: route/endpoint T03-BE (`/forms` dengan props nyata, `/forms/{form}/fill`, `/forms/{form}/draft`, `/forms/{form}/submit`, `/files`, `/regions/{level}`, stub `submissions.show`) belum ada di `routes/web.php` saat verifikasi (route backend masih baseline T02); tidak ada browser tool. Tidak ada test runner unit di starter kit (tidak menambah dependency). Interaksi UI nyata diserahkan ke `T03-INT` dan QA manual.

## Catatan UI

- Token Almira dipakai untuk halaman daftar form, loading/error, dialog, dan login; halaman fill memakai `settings.theme`/`footer.backgroundColor` sebagai CSS variable `--form-*` (light mode).
- Header form di atas kartu, satu kolom `max-width: 720px` di tengah, grid 12 kolom menjadi 1 kolom di bawah 768px, footer penuh dengan kontras teks otomatis, tombol Kirim tinggi 48px (`h-12`), target klik tombol minimal 40px.
- Action bar di mobile sticky di bawah; di desktop statis di dalam kolom form. Status dirty/saved memakai `role="status" aria-live="polite"`.
- Semua ikon aksi ber-`aria-label`/teks; label/error/help terhubung `htmlFor`/`aria-describedby`/`aria-invalid`/`aria-labelledby`; combobox wilayah memakai role ARIA + navigasi keyboard; dialog konfirmasi Radix focus trap & Esc terkunci saat processing; `prefers-reduced-motion` dihormati (scroll/focus memakai `behavior: auto` bila reduced).
- Tidak memakai `dangerouslySetInnerHTML`, `eval`, `new Function`, atau fixture di kode produksi.

## Risiko dan keterbatasan

- Belum ada verifikasi browser untuk combobox wilayah (search/debounce/race), upload progress/error, conditional visibility live, scroll/fokus error pertama, guard beforeunload/Inertia, action bar sticky, dan tampilan 360px; typecheck/build/lint lulus tetapi perlu QA/T03-INT.
- Endpoint backend T03 belum tersedia saat task ini selesai; path literal sesuai kontrak, tetapi kecocokan props/error/payload akhir harus diverifikasi di `T03-INT`. Backend dapat menambahkan aset di props fill bila kontrak berubah; saat ini fallback `/form-assets/{id}` dipakai.
- Nama wilayah terpilih dari draft bisa sementara tampil sebagai kode sampai daftar wilayah termuat; jika kode terpilih tidak ada dalam 100 hasil pertama, tampilan tetap fallback ke kode (nilai kode tetap terkirim benar; validasi kepemilikan oleh server).
- Input `number`/`stepper` mengetik tanda minus saja sebagai langkah antara akan menghasilkan `null` (nilai negatif tidak dapat diketik langsung lewat input teks); field form internal umumnya non-negatif. Validasi rentang server tetap otoritatif.
- Validasi MIME client upload mengandalkan `File.type` browser; file dengan MIME kosong akan ditolak client dengan pesan ramah (server tetap otoritatif untuk MIME asli).
- Jika metadata file tidak ada di props `files` (mis. draft/server tidak mengirimnya), daftar menampilkan `File #<id>` dengan tombol hapus tanpa tautan preview/download agar tidak membuat URL palsu.
- `npm run check` penuh masih gagal karena 4 file markdown di luar kepemilikan frontend; perlu diformat orchestrator.
- Placeholder `submissions/show` hanya menampilkan konfirmasi sukses + tautan; detail/riwayat/export akan diganti `T04-FE-SUBMISSIONS`.
- `public/build/**` diperbarui oleh build (artefak build, bukan commit). Tidak ada commit/push.

## Pekerjaan lanjutan

- Orchestrator/`T03-INT`: setelah `T03-BE-FILL` selesai, regenerasi resmi Wayfinder (`php artisan wayfinder:generate --with-form`), cocokkan props/error/route nyata, smoke test alur published → fill → regions → upload → simpan draft → reload → upgradeNotice → kirim → redirect `submissions.show` → draft terhapus → email queue, lalu siapkan checklist QA manual fokus mobile 360px, conditional, wilayah, file, draft error, idempotency retry, beforeunload.
- Orchestrator: format 4 file markdown di luar scope agar `npm run check` penuh lulus.
- `T04-FE-SUBMISSIONS`: ganti placeholder `pages/submissions/show.tsx`, implementasi halaman edit memakai `FormRenderer` mode `edit` dengan props `formVersionId` versi submission + `submissionId` (upload file sudah mendukung `submission_id`), alur `base_revision_no`, dan alasan perubahan.
