# 03 — Form Schema, Answers, dan Conditional Logic

Dokumen ini adalah kontrak bersama frontend dan backend. Fixture contoh yang valid ada di `docs/fixtures/form-schema.sample.json` dan `docs/fixtures/answers.sample.json`.

## 1. Dokumen schema

```json
{
    "schemaVersion": 1,
    "sections": [
        {
            "id": "sec_identity",
            "title": "Identitas Jamaah",
            "description": null,
            "fields": []
        }
    ],
    "settings": {
        "submitLabel": "Kirim",
        "successMessage": "Jawaban berhasil dikirim.",
        "submitRedirectEnabled": false,
        "submitRedirectUrl": null,
        "header": {
            "assetId": null,
            "title": "Form Pendaftaran Umroh Online",
            "subtitle": "Silahkan isi dan lengkapi data dibawah ini"
        },
        "theme": {
            "primaryColor": "#1d4ed8",
            "buttonTextColor": "#ffffff",
            "backgroundColor": "#f3f4f6",
            "surfaceColor": "#ffffff",
            "textColor": "#111827"
        },
        "footer": {
            "text": "PT. Almira Berkah Abadi",
            "backgroundColor": "#e87722"
        }
    }
}
```

Aturan umum:

- `schemaVersion` wajib `1`.
- `sections` array; setiap section punya `id` unik berawalan `sec_` dan `fields` array.
- `fields` berisi field answerable dan blok presentasi dalam urutan tampil.
- Layout memakai grid 12 kolom; `width` field 1–12. Default `12`.
- `id` field unik sepanjang schema, format `^fld_[a-z0-9_]{4,48}$`. ID tidak boleh berubah saat label/urutan diubah.
- `key` field answerable unik, format `^[a-z][a-z0-9_]{0,63}$`; identifier internal untuk memetakan jawaban antar versi. Tidak ditampilkan/diedit di UI; dibuat otomatis oleh builder (dari label/tipe field) dan dipertahankan stabil saat label berubah. Judul kolom export memakai `label` field, bukan `key`.
- String di-trim pada validasi final; string kosong pada field opsional dinormalisasi menjadi `null`.

## 2. Settings

| Properti                                                                                | Aturan                                                                                                                                                                                                                     |
| --------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `submitLabel`                                                                           | string 1–80; default `Kirim`                                                                                                                                                                                               |
| `successMessage`                                                                        | string 1–255; default `Jawaban berhasil dikirim.`                                                                                                                                                                          |
| `submitRedirectEnabled`                                                                 | boolean; default `false`; jika `true`, setelah submit sukses link `submitRedirectUrl` dibuka di tab baru untuk semua pengisi (tamu/login/embed)                                                                            |
| `submitRedirectUrl`                                                                     | string URL `https://` valid maks 2048 atau null; wajib dan harus valid saat `submitRedirectEnabled=true`; tanpa spasi (encode sebagai `%20`); link statis diatur Admin, mis. `https://wa.me/628123456789?text=Halo%20saya` |
| `header.assetId`                                                                        | null atau ID `form_assets` milik form yang sama                                                                                                                                                                            |
| `header.title`                                                                          | string 1–200                                                                                                                                                                                                               |
| `header.subtitle`                                                                       | string nullable, maks 300                                                                                                                                                                                                  |
| `theme.primaryColor`, `buttonTextColor`, `backgroundColor`, `surfaceColor`, `textColor` | hex `#RRGGBB`                                                                                                                                                                                                              |
| `footer.text`                                                                           | string nullable, maks 300; jika kosong footer tidak ditampilkan                                                                                                                                                            |
| `footer.backgroundColor`                                                                | hex `#RRGGBB`                                                                                                                                                                                                              |

Tidak ada CSS/HTML/JS bebas di settings.

## 3. Field answerable — properti umum

| Properti       | Wajib | Aturan                                              |
| -------------- | ----- | --------------------------------------------------- |
| `id`           | ya    | `fld_...`, unik                                     |
| `type`         | ya    | salah satu tipe answerable di §4                    |
| `key`          | ya    | snake_case, unik; internal, tidak ditampilkan di UI |
| `label`        | ya    | string 1–200                                        |
| `placeholder`  | tidak | string nullable, maks 200                           |
| `helpText`     | tidak | string nullable, maks 500                           |
| `required`     | ya    | boolean                                             |
| `width`        | ya    | integer 1–12                                        |
| `visibleWhen`  | tidak | objek kondisi atau null                             |
| `defaultValue` | tidak | hanya jika didukung tipe; bentuk harus sesuai tipe  |

Field presentasi (`heading`, `paragraph`, `image`, `payment_info`) tidak memiliki `key`, `label`, `required`, `helpText`, `visibleWhen`, atau jawaban. Field presentasi wajib punya `id`, `type`, `width`, dan konfigurasi tipenya (khusus `payment_info`, konten tidak disimpan di schema).

## 4. Tipe field

### 4.1 Daftar tipe

| Tipe            | Kategori   | Jawaban                          |
| --------------- | ---------- | -------------------------------- |
| `text`          | input      | string / null                    |
| `textarea`      | input      | string / null                    |
| `email`         | input      | string / null                    |
| `phone`         | input      | string / null                    |
| `number`        | input      | integer / null                   |
| `currency`      | input      | integer rupiah / null            |
| `stepper`       | input      | integer / null                   |
| `date_parts`    | input      | `YYYY-MM-DD` / null              |
| `select`        | pilihan    | string value opsi / null         |
| `radio`         | pilihan    | string value opsi / null         |
| `region_select` | wilayah    | kode wilayah / null              |
| `file_upload`   | file       | array ID file (`[]` jika kosong) |
| `heading`       | presentasi | tidak ada                        |
| `paragraph`     | presentasi | tidak ada                        |
| `image`         | presentasi | tidak ada                        |
| `payment_info`  | presentasi | tidak ada                        |

Tidak ada tipe lain di MVP (tidak ada checkbox group, multi-select, tabel, formula, atau rich text).

### 4.2 Aturan per tipe

#### `text`

- Konfigurasi opsional: `validation: { minLength?: int ≥ 0, maxLength?: int 1–255 }`. Default `{minLength: 0, maxLength: 255}`.
- Nilai final: string yang sudah di-trim; panjang dihitung dalam karakter (`mb_strlen`).

#### `textarea`

- `validation: { minLength?: int ≥ 0, maxLength?: int 1–10000 }`. Default `{minLength: 0, maxLength: 5000}`.

#### `email`

- Tanpa konfigurasi validasi tambahan.
- Nilai final: string valid email (aturan `email` Laravel), maks 254 karakter; di-trim.

#### `phone`

- Tanpa konfigurasi validasi tambahan.
- Nilai final: string 6–20 karakter, pola `^\+?[0-9][0-9\s\-()]{5,19}$`, mengandung 6–15 digit; di-trim. Tidak ada normalisasi format.

#### `number`

- `validation: { min?: int, max?: int }` opsional; jika keduanya ada `min ≤ max`.
- Nilai final: integer (bukan desimal, bukan string angka). `defaultValue` integer.

#### `currency`

- `validation: { min?: int, max?: int }`; default `min=0`, `max=999999999999`.
- Nilai final: integer rupiah (tanpa desimal). Frontend menampilkan format `Rp` dengan pemisah ribuan; yang dikirim tetap integer.
- `defaultValue` integer dalam rentang.

#### `stepper`

- `validation: { min?: int, max?: int }`; default `min=0`, `max=9999`.
- Nilai final: integer. `defaultValue` integer dalam rentang.

#### `date_parts`

- `validation: { minDate?: 'YYYY-MM-DD', maxDate?: 'YYYY-MM-DD' }`; jika keduanya ada `minDate ≤ maxDate`.
- Frontend menampilkan **datepicker kalender** (tombol pemicu + panel kalender bulanan dengan navigasi bulan, hari Minggu–Sabtu, tombol Hari ini/Hapus tanggal; tanggal di luar rentang min/max dinonaktifkan); nilai jawaban tetap tanggal ISO lengkap `YYYY-MM-DD` (format penyimpanan tidak berubah).
- Validasi: tanggal kalender valid dan dalam rentang. `defaultValue` string ISO valid.

#### `select` dan `radio`

- `options`: array 1–100 objek `{ "value": string, "label": string }`.
    - `value`: unik, pola `^[a-z0-9][a-z0-9_-]{0,63}$`.
    - `label`: 1–150 karakter.
- `select` boleh punya `placeholder` (teks opsi kosong).
- `radio` opsional `layout: { optionColumns?: 1|2|3 }`; default `1`. Radio grid = `optionColumns` 2 atau 3.
- Nilai final: salah satu `option.value` atau null. `defaultValue` harus salah satu value.

#### `region_select`

- `level`: `province` | `regency` | `district` | `village`.
- `dependsOn`:
    - `province`: wajib `null`.
    - `regency`: ID field `region_select` level `province`.
    - `district`: ID field `region_select` level `regency`.
    - `village`: ID field `region_select` level `district`.
- Urutan: field induk (`dependsOn`) wajib berada **sebelum/di atas** field anak dalam urutan flatten schema (urutan section lalu field). Field anak yang berada di atas field induknya ditolak saat publish dengan error urutan terbalik.
- Nilai final: kode wilayah string yang ada di tabel level tersebut, atau null.
- Validasi final tambahan:
    - Jika jawaban field ini terisi, jawaban field induk (`dependsOn`) harus ada dan tidak kosong, dan `parent_code` wilayah ini harus sama dengan kode jawaban induk.
    - Jika field induk kosong/tersembunyi, field anak harus kosong (kecuali anak opsional).
- `defaultValue` opsional: kode wilayah valid pada level tersebut.

#### `file_upload`

- `multiple`: boolean, default `false`.
- `maxFiles`: integer 1–5, default `1`. Jika `multiple=false` maka `maxFiles` wajib `1`.
- `accept`: array MIME tidak kosong, subset dari:
  `image/jpeg`, `image/png`, `image/webp`, `application/pdf`.
  Default keempatnya.
- Batas ukuran server: **4 MB per file** (4.194.304 byte), tidak dapat dinaikkan lewat schema.
- Tidak ada `defaultValue`.
- Nilai final: array ID file unik (`string[]`), `[]` jika kosong. Jika `required=true`, minimal 1 file. Maksimal `maxFiles`.
- Setiap file harus: diunggah user yang sama, cocok `field_id` dan `form_version_id`, belum terikat submission lain (kecuali edit submission yang sama), dan lolos aturan MIME/ukuran saat upload.

#### `heading`

- Properti: `id`, `type`, `width`, `text` (string 1–200). Tidak ada jawaban.

#### `paragraph`

- Properti: `id`, `type`, `width`, `text` (string 1–5000). Tidak ada jawaban.

#### `image`

- Properti: `id`, `type`, `width`, `assetId` (wajib, ID `form_assets` milik form), `alt` (opsional, maks 200), `caption` (opsional, maks 300). Tidak ada jawaban.
- Saat publish, `assetId` harus ada di `form_assets` dengan `form_id` yang sama.

#### `payment_info`

- Properti: `id`, `type`, `width`. Tidak ada konfigurasi konten di schema dan tidak ada jawaban.
- Konten blok diambil langsung dari pengaturan global `payment_settings` (rekening dan panduan pembayaran) sehingga perubahan pengaturan berlaku untuk semua form tanpa publish ulang. Menambah/memindahkan/menghapus blok ini bersifat kosmetik dan tidak mengubah jawaban atau revisi submission.
- Bukan field answerable: tidak boleh memiliki `key`, tidak pernah masuk jawaban/revisi/export/import, tidak dapat menjadi target `visibleWhen`, dan tidak dihitung sebagai field answerable saat publish (form tetap wajib memiliki minimal satu field answerable).
- Tampilan: kartu rekening (bank, cabang, mata uang, nomor rekening dengan tombol salin, nama pemilik) dan accordion **Panduan Pembayaran** bila panduan terisi. Di halaman publik (`/{slug}`, termasuk mode embed), blok disembunyikan bila tidak ada rekening dan panduan; di preview/builder ditampilkan placeholder. Bukti transfer tetap memakai field `file_upload` terpisah.

## 5. Conditional logic (`visibleWhen`)

Bentuk:

```json
{
    "logic": "all",
    "conditions": [
        { "fieldId": "fld_has_children", "operator": "eq", "value": "ya" }
    ]
}
```

Aturan schema:

- `logic`: `all` atau `any`.
- `conditions`: array 1–10 kondisi.
- `fieldId`: ID field answerable lain (bukan diri sendiri, bukan field presentasi).
- Tidak boleh ada siklus dependency (`A` merujuk `B` dan `B` merujuk `A`, atau siklus lebih panjang).
- Operator dan `value`:

| Operator                 | Value                                | Tipe field target yang boleh                  |
| ------------------------ | ------------------------------------ | --------------------------------------------- |
| `eq`, `neq`              | scalar string atau number            | semua answerable kecuali `file_upload`        |
| `in`, `not_in`           | array 1–20 string/number             | semua answerable kecuali `file_upload`        |
| `gt`, `gte`, `lt`, `lte` | number atau tanggal ISO              | `number`, `currency`, `stepper`, `date_parts` |
| `empty`, `not_empty`     | tidak ada (`value` dihilangkan/null) | semua answerable                              |

- Operator selain `empty`/`not_empty` tidak boleh dipakai untuk `file_upload`.
- Tipe `value` harus cocok dengan tipe field target: number untuk number/currency/stepper; string tanggal ISO valid untuk date_parts; string untuk tipe teks/pilihan/wilayah.

Semantik evaluasi (wajib sama di frontend dan backend):

1. Field tanpa `visibleWhen` selalu terlihat.
2. Jawaban kosong: `null`, string kosong setelah trim, atau array kosong. `empty` = true untuk nilai kosong; `not_empty` kebalikannya.
3. `eq`/`neq`: perbandingan ketat sesuai tipe (angka dibanding angka; string dibanding string). Nilai kosong dianggap tidak sama dengan nilai non-kosong.
4. `in`/`not_in`: keanggotaan ketat; nilai kosong → `in=false`, `not_in=true`.
5. `gt`/`gte`/`lt`/`lte`: angka dibanding angka; tanggal ISO dibanding leksikografis. Nilai kosong → false.
6. `all`: semua kondisi true (short-circuit). `any`: minimal satu true.
7. Evaluasi mengikuti urutan topologis dependency. Field yang tersembunyi dianggap bernilai kosong untuk kondisi field lain yang bergantung padanya.
8. Field tersembunyi tidak dirender, tidak divalidasi (termasuk `required`), dan tidak disimpan dalam jawaban final. Frontend boleh menyimpan nilainya sementara di state/draft agar muncul kembali bila kondisi berubah.

## 6. Bentuk jawaban (`answers`)

`answers` selalu objek JSON dengan key field ID answerable. Field presentasi tidak pernah masuk `answers`.

### 6.1 Jawaban final (submit dan revisi)

- Hanya berisi field answerable yang **terlihat** pada evaluasi final.
- Semua field terlihat disertakan; field kosong bernilai `null` untuk skalar dan `[]` untuk `file_upload`.
- Field tersembunyi tidak disertakan sama sekali.
- Nilai sudah dikanonikalisasi (trim, integer, ISO date, option value, kode wilayah, array file ID unik).
- Key yang bukan field answerable di schema ditolak dengan error `answers` (422). Field tersembunyi yang dikirim client diabaikan.

Contoh: lihat `docs/fixtures/answers.sample.json`.

### 6.2 Draft

- Objek JSON parsial; key harus ID field answerable di versi published saat ini; nilai boleh belum lengkap.
- Bentuk nilai dasar: string, integer, `null`, atau array string (untuk file). Tidak ada objek/boolean bersarang.
- Server tidak menegakkan `required`, format email/telepon, rentang angka, tanggal valid, opsi valid, conditional logic, atau relasi wilayah pada draft. Validasi itu baru ditegakkan saat submit final.
- Server tetap memeriksa: key field dikenal, tipe nilai dasar benar, dan ID file pada array adalah file milik user yang belum terikat submission.
- Draft **mengganti seluruh** `answers` sebelumnya (bukan patch). Frontend mengirim objek jawaban lengkap yang sedang dipegang.

### 6.3 Normalisasi saat submit final

1. Tolak key yang tidak dikenal.
2. Hitung visibilitas field secara topologis dari nilai mentah yang dikirim (setelah trim untuk string).
3. Untuk field terlihat: validasi required, tipe, konfigurasi, opsi, tanggal, rentang, wilayah induk-anak, dan file.
4. Untuk field tersembunyi: abaikan.
5. Kanonikalisasi: trim string; string kosong opsional → `null`; angka → integer; tanggal → `YYYY-MM-DD`; file → array ID unik; field terlihat kosong → `null`/`[]`.
6. Simpan sebagai `submission_revisions.answers`.

## 7. Validasi schema

### 7.1 Validasi saat simpan draft builder (`PUT builder`)

Cukup untuk mencegah struktur rusak, belum menuntut field lengkap:

- JSON valid, `schemaVersion=1`.
- `sections` array; tiap section punya `id` string unik berawalan `sec_`; `fields` array.
- Tiap field punya `id` unik berawalan `fld_` dan `type` valid; `width` integer 1–12.
- Field answerable punya `key` string (jika ada) dan `label` string (boleh kosong saat draft? **Tidak** — label wajib string, boleh string kosong saat save draft, tetapi publish menolak kosong). `required` boolean jika ada.
- `settings` objek jika ada.
- Error dikembalikan 422 dengan `errors.schema` berisi daftar pesan.

### 7.2 Validasi saat publish

Semua aturan §1–§5 wajib terpenuhi, ditambah:

- Minimal 1 section dan minimal 1 field answerable.
- Semua `id` section/field unik; semua `key` unik; label tidak kosong; key valid.
- `options` valid dan cukup; `validation` valid; `defaultValue` valid.
- `visibleWhen` valid, mereferensikan field yang ada, tanpa siklus.
- `region_select.dependsOn` valid sesuai level dan field induk berada sebelum/di atas field anak (urutan terbalik ditolak).
- `image.assetId` ada di `form_assets` milik form.
- `settings.header.assetId` (jika ada) ada di `form_assets` milik form.
- Semua warna hex valid; batas panjang teks terpenuhi.
- Error publish 422 `errors.schema` berupa array pesan; publish gagal tidak mengubah versi/status apa pun.

## 8. Migrasi draft saat ada versi published baru

Ketika user membuka `GET /{form}` (URL publik kanonik; URL lama `/forms/{form}` dan `/forms/{form}/fill` diarahkan 301 ke sini) dan draft-nya merujuk versi published lama:

1. Ambil schema versi published terbaru.
2. Untuk setiap key di `answers` draft lama: pertahankan hanya jika field ID ada di schema baru, bertipe answerable, dan tipe field sama dengan versi lama.
3. Nilai dipertahankan apa adanya (tetap draft, tidak divalidasi format); nilai yang bentuk dasarnya tidak cocok dengan tipe baru dibuang (`null`/hapus key).
4. Ganti `form_version_id` draft ke versi terbaru; simpan.
5. Kembalikan `upgradeNotice` ke frontend: `"Form telah diperbarui. Periksa kembali jawaban Anda sebelum mengirim."`
6. Field baru mulai kosong; field yang dihapus tidak ada di draft.

## 9. Format tampilan dan export

- `select`/`radio`: label opsi; fallback ke value jika label tidak ditemukan.
- `region_select`: nama wilayah dari tabel master; fallback kode.
- `file_upload`: daftar nama file asli dipisah `; `; kosong jika `[]`.
- `date_parts`: `YYYY-MM-DD`.
- `currency`: di Excel sebagai angka dengan format `Rp #,##0`; di CSV sebagai integer tanpa pemisah.
- `number`/`stepper`: angka.
- Nilai kosong: string kosong di CSV/Excel.
- Kolom export mengikuti urutan field answerable pada versi form; field presentasi tidak diekspor.
- Kolom field adalah **union semua versi published/archived** (versi terbaru dulu, key yang hanya ada di versi lama ditambahkan di belakang), sehingga submission lama tetap diekspor; kolom yang tidak ada di versi submission lama bernilai kosong. Field yang masih draft belum ikut.
- Judul kolom field memakai **label field** (bukan `key`). Jika ada beberapa field dengan label sama, kolom berikutnya diberi akhiran ` (2)`, ` (3)`, dst.
- Jika label field diubah pada versi baru dengan `key` yang sama, judul kolom memakai label terbaru dan nilai submission lama tetap berada di kolom yang sama.

## 10. Contoh skema field

```json
{
    "id": "fld_kota",
    "type": "region_select",
    "key": "kota_kabupaten",
    "label": "Kota/Kabupaten",
    "required": true,
    "width": 12,
    "level": "regency",
    "dependsOn": "fld_provinsi",
    "helpText": null,
    "placeholder": null,
    "visibleWhen": null
}
```

```json
{
    "id": "fld_nama_anak",
    "type": "text",
    "key": "nama_anak",
    "label": "Nama Anak",
    "required": true,
    "width": 12,
    "placeholder": "Nama lengkap anak",
    "helpText": null,
    "validation": { "minLength": 1, "maxLength": 150 },
    "visibleWhen": {
        "logic": "all",
        "conditions": [
            { "fieldId": "fld_bawa_anak", "operator": "eq", "value": "ya" }
        ]
    }
}
```
