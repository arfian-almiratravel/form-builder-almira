# Brief <task-id> — <judul>

## Tujuan

<hasil konkret yang harus dicapai; tulis sebagai kondisi selesai yang dapat diuji>

## Modul dan referensi

- Task: `<task-id>` (lihat `tasks/TASKS.md`)
- Dokumen acuan: `<docs/... §...>`
- Acceptance: `<AC-xx, AC-yy>`

## Dependency dan konteks state

- Task sebelumnya: `<status/handoff>`
- Environment/perintah proyek: `<sesuai .agent/STATE.md>`
- Catatan penting dari handoff terkait: `<...>`

## Ruang lingkup

1. `<deliverable>`
2. `<deliverable>`

## Di luar ruang lingkup

- `<yang tidak boleh dikerjakan>`

## File yang boleh diubah

- `<path/glob>`

## File yang tidak boleh diubah

- `<path/glob milik area lain>`
- `docs/**`, `tasks/**`, `AGENTS.md`, `.agent/STATE.md`, `.opencode/**`

## Kontrak/spesifikasi kunci

<ringkas route/props/payload/schema/aturan yang wajib persis; rujuk dokumen untuk detail>

## Acceptance criteria

1. `<kriteria terukur>`
2. `<kriteria terukur>`

## Verifikasi wajib

- `<perintah sesuai STATE>` — lampirkan hasil ringkas (jumlah lulus/gagal).
- `<pemeriksaan tambahan>` — hasil.

## Laporan wajib

Tulis `.agent/handoffs/<task-id>.md` mengikuti `.agent/templates/HANDOFF.md`.
Jangan mengklaim selesai tanpa bukti. Jika blocked, tulis bagian yang terhenti dan keputusan yang dibutuhkan.
