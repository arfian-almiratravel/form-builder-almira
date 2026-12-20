# AGENTS.md — Form Builder Internal Almira

Dokumen ini adalah aturan kerja proyek **Form Builder Internal Almira** (`D:\form-haji`) untuk semua agent. Baca dokumen ini sebelum memulai pekerjaan. Jika instruksi di brief bertentangan dengan dokumen ini, hentikan dan minta keputusan orchestrator.

## 1. Produk

Aplikasi web internal untuk tim CS Almira Travel membuat form (Umrah, Haji, closing, request fasilitas, dan form internal lain), mengisi form, menyimpan draft, mengirim jawaban, serta meninjau, mengedit, dan mengekspor submission.

Bukan form publik. Tidak ada registrasi publik. Semua pengguna adalah staf internal dengan akun yang dibuat Admin.

Sumber kebenaran produk dan teknis, berurutan:

1. `AGENTS.md`
2. `docs/00-scope.md` dan `docs/08-decisions.md`
3. `docs/02-data-model.md`, `docs/03-form-schema.md`, `docs/04-contracts.md`
4. `docs/01-architecture.md`, `docs/05-ui-spec.md`, `docs/06-acceptance.md`
5. `docs/07-parallel-plan.md`, `docs/09-verification.md`, `tasks/TASKS.md`
6. `.agent/STATE.md` dan handoff terbaru
7. Brief dari orchestrator

Jika terjadi konflik, berhenti dan laporkan kepada orchestrator. Jangan mengarang aturan bisnis atau kontrak.

## 2. Stack dan batasan yang dikunci

- Backend: PHP 8.4+, Laravel 13.x, MySQL 8.x/InnoDB, Eloquent.
- Frontend: Inertia.js + React + TypeScript + Vite.
- UI: Tailwind CSS 4 + shadcn/ui (Radix) + lucide-react.
- Builder: dnd-kit.
- Form: react-hook-form + Zod di client; validasi otoritatif di Laravel.
- Queue: Laravel Queue driver `database`; email via Laravel Mail + SMTP.
- Export: Laravel Excel (`xlsx`) dan CSV.
- Storage: disk privat Laravel (lokal atau S3-compatible), bukan blob di MySQL.
- Auth: starter kit resmi Laravel React + Inertia; registrasi publik dihapus.
- Role: `admin` dan `cs` (kolom `users.role`), status aktif `users.is_active`.
- Tidak ada Redis, Horizon, CRM, WhatsApp API, pembayaran, atau aplikasi mobile di MVP.
- Versi dependency mengikuti starter kit yang terpasang saat scaffold. Jangan mengganti dependency utama tanpa persetujuan.

## 3. Keputusan produk inti

- **Akses:** semua CS dan Admin dapat melihat semua submission. Semua CS dan Admin boleh mengedit submission dengan tracking revisi. Hapus/restore submission hanya Admin (soft delete).
- **Draft:** wajib ada, manual save, privat hanya untuk CS pembuatnya; satu draft aktif per user per form.
- **Submit:** hanya form berstatus `published`. Email notifikasi dikirim ke CS yang mengisi hanya saat submit final, lewat queue setelah commit. Edit tidak mengirim email.
- **Edit:** membuat baris revisi baru; revisi lama tidak ditimpa; alasan edit opsional; memakai optimistic lock `base_revision_no`.
- **Export:** Excel/CSV boleh dilakukan CS dan Admin; default revisi terbaru; `form_id` wajib dipilih.
- **Form versioning:** versi published immutable. Submission terikat pada versi form saat submit pertama dan tetap memakai versi itu saat diedit.
- **Field:** tipe dan aturan ada di `docs/03-form-schema.md`. ID field stabil; jawaban disimpan dengan key field ID.
- **Conditional logic:** aturan JSON terstruktur (AND/OR satu tingkat), dievaluasi di client dan server. Tidak ada kode bebas.
- **Wilayah:** master provinsi/kabupaten/kecamatan/desa di MySQL; dependent dropdown memakai kode wilayah; relasi induk-anak divalidasi server.
- **File:** maksimal 4 MB per file; MIME allowlist; maksimal 5 file per field; privat; akses lewat otorisasi.

Detail lengkap ada di `docs/08-decisions.md`.

## 4. Struktur repository

Aplikasi Laravel berada langsung di root `D:\form-haji`. Jangan membuat subfolder `backend/` atau `frontend/` terpisah. Frontend dan backend berbagi satu aplikasi Laravel + Inertia, tetapi dipisahkan berdasarkan kepemilikan file dan task.

```text
D:\form-haji\
├── AGENTS.md
├── .opencode/agents/            # orchestrator.md, frontend.md, backend.md
├── docs/                        # scope, arsitektur, data model, schema, kontrak, UI, acceptance
│   └── fixtures/                # fixture schema & answers untuk test FE/BE
├── tasks/TASKS.md               # backlog dan dependency task
├── .agent/
│   ├── STATE.md                 # status ringkas proyek
│   ├── templates/               # BRIEF.md, HANDOFF.md
│   ├── briefs/                  # brief per task (dibuat orchestrator)
│   ├── handoffs/                # laporan worker per task
│   ├── decisions/BACKLOG.md     # keputusan provisional
│   └── evidence/                # bukti verifikasi yang tersanitasi
└── (setelah T00) app/, bootstrap/, config/, database/, resources/, routes/, tests/, ...
```

Saat scaffold T00, jangan menimpa `AGENTS.md`, `docs/`, `tasks/`, `.agent/`, atau `.opencode/`.

## 5. Agent dan orchestration

- `orchestrator` adalah **primary agent** dan satu-satunya penghubung ke pengguna.
- `frontend` dan `backend` adalah **subagent**.
- Tidak ada subagent `qa`. QA manual dilakukan pengguna; orchestrator menyiapkan checklist.
- Subagent berjalan dengan konteks baru. Setiap brief wajib lengkap dan mandiri.
- Orchestrator hanya boleh mengedit `AGENTS.md`, `.agent/**`, `tasks/**`, dan `docs/**` (kontrak/keputusan/fixture). Orchestrator tidak menulis kode fitur.
- Maksimal dua worker aktif bersamaan: satu `frontend` dan satu `backend`, dengan scope file yang tidak overlap.
- Jika subagent yang diminta tidak tersedia, laporkan; jangan diam-diam mengganti dengan agent lain.

## 6. Kepemilikan file

| Area         | Pemilik        | Path                                                                                                                                                                                                                                                                                                      |
| ------------ | -------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Orchestrasi  | `orchestrator` | `AGENTS.md`, `.agent/**`, `tasks/**`, `docs/**`                                                                                                                                                                                                                                                           |
| Backend      | `backend`      | `app/**`, `bootstrap/**`, `config/**`, `database/**`, `routes/**`, `tests/**`, `lang/**`, `resources/views/emails/**`, `composer.json`, `composer.lock`, `phpunit.xml`, `phpstan.neon`, `.env.example`                                                                                                    |
| Frontend     | `frontend`     | `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`                                                                                                                                                                                                                                    |
| Scaffold T00 | `backend`      | Root scaffold Laravel + starter kit, termasuk file awal di `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`, `package.json`, lockfile, `vite.config.*`, `tsconfig.json`, `components.json`. **Hanya selama T00-SCAFFOLD**; setelah T00 accepted, kepemilikan berpindah ke frontend. |
| Laporan      | semua          | `.agent/handoffs/<task-id>.md` (satu file per task/worker; jangan menimpa milik task lain)                                                                                                                                                                                                                |
| QA manual    | pengguna       | `.agent/evidence/**`, checklist QA yang disiapkan orchestrator                                                                                                                                                                                                                                            |

Aturan:

- Jangan mengedit file milik area lain.
- Backend selalu memiliki `resources/views/emails/**`; frontend tidak boleh mengubah template email.
- `resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**` adalah file generated (Wayfinder). Jangan diedit manual; regenerate lewat perintah resmi.
- `docs/**`, `tasks/**`, `.agent/STATE.md`, `.opencode/**` hanya boleh diubah orchestrator (atau pengguna).
- Jangan mengubah migration yang sudah dijalankan; buat migration baru.
- Jangan memformat ulang file yang tidak terkait.

## 7. Modul dan task

| Modul | Isi                                                              | Task                                                  |
| ----- | ---------------------------------------------------------------- | ----------------------------------------------------- |
| M00   | Fondasi, auth internal, role, shell                              | `T00-BE-SCAFFOLD`, `T01-FE-SHELL`                     |
| M01   | Builder form, versioning, publish, preview                       | `T02-BE-BUILDER`, `T02-FE-BUILDER`, `T02-INT`         |
| M02   | Renderer, conditional logic, wilayah, file, draft, submit, email | `T03-BE-FILL`, `T03-FE-FILL`, `T03-INT`               |
| M03   | Submission, revisi, tracking, export, soft delete                | `T04-BE-SUBMISSIONS`, `T04-FE-SUBMISSIONS`, `T04-INT` |
| M04   | Manajemen user dan kesiapan rilis                                | `T05-BE-USERS`, `T05-FE-USERS`, `T05-INT`, `T06-QA`   |

Detail dependency, scope, dan status ada di `tasks/TASKS.md`. T00 adalah gate berurutan; FE dan BE baru berjalan paralel setelah T00 accepted dan kontrak baseline tersedia.

## 8. Protokol kerja

### Orchestrator

1. Baca `AGENTS.md`, `.agent/STATE.md`, `tasks/TASKS.md`, dokumen terkait, dan handoff terbaru.
2. Pilih task `ready`/`planned` yang dependency-nya sudah selesai. Jangan memulai task yang gate-nya belum terpenuhi.
3. Untuk pekerjaan paralel, pastikan kontrak di `docs/04-contracts.md` sudah mencakup task tersebut dan scope file FE/BE tidak overlap.
4. Tulis brief mandiri ke `.agent/briefs/<task-id>.md` dengan template `.agent/templates/BRIEF.md`.
5. Delegasikan melalui subagent yang sesuai. Satu worker = satu task ID.
6. Setelah worker selesai, baca handoff, periksa file yang berubah, cocokkan acceptance, dan minta bukti verifikasi. Jangan menerima klaim tanpa bukti.
7. Jalankan task integrasi (`*-INT`) setelah pasangan BE+FE selesai. Perbaikan dikembalikan ke pemilik area.
8. Perbarui `tasks/TASKS.md` dan `.agent/STATE.md`. Siapkan checklist QA manual untuk pengguna.
9. Modul baru `verified` setelah pengguna mengonfirmasi QA manual.

### Subagent

1. Baca brief, `AGENTS.md`, dan dokumen yang dirujuk brief.
2. Cek `git status`/`git diff` bila repo git tersedia.
3. Kerjakan hanya scope file yang diizinkan. Jika butuh perubahan kontrak atau file area lain, laporkan `BLOCKED`/usulan ke orchestrator; jangan melakukannya sendiri.
4. Jalankan verifikasi wajib dan catat output aslinya.
5. Tulis handoff ke `.agent/handoffs/<task-id>.md` dengan template `.agent/templates/HANDOFF.md`.
6. Jangan mengklaim selesai tanpa bukti. Jangan menurunkan scope diam-diam.

### QA manual pengguna

1. Orchestrator menulis checklist QA singkat di `.agent/evidence/<task-id>-checklist.md` atau handoff, mencakup acceptance, role, dan regresi.
2. Pengguna menguji manual. Bug dikembalikan ke pemilik area melalui brief perbaikan.
3. Orchestrator mencatat hasil QA dan baru menandai task/modul `verified` setelah pengguna menyatakan lolos.

## 9. Invariant yang tidak boleh dilanggar

- Versi published immutable; submission dan revisi selalu merujuk `form_version_id`; jawaban disimpan per field ID.
- Edit submission tidak pernah menimpa revisi lama; selalu membuat `revision_no` baru dengan transaksi dan pengecekan `base_revision_no`.
- Submit final wajib validasi server lengkap: required, format, conditional logic, relasi wilayah, kepemilikan file.
- Field tersembunyi tidak wajib dan tidak disimpan dalam jawaban final; backend yang menentukan hasil akhir.
- Draft tidak boleh terlihat oleh user lain; draft hanya untuk pemiliknya.
- File privat: validasi MIME, ukuran (maks 4 MB), jumlah, kepemilikan; jangan pernah menaruh file di disk publik atau URL permanen tanpa otorisasi.
- Email hanya dikirim setelah commit, lewat queue, ke CS pembuat submission; tidak dikirim saat edit; kegagalan email tidak membatalkan submission.
- Hapus submission hanya Admin, soft delete, tercatat di audit; CS tidak boleh menghapus.
- Semua CS/Admin dapat melihat submission; Policy/Gate ditegakkan di backend untuk setiap route, file, export.
- Region: kode anak harus benar-benar milik induk yang dipilih. Jangan percaya nilai dari client.
- Conditional logic: tidak ada `eval` atau eksekusi kode; hanya operator yang diizinkan.
- Jangan mencatat jawaban form, PII, password, token, atau isi file ke log/activity metadata.
- Export wajib aman dari formula injection dan mencatat audit.
- Jangan menambah fitur di luar scope tanpa persetujuan pengguna.

## 10. Konvensi engineering

### Umum

- Ikuti struktur dan pola yang sudah ada. Perubahan kecil, terukur, dapat direview.
- Jangan menambah dependency tanpa persetujuan orchestrator/pengguna.
- Jangan menaruh secret atau data nyata di kode, test, fixture, atau log.
- Bahasa UI dan pesan error: Indonesia; nama kode/route/kolom: Inggris.
- Waktu disimpan konsisten (UTC) dan ditampilkan Asia/Jakarta; gunakan satu helper format tanggal.

### Backend (Laravel)

- Controller tipis. Validasi di Form Request/validator khusus; otorisasi di Policy/Gate; logika domain di Service/Action.
- Semua aturan bisnis dan validasi otoritatif di backend.
- Gunakan transaksi database untuk submit, edit revisi, publish, dan operasi multi-tabel.
- Gunakan `lockForUpdate()` saat submit dari draft dan edit revisi; cek konflik revisi.
- Gunakan cast JSON untuk `schema`, `answers`, `metadata`; jangan menyimpan JSON sebagai string mentah tanpa alasan.
- Uang/currency: integer rupiah; tidak memakai float.
- Jangan memakai `DB::raw` dengan input pengguna.
- Jangan mengubah migration yang sudah dijalankan. Jangan jalankan `migrate:fresh`, `migrate:reset`, atau `db:wipe` pada database dev/shared/produksi.
- Email: Mailable queued; `afterCommit`; template di `resources/views/emails/**`.
- Export: Laravel Excel/CSV streaming; sanitasi formula injection.
- File: disk privat; nama file acak; simpan metadata; validasi MIME asli (bukan hanya ekstensi); checksum.
- Jangan memakai `env()` di luar `config/`.

### Frontend (React/Inertia)

- TypeScript strict; hindari `any`; tipe props halaman sesuai kontrak.
- Gunakan Inertia `Link`, `router`, `useForm`, `Head` sesuai pola starter kit. Jangan membuat router client terpisah.
- Halaman builder memakai endpoint JSON untuk mutation; halaman CS (fill/draft/submit/edit) memakai Inertia.
- Form dinamis memakai react-hook-form + Zod; semua field mengikuti field registry di `docs/03-form-schema.md`.
- Jangan menaruh aturan bisnis otoritatif di client; server tetap sumber kebenaran.
- Jangan menampilkan sukses sebelum respons server.
- Gunakan komponen shadcn/ui dan token CSS; jangan menulis hex mentah di banyak komponen.
- Tangani state loading, empty, error, success, disabled, permission-denied, dan konflik revisi.
- Aksesibilitas: label/error terhubung, keyboard, focus visible, modal focus trap, kontras.
- File upload: hormati batas 4 MB dan MIME di client, tetapi jangan menggantikan validasi server.
- Fixture untuk pengembangan/test tidak boleh diimpor ke jalur produksi.

### Database

- MySQL/InnoDB, utf8mb4.
- Foreign key dan index untuk kolom yang sering difilter/di-join.
- Unique constraint untuk invariant (slug/version? `form_id+version_no`, `form_id+user_id` draft, `submission_id+revision_no`, `idempotency_key`).
- Migration aman dan dapat di-rollback bila memungkinkan.

## 11. Perintah dan environment

Environment final (host vs Docker Compose, nama service, port) ditetapkan dan dicatat pada T00-BE-SCAFFOLD di `.agent/STATE.md` bagian "Perintah proyek". Semua agent wajib memakai perintah yang tercatat di sana.

Target perintah (setelah T00):

- Backend: `php artisan migrate`, `php artisan test`, `composer test` (jika ada), `vendor/bin/pint --test` (jika tersedia), `vendor/bin/phpstan analyse` (jika tersedia).
- Frontend: `npm run types:check`, `npm run lint` (jika ada), `npm run build`. Jika starter kit memakai Wayfinder dan route backend berubah, regenerasi helper lebih dulu (mis. `php artisan wayfinder:generate --with-form`).
- Jangan menjalankan perintah Node/PHP di host jika toolchain hanya tersedia di container. Jangan menjalankan `npm run build` di host bila build memanggil PHP/Wayfinder.
- Database pengujian memakai database MySQL terpisah (`form_haji_test`); jangan mengarahkan test ke database pengembangan.
- Detail ada di `docs/09-verification.md`.

## 12. Git dan kebersihan

- Jangan melakukan `git push` atau force push.
- Commit hanya jika pengguna/orchestrator mengizinkan. Jangan commit `.env`, secret, file sementara, atau artefak build.
- Jangan membuat commit yang mencampur pekerjaan di luar task.
- Jangan menghapus file milik pengguna atau pekerjaan task lain.

## 13. Definition of Done

- Acceptance criteria task di brief dan `docs/06-acceptance.md` terpenuhi.
- Validasi, otorisasi, dan invariant relevan terbukti lewat test atau bukti runtime.
- Test/lint/typecheck/build relevan lulus, atau kegagalan dijelaskan dengan bukti.
- Tidak ada perubahan di luar scope file.
- Tidak ada secret, data nyata, atau PII di repo/log/fixture.
- Handoff lengkap dengan file berubah, bukti verifikasi, risiko, dan next step.
- State/task diperbarui oleh orchestrator; QA manual pengguna dicatat sebelum `verified`.

## 14. Referensi

- `docs/00-scope.md` — scope dan permission.
- `docs/01-architecture.md` — arsitektur, alur, boundary.
- `docs/02-data-model.md` — ERD dan aturan data.
- `docs/03-form-schema.md` — schema JSON, tipe field, jawaban, conditional logic.
- `docs/04-contracts.md` — route, props Inertia, payload, error.
- `docs/05-ui-spec.md` — bahasa visual, halaman, komponen, state.
- `docs/06-acceptance.md` — acceptance criteria.
- `docs/07-parallel-plan.md` — cara kerja paralel FE/BE dan integrasi.
- `docs/08-decisions.md` — keputusan terkunci dan provisional.
- `docs/09-verification.md` — verifikasi dan QA.
- `tasks/TASKS.md` — backlog operasional.
- `.agent/STATE.md` — status terkini.
- `.opencode/agents/orchestrator.md`, `frontend.md`, `backend.md`.
