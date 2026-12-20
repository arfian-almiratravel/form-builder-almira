# 09 — Verifikasi dan QA

## 1. Environment

- Environment runtime (host atau Docker Compose, nama service, port, path perintah) ditetapkan pada T00-BE-SCAFFOLD dan **dicatat di `.agent/STATE.md`** bagian "Perintah proyek".
- Semua agent wajib memakai perintah yang tercatat. Jangan menebak service/port.
- Jika toolchain PHP/Composer/Node hanya ada di container, jalankan semua perintah di container. Jangan menjalankan `npm run build` di host bila build memanggil PHP/Wayfinder.
- Jangan memakai port default yang sudah dipakai proyek lain di mesin ini; T00 memilih port bebas dan mencatatnya.
- Konfigurasi upload PHP harus mengizinkan file 4 MB: `upload_max_filesize` dan `post_max_size` > 4 MB (disarankan 8M/12M atau lebih).

## 2. Database

| Database         | Kegunaan                |
| ---------------- | ----------------------- |
| `form_haji`      | Pengembangan lokal      |
| `form_haji_test` | Test otomatis (phpunit) |

Aturan:

- Test tidak boleh memakai database `form_haji`.
- Jangan menjalankan `migrate:fresh`, `migrate:reset`, atau `db:wipe` pada database pengembangan/shared/produksi tanpa persetujuan eksplisit pengguna. Untuk test, `RefreshDatabase` pada database `form_haji_test` diizinkan.
- Semua migration baru harus aman untuk data lama. Jangan mengedit migration yang sudah dijalankan.
- Jalankan test backend secara berurutan; jangan dua proses test bersamaan pada database test yang sama.

## 3. Verifikasi backend

Gunakan perintah environment proyek (contoh generik; ganti sesuai STATE):

```bash
php artisan migrate
php artisan test
composer test
vendor/bin/pint --test
vendor/bin/phpstan analyse
php artisan route:list
```

- Wajib: `php artisan test` untuk fitur yang dikerjakan (minimal feature/unit test relevan).
- `pint`/`phpstan` dijalankan jika tersedia/dikonfigurasi di proyek; jika belum ada, catat di handoff.
- Test email memakai `Mail::fake()`/`Notification::fake()` dan/atau Mailpit; jangan mengirim email nyata ke alamat eksternal.
- Test file memakai `Storage::fake()`; pastikan tidak ada file test yang tertulis ke disk nyata.
- Sertakan output ringkas (jumlah test lulus/gagal, nama test penting) di handoff.

## 4. Verifikasi frontend

Gunakan perintah environment proyek (contoh generik):

```bash
npm run types:check
npm run lint
npm run test
npm run build
```

- `types:check` dan `build` wajib lulus sebelum task dianggap selesai.
- Jika Wayfinder dipakai dan backend menambah/mengubah route, regenerasi dulu di environment proyek (mis. `php artisan wayfinder:generate --with-form`), baru typecheck/build.
- Jangan mengedit file generated Wayfinder secara manual.
- Jika script tidak tersedia di starter kit, gunakan perintah setara (mis. `npx tsc --noEmit`) dan catat di handoff.
- Verifikasi minimal manual/otomatis untuk komponen: render tiap tipe field, conditional logic, state error/loading/empty, keyboard dasar, dan tampilan mobile (360px) untuk form.
- Jika browser tool tersedia, cek viewport desktop 1440px, laptop 1024px, tablet 768px, mobile 390px/360px. Jika tidak tersedia, laporkan batasannya.

## 5. Bukti dan sanitasi

- Simpan bukti ringkas di `.agent/handoffs/<task-id>.md` dan, bila perlu, file log tersanitasi di `.agent/evidence/`.
- Jangan menyalin `.env`, token, password, cookie, jawaban form nyata, atau data pribadi ke handoff/evidence.
- Sebutkan perintah yang gagal apa adanya; jangan mengklaim lulus tanpa output.
- Jika verifikasi tidak dapat dijalankan karena environment, tulis alasannya dan serahkan ke orchestrator; jangan mengarang.

## 6. QA manual pengguna

1. Orchestrator menyiapkan checklist dari `docs/06-acceptance.md` §G dan acceptance modul.
2. Pengguna menguji alur nyata di browser:
    - login Admin/CS,
    - builder + publish,
    - isi form + draft + upload + submit + email,
    - edit + konflik revisi + diff,
    - delete/restore + akses file,
    - export Excel/CSV,
    - tampilan mobile.
3. Bug dicatat dengan langkah reproduksi dan dikembalikan ke pemilik area melalui brief perbaikan.
4. Setelah perbaikan, pengguna menguji ulang; orchestrator mencatat hasil dan menandai task/modul `verified`.

## 7. Definisi bukti yang cukup

- Backend: hasil `php artisan test` relevan lulus + test baru yang menutup acceptance; output ringkas; tidak ada test yang di-skip tanpa alasan.
- Frontend: hasil `types:check` dan `build` lulus; hasil test komponen (jika ada); screenshot/observasi manual bila browser tersedia.
- Integrasi: semua route/props cocok kontrak; tidak ada mock produksi; smoke test modul; checklist QA pengguna.
- Rilis: seluruh acceptance §A–§E lulus atau disetujui; risiko residual dicatat di STATE.
