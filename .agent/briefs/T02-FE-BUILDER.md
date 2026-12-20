# Brief T02-FE-BUILDER — Frontend builder + preview + daftar form admin

## Tujuan

Frontend M01 lengkap: field registry TypeScript untuk semua tipe field MVP, `FormRenderer` read-only mode preview, halaman daftar form admin nyata, halaman builder 3 panel dengan dnd-kit + inspector + pengaturan form + simpan/publish/preview/aset, dan halaman preview. Semua terhubung ke endpoint backend T02 yang sudah ada, tanpa mock di jalur produksi; `npm run types:check`, `npm run check`, `npm run build` lulus.

## Modul dan referensi

- Task: `T02-FE-BUILDER` (lihat `tasks/TASKS.md` §T02-FE-BUILDER)
- Dokumen acuan:
    - `AGENTS.md` §6, §9, §10 (Frontend)
    - `docs/03-form-schema.md` §1–§5, §7, §10; fixture `docs/fixtures/form-schema.sample.json` & `docs/fixtures/answers.sample.json`
    - `docs/04-contracts.md` §1, §4 (props/payload/error builder, preview, aset)
    - `docs/05-ui-spec.md` §1.1, §2, §3.7–3.9, §4, §5, §6, §7
    - `docs/06-acceptance.md` AC-10–AC-20, AC-60, AC-61, AC-63, AC-64
    - `docs/01-architecture.md` §3, §5
    - `.agent/STATE.md` (Perintah proyek)
    - Handoff terkait: `.agent/handoffs/T01-FE-SHELL.md`, `.agent/handoffs/T02-BE-BUILDER.md`
- Acceptance: AC-10–AC-20, AC-60, AC-61, AC-63, AC-64.

## Dependency dan konteks state

- T00 (`verified`), T01-FE-SHELL (`review`, sudah diterima untuk lanjut), T02-BE-BUILDER (`review`) selesai. Endpoint backend T02 sudah tersedia dan sudah dimigrasikan di DB dev `form_haji`:
    - `GET /admin/forms` (`admin.forms.index`) props `{ forms }`
    - `POST /admin/forms` (`admin.forms.store`) Inertia `{ name }` → redirect builder
    - `GET /admin/forms/{form}/builder` (`admin.forms.builder`) halaman `admin/forms/builder` props `{ form, version, assets }`
    - `PUT /admin/forms/{form}/builder` (`admin.forms.builder.save`) JSON `{ version_id, schema }`
    - `POST /admin/forms/{form}/publish` (`admin.forms.publish`) JSON `{ version_id }`
    - `POST /admin/forms/{form}/archive` (`admin.forms.archive`) JSON tanpa body
    - `GET /admin/forms/{form}/preview` (`admin.forms.preview`) halaman `admin/forms/preview` props `{ form, version, assets, preview: true }`
    - `POST /admin/forms/{form}/assets` (`admin.forms.assets.store`) multipart `file` → 201 `{data:{asset}}`
    - `GET /form-assets/{formAsset}` (`form-assets.show`) auth, inline privat
- Dependency disetujui pengguna sudah terpasang (`T02-FE-DEPS`): `@dnd-kit/core@6.3.1`, `@dnd-kit/sortable@10.0.0`, `@dnd-kit/utilities@3.2.2`, `react-hook-form@7.93.0`, `zod@4.6.7`, `@hookform/resolvers@7.0.22`. **Jangan menambah dependency lain** dan jangan ubah `package.json`/lockfile pada task ini.
- API Zod 4 dan `@hookform/resolvers` v7 — sesuaikan pola validasi/tipe.
- Komponen reusable T01 tersedia di `resources/js/components/app/`: `PageHeader`, `EmptyState`, `DataTable`, `StatusBadge`/`FormStatusBadge`/`VersionBadge`, `ConfirmDialog`, `FilterBar`, helper `resources/js/lib/format.ts`. Gunakan primitif shadcn yang sudah ada (`alert`, `badge`, `button`, `card`, `dialog`, `dropdown-menu`, `input`, `label`, `select`, `sheet`, `skeleton`, `spinner`, `tooltip`, `collapsible`, `checkbox`, `toggle`, `sheet`, `sonner`). Jika butuh komponen UI seperti Tabs/RadioGroup/Combobox/Accordion/Progress/Switch, bangun komponen lokal aksesibel/reuse primitif yang ada—jangan pasang Radix package baru.
- Toolchain di container `app`: `docker compose exec app npm run types:check`, `docker compose exec app npm run check`, `docker compose exec app npm run build`, `docker compose exec app php artisan wayfinder:generate --with-form`. Jangan jalankan npm di host.
- Backend T02-BE menuntut schema `settings` lengkap saat publish (`header`, `theme` 5 warna hex, `footer`); schema default dari backend sudah lengkap—jangan menghapus properti settings saat mengedit.
- Backend memvalidasi:
    - ID field `^fld_[a-z0-9_]{4,48}$`, ID section berawalan `sec_`, unik; key `^[a-z][a-z0-9_]{0,63}$` unik.
    - Simpan draft (§7.1) menerima label/key string (boleh kosong saat draft); publish (§7.2) menolak label/key kosong, tanpa field answerable, options/validation/defaultValue invalid, visibleWhen referensi tidak ada/self/siklus, region `dependsOn` salah level, `file_upload` invalid, `image.assetId`/`header.assetId` bukan milik form, warna/panjang invalid.
    - Error JSON 422 `{message, errors}`; `errors.schema` array pesan; `errors.version_id`; `errors.file`; `errors.name`. Guest JSON 401, CS 403.
- Wayfinder: file generated `resources/js/actions/**`, `routes/**`, `wayfinder/**` jangan diedit manual; boleh memakai helper generated atau path literal sesuai kontrak. Regenerasi resmi tetap dilakukan orchestrator di `T02-INT`.

## Ruang lingkup

1. **Tipe & field registry**
    - `resources/js/types/form-schema.ts` (atau lokasi setara): tipe `FormSchema`, `FormSection`, `FormField`, semua tipe field, `FormSettings`, `VisibleWhen`, `FormAsset`, `Answers`, props builder/preview/index sesuai kontrak.
    - `field-registry` TypeScript: definisi semua tipe field MVP (`text`, `textarea`, `email`, `phone`, `number`, `currency`, `stepper`, `date_parts`, `select`, `radio`, `region_select`, `file_upload`, `heading`, `paragraph`, `image`): label UI Indonesia, ikon lucide, default config, schema Zod (bila relevan), aturan tampilan, komponen renderer read-only, komponen inspector config. Satu sumber untuk builder & renderer.
    - Helper pembuat ID baru (`fld_*`, `sec_*`) yang memenuhi regex; duplikat field membuat ID baru dan membersihkan referensi `dependsOn`/`visibleWhen` yang menunjuk diri sendiri.
2. **Conditional logic client (untuk preview/builder)**
    - Evaluator `visibleWhen` dengan semantik identik `docs/03-form-schema.md` §5: `all`/`any`, operator `eq`, `neq`, `in`, `not_in`, `gt`, `gte`, `lt`, `lte`, `empty`, `not_empty`, perbandingan ketat sesuai tipe, field tersembunyi dianggap kosong, urutan topologis, tanpa `eval`.
    - Preview menyembunyikan field yang tidak terlihat; field presentasi selalu tampil.
3. **`FormRenderer` read-only mode `preview`**
    - Render header (logo/aset via `assets`, judul, subjudul), section (judul, deskripsi), field dalam grid 12 kolom (`width`, full-width <768px), `settings.theme` sebagai CSS variable (`--form-primary`, `--form-button-text`, `--form-bg`, `--form-surface`, `--form-text`, `--form-footer-bg`), footer (jika teks ada), tombol submit nonaktif/beri pesan preview.
    - Semua tipe field tampil read-only: text/textarea/email/phone input disabled; number/currency/stepper/date_parts; select/radio (radio grid 1–3 kolom); region_select (placeholder/disabled atau preview statis); file_upload disabled + keterangan upload hanya tersedia saat mengisi form; heading/paragraph/image.
    - Menampilkan nilai default bila ada; label/help/error/required ditandai; aksesibilitas label teks dan `aria` dasar.
    - Rancang props agar dapat dipakai ulang mode `fill`/`edit` di T03/T04 (mis. `mode`, `values`, `assets`, `disabled`), tetapi jangan implementasikan fill/submit/upload penuh di task ini.
4. **Halaman `admin/forms/index`** (ganti placeholder)
    - Props `{ forms: Array<{id,name,status,published_version_no,submissions_count,updated_at}> }`.
    - `PageHeader` "Kelola Form" + tombol **Buat Form** membuka Dialog/Sheet form nama; submit Inertia `POST /admin/forms` `{name}`; tampilkan `errors.name`; sukses redirect ke builder.
    - Tabel/kartu: nama, `FormStatusBadge` (`Draft`/`Published`/`Archived`), versi published (`vN` / —), jumlah submission, terakhir diperbarui (format Asia/Jakarta), aksi: **Buka Builder** (atau **Lihat** untuk archived) ke halaman builder, **Arsipkan** dengan `ConfirmDialog` untuk form draft/published (JSON `POST /admin/forms/{form}/archive`, CSRF/XSRF, idempotent; form archived tidak menampilkan aksi arsip).
    - State loading/empty/error/success toast, disabled saat processing; empty state dengan aksi buat form.
5. **Halaman `admin/forms/builder`** (halaman baru, props persis §4)
    - Layout 3 panel desktop:
        - **Topbar**: tombol kembali ke daftar form, nama form, badge `Draft v{version.version_no}`, status publikasi, indikator dirty ("Belum disimpan"), tombol **Simpan Draft**, **Preview**, **Publish** (primary + dialog konfirmasi). Form archived: banner read-only dan semua aksi edit/simpan/publish/upload/arsip dinonaktifkan.
        - **Palette kiri** (~260px, scroll): dikelompokkan Input (Teks, Teks Panjang, Email, Telepon, Angka, Currency Rp, Counter, Tanggal hari/bulan/tahun), Pilihan (Dropdown, Radio), Wilayah (Provinsi, Kabupaten/Kota, Kecamatan, Desa — pilih level saat menambah, `dependsOn` diatur di inspector), File (Upload File/Gambar), Presentasi (Judul, Paragraf, Gambar). Klik menambah ke section aktif/terakhir; drag ke canvas (dnd-kit).
        - **Canvas tengah**: daftar section card (judul/deskripsi, drag handle, tombol tambah field/section); grid 12 kolom berisi field card sesuai `width`; field card menampilkan ikon tipe, label/teks ringkas, badge Wajib, badge lebar `6/12`, indikator Logika jika `visibleWhen`, tombol duplikat, hapus, drag handle; klik memilih field/section. Field dapat diurutkan dalam section dan dipindah antar-section; section dapat diurutkan; pakai `@dnd-kit/core` + `@dnd-kit/sortable` + `@dnd-kit/utilities` dengan `PointerSensor` activation distance ≥6px, `KeyboardSensor`, drag handle khusus, `DragOverlay`. Sediakan fallback menu/keyboard naik-turun dan pindah section.
        - **Inspector kanan** (~340px, scroll): tab **Field** dan **Form**.
            - Tab Field: jika field answerable dipilih: Umum (label, key, placeholder, help text, required, lebar 1–12); Validasi sesuai tipe (min/max length; min/max number/currency/stepper; min/max date; options editor select/radio; layout radio 1–3 kolom; region level + dependsOn; file multiple/maxFiles 1–5/accept subset jpeg/png/webp/pdf); Logika `visibleWhen` (toggle aktif, logic all/any, daftar kondisi field target + operator + value, validasi referensi & tipe value). Field presentasi: teks/level heading/paragraph, asset gambar (pilih dari `assets` atau upload baru), alt, caption, lebar. Section terpilih: edit judul/deskripsi/hapus (konfirmasi; jangan biarkan referensi menggantung).
            - Tab Form: header (upload/pilih logo, judul, subjudul), tema (5 warna hex color picker + input hex), footer teks + warna, submit label, success message; asset upload via `POST /admin/forms/{form}/assets` multipart (progress/error `errors.file`, masukkan ke `assets` state dan pilih sebagai `assetId`).
    - **Simpan Draft**: `PUT /admin/forms/{form}/builder` JSON `{version_id: version.id, schema}` dengan header JSON + X-XSRF-TOKEN (gunakan helper fetch/axios yang menangani CSRF); tombol disabled saat request; sukses update state `version` (termasuk `updated_at`) + toast "Draft tersimpan"; error 422 `errors.schema`/`errors.version_id` tampil jelas (daftar error di banner/dialog), state tidak hilang.
    - **Preview**: jika ada perubahan belum disimpan, arahkan simpan dulu (dialog/tombol simpan atau konfirmasi); setelah bersih navigasi ke `/admin/forms/{form}/preview` (Inertia visit/tab baru sesuai UX, kembali ke builder).
    - **Publish**: dialog konfirmasi menjelaskan form tersedia untuk CS; `POST /admin/forms/{form}/publish` JSON `{version_id}`; jika 422 `errors.schema`/`version_id` tampilkan daftar dan jangan ubah state; jika sukses perbarui state: `form` dari `published_version` (`status`, `current_version_id`, `published_version_no`) dan jadikan `working_draft` sebagai `version` baru (versi draft naik, schema salin) atau reload props builder; toast sukses; jangan kehilangan data.
    - **Arsip** tidak wajib di builder (ada di daftar form), tetapi form archived read-only.
    - State dirty/saving/error/sukses, loading; keyboard/a11y; responsif: di bawah 1100px panel kiri/kanan jadi Sheet/Drawer, di bawah 768px peringatan builder nyaman di desktop namun tetap dapat dipakai; jangan kehilangan data saat panel berubah.
6. **Halaman `admin/forms/preview`** (halaman baru, props persis §4)
    - Banner "Mode Preview — data tidak disimpan".
    - Render `FormRenderer` mode preview dengan `version.schema`, `assets`, `preview: true`; upload field disabled + keterangan; tombol submit tidak mengirim apa pun (disabled/toast).
    - Tombol kembali ke builder.
7. **Kualitas**
    - Tidak ada mock/fixture yang diimpor ke jalur produksi. Tidak ada impor helper/route yang belum ada di luar kontrak.
    - Semua error server ditampilkan ramah (jangan stack trace).
    - Aksesibilitas: label/error terhubung, focus visible, tombol icon ber-`aria-label`, dialog focus trap, fallback keyboard drag.
    - Responsif dasar sesuai UI spec.
    - Jangan mengubah file generated Wayfinder secara manual.

## Di luar ruang lingkup

- Halaman `forms/index` CS (T03-FE-FILL), renderer mode fill/edit penuh, region fetch, upload file submission, draft/submit (T03/T04).
- Submission list/detail/edit/export, user management, backend/route/migration/test backend.
- Dependency baru di luar yang sudah terpasang; perubahan `package.json`/lockfile; memperbaiki backend T02 (laporkan jika ada bug).

## File yang boleh diubah

- `resources/js/**` (jangan edit manual `resources/js/actions/**`, `routes/**`, `wayfinder/**`)
- `resources/css/**`
- `resources/views/app.blade.php`
- `.agent/handoffs/T02-FE-BUILDER.md`

## File yang tidak boleh diubah

- `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`
- `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`, `composer.json` (dependency sudah dipasang; laporkan bila kurang)
- `AGENTS.md`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.agent/briefs/**`, `.agent/decisions/**`, `.opencode/**`

## Kontrak/spesifikasi kunci

- Props builder/preview/index persis `docs/04-contracts.md` §4:
    - index: `{forms:[{id,name,status,published_version_no,submissions_count,updated_at}]}`
    - builder: `{form:{id,name,description,status,current_version_id,published_version_no}, version:{id,version_no,status:'draft',schema,updated_at}, assets:[{id,url,name,mime_type,size_bytes}]}`
    - preview: `{form:{id,name}, version:{id,version_no,status:'draft',schema}, assets, preview:true}`
- Payload: save `{version_id, schema}`; publish `{version_id}`; asset multipart `file`; jawaban error 422 `errors.schema` / `errors.version_id` / `errors.file` / `errors.name`.
- Semua tipe field & aturan konfigurasi `docs/03-form-schema.md` §1–§5; conditional logic §5; schema settings §2.
- Validasi client bersifat UX; server tetap otoritatif. Jangan menampilkan sukses sebelum respons server.
- Tidak ada `eval`; tidak ada CSS/HTML/JS bebas dari settings.

## Acceptance criteria

1. Semua tipe field MVP dapat ditambah dari palette, dipilih, diubah propertinya, diduplikasi, dihapus, diurutkan drag & drop, dipindah antar-section; section dapat diurutkan; fallback keyboard/menu tersedia (AC-11).
2. Inspector menandai/menolak konfigurasi invalid (options kosong, dependsOn salah level, maxFiles >5, key/id invalid, visibleWhen invalid) dan error publish `errors.schema` ditampilkan (AC-12, AC-20).
3. Halaman daftar form admin menampilkan props nyata, tombol Buat Form membuat form lalu redirect builder, aksi buka builder/arsipkan berfungsi (AC-10, AC-17).
4. Simpan draft mengirim `{version_id, schema}`, menangani sukses/422 tanpa kehilangan state; versi published tidak berubah (AC-13).
5. Preview merender schema tersimpan lewat `FormRenderer` read-only, upload nonaktif, banner preview, tanpa persistensi (AC-14).
6. Publish menampilkan konfirmasi, menangani 422 tanpa mengubah state, sukses memperbarui form/versi draft kerja baru (AC-15, AC-16).
7. Form archived menampilkan mode read-only: semua aksi edit/simpan/publish/upload/arsip disabled/ditolak (AC-17).
8. Asset upload (jpeg/png/webp, maks 4MB) berfungsi via endpoint nyata, dapat dipilih untuk header/image block; error `errors.file` tampil (AC-19).
9. Tidak ada mock/fixture di jalur produksi; semua panggilan memakai path/route kontrak; Wayfinder sinkron setelah regenerasi (AC-60, AC-61).
10. Aksesibilitas keyboard dasar & responsif (Sheet/Drawer panel, warning mobile) berjalan (AC-63, AC-64).
11. `npm run types:check`, `npm run check`, `npm run build` lulus di container `app`.

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npm run check` — hasil (format + lint).
- `docker compose exec app npm run build` — hasil ringkas.
- Smoke HTTP/runtime bila memungkinkan: login Admin dev, buka `/admin/forms` (props nyata), buat form (redirect builder), buka builder & preview (props), simpan draft, publish/arsipkan jika dapat diuji via curl/test; catat batasan browser (tidak ada browser tool) dan serahkan cek visual ke QA.
- Pastikan tidak ada file di luar scope berubah; tidak ada commit/push.

## Laporan wajib

Tulis `.agent/handoffs/T02-FE-BUILDER.md` mengikuti `.agent/templates/HANDOFF.md` (status, ringkasan, daftar file/komponen, kontrak/route yang dipakai, keputusan teknis, verifikasi dengan output, risiko/keterbatasan, next step). Jika menemukan bug/ketidaksesuaian backend, laporkan di handoff—jangan ubah backend. Jangan mengklaim selesai tanpa bukti.
