# Brief T03-INT-fix-tests — Aktifkan kembali pengecekan file halaman Inertia

## Tujuan

Halaman `forms/fill` dan `submissions/show` sudah dibuat `T03-FE-FILL`, sehingga override sementara `inertia.testing.ensure_pages_exist=false` di `tests/Feature/T03/T03TestCase.php` harus dihapus agar test T03 ikut memverifikasi nama komponen benar-benar memiliki file halaman.

## Ruang lingkup

1. Hapus `config()->set('inertia.testing.ensure_pages_exist', false);` dari `tests/Feature/T03/T03TestCase.php` (atau set `true`); pastikan tidak ada override lain di `tests/**` yang mematikan cek halaman.
2. Jalankan `docker compose exec app php artisan test` (DB `form_haji_test`) dan `docker compose exec app composer test`.
3. Jika test gagal karena nama halaman/komponen tidak cocok, laporkan; jangan ubah `resources/js/**` (milik frontend) — jika perbaikan hanya di test yang salah nama, boleh sesuaikan dengan kontrak.
4. Jangan ubah file aplikasi/docs/tasks/STATE; jangan commit/push; jangan `migrate:fresh`/`db:wipe`.

## File yang boleh diubah

- `tests/Feature/T03/T03TestCase.php` dan file `tests/**` hanya bila perlu menyesuaikan assertion nama halaman sesuai kontrak.
- `.agent/handoffs/T03-INT-fix-tests.md`

## Verifikasi wajib

- `docker compose exec app php artisan test` — jumlah lulus/gagal.
- `docker compose exec app composer test` — hasil.

## Laporan wajib

Tulis `.agent/handoffs/T03-INT-fix-tests.md` ringkas (status, perubahan, output verifikasi, risiko). Jangan mengklaim selesai tanpa bukti.
