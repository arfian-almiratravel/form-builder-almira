# Backlog Keputusan Provisional

Keputusan provisional boleh dipakai worker/orchestrator tanpa menunggu pengguna, tetapi dicatat di sini dan direview pada review point. Perubahan keputusan terkunci (D-xx) tidak boleh dicatat di sini; itu hard gate.

| ID   | Keputusan provisional                                                                                                           | Alasan                                                               | Reversibility                 | Review point                            | Status      |
| ---- | ------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- | ----------------------------- | --------------------------------------- | ----------- |
| P-01 | Palette admin biru tua `#0B3B60` + aksen oranye `#E87722`, light mode, font Instrument Sans.                                    | Mengikuti arah visual Almira dan starter kit; token terpusat di CSS. | Tinggi (ubah token CSS).      | Setelah T01-FE-SHELL direview pengguna. | provisional |
| P-02 | Dataset wilayah Indonesia diambil dari dataset publik/kredibel, di-seed ke MySQL; sumber dicatat di handoff; tanpa API runtime. | Kebutuhan dependent dropdown; volume kecil.                          | Sedang (ganti seeder + data). | Saat T03-BE-FILL menyiapkan seeder.     | provisional |
| P-03 | Export `xlsx` memakai Laravel Excel dan CSV memakai stream; keduanya memakai model kolom yang sama.                             | Kebutuhan export cepat; library matang.                              | Tinggi (ganti writer).        | Saat T04-BE-SUBMISSIONS.                | provisional |
| P-04 | Simpan draft builder dan draft form manual (tombol), tanpa autosave.                                                            | Menghindari request berulang dan konflik; volume kecil.              | Tinggi (tambah autosave).     | Setelah QA M01/M02.                     | provisional |
| P-05 | Export mewajibkan `form_id`; tombol export nonaktif sampai form dipilih.                                                        | Kolom antar-form berbeda; menghindari export ambigu.                 | Sedang (ubah kontrak export). | Setelah QA M03.                         | provisional |
| P-06 | Nama UI "Form Builder Almira" berbasis teks; tanpa logo resmi.                                                                  | Aset logo belum diberikan pengguna.                                  | Tinggi.                       | Setelah logo diberikan.                 | provisional |

## Template entri baru

```md
| P-xx | <keputusan> | <alasan> | <tinggi/sedang/rendah> | <kapan direview> | provisional |
```
