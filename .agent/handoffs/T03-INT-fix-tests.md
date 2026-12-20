# Handoff T03-INT-fix-tests — Aktifkan kembali pengecekan file halaman Inertia

## Status

completed

## Ringkasan

- Menghapus override sementara `config()->set('inertia.testing.ensure_pages_exist', false)` dari `tests/Feature/T03/T03TestCase.php`.
- Default `config/inertia.php` (`testing.ensure_pages_exist = true`) berlaku kembali untuk seluruh test T03, sehingga assertion komponen Inertia gagal bila file halaman tidak ada.
- Diverifikasi tidak ada override `ensure_pages_exist` lain di `tests/**` (hanya config default `true` di `config/inertia.php`).
- File halaman `resources/js/pages/forms/fill.tsx` dan `resources/js/pages/submissions/show.tsx` memang sudah ada; tidak perlu penyesuaian nama komponen/assertion.
- Tidak mengubah file aplikasi/frontend/docs/tasks/STATE; tidak commit/push.

## File berubah

- `tests/Feature/T03/T03TestCase.php` — menghapus 1 baris override `ensure_pages_exist=false` di `setUp()`.
- `.agent/handoffs/T03-INT-fix-tests.md` — handoff ini.

## Kontrak / skema / route

- Tidak ada perubahan route, payload, props, atau skema.
- Pengecekan halaman Inertia aktif untuk komponen `forms/index`, `forms/fill`, `submissions/show` (stub P-07) dan halaman T00/T02.

## Keputusan teknis

- Tidak ada keputusan baru; mengikuti brief dan mengembalikan perilaku default testing Inertia.

## Verifikasi

- `docker compose exec -T app php artisan test` — **138 passed (2093 assertions)**, 30.73s.
- `docker compose exec -T app composer test` — exit 0: Laravel Pint PASS (130 files), PHPStan `[OK] No errors` (101 files), test **138 passed (2093 assertions)**, 29.99s.
- `grep -rn "ensure_pages_exist" tests/ config/` — hanya `config/inertia.php:66: 'ensure_pages_exist' => true,` (tidak ada override di `tests/**`).

## Risiko dan keterbatasan

- `ensure_pages_exist` hanya memeriksa keberadaan file halaman, bukan isi/typecheck frontend (verifikasi FE tetap di `T03-INT`).

## Pekerjaan lanjutan

- Orchestrator dapat melanjutkan `T03-INT`: regenerasi resmi Wayfinder, typecheck/check/build FE, smoke test, dan checklist QA.
