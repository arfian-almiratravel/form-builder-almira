# Brief T02-INT-fix-tests — Aktifkan kembali pengecekan file halaman Inertia

## Tujuan

`T02-INT` memastikan test backend memverifikasi keberadaan halaman Inertia. Halaman `admin/forms/index`, `admin/forms/builder`, `admin/forms/preview` (dan halaman T00) sudah ada di `resources/js/pages/**`, sehingga override sementara `config()->set('inertia.testing.ensure_pages_exist', false)` di `tests/TestCase.php` harus dihapus/dikembalikan sehingga test gagal bila nama komponen salah/tidak ada halaman.

## Ruang lingkup

1. Ubah `tests/TestCase.php`: hapus override `ensure_pages_exist=false` (atau set `true`); pastikan perilaku default Inertia testing yang memeriksa file halaman berlaku.
2. Jalankan `docker compose exec app php artisan test` (DB `form_haji_test`) dan `docker compose exec app composer test` (Pint + PHPStan + test).
3. Jika ada test yang gagal karena nama komponen/halaman tidak cocok, laporkan detailnya di handoff (jika perbaikan hanya di `tests/**`, boleh diperbaiki; jika perlu ubah `resources/js/**`, jangan—laporkan).
4. Jangan ubah file aplikasi/frontend/docs/tasks/STATE; jangan commit/push; jangan `migrate:fresh`/`db:wipe`.

## File yang boleh diubah

- `tests/TestCase.php` (dan file `tests/**` hanya bila assertion nama halaman perlu disesuaikan dengan kontrak; catat alasannya).
- `.agent/handoffs/T02-INT-fix-tests.md`

## Verifikasi wajib

- `docker compose exec app php artisan test` — jumlah lulus/gagal.
- `docker compose exec app composer test` — hasil.

## Laporan wajib

Tulis `.agent/handoffs/T02-INT-fix-tests.md` ringkas (status, perubahan, output verifikasi, risiko). Jangan mengklaim selesai tanpa bukti.
