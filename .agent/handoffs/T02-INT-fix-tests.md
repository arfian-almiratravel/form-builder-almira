# Handoff T02-INT-fix-tests — Aktifkan kembali pengecekan file halaman Inertia

## Status

completed

## Ringkasan

Override sementara `config()->set('inertia.testing.ensure_pages_exist', false)` dihapus dari `tests/TestCase.php` beserta komentarnya. Dengan demikian default `config/inertia.php` (`testing.ensure_pages_exist = true`) berlaku kembali, sehingga `assertInertia(...->component(...))` gagal jika nama komponen tidak cocok dengan file di `resources/js/pages/**`.

Semua halaman yang direferensikan test sudah tersedia di `resources/js/pages/**` (`admin/forms/index`, `admin/forms/builder`, `admin/forms/preview`, `admin/users/index`, `forms/index`, `submissions/index`, `auth/login`, `settings/security`), sehingga tidak ada test yang perlu disesuaikan dan tidak ada perubahan di luar `tests/TestCase.php`.

## File berubah

- `tests/TestCase.php` — menghapus `config()->set('inertia.testing.ensure_pages_exist', false)` dan komentar terkait; `$this->withoutVite()` tetap dipertahankan.

## Skema, route, dan kontrak

- Tidak ada perubahan migration, model, route, controller, maupun payload.
- Perilaku testing Inertia kembali ke default kontrak: nama komponen halaman diverifikasi terhadap file aktual di `resources/js/pages`.

## Invariant dan keamanan

- Tidak ada perubahan pada otorisasi, validasi, atau file aplikasi/frontend/docs/tasks/STATE.
- Tidak ada commit/push, tidak ada `migrate:fresh`/`db:wipe`.

## Verifikasi

- `docker compose exec app php artisan test` — **85 passed (1217 assertions)**, duration ±34.87s. Tidak ada kegagalan nama komponen/halaman.
- `docker compose exec app composer test` — Pint (84 files) PASS, PHPStan (66/66) `[OK] No errors`, PHPUnit 85 passed (1217 assertions), duration ±26.12s.

## Risiko dan keterbatasan

- Jika ke depan ada test baru yang menyebut komponen Inertia yang belum dibuat frontend, test akan gagal (perilaku yang diinginkan). Perbaikan nama komponen harus disesuaikan dengan kontrak/halaman frontend.
- Catatan: `ensure_pages_exist` hanya memeriksa keberadaan file halaman, bukan isi/typecheck frontend.

## Pekerjaan lanjutan

- Orchestrator dapat memperbarui `.agent/STATE.md` untuk menghapus catatan bahwa test memakai `ensure_pages_exist=false` (di luar scope worker ini).
