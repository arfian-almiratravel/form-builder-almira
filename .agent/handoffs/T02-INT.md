# Handoff T02-INT — Integrasi M01 Builder

## Status

completed — siap QA manual pengguna (status task `review` sampai QA lolos)

## Ringkasan

- Integrasi `T02-BE-BUILDER` dan `T02-FE-BUILDER` diverifikasi: route names/paths/props/payload sesuai `docs/04-contracts.md` §4, halaman `admin/forms/index`, `admin/forms/builder`, `admin/forms/preview` ada dan dirender dengan props nyata.
- `T02-FE-DEPS` memasang dependency yang disetujui (`@dnd-kit/core@6.3.1`, `@dnd-kit/sortable@10.0.0`, `@dnd-kit/utilities@3.2.2`, `react-hook-form@7.93.0`, `zod@4.6.7`, `@hookform/resolvers@7.0.22`).
- Wayfinder diregenerasi resmi: `docker compose exec app php artisan wayfinder:generate --with-form` (actions/routes generated sinkron; tidak ada edit manual).
- Tidak ada mock/fixture diimpor ke jalur produksi (`grep` pada `resources/js` di luar generated Wayfinder bersih).
- `T02-INT-fix-tests` menghapus override sementara `inertia.testing.ensure_pages_exist=false` di `tests/TestCase.php`; test backend kini memverifikasi file halaman Inertia benar-benar ada.
- Fixture `docs/fixtures/form-schema.sample.json` & `answers.sample.json` diperbaiki agar memenuhi regex ID kontrak (`fld_dp_jamaah`, `fld_foto_ktp`).
- Smoke test HTTP runtime Admin di `http://127.0.0.1:8095`: login → `/admin/forms` → buat form → builder → simpan draft schema fixture (3 section, semua tipe field) → preview → publish (published v1, working draft v2) → archive → builder archived read-only. Data smoke (form id 2 + log terkait) sudah dibersihkan dari DB dev; DB dev kembali 0 form/version/asset/log.
- Format `.agent/**` dan `tasks/**` dirapikan (`vp check --fix`) sehingga `npm run check` penuh lulus.
- Checklist QA manual M01 disiapkan di `.agent/evidence/T02-INT-checklist.md`.

## File berubah

- `.agent/handoffs/T02-INT.md` — laporan ini.
- `.agent/briefs/T02-INT-fix-tests.md`, `.agent/handoffs/T02-INT-fix-tests.md` — perbaikan test `tests/TestCase.php`.
- `.agent/evidence/T02-INT-checklist.md` — checklist QA manual M01.
- `.agent/STATE.md`, `tasks/TASKS.md` — status.
- `docs/fixtures/form-schema.sample.json`, `docs/fixtures/answers.sample.json` — koreksi ID fixture sesuai regex kontrak §1.
- (dari task workers, terintegrasi) `app/**`, `database/migrations/**`, `routes/web.php`, `tests/**`, `resources/js/**`, `resources/css/**`, `package.json`, `package-lock.json`.
- File generated Wayfinder diregenerasi lewat perintah resmi.

## Kontrak / skema / route

- Route builder/asset terverifikasi via `route:list`: `admin.forms.index/store/builder/builder.save/publish/archive/preview/assets.store` dan `form-assets.show`.
- Props halaman terverifikasi runtime: `admin/forms/index` `{forms}`, `admin/forms/builder` `{form, version, assets}`, `admin/forms/preview` `{form, version, assets, preview:true}`; payload `PUT builder {version_id, schema}`, `POST publish {version_id}`, `POST archive {}`, `POST assets` multipart `file`.
- Error 422 `{message, errors}` dengan key `schema`/`version_id`/`file`/`name` sesuai kontrak.
- Database dev `form_haji` sudah menjalankan seluruh migration (batch 1 + batch 2) tanpa `migrate:fresh`/`db:wipe`.

## Keputusan teknis / integrasi

- Pengecekan keberadaan halaman Inertia di test diaktifkan kembali (default `true`) setelah halaman builder/preview tersedia.
- Fixture contoh diselaraskan dengan regex ID field kontrak; tidak ada perubahan kontrak.
- Form archived tetap dapat membuka halaman preview (read-only) karena backend mengizinkan; aksi edit/simpan/publish/upload/arsip dinonaktifkan.
- `submissions_count` pada daftar form admin masih `0` hingga modul submission (T04) tersedia.
- Validasi keberadaan kode wilayah untuk `region_select.defaultValue` baru bisa ditambahkan setelah tabel master wilayah (T03).

## Verifikasi

- `docker compose exec -T app php artisan test` — **85 passed (1217 assertions)**; termasuk pengecekan `ensure_pages_exist` aktif.
- `docker compose exec -T app composer test` (dijalankan worker fix) — Pint PASS 84 files, PHPStan level 7 `[OK] No errors`, 85 passed.
- `docker compose exec -T app npm run check` — lulus: 116 file terformat, 75 file tanpa lint warning/error.
- `docker compose exec -T app npm run types:check` — lulus (`tsc --noEmit`).
- `docker compose exec -T app npm run build` — lulus (`✓ built in 15.79s`, 2423 modules transformed).
- `docker compose exec -T app php artisan wayfinder:generate --with-form` — actions/routes generated sukses.
- Smoke HTTP (Python urllib + cookie/CSRF, sesi Admin dev dari `.env` lokal tanpa mencetak kredensial): index 200 `admin/forms/index`; builder 200 `admin/forms/builder` (form draft, version v1); save 200 v1; preview 200 `admin/forms/preview` `preview=true` 3 section; publish 200 `published v1` + `working draft v2`; archive 200 `archived`; builder archived 200 status `archived`.
- Data smoke dibersihkan terarah (form id 2, activity log terkait); `forms=0 versions=0 assets=0 logs=0`.
- Tidak ada browser tool: drag & drop nyata, keyboard fallback, Sheet responsif, toast, focus trap, dan tampilan visual belum diuji di browser — masuk checklist QA pengguna.

## Risiko dan keterbatasan

- Verifikasi browser nyata (drag & drop dnd-kit, pindah field antar-section, inspector, preview visual, responsif 360/390/768/1280px, toast/focus) belum dilakukan; perlu QA manual pengguna.
- `submissions_count` masih `0`; `region_select.defaultValue` belum divalidasi terhadap master wilayah (T03).
- Validasi client builder bersifat UX; server tetap otoritatif.
- `npm run check` mencakup file markdown `.agent/**`/`tasks/**`; setiap edit orchestrator harus diformat agar check tetap lulus.
- Tidak ada repo git/commit/push.

## Pekerjaan lanjutan

- Pengguna menjalankan checklist QA manual M01 di `.agent/evidence/T02-INT-checklist.md`.
- Jika lolos: tandai `T02-BE-BUILDER`, `T02-FE-BUILDER`, `T02-INT` (dan `T01-FE-SHELL`) `verified`; modul M01 selesai.
- Lanjut M02: `T03-BE-FILL` + `T03-FE-FILL` paralel setelah `T02-INT` diterima.
