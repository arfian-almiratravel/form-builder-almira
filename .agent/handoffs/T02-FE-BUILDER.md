# Handoff T02-FE-BUILDER — Frontend builder, preview, registry field, daftar form admin

## Status

completed

## Ringkasan

- Menambah tipe schema form lengkap (`FormSchema`, `FormSection`, `FormField`, `FormSettings`, `VisibleWhen`, `FormAsset`, `FileMeta`, `Answers`, props builder/preview, respons save/publish/upload) di `types/form-schema.ts` dan mengekspornya lewat `types/index.ts`.
- Menambah field registry tunggal (`lib/field-registry.ts` + `lib/field-zod.ts`) untuk 15 tipe field MVP: label Indonesia, ikon lucide, grup palette, default config, preset level wilayah/accept gambar, generator field baru dengan ID `fld_*`/`sec_*` unik, key snake_case unik, dan schema Zod per field (Zod 4) untuk dipakai ulang renderer T03/T04.
- Menambah evaluator conditional logic topologis tanpa `eval` (`lib/conditional-logic.ts`) sesuai `docs/03-form-schema.md` §5: `all`/`any`, operator `eq`, `neq`, `in`, `not_in`, `gt`, `gte`, `lt`, `lte`, `empty`, `not_empty`, field tersembunyi dianggap kosong, deteksi siklus.
- Menambah helper schema builder (`lib/schema-utils.ts`): normalisasi schema + default settings tanpa membuang properti, ID/key unik, duplikat field (ID baru, key `_copy`, pembersihan referensi diri), hapus field/section dengan pembersihan `visibleWhen`/`dependsOn` menggantung, validasi client yang mencerminkan aturan publish (options kosong, dependsOn salah level, maxFiles >5, key/id invalid, visibleWhen invalid/siklus, aset, settings/warna/panjang).
- Mengganti halaman `admin/forms/index` dengan implementasi nyata: props `forms`, dialog Buat Form (Inertia `POST /admin/forms` `{name}`, error `errors.name`), tabel status/versi/jumlah submission/terakhir diperbarui, aksi Buka Builder/Lihat dan Arsipkan via JSON `POST /admin/forms/{form}/archive` dengan konfirmasi, loading/empty/error toast.
- Menambah halaman `admin/forms/builder` dengan layout 3 panel desktop (palette 260px, canvas, inspector 340px) dan Sheet/drawer di bawah 1100px (peringatan <768px): palette semua field MVP (klik tambah atau drag), canvas grid 12 kolom, kartu field/section dengan drag handle dnd-kit (PointerSensor jarak 6px + KeyboardSensor + DragOverlay), field dapat diurutkan, dipindah antar-section, duplikat, hapus dengan konfirmasi & peringatan referensi; section dapat diurutkan/dihapus; fallback menu keyboard naik/turun/pindah section.
- Menambah inspector tab Field (Umum, Validasi per tipe, Opsi, Wilayah/dependsOn, Upload file, Logika visibleWhen, blok presentasi + asset picker) dan tab Form (header/logo, tema 5 warna hex, footer, label tombol, pesan sukses, ringkasan masalah schema).
- Implementasi aksi builder dengan endpoint nyata: Simpan Draft (`PUT` JSON `{version_id, schema}` dengan header XSRF, update `version` + toast, error 422 `errors.schema`/`errors.version_id` sebagai daftar tanpa kehilangan state), Preview (dialog simpan dulu bila dirty lalu navigasi ke `/admin/forms/{form}/preview`), Publish (dialog konfirmasi, `POST` `{version_id}`, 422 tidak mengubah state, sukses memperbarui `form` dan mengganti `version` ke `working_draft` baru), Upload aset multipart (`POST /admin/forms/{form}/assets` dengan progress, validasi client JPG/PNG/WebP maks 4 MB, error `errors.file`, aset masuk state `assets` dan dapat dipilih untuk logo header/gambar).
- Form `archived`: banner read-only; palette, canvas, inspector, upload aset, Simpan Draft, dan Publish dinonaktifkan; Preview (read-only) tetap dapat dibuka.
- Menambah `FormRenderer` (`components/form-renderer/form-renderer.tsx`) dengan props reusable (`schema`, `mode`, `answers`, `assets`, `files`, `errors`, `disabled`, `onChange`, `onSubmit`): mode preview merender header/logo, section, grid 12 kolom responsif, semua tipe field read-only (termasuk radio grid 1–3 kolom, tanggal 3 dropdown, currency Rupiah, stepper, region statis, upload nonaktif + keterangan), tema via CSS variable `--form-*`, footer dengan kontras teks otomatis, tombol submit nonaktif + pesan preview, menyembunyikan field yang tidak terlihat.
- Menambah halaman `admin/forms/preview`: banner "Mode Preview — data tidak disimpan", tombol kembali ke builder, render `FormRenderer` mode preview dengan draft tersimpan dan aset nyata.
- Menambah komponen UI lokal tanpa dependency baru: `textarea`, `tabs` (role tab/tabpanel, semua trigger dapat dijangkau Tab), `progress`; radio/select preview memakai kontrol native disabled agar aksesibel. Tidak ada perubahan `package.json`/lockfile/dependency.

## File berubah

- `resources/js/types/form-schema.ts` — tipe schema, props builder/preview, payload respons, `FileMeta`, `Answers`.
- `resources/js/types/index.ts` — ekspor tipe form schema.
- `resources/js/lib/http.ts` — helper fetch JSON & upload XHR dengan `X-XSRF-TOKEN` dari cookie `XSRF-TOKEN`, `ApiError` 422, pemetaan pesan ramah.
- `resources/js/lib/conditional-logic.ts` — evaluator `visibleWhen` topologis, label operator, operator per tipe, deteksi siklus.
- `resources/js/lib/schema-utils.ts` — default settings/tema, normalisasi schema, ID/key unik, operasi field/section, duplikat & pembersihan referensi, `collectSchemaIssues`.
- `resources/js/lib/field-zod.ts` — schema Zod 4 per tipe field & `validateFieldAnswer`.
- `resources/js/lib/field-registry.ts` — metadata palette/ikon/label, default field per tipe, `createFieldFromPaletteItem`; re-export Zod helper.
- `resources/js/hooks/use-media-query.ts` — hook breakpoint builder (1100px).
- `resources/js/components/ui/textarea.tsx`, `tabs.tsx`, `progress.tsx` — komponen UI lokal berbasis token.
- `resources/js/components/form-renderer/form-renderer.tsx` — renderer read-only/preview reusable.
- `resources/js/components/builder/inspector-ui.tsx` — `InspectorSection`, `InspectorItem`, `IssuesAlert`.
- `resources/js/components/builder/asset-picker.tsx` — pemilih aset + upload gambar dengan progress/error.
- `resources/js/components/builder/visible-when-editor.tsx` — editor `visibleWhen` (logic, kondisi, operator, value sesuai tipe target).
- `resources/js/components/builder/field-inspector.tsx` — inspector properti field answerable & presentasi.
- `resources/js/components/builder/section-inspector.tsx` — inspector section & aksi hapus.
- `resources/js/components/builder/form-settings-inspector.tsx` — inspector header/tema/footer/tombol & pesan.
- `resources/js/components/builder/inspector-panel.tsx` — tab Field/Form + ringkasan seluruh masalah schema.
- `resources/js/components/builder/palette-panel.tsx` — palette terkelompok, klik tambah, drag handle.
- `resources/js/components/builder/field-card.tsx` — kartu field sortable, badge, duplicate/hapus/menu fallback keyboard.
- `resources/js/components/builder/section-card.tsx` — kartu section sortable + droppable grid field + menu section.
- `resources/js/components/builder/canvas-panel.tsx` — daftar section sortable, state kosong, tombol tambah section.
- `resources/js/pages/admin/forms/builder.tsx` — halaman builder lengkap (state, DnD, simpan/publish/preview/asset, dialog, responsif).
- `resources/js/pages/admin/forms/index.tsx` — daftar form admin nyata + buat/arsip.
- `resources/js/pages/admin/forms/preview.tsx` — halaman preview.
- `resources/css/app.css` — kelas `.form-renderer`, `.form-field-col`, `.builder-field-col` (grid span CSS variable, lebar penuh <768px), warna input disabled preview.
- `resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**` — hanya diregenerasi otomatis oleh plugin Wayfinder saat `npm run build`; tidak ada edit manual.
- `.agent/handoffs/T02-FE-BUILDER.md` — laporan ini.

## Kontrak / skema / route

- Props dipakai persis `docs/04-contracts.md` §4:
    - `GET /admin/forms` → `{forms:[{id,name,status,published_version_no,submissions_count,updated_at}]}`.
    - `POST /admin/forms` → Inertia `{name}` → redirect builder; error `errors.name`.
    - `GET /admin/forms/{form}/builder` → `{form:{id,name,description,status,current_version_id,published_version_no}, version:{id,version_no,status:'draft',schema,updated_at}, assets:[{id,url,name,mime_type,size_bytes}]}`.
    - `PUT /admin/forms/{form}/builder` → JSON `{version_id, schema}` → `{data:{version}}`; error 422 `errors.schema`/`errors.version_id`.
    - `POST /admin/forms/{form}/publish` → JSON `{version_id}` → `{data:{form, published_version, working_draft}}`; error 422.
    - `POST /admin/forms/{form}/archive` → JSON tanpa body → `{data:{form}}`.
    - `GET /admin/forms/{form}/preview` → `{form:{id,name}, version:{id,version_no,status:'draft',schema}, assets, preview:true}`.
    - `POST /admin/forms/{form}/assets` → multipart `file` → 201 `{data:{asset}}`; error 422 `errors.file`.
    - `GET /form-assets/{formAsset}` → URL aset dipakai pada `<img>` (cookie sesi).
- Path route memakai literal sesuai kontrak; tidak mengimpor helper yang tidak ada. Wayfinder diregenerasi otomatis saat build.
- Schema mengikuti `docs/03-form-schema.md` §1–§5: settings lengkap dipertahankan/dinormalisasi tanpa menghapus properti; semua tipe field MVP; validasi publish client mencerminkan §7.2.
- Error JSON ditampilkan sebagai daftar pesan ramah (tidak ada stack trace), state lokal tidak dihapus saat 422.
- File `docs/fixtures/**` tidak diimpor ke kode produksi; tidak ada `eval`/`new Function`/`dangerouslySetInnerHTML`.

## Keputusan teknis

- **Zod 4**: schema per field dibangun dengan API Zod 4 (`z.number({ error })`, `superRefine`, `pipe`); `fieldZodSchema(field, required)` diekspor registry untuk T03/T04.
- **DnD multi-container**: `DndContext` + `closestCorners`; item palette memakai `useDraggable` pada handle, field/section memakai `useSortable`; grid field tiap section juga `useDroppable` (`section-drop:${section.id}`). Perpindahan antar-section dilakukan saat `onDragOver` dan finalisasi urutan saat `onDragEnd`; section drop memetakan id field/section-drop ke section induknya agar urutan section andal.
- **State builder**: `schema` lokal + `latestSchemaRef` sinkron untuk handler DnD/save; perubahan menandai dirty; `beforeunload` guard saat dirty belum ditambahkan (fokus task T03 untuk form CS) — data tetap di memori saat panel berubah karena state di halaman, bukan di panel.
- **Sinkronisasi publish**: sukses publish memperbarui `form` dari respons dan menjadikan `working_draft` sebagai `version` baru (id/version_no naik). Schema lokal dipertahankan; bila ada perubahan belum disimpan, status dirty tetap true dan dialog publish menjelaskan perubahan itu tidak ikut dipublish serta menunggu disimpan ke draft kerja baru.
- **Preview**: bila dirty, dialog menawarkan "Simpan & Preview" (memanggil `handleSave`; hanya navigasi jika sukses). Navigasi memakai `router.visit('/admin/forms/{form}/preview')`; tombol kembali ke builder tersedia di halaman preview.
- **Responsif builder**: `matchMedia('(min-width: 1100px)')`; desktop 3 panel grid, di bawahnya canvas + Sheet kiri (palette) & Sheet kanan (inspector) yang memakai komponen sama; peringatan `md:hidden` di bawah 768px. Tidak ada data panel yang disimpan di komponen panel sehingga berpindah layout tidak menghilangkan state.
- **Archived**: hanya `Preview` yang tetap aktif (navigasi read-only); seluruh aksi edit/simpan/publish/upload/arsip dinonaktifkan di UI dan backend tetap menolak.
- **Renderer**: tema form dipasang sebagai CSS variable pada `.form-renderer`; footer memakai perhitungan kontras WCAG sederhana untuk memilih teks terang/gelap; field preview read-only memakai kontrol disabled dan tombol submit disabled dengan pesan; file upload selalu nonaktif dengan keterangan (disiapkan untuk diganti upload nyata di T03).
- **Tabs lokal**: semua trigger `tabIndex=0` agar dapat dijangkau keyboard tanpa handler panah khusus; Radix Dialog tetap menjadi focus trap untuk dialog/Sheet.
- **XSRF**: helper membaca cookie `XSRF-TOKEN`, decode URI, kirim `X-XSRF-TOKEN`; upload memakai XHR untuk progress.

## Verifikasi

- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit`, exit 0) termasuk setelah build/regenerasi Wayfinder.
- `docker compose exec -T app npx vp check resources/js resources/css resources/views/app.blade.php` — lulus: `All 75 files are correctly formatted`, `Found no warnings or lint errors in 74 files`.
- `docker compose exec -T app npm run check` — **gagal hanya karena format 4 file di luar scope**: `.agent/briefs/T02-FE-BUILDER.md`, `.agent/briefs/T02-FE-DEPS.md`, `.agent/handoffs/T02-FE-DEPS.md`, `tasks/TASKS.md` ("Found formatting issues in 4 files"). Semua file frontend dalam scope bersih (lihat perintah scoped di atas); file di luar scope tidak diubah.
- `docker compose exec -T app npm run build` — lulus: `✓ built in 15.13s`; plugin `@laravel/vite-plugin-wayfinder` meregenerasi tipe actions/routes/form variants; chunk halaman `builder-*.js` (171.70 kB, gzip 53.85 kB), `preview-*.js` (24.54 kB, gzip 8.95 kB), `forms-*.js` index, `app-*.css` (85.59 kB, gzip 14.02 kB) terbentuk.
- Smoke HTTP nyata via curl terhadap `http://127.0.0.1:8095` dengan login Admin dev (kredensial dari `.env` lokal; tidak dicetak):
    - `GET /admin/forms` 200, komponen Inertia `admin/forms/index`, props `forms` (awal kosong), `auth`, `flash` nyata.
    - `POST /admin/forms` `{name}` 302 redirect ke `/admin/forms/1/builder`.
    - `GET /admin/forms/{form}/builder` 200 komponen `admin/forms/builder`, props `form`/`version` (draft v1, settings lengkap `header/theme/footer`)/`assets`.
    - `PUT /admin/forms/{form}/builder` schema invalid (`schemaVersion: 2`) → 422 dengan `errors.schema` berisi 1 pesan; schema valid dengan field teks → 200 dan `data.version` terbarui.
    - `GET /admin/forms/{form}/preview` 200 komponen `admin/forms/preview`, props `preview: true`, schema draft tersimpan memuat field yang disimpan.
    - `POST /admin/forms/{form}/assets` PNG valid → 201 `data.asset` (`/form-assets/1`), `GET /form-assets/1` 200 `image/png` 68 byte; upload `text/plain` → 422 `errors.file`.
    - `POST /admin/forms/{form}/publish` schema valid → 200 `{form: published v1, published_version, working_draft: v2}`; publish draft tanpa field answerable → 422 `errors.schema` dan builder tetap `published v1` + draft `v2`.
    - `POST /admin/forms/{form}/archive` → 200 status archived; builder setelah arsip menunjukkan `form.status=archived`; `PUT` save pada form archived → 422 `errors.version_id` `"Form yang diarsipkan tidak dapat diubah."`; index menampilkan form archived.
    - Data smoke (form/versions/assets/activity log + direktori storage `forms/1`) dibersihkan kembali via tinker; DB dev kembali 0 form/0 version/0 asset/0 log. Tidak menjalankan migrate/fresh pada DB dev.
- Browser tool tidak tersedia: interaksi drag & drop nyata, keyboard drag, Sheet responsif, toast, focus trap, dan pemeriksaan visual belum diuji di browser; diserahkan ke QA manual / `T02-INT`.

## Catatan UI

- Token Almira dipakai di halaman admin/builder/inspector (light mode); warna form pada preview memakai `settings.theme`/`footer.backgroundColor` sebagai CSS variable di-scope `.form-renderer`, bukan hex tersebar di komponen admin.
- Komponen reusable T01 (`PageHeader`, `DataTable`, `EmptyState`, `ConfirmDialog`, `FormStatusBadge`, `VersionBadge`, `lib/format.ts`) dipakai ulang.
- Semua tombol ikon (drag handle, duplikat, hapus, menu, tutup error, hapus opsi/kondisi) ber-`aria-label`; label/error/help terhubung `htmlFor`/`aria-describedby`; dialog memakai Radix focus trap; `prefers-reduced-motion` global CSS dihormati.
- Di bawah 768px field grid penuh satu kolom; builder menampilkan peringatan kecil dan drawer panel; di bawah 1100px panel palette/inspector menjadi Sheet.
- Footer form memakai warna latar dari schema dan memilih warna teks terang/gelap berdasarkan kontras.

## Risiko dan keterbatasan

- Belum ada verifikasi browser untuk drag & drop dnd-kit (pointer + keyboard), DragOverlay, perpindahan field antar-section, Sheet/drawer, toast, dan focus trap; build/typecheck/lint lulus dan smoke HTTP membuktikan props/endpoint, tetapi interaksi UI perlu QA manual.
- `npm run check` penuh masih gagal hanya karena format 4 file di luar kepemilikan frontend (`.agent/briefs/T02-FE-BUILDER.md`, `.agent/briefs/T02-FE-DEPS.md`, `.agent/handoffs/T02-FE-DEPS.md`, `tasks/TASKS.md`); orchestrator perlu memformat/menjalankan `npm run check:fix` pada file tersebut.
- Validasi schema client adalah cermin UX dari aturan publish backend; server tetap otoritatif. Validasi keberadaan kode wilayah untuk `defaultValue` region tidak dilakukan client (sama dengan batasan backend T02).
- Pesan validasi server untuk upload aset yang lolos cek client (mis. MIME dipalsukan) berasal dari Laravel (umumnya berbahasa Inggris) dan ditampilkan apa adanya di bawah daftar error; bukan stack trace.
- Form archived masih dapat membuka Preview (read-only) karena backend mengizinkan; jika kebijakan menghendaki tombol Preview juga dinonaktifkan, perlu keputusan orchestrator.
- `submissions_count` pada daftar form tetap 0 dari backend sampai modul submission T04 tersedia.
- Drag dari Sheet palette di layar kecil berpotensi kurang nyaman karena overlay Sheet menutupi canvas; penambahan via klik (tetap menutup Sheet dan memilih field) menjadi jalur utama di mobile.
- `FormRenderer` mode `fill`/`edit` baru menyediakan kontrol dasar untuk field umum lewat `onChange`; upload file, wilayah dinamis, dan submit penuh sengaja belum diimplementasikan (scope T03/T04).
- Tidak ada git repository; tidak ada commit/push. Tidak ada perubahan backend/routes/database/dependency/konfigurasi.

## Pekerjaan lanjutan

- Orchestrator: jalankan `T02-INT` — regenerasi resmi `php artisan wayfinder:generate --with-form`, pertimbangkan mengembalikan `inertia.testing.ensure_pages_exist=true` karena halaman `admin/forms/builder` & `preview` kini ada, jalankan test backend penuh, typecheck/build, smoke test, dan siapkan checklist QA manual (fokus builder drag & drop, keyboard fallback, inspector validasi, publish/preview, arsip read-only, responsif Sheet).
- Orchestrator: format 4 file markdown di luar scope agar `npm run check` penuh lulus.
- `T03-FE-FILL`: perluas `FormRenderer` untuk mode `fill` (kontrol aktif, error server `answers.<fieldId>`, region Combobox dari `GET /regions/{level}`, file upload ke `POST /files`, draft/submit, idempotency key), memakai `fieldZodSchema` dan `computeVisibility` yang sudah tersedia.
- `T04-FE-SUBMISSIONS`/`T05-FE-USERS`: ganti placeholder halaman terkait sesuai kontrak.
