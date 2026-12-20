# Brief T02-FE-DEPS — Tambah dependency frontend yang disetujui

## Tujuan

Dependency frontend yang sudah disetujui pengguna untuk builder/renderer terpasang di `package.json` + lockfile dan build/typecheck tetap hijau.

## Modul dan referensi

- Task operasional prasyarat `T02-FE-BUILDER` (lihat `tasks/TASKS.md`).
- `docs/08-decisions.md` D-02 (dnd-kit, react-hook-form + Zod).
- `.agent/STATE.md` (Perintah proyek).

## Konteks

- Pengguna sudah menyetujui penambahan dependency FE: `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities`, `react-hook-form`, `zod`, `@hookform/resolvers`.
- Frontend subagent tidak diizinkan mengubah `package.json`/lockfile, sehingga penambahan ini ditugaskan ke backend atas persetujuan orchestrator/pengguna.
- Jangan menambah package lain di luar daftar di atas.

## Ruang lingkup

1. Install dependency di container `app` (jangan di host): `docker compose exec app npm install @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities react-hook-form zod @hookform/resolvers`.
2. Pastikan `package.json` dan `package-lock.json` diperbarui; catat versi terpasang.
3. Jalankan `docker compose exec app npm run types:check` dan `docker compose exec app npm run build` untuk memastikan baseline tetap hijau. Jangan ubah kode aplikasi.
4. Jangan commit/push.

## File yang boleh diubah

- `package.json`, `package-lock.json`, `.agent/handoffs/T02-FE-DEPS.md`.

## File yang tidak boleh diubah

- Semua file lain (terutama `resources/js/**`, `resources/css/**`, `app/**`, `routes/**`, `docs/**`, `tasks/**`, `.agent/STATE.md`, `.opencode/**`).

## Verifikasi wajib

- `docker compose exec app npm run types:check` — hasil.
- `docker compose exec app npm run build` — hasil.
- `git` tidak tersedia; sebutkan versi paket yang terpasang dari `npm list --depth=0`.

## Laporan wajib

Tulis `.agent/handoffs/T02-FE-DEPS.md` mengikuti template HANDOFF. Jangan mengklaim selesai tanpa bukti.
