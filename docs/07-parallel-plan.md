# 07 — Rencana Kerja Paralel FE/BE

## 1. Prinsip

1. **Contract-first.** FE dan BE bekerja dari `docs/03-form-schema.md` dan `docs/04-contracts.md`, bukan saling menunggu kode.
2. **File ownership disjoint.** FE hanya menulis `resources/js/**`, `resources/css/**`, `resources/views/app.blade.php`; BE hanya menulis area backend + email views. Tidak ada dua worker menulis file yang sama.
3. **Scaffold berurutan.** T00-BE-SCAFFOLD adalah gate tunggal. FE belum mulai sebelum T00 accepted.
4. **Satu worker = satu task.** Maksimal dua worker paralel: satu `frontend`, satu `backend`, untuk pasangan task modul yang sama.
5. **Integrasi adalah task tersendiri.** Setelah FE dan BE selesai, orchestrator menjalankan `Txx-INT` untuk menyambungkan, menghapus mock test dari jalur produksi, regenerasi Wayfinder, dan regresi.
6. **QA manual oleh pengguna.** Tidak ada subagent QA; orchestrator menyiapkan checklist dan mencatat hasil.

## 2. Kenapa T00 harus berurutan

T00 membuat kerangka Laravel + starter kit React/Inertia yang menulis file di kedua area (backend dan scaffold frontend), mengatur database, auth internal, role, dan lingkungan test. Jika FE berjalan bersamaan dengan scaffold, file `resources/js/**` dan konfigurasi bisa bentrok. Setelah T00 accepted:

- Backend hanya boleh menyentuh area backend + `resources/views/emails/**`.
- Frontend memiliki `resources/js/**` dan `resources/css/**`.
- File generated Wayfinder tidak diedit manual.

## 3. Dependency task

```text
T00-BE-SCAFFOLD (gate, backend)
        │
        ├──────────────► T01-FE-SHELL (frontend)
        │                        │
        │                        ▼
        ├──────────────► T02-BE-BUILDER ──┐
        │                        │        ├──► T02-INT ──► (M01 verified setelah QA)
        │                        ▼        │
        └──────────────► T02-FE-BUILDER ──┘
                                 │
                                 ▼
                         [M02 — paralel]
        T03-BE-FILL  ◄──────────┼──────────►  T03-FE-FILL
              └──────────────► T03-INT ◄──────────────┘
                                 │
                                 ▼
                         [M03 — paralel]
        T04-BE-SUBMISSIONS ◄────┼────► T04-FE-SUBMISSIONS
              └──────────────► T04-INT ◄──────────────┘
                                 │
                                 ▼
                         [M04 — paralel]
        T05-BE-USERS   ◄────────┼────────► T05-FE-USERS
              └──────────────► T05-INT ◄──────────────┘
                                 │
                                 ▼
                         T06-QA (pengguna + orchestrator)
```

Catatan:

- `T01-FE-SHELL` boleh berjalan paralel dengan `T02-BE-BUILDER` setelah T00 accepted, karena file disjoint dan T01 tidak bergantung pada endpoint builder.
- Untuk pasangan modul, BE dan FE dimulai bersamaan setelah dependency masing-masing selesai. FE memakai tipe props + fixture untuk komponen yang belum tersambung.
- Task berikutnya baru `ready` setelah `INT` modul sebelumnya selesai dan tidak ada bug blocker.
- Jika BE selesai lebih dulu, FE tetap boleh menyelesaikan komponen dengan fixture lalu `INT` menyambungkan. Jika FE selesai lebih dulu, `INT` menunggu BE selesai.

## 4. Kontrak dan perubahan

- Kontrak baseline di `docs/03-form-schema.md`, `docs/04-contracts.md`, `docs/05-ui-spec.md` sudah disetujui untuk implementasi.
- Jika worker menemukan kontrak ambigu/kurang:
    1. Worker berhenti pada bagian itu dan menulis `BLOCKED`/usulan di handoff.
    2. Orchestrator memutuskan (bila hanya detail implementasi reversible, catat di `BACKLOG.md`; bila mengubah bentuk route/props/schema, update dokumen kontrak).
    3. Orchestrator memberi tahu pasangan worker lewat brief perbaikan/adendum. Jangan biarkan FE dan BE mengimplementasikan bentuk berbeda.
- Perubahan nama route, bentuk props, payload, operator logic, atau bentuk jawaban wajib dianggap perubahan kontrak dan dicatat di `.agent/STATE.md` "Keputusan aktif".

## 5. Cara FE bekerja sebelum BE selesai

- Halaman React wajib menerima props bertipe sesuai kontrak dan tidak mengambil data dari endpoint yang tidak ada di kontrak.
- Data contoh untuk mengembangkan komponen diletakkan di file test/fixture (`resources/js/**/__tests__` atau `docs/fixtures` dibaca saat test) dan **tidak diimpor** oleh halaman produksi.
- Interaksi yang memanggil endpoint (form submit, router visit, fetch) memakai route/path yang disepakati; jika endpoint belum ada, tampilkan state error/loading yang wajar dan selesaikan wiring di task `INT`.
- FE tidak boleh menambah route backend, migration, atau mengubah controller.
- FE wajib menjalankan typecheck/build; jika halaman yang belum tersambung membuat typecheck bergantung generated helper yang belum ada, gunakan path literal/tipe lokal sesuai kontrak dan catat di handoff.

## 6. Cara BE bekerja sebelum FE selesai

- BE wajib mengimplementasikan route + props/JSON persis kontrak, termasuk nama halaman Inertia (`Inertia::render('forms/fill', ...)`).
- BE menulis feature test yang memverifikasi status, redirect, props, error validasi, otorisasi, dan invariant. Test tidak bergantung pada komponen React yang belum ada (gunakan `assertInertia` dengan nama komponen).
- BE tidak membuat file di `resources/js/**` setelah T00 accepted.
- BE melaporkan route name dan perubahan props di handoff.

## 7. Brief dan handoff

- Template brief: `.agent/templates/BRIEF.md`; simpan di `.agent/briefs/<task-id>.md`.
- Template handoff: `.agent/templates/HANDOFF.md`; simpan di `.agent/handoffs/<task-id>.md`.
- Brief wajib menyebut: task ID, tujuan, dependency, file yang boleh diubah, file yang tidak boleh diubah, dokumen acuan, deliverable, acceptance, verifikasi, dan format laporan.
- Handoff wajib menyebut: status, ringkasan, file berubah, keputusan teknis, bukti verifikasi (perintah + hasil), risiko/keterbatasan, dan next step.
- Jika worker menemukan bug di area lain, laporkan; jangan memperbaiki area tersebut tanpa brief perbaikan.

## 8. Alur integrasi (`Txx-INT`)

Orchestrator memimpin integrasi; jika perlu perubahan kode, kirim brief perbaikan ke pemilik area (FE atau BE), bukan mengedit sendiri.

Checklist integrasi:

1. Pastikan semua task BE+FE modul terkait `review`/selesai dan handoff tersedia.
2. Cocokkan route name/path/halaman dengan `docs/04-contracts.md`; cari perbedaan props/tipe.
3. Regenerasi Wayfinder (jika dipakai): `php artisan wayfinder:generate --with-form` di environment proyek.
4. Hapus/putus impor mock/fixture dari halaman produksi. Fixture hanya boleh dipakai test.
5. Jalankan migrasi di database dev yang aman, seeder wilayah (bila relevan), dan test backend lengkap.
6. Jalankan typecheck, lint (bila ada), dan build frontend di environment proyek.
7. Smoke test alur utama modul (via browser/manual atau test HTTP) dan tandai acceptance yang terbukti.
8. Tulis `handoffs/<Txx-INT>.md`, update `TASKS.md`/STATE, siapkan checklist QA manual pengguna.
9. Minta pengguna QA. Jika ada bug, buat task perbaikan; setelah lolos, tandai modul `verified`.

## 9. Status task

| Status        | Arti                                                                        |
| ------------- | --------------------------------------------------------------------------- |
| `planned`     | Belum siap; dependency belum selesai                                        |
| `ready`       | Siap didelegasikan; kontrak dan dependency tersedia                         |
| `in_progress` | Brief sudah dikirim, worker sedang bekerja                                  |
| `review`      | Worker selesai; bukti sedang diverifikasi orchestrator / menunggu integrasi |
| `blocked`     | Tertahan keputusan/bug eksternal; alasan dicatat di STATE                   |
| `verified`    | FE+BE+INT selesai, test lulus, QA manual pengguna lolos                     |

`tasks/TASKS.md` adalah sumber status operasional; `.agent/STATE.md` merangkum kondisi terkini.

## 10. Aturan anti-konflik

- Jangan menjalankan dua worker untuk area file yang sama.
- Jangan menjalankan dua proses test backend bersamaan pada database test yang sama.
- Jangan commit/push tanpa izin pengguna; jika git belum ada, jangan inisialisasi tanpa persetujuan.
- Jangan mengubah migration yang sudah dijalankan; perubahan skema lewat migration baru.
- Jangan menyalin file milik proyek lain di `D:\` ke proyek ini.
- Jangan memakai data pelanggan nyata dari screenshot atau dokumen lain.
