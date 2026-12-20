# State Form Builder Internal Almira

Updated: 2026-12-18
Current module: M04 — Manajemen pengguna + finalisasi shell (integrasi selesai, menunggu QA manual)
Status: M00–M03 `verified`; `T05-BE-USERS`, `T05-FE-USERS`, `T05-INT` `review` — terverifikasi otomatis, menunggu QA/acceptance M04

## Status modul

| Modul | Status      | Task                                                                             | Verifikasi                                                                       | Handoff                                               |
| ----- | ----------- | -------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | ----------------------------------------------------- |
| M00   | verified    | T00-BE-SCAFFOLD `verified`; T01-FE-SHELL `verified`                              | T00: 41 test + QA; T01: check/typecheck/build + QA                               | `T00-BE-SCAFFOLD`, `T01-FE-SHELL`                     |
| M01   | verified    | T02-BE-BUILDER `verified`; T02-FE-BUILDER `verified`; T02-INT `verified`         | 85 test, Pint/PHPStan, check/typecheck/build, smoke HTTP + QA                    | `T02-BE-BUILDER`, `T02-FE-BUILDER`, `T02-INT`         |
| M02   | verified    | T03-BE-FILL `verified`; T03-FE-FILL `verified`; T03-INT `verified`               | 138 test, Pint/PHPStan, check/typecheck/build, Wayfinder, smoke HTTP+email + QA  | `T03-BE-FILL`, `T03-FE-FILL`, `T03-INT`               |
| M03   | verified    | T04-BE-SUBMISSIONS `verified`; T04-FE-SUBMISSIONS `verified`; T04-INT `verified` | 167 test, Pint/PHPStan, check/typecheck/build, Wayfinder, smoke HTTP+export + QA | `T04-BE-SUBMISSIONS`, `T04-FE-SUBMISSIONS`, `T04-INT` |
| M04   | in_progress | T05-BE-USERS `review`; T05-FE-USERS `review`; T05-INT `review`                   | 193 test, Pint/PHPStan, check/typecheck/build, Wayfinder, smoke HTTP user/guard  | `T05-BE-USERS`, `T05-FE-USERS`, `T05-INT`             |
| M05   | planned     | T06-QA                                                                           | -                                                                                | -                                                     |

## Perintah proyek

Environment: Docker Compose khusus proyek `form-haji` (`docker-compose.yml`, image `form-haji-app:local`). Service: `app` (PHP 8.5.13 + Node 24 + Composer 2.11), `mysql` (MySQL 8.4.13), `mailpit`. Semua perintah dijalankan di container `app` (jangan di host; PHP host tanpa `pdo_mysql` dan upload limit 2M). Jangan menyentuh container/volume proyek lain. Jangan `docker compose down -v` (menghapus volume DB proyek ini).

- Start/stop: `docker compose up -d` (build ulang bila Dockerfile berubah: `docker compose up -d --build`), `docker compose ps`, `docker compose logs app --tail=100`.
- Backend: `docker compose exec app php artisan migrate`, `... php artisan test`, `... composer test` (Pint + PHPStan + test), `... vendor/bin/pint --test`, `... vendor/bin/phpstan analyse`, `... php artisan route:list`, `... php artisan db:seed --class=AdminUserSeeder --force`, `... php artisan db:seed --class=RegionSeeder`, `... php artisan wayfinder:generate --with-form`, `... php artisan queue:work`.
- Frontend: `docker compose exec app npm run check`, `... npm run types:check`, `... npm run build`, `... npm run dev`.
- Port host (bind 127.0.0.1): aplikasi `8095`, Vite `5175`, MySQL `3310`, Mailpit SMTP `1027`, Mailpit UI `8027`.
- Database: dev `form_haji`, test `form_haji_test` (MySQL, `phpunit.xml`). User app `form_haji`; kredensial hanya di `.env` lokal (jangan dicantumkan di dokumen/handoff).
- Mailpit/SMTP lokal: service `mailpit`, dari container `mailpit:1025`, `MAIL_HOST=mailpit` `MAIL_PORT=1025`, UI `http://127.0.0.1:8027`.
- Upload PHP efektif: `upload_max_filesize=12M`, `post_max_size=16M` (`docker/php/local.ini`).
- Fresh volume vendor/node_modules: `mkdir -p vendor node_modules`, `docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist`, `docker compose run --rm --no-deps app npm ci`, lalu `docker compose up -d`.

## Keputusan aktif

- Keputusan terkunci D-01–D-25 ada di `docs/08-decisions.md`; baseline kontrak `docs/03-form-schema.md`, `docs/04-contracts.md`, `docs/05-ui-spec.md`.
- M00–M03 `verified`. M04 terintegrasi (`review`): route `admin.users.index/store/update`, halaman `/admin/users` nyata + dialog Tambah/Edit, guard self/last-active-admin, activity log aman; Wayfinder diregenerasi resmi di `T05-INT`.
- Route `settings/appearance` (`appearance.edit`) dan halaman `pages/settings/appearance.tsx` sudah dihapus; settings tinggal Profil & Ubah Password. Middleware `HandleAppearance` masih ada di backend (tidak berdampak UI).
- Guard user: Admin tidak dapat menonaktifkan/menurunkan role diri sendiri dan tidak dapat menghilangkan Admin aktif terakhir (transaksi + `lockForUpdate`); error pada `is_active`/`role`.
- Activity log: `user_created`, `user_updated` (termasuk update tanpa perubahan dengan `changed_fields: []`), `user_deactivated` (hanya transisi aktif→nonaktif); metadata tanpa email/nama/password.
- DB dev: 1 Admin aktif, 0 activity log, wilayah 38/514/7285/83762; data smoke T05 dibersihkan. `admin` dev dari seeder `.env` lokal.
- Dependency: FE dnd-kit/RHF/Zod/resolvers; backend Laravel Excel 4.0.8. Tidak ada dependency baru T05.
- `npm run check` mencakup markdown `.agent/**` & `tasks/**`; edit orchestrator diformat.

## Keputusan provisional

Lihat `.agent/decisions/BACKLOG.md` (P-01–P-06).

## Open decision / blocker

- O-01 Provider SMTP final — ditunda, non-blocking (env `MAIL_*`, Mailpit lokal).
- O-02 Deployment — ditunda, non-blocking.
- O-03 Aset logo resmi — belum ada; UI memakai teks "Form Builder Almira".
- Tidak ada blocker aktif.

## Next step

1. Pengguna menjalankan checklist QA M04 di `.agent/evidence/T05-INT-checklist.md`.
2. Jika lolos: tandai `T05-BE-USERS`, `T05-FE-USERS`, `T05-INT` `verified`; M04 selesai.
3. Lanjut `T06-QA`: siapkan checklist QA final menyeluruh berdasarkan `docs/06-acceptance.md` §G (alur Admin & CS, builder, draft/submit/email, versi baru, edit/konflik/diff, delete/restore, export xlsx/csv, file access, mobile/aksesibilitas), kumpulkan hasil QA pengguna, perbaiki bug via brief pemilik area, catat bukti tersanitasi di `.agent/evidence/`, catat risiko residual (O-01/O-02/O-03) di STATE, lalu tandai modul/task `verified` setelah pengguna menyatakan lolos.
