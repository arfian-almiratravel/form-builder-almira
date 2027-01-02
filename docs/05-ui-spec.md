# 05 — Spesifikasi UI/UX

## 1. Bahasa visual

### 1.1 Area admin & CS (aplikasi)

- **Light mode saja** di MVP. Tidak ada dark theme.
- Font: **Instrument Sans** (bawaan starter kit), weight 400/500/600.
- Token utama di `resources/css/app.css` (dipetakan ke variabel shadcn):

| Token                     | Nilai     | Penggunaan                  |
| ------------------------- | --------- | --------------------------- |
| `--primary`               | `#0B3B60` | aksi utama, nav aktif, link |
| `--primary-foreground`    | `#FFFFFF` | teks di atas primary        |
| `--accent` / brand orange | `#E87722` | aksen terbatas, highlight   |
| `--background`            | `#F5F7FA` | latar halaman               |
| `--card`                  | `#FFFFFF` | surface card, tabel, panel  |
| `--foreground`            | `#13202B` | teks utama                  |
| `--muted-foreground`      | `#64748B` | teks sekunder               |
| `--border`                | `#E2E8F0` | border hairline             |
| `--destructive`           | `#B42318` | error, hapus                |
| `--success`               | `#15803D` | sukses, status aktif        |

- Radius: kontrol 8–10px, card 12–14px. Shadow tipis hanya untuk popover/dialog.
- Fokus keyboard: ring solid 2px `--primary` dengan offset; jangan dihapus tanpa pengganti.
- Tombol utama tinggi 36–40px; target klik minimal 36px.
- Hindari hex mentah berulang di komponen; gunakan token/varian shadcn.
- Nama produk di UI: **Form Builder Almira** (teks; tanpa logo resmi sampai aset diberikan).

### 1.2 Halaman form (renderer)

Halaman form internal harus terasa seperti form kertas yang bersih, bukan dashboard admin.

- Menggunakan token dari schema `settings.theme` yang dipasang sebagai CSS variable di-scope pada wrapper `.form-renderer`:
  `--form-primary`, `--form-button-text`, `--form-bg`, `--form-surface`, `--form-text`, `--form-footer-bg`.
- Layout satu kolom sempit di tengah: `max-width: 720px`; padding nyaman; latar `backgroundColor`.
- Header: logo/aset (jika ada) di atas kartu putih atau area header, judul besar, subjudul; rata tengah.
- Section: judul section 18–20px semibold, deskripsi muted, field tersusun dalam grid 12 kolom (di layar < 768px semua field lebar penuh).
- Label field di atas kontrol, 14px medium; help text 12–13px muted; error 13px destructive di bawah kontrol.
- Kontrol mengikuti shadcn/ui yang di-style ulang (tinggi ~40px, border, radius 6–8px).
- Tombol submit: lebar penuh kolom form, warna `primaryColor`, teks `buttonTextColor`, tinggi 44–48px, label dari `submitLabel`.
- Footer: bar penuh selebar viewport (atau lebar halaman) dengan `footer.backgroundColor` dan teks `footer.text` rata tengah; tidak tampil jika teks kosong. Footer selalu menempel di bagian paling bawah layar saat konten form pendek (sticky footer), dan mengikuti akhir konten saat konten panjang.
- Tidak memakai tema gelap otomatis.

## 2. Shell aplikasi

- Sidebar kiri (desktop) / Sheet (mobile):
    - Brand teks "Form Builder Almira".
    - Navigasi:
        - **Form** → `/forms` (semua user)
        - **Semua Submission** → `/submissions` (hanya jika `auth.can.viewSubmissions`); tampilkan badge angka `submissionUnrecordedCount` bila > 0 sebagai jumlah submission aktif berstatus **Belum Dicatat** (global)
        - **Import Data** → `/submissions/import` (hanya jika `auth.can.importSubmissions`); item aktif memakai pencocokan path terpanjang sehingga tidak bentrok dengan menu Semua Submission
        - **Kelola Form** → `/admin/forms` (hanya jika `auth.can.manageForms`)
        - **Kategori** → `/admin/categories` (hanya jika `auth.can.manageCategories`)
        - **Template** → `/admin/templates` (hanya jika `auth.can.manageTemplates`)
        - **Pengguna** → `/admin/users` (hanya jika `auth.can.manageUsers`)
        - **Role & Akses** → `/admin/roles` (hanya jika `auth.can.manageRoles`)
        - **Pembayaran** → `/admin/settings/payment` (hanya jika `auth.can.managePayment`)
        - **Sosial Media** → `/admin/settings/social-media` (hanya jika `auth.can.manageSocialMedia`)
        - **Riwayat Aktivitas** → `/admin/history` (hanya jika `auth.can.viewHistory`)
    - Item aktif ditandai jelas (background/aksen).
- Topbar: breadcrumb/judul halaman, menu pengguna (nama, email, role; tautan Settings profil/password; Logout).
- Konten halaman memakai `PageHeader` (judul, deskripsi, actions), `Card`, `Button`, `Badge`, `Table`, `Dialog`, `Sheet`, `DropdownMenu`, `Tabs`, `Accordion`, `Select`, `Combobox` (Popover + Command), `Input`, `Textarea`, `RadioGroup`, `Checkbox`, `Switch`, `Progress`, `Alert`, `Skeleton`, `Sonner` toast, `EmptyState`.
- Flash message dari server ditampilkan sebagai toast: `flash.success` (success), `flash.error` (destructive), `flash.info` (default).

## 3. Halaman

### 3.1 Login, undangan & settings akun (starter kit, disesuaikan)

- Halaman login bersih dengan brand; tanpa tautan registrasi. Menampilkan `flash.success` (mis. setelah membuat password dari undangan) dan `flash.error` (mis. akun nonaktif) secara jelas.
- Halaman publik `/invitation/{token}` (`auth/accept-invitation`): jika token valid menampilkan nama/email/role, form password + konfirmasi password (min 8 karakter), tombol buat password; jika token tidak valid/kedaluwarsa/terpakai menampilkan alert aman dan tautan ke login.
- Settings: profil (nama, email), **Keamanan** (`/settings/security`) berisi panel Autentikasi Dua Langkah (2FA) dan ubah password. Hapus bagian hapus akun; appearance dihapus/tidak ditautkan.
- Halaman tantangan 2FA (`/two-factor/challenge`, `auth/two-factor-challenge`): kartu metode aktif (Google Authenticator atau OTP Email + email ter-mask), input kode 6 digit atau recovery code (`XXXXX-XXXXX`), tombol **Verifikasi & Masuk**, tombol **Kirim ulang kode** dengan hitung mundur cooldown untuk metode email, serta tautan kembali ke login. Menampilkan `flash.error`/`flash.success` dan error validasi `code`.
- Panel 2FA di halaman Keamanan: badge Aktif/Belum aktif, alert wajib untuk role Admin/Manager yang belum aktif, ringkasan metode aktif + jumlah recovery code tersisa, tombol **Aktifkan 2FA** / **Ganti Metode**, **Buat Ulang Kode Pemulihan**, dan **Nonaktifkan 2FA** (hanya role opsional). Dialog aktivasi/ganti metode menampilkan pilihan Google Authenticator (QR code SVG + secret manual, lalu input kode 6 digit) atau OTP Email (kode dikirim ke email ter-mask, input kode, kirim ulang dengan cooldown); saat 2FA sudah aktif, ganti metode meminta password saat ini + kode metode aktif. Dialog verifikasi untuk nonaktifkan/buat ulang meminta password saat ini + kode aktif/recovery code (metode email menyediakan tombol kirim kode ke email). Setelah aktivasi/ganti/regenerasi berhasil, dialog **Kode Pemulihan 2FA** menampilkan 8 kode sekali saja dengan tombol Salin Semua dan konfirmasi "Saya Sudah Menyimpan".

### 3.2 `/forms` — Daftar form (CS & Admin)

- `PageHeader`: "Form" + deskripsi singkat.
- Daftar kartu atau tabel form published: nama, deskripsi singkat, badge versi (`vN`), badge "Draft tersimpan" + waktu jika user punya draft.
- Aksi utama: "Isi Form" atau "Lanjutkan Draft", tombol **Salin Link** yang menyalin URL publik kanonik `/{slug}` (absolut berdasarkan origin aplikasi) ke clipboard dengan notifikasi sukses/gagal, serta tautan "Respons" bila punya akses submission.
- Empty state: "Belum ada form yang dipublikasikan."
- Loading skeleton saat navigasi.

### 3.3 `/{form}` — Isi form

- URL publik kanonik root-level `/{slug}` (contoh `https://daftar.almiratravel.co.id/lamaran-kerja`), sama untuk tamu maupun user login; URL lama `/forms/{slug}` dan `/forms/{slug}/fill` diarahkan 301 ke `/{slug}` dengan query string dipertahankan. Halaman publik (tanpa login) untuk jamaah maupun CS; layout publik tanpa sidebar dan tanpa link ke daftar form internal. `noindex, nofollow`.
- Render `FormRenderer` mode `fill` dari schema published + draft (draft server hanya untuk user login). Tidak ada field metadata otomatis; Admin/CS membuat field identitas seperti biasa di builder. Dropdown wilayah memakai `GET /regions/{level}` yang dapat diakses publik (read-only) sehingga field wilayah tetap berfungsi tanpa login.
- Honeypot anti-bot tersembunyi disertakan di form. Untuk tamu, jawaban + `guest_token` disimpan otomatis di `localStorage` (tanpa draft server). User login tetap memakai autosave draft server + backup `localStorage`. Tidak ada tombol Simpan Draft manual di halaman pengisian.
- File upload tamu mengirim `guest_token` ke `POST /files` dan memakai signed URL untuk preview/download.
- Banner `upgradeNotice` (Alert info) bila draft dimigrasikan ke versi baru.
- Bagian atas: header form (logo, judul, subjudul).
- Field conditional dirender hanya saat terlihat; perubahan nilai yang memengaruhi kondisi langsung memperbarui visibilitas.
- Region select: memilih induk mereset anak & cucu yang sudah terisi; daftar anak diambil dari `GET /regions/{level}?parent_code=...`; pencarian untuk level dengan daftar panjang (Combobox).
- File upload: tombol "Upload Gambar"/"Upload File", menampilkan nama file, ukuran, tombol preview/download, hapus dari jawaban; batas 4 MB dan `accept` ditampilkan; upload langsung ke `POST /files`; tampilkan progress dan error.
- Action bar bawah (sticky di mobile, normal di desktop): hanya tombol **Kirim** (primary; mengikuti tema form). Tidak ada tombol Simpan Draft manual dan tidak ada keterangan "Tersimpan otomatis <waktu>" di tampilan.
- Autosave: perubahan dikirim otomatis (debounce) ke `PUT /forms/{form}/draft` untuk user login dan ke `localStorage` untuk semua pengguna tanpa reload state form; status sementara hanya tampil saat menunggu/menyimpan atau gagal (mis. "Menyimpan draft...", "Gagal menyimpan draft: ..."); error validasi ditampilkan di field/alert.
- Kirim: validasi client (Zod + conditional) → jika valid buka **Dialog konfirmasi** ("Kirim jawaban final? Setelah dikirim, perubahan berikutnya akan tercatat sebagai revisi."); kirim `POST /forms/{form}/submit` dengan `{answers, idempotency_key}`. Tombol disabled selama processing. Jika server mengembalikan error validasi, petakan ke field dan scroll ke error pertama.
- Unsaved changes: peringatan sebelum meninggalkan halaman (beforeunload dan/atau Inertia confirm) bila ada perubahan belum disimpan.
- Setelah sukses: user login diarahkan ke detail submission; tamu diarahkan ke `/{slug}?submitted=1` yang menampilkan halaman sukses (pesan sukses form).
- **Informasi Pembayaran global (blok presentasi `payment_info`)**: menampilkan blok berjudul **Informasi Pembayaran** berisi kartu rekening dari pengaturan global (bank + cabang + mata uang, nomor rekening font mono dengan tombol **Salin** yang berubah **Tersalin** dan menampilkan pesan gagal salin bila Clipboard API tidak tersedia, serta `a.n.` nama pemilik) dan accordion **Panduan Pembayaran** yang dapat dibuka-tutup bila panduan terisi. Bila tidak ada rekening dan panduan, blok tidak dirender di halaman publik (termasuk embed); di preview/builder ditampilkan placeholder "Belum ada rekening atau panduan pembayaran...". Pengaturan dikelola global di `/admin/settings/payment` dan berlaku langsung tanpa publish ulang.
- **Sosial media global (menyatu di footer form)**: ikon platform sosial media yang URL-nya terisi (urutan Instagram, TikTok, Facebook, YouTube, LinkedIn) tampil di sisi kanan footer form yang sama dengan teks footer form (mis. `PT. Almira Berkah Abadi`), memakai layout grid 3 kolom sehingga teks footer tetap berada di tengah dan ikon di pojok kanan (bertumpuk rapi di mobile), latar warna footer form, dan warna teks/ikon kontras terhadap latar footer. Bila teks footer kosong tetapi ada URL aktif, footer tetap dirender dengan ikon di kanan. Ikon berupa tautan bulat dengan `aria-label` nama platform, terbuka di tab baru (`target="_blank"`, `rel="noopener noreferrer"`). Pada layar sukses setelah submit (standalone) tampil bar footer form yang sama (teks footer form di tengah, ikon di pojok kanan) di bagian bawah kartu sukses. Bila semua URL kosong, ikon/bar sosial media tidak dirender dan footer form tetap tampil seperti biasa. Di mode embed (`?embed=1`) ikon/bar sosial media tidak pernah dirender. Pengaturan dikelola global di `/admin/settings/social-media` dan berlaku langsung tanpa publish ulang.
- **Pengalihan tombol Kirim (opsional per form)**: jika `settings.submitRedirectEnabled=true` dan `submitRedirectUrl` adalah URL `https://` valid (diatur Admin, mis. link WhatsApp `https://wa.me/628...?text=...`), setelah submit sukses frontend membuka link di tab baru untuk semua pengisi (tamu maupun user login; di mode embed juga tab baru karena iframe tidak boleh diarahkan ke domain eksternal). Tab asal tetap menampilkan halaman sukses/detail submission; halaman sukses standalone/embed menampilkan tombol cadangan **Buka Tautan** bila tab baru tidak terbuka. Validasi/simpan submission, GTM, dan Meta Pixel tetap berjalan seperti biasa; reload halaman sukses tidak membuka tab baru lagi.
- **Google Tag Manager (opsional, khusus tamu)**: jika integrasi GTM form aktif, snippet resmi GTM dimuat server-side di `<head>` dan `<noscript>` awal `<body>` hanya untuk pengunjung tamu. Halaman normal mengirim event `Almira.FormPageView` sekali ke `dataLayer`; halaman sukses `?submitted=1` tidak mengirim page view tetapi mengirim `Almira.FormSubmitted` sekali jika sebelumnya submit tamu baru berhasil. User login tidak memuat GTM/event. Payload event hanya metadata form dan `event_id`, tanpa jawaban/PII.
- **Meta Pixel (opsional, khusus tamu)**: jika integrasi Meta Pixel form aktif, base code resmi Meta Pixel (`connect.facebook.net/en_US/fbevents.js`) dimuat server-side di `<head>` dengan `fbq('init', PIXEL_ID)` saja hanya untuk pengunjung tamu. Halaman normal mengirim `PageView` sekali (plus `<noscript>` image PageView); halaman sukses `?submitted=1` tidak mengirim PageView maupun `<noscript>` image tetapi tetap memuat base code untuk mengirim event submit sekali dengan `eventID` bila sebelumnya submit tamu baru berhasil. Event submit mengikuti dropdown per form: custom `Almira.FormSubmitted` via `fbq('trackCustom', ...)` (default/backward compatible) atau salah satu event standar Meta via `fbq('track', ...)` (Opsi B: semua event standar di daftar LandingPress kecuali `PageView`; Admin bertanggung jawab memilih event yang sesuai aksi nyata form). User login tidak memuat snippet/event. Payload hanya `form_id`, `form_slug`, `form_name` (tanpa jawaban/PII). GTM dan Meta Pixel boleh dimuat bersamaan.
- **Mode embed (`?embed=1`)**: untuk form `published`, halaman publik `/{slug}?embed=1` dapat ditampilkan di dalam iframe landing page WordPress pada `*.almiratravel.co.id` atau domain allowlist `umrohalmiratravel.com` / `*.umrohalmiratravel.com` (CSP `frame-ancestors 'self' https://almiratravel.co.id https://*.almiratravel.co.id https://umrohalmiratravel.com https://*.umrohalmiratravel.com`). Snippet Embed lama yang masih menunjuk `/forms/{slug}?embed=1` tetap berfungsi karena redirect 301 mempertahankan query string. Mode embed selalu diperlakukan sebagai tamu (mengabaikan sesi login), tanpa header "Form Builder Almira"/"Formulir Online", tanpa draft server, dan **tidak memuat GTM/Meta Pixel form**. Tinggi konten dikirim ke halaman induk lewat `postMessage` (`resize`) dan tombol konfirmasi kirim tampil inline di action bar (bukan modal fixed). Submit dan upload file mode embed memakai endpoint stateless (`POST /embed/forms/{slug}/submit`, `POST /embed/files`) tanpa cookie sesi/CSRF sehingga tetap berjalan di iframe lintas domain yang memblokir cookie pihak ketiga; frontend menampilkan halaman sukses di dalam iframe, memperbarui URL ke `/{slug}?submitted=1&embed=1`, dan mengirim `postMessage` `Almira.FormSubmitted` (`event_id`, `form_id`, `form_slug`, `form_name`, plus `meta_event`/`meta_custom` dari pilihan event submit form) sekali setelah submit tamu baru berhasil; snippet embed di landing page mengatur tinggi (dengan guard `try/catch` saat iframe belum siap), push `dataLayer` WordPress dengan event `Almira.FormSubmitted` (plus `meta_event` untuk GTM), lalu memanggil Meta Pixel landing page via `fbq('trackCustom', meta_event, {...}, {eventID})` atau `fbq('track', meta_event, {...}, {eventID})` sesuai pilihan event. Reload halaman sukses, validasi gagal, dan retry idempotent tidak mengirim event.

### 3.4 `/submissions` - Daftar submission

- `PageHeader` memiliki tombol **Import Data** (tautan `/submissions/import`) hanya bila `auth.can.importSubmissions`; tombol Export tetap tampil bila `auth.can.exportSubmissions`.
- Filter bar: Form (Select, wajib untuk export), CS (Select), Dari/Tanggal (date input), Sampai (date input), Status (khusus Admin: Aktif / Terhapus / Semua), tombol Terapkan/Reset. Filter disimpan di query string.
- **Bar chart "Submission per Form"** (single series/bar chart biasa): batang vertikal jumlah submission per form, mengikuti filter aktif dan dihitung dari seluruh data terfilter (bukan hanya halaman tabel). Jika filter tanggal kosong, periode default 30 hari terakhir (Asia/Jakarta) dengan badge "Default 30 hari"; jika filter tanggal diisi, periode mengikuti filter. Menampilkan total submission pada periode dan empty state "Belum ada submission pada periode ini."
- Tombol **Export Excel** dan **Export CSV** (semua user). Keduanya disabled dengan tooltip "Pilih form terlebih dahulu" sampai filter Form dipilih. Klik membuka `GET /submissions/export` dengan query filter aktif + format di tab/jendela baru (`window.location`).
- Tabel: ID (+ chip **"Belum Dicatat"** atau **"Sudah Dicatat"** sesuai `is_recorded`), Form (nama + versi), Pengisi, Waktu Submit, Revisi (mis. `Rev 2`), Terakhir Diedit (nama + waktu atau "—"), Aksi:
    - "Lihat" → detail (membuka detail tidak mengubah status pencatatan; status diubah manual lewat dropdown di detail).
    - "Edit" → halaman edit (tidak tampil untuk baris terhapus; edit tidak mengubah status pencatatan).
    - Admin pada baris terhapus: "Pulihkan".
    - Admin pada baris aktif: "Hapus" dengan dialog konfirmasi (menyebut soft delete).
- Halaman respons per form (`/forms/{form}/submissions`) juga menampilkan chip **"Belum Dicatat"** / **"Sudah Dicatat"** pada kolom Waktu Submit dengan status global yang sama.
- Pagination server-side 20 baris. Empty state sesuai filter. Error filter ditampilkan di field terkait.
- Semua CS melihat baris yang sama; jangan menyembunyikan kolom CS.

### 3.4a `/submissions/import`, `/submissions/import/{id}/mapping`, `/submissions/import/{id}` - Import Data (permission `submissions.import`)

- **Halaman daftar/upload (`submissions/import/index`)**: `PageHeader` "Import Data" + (bila punya `viewSubmissions`) tombol ke Semua Submission. Alert ketentuan import (status Sudah Dicatat, pengisi Publik, info pengiriman null, attachment lama tidak diunduh, validasi longgar, dedup ID lama/hash). Form unggah: pilih form published (opsi menampilkan versi + revisi), input file CSV/TXT/XLSX maks 10 MB, tombol **Unggah & Lanjutkan Mapping** dengan status processing dan error validasi `form_id`/`file`. Tabel riwayat import (DataTable): file + ukuran/ekstensi, form + versi/revisi, format sumber (`Kolom Standar`/`Pasangan Nama–Nilai`), badge status (Menunggu Mapping/Dijadwalkan/Diproses/Selesai/Selesai dengan Error/Gagal), ringkasan baris (diproses/total, berhasil/dilewati/gagal), waktu + pengunggah, aksi **Petakan Kolom** (status uploaded) atau **Lihat Detail**; pagination 20. Empty state bila belum ada riwayat.
- **Halaman mapping (`submissions/import/mapping`)**: ringkasan file/form/versi published/format/jumlah baris; Alert petunjuk mapping; Alert error validasi `mapping` (daftar pesan). Daftar seluruh kolom sumber (metadata/pasangan/kolom) dengan badge jenis, contoh nilai terisi pertama (line-clamp), dropdown target berisi `— Lewati kolom —`, grup **Kolom khusus** (`ID Submission Lama`, `Tanggal Submit Lama`), dan grup **Field form** (label + tipe; field `file_upload` tidak tersedia). Memilih target yang sudah dipakai kolom lain otomatis memindahkan kolom lama ke lewati. Ringkasan jumlah kolom dipetakan/dilewati. Tombol **Mulai Import** nonaktif bila belum ada kolom yang dipetakan ke field form. Tabel pratinjau 5 baris pertama horizontally scrollable (semua kolom sumber, nilai multiline line-clamp). Tombol Kembali/Batal ke daftar import.
- **Halaman detail (`submissions/import/show`)**: ringkasan status, form/versi, file, waktu unggah/proses; progress bar dan counter Berhasil/Duplikat Dilewati/Baris Gagal/Total; tombol **Muat Ulang Progres**; alert sesuai status: menunggu mapping (dengan tombol Petakan Kolom), dijadwalkan/diproses (polling parsial tiap 2 detik tanpa menghentikan scroll), selesai, selesai dengan error, atau gagal (`error_message`). Daftar **Mapping Kolom Tersimpan** (sumber -> target; status uploaded tanpa mapping menampilkan tombol Petakan Kolom). Bila ada baris gagal: daftar **Baris Gagal** per halaman 20 berisi badge nomor baris + pesan `field: message` (tanpa nilai mentah sensitif) dan navigasi halaman. Tombol ke Semua Submission terfilter form (`/submissions?form_id=...`) hanya bila `auth.can.viewSubmissions`.

### 3.5 `/submissions/{submission}` - Detail submission

- Header: judul `Submission #ID` dengan dropdown status pencatatan (**Belum Dicatat** / **Sudah Dicatat**) di samping judul, nama form + versi, badge status (Aktif/Terhapus), tombol Edit; Admin: Hapus atau Pulihkan. Perubahan dropdown langsung disimpan via `PATCH /submissions/{id}/recording` dan menampilkan toast sukses/gagal.
- Metadata: pengisi (nama user pembuat atau "Publik" untuk tamu), waktu submit, revisi aktif, terakhir diedit oleh/waktu, status pencatatan (bila Sudah Dicatat tampilkan badge hijau + pelaku dan waktu WIB; data baseline tanpa pelaku ditandai "Data awal").
- Card **Info Pengiriman** (terlihat oleh semua user dengan akses detail submission; data lama `null` ditampilkan "Tidak tersedia"): **Tanggal** (`submitted_at` WIB), **IP** (`submitter_ip`, monospace), **page_url** (`submitter_page_url`, wrap), **user agent** (`submitter_user_agent`, wrap). Tidak ada tombol aksi di card ini; IP/UA/URL tidak ditampilkan di daftar/export dan tidak masuk metadata riwayat aktivitas.
- Jika terhapus (Admin): Alert bahwa submission ada di sampah dan tombol Pulihkan.
- Jawaban: dikelompokkan per section sesuai schema versi submission, urutan field asli, label + nilai terformat. Field presentasi tidak ditampilkan sebagai jawaban. Jika schema berubah label? gunakan schema versi submission. Field `region_select` menampilkan nama wilayah dari `regionNames` (kode wilayah sebagai teks sekunder kecil); bila nama tidak ditemukan, tampilkan kode + `(kode wilayah)`.
- File: daftar nama file + ukuran + tombol Lihat/Unduh via URL dari props.
- Riwayat Revisi (card/timeline, terbaru di atas): nomor revisi, pelaku, waktu, alasan (jika ada), daftar perubahan `label: sebelum → sesudah`; revisi 1 ditandai "Pengiriman awal"; timeline kosong perubahan ditulis "Tidak ada perubahan nilai" (jika memungkinkan; backend hanya membuat revisi saat ada perubahan? Tidak wajib-revisi tanpa perubahan nilai tetap sah).
- Jika `auth.can.viewHistory`, tampil card **Riwayat Aktivitas** berisi timeline aktivitas internal submission (pelaku, aksi, waktu WIB, ringkasan). Tidak tampil untuk role tanpa permission atau di form publik.
- Semua user login dengan akses submission dapat melihat halaman ini dan mengubah status pencatatan (Belum Dicatat/Sudah Dicatat). Status bersifat global untuk semua user; melihat detail tidak otomatis mengubah status.

### 3.6 `/submissions/{submission}/edit` — Edit submission

- Banner: "Mengubah Submission #ID. Perubahan disimpan sebagai revisi baru dan tidak mengirim email."
- Render `FormRenderer` mode `edit` dengan schema versi submission + jawaban revisi aktif.
- Upload file baru memakai `POST /files` dengan `submission_id`; file lama tetap dapat dipertahankan/dihapus dari jawaban.
- Textarea opsional "Alasan perubahan (opsional)" maks 500 karakter.
- Tombol "Simpan Perubahan" + "Batal". Processing state disabled. Edit tidak mengubah status pencatatan.
- Kirim `PUT /submissions/{submission}` dengan `{answers, base_revision_no, change_reason}`.
- Konflik revisi (`errors.base_revision_no`): tampilkan Alert destructive yang menonjol dengan tombol "Muat Ulang Data Terbaru" (reload halaman); jangan menimpa diam-diam.
- Sukses → detail submission, toast sukses.

### 3.7 `/admin/forms` — Kelola form (Admin)

- Header + tombol "Buat Form". Dialog berisi pilihan **Template** ("Form Kosong" atau template tersimpan), **Kategori** (kategori aktif), dan **Nama form**; jika template dipilih tampilkan keterangan bahwa bagian/field/pengaturan/aset disalin dan judul header diganti nama form baru. Dialog juga menampilkan pilihan **Buat Form dari Import** (tautan `/admin/forms/import`) untuk menyusun field form baru dari file CSV/XLSX lama.
- **Wizard Buat Form dari Import**:
    - Langkah 1 (`/admin/forms/import`): `PageHeader` + Alert cara kerja; form upload satu file CSV/TXT/XLSX (maks 10 MB) dengan tombol **Analisis File & Lanjut** (loading/error `file`); tombol kembali ke Kelola Form.
    - Langkah 2 (`/admin/forms/import/{token}`): `PageHeader` konfirmasi field + tombol **Unggah File Lain**; ringkasan file (nama, format `Kolom Standar`/`Pasangan Nama–Nilai`, jumlah baris); form **Nama form** (prefill dari nama file) dan **Kategori** (kategori aktif, default Umum; Alert jika tidak ada kategori aktif dan tombol aksi nonaktif); Alert petunjuk + Alert error umum (`fields`, `wizard`). Daftar **Kolom Metadata Dikecualikan** (badge `label → Tanggal Submit Lama/ID Submission Lama/Diabaikan`). Daftar field bernomor: checkbox sertakan (default aktif), badge jenis sumber, label sumber, contoh nilai, tombol naik/turun urutan, input **Label field** (maks 200), dropdown **Tipe field** (hanya tipe sederhana yang tersedia dari backend), checkbox **Wajib diisi** (default nonaktif); field tidak dicentang tetap tampil redup dengan badge "Tidak dibuat". Pratinjau 5 baris data dalam elemen `<details>`. Ringkasan jumlah field dipilih. Tombol **Simpan sebagai Draft** (selalu tersedia untuk `forms.manage`) dan **Simpan, Publish & Lanjut Import** (hanya jika `auth.can.publishForms` dan `auth.can.importSubmissions`; jika tidak, tampil Alert penjelasan dan hanya tombol draft). Error validasi ditampilkan per field/umum; saat sukses draft redirect ke builder, saat publish+import redirect ke halaman mapping import dengan mapping terisi otomatis.
- Tabel/kartu: nama, kategori, status badge (`Draft`/`Published`/`Archived`), versi published, jumlah submission, terakhir diperbarui, aksi: "Respons", **"Salin Link"** (hanya form `published`; menyalin URL publik `/{slug}` ke clipboard dengan toast), **"Embed"** (hanya form `published`; membuka dialog kode embed), "Buka Builder" (atau "Lihat" jika archived), "Jadikan Template", "Spreadsheet" (membuka pengaturan integrasi Google Sheets), "Google Tag Manager" (membuka pengaturan integrasi GTM), "Meta Pixel" (membuka pengaturan integrasi Meta Pixel), "Telegram" (membuka pengaturan notifikasi Telegram), **"n8n"** (membuka pengaturan webhook n8n; hanya `auth.can.manageN8n`), "Arsipkan" (konfirmasi; untuk form published/draft) – aksi arsip tidak wajib untuk archived, dan **"Hapus Permanen"** (tersedia untuk **semua form** status apa pun, termasuk yang memiliki submission/responden; membuka ConfirmDialog “Hapus permanen form?” berisi penjelasan bahwa seluruh versi, draft, aset, file draft, seluruh submission/responden beserta revisi & file, integrasi, dan file import akan terhapus permanen serta tidak dapat dibatalkan; peringatan tambahan bila form memiliki submission aktif; input konfirmasi nama form dan tombol aktif hanya jika nama sama persis; saat diproses tombol berubah “Menghapus…” dan dialog tidak dapat ditutup).
- Aksi **Embed** membuka dialog berisi kode `<iframe src="{origin}/{slug}?embed=1">` + script listener (auto-height via `postMessage` `resize`; mengirim URL halaman induk `page-url` saat diminta/dimuat untuk `submitter_page_url`; push `Almira.FormSubmitted` ke `dataLayer` WordPress untuk GTM; memanggil `fbq('trackCustom', meta_event, {...}, {eventID})` atau `fbq('track', meta_event, {...}, {eventID})` sesuai event submit form yang dibawa `meta_event`/`meta_custom`), tombol **Salin Kode Embed**, dan panduan singkat WordPress (tempel di Custom HTML block; GTM/Meta Pixel landing page; consent diatur WordPress; hanya dapat di-embed dari `https://almiratravel.co.id`, `https://*.almiratravel.co.id`, `https://umrohalmiratravel.com`, dan `https://*.umrohalmiratravel.com`; domain di luar allowlist ditolak CSP). Mode embed tidak memuat GTM/Meta Pixel form sehingga tidak ada PageView ganda di iframe.
- Aksi "Jadikan Template" membuka dialog nama template (prefill nama form, wajib, unik, maks 150) + deskripsi opsional (maks 500); menyimpan draft kerja terbaru form sebagai snapshot template lalu redirect ke `/admin/templates`.
- Form baru → redirect builder.
- Aksi per baris mengikuti permission: "Respons" hanya `auth.can.viewSubmissions`, "Jadikan Template" hanya `auth.can.manageTemplates`, "Spreadsheet" hanya `auth.can.manageGoogleSheets`, "Google Tag Manager" hanya `auth.can.manageGoogleTagManager`, "Meta Pixel" hanya `auth.can.manageMetaPixel`, "Telegram" hanya `auth.can.manageTelegram`, "Arsipkan" hanya `auth.can.publishForms`, "Hapus Permanen" hanya `auth.can.manageForms` untuk semua form (status apa pun, boleh memiliki submission); pilihan Template di dialog Buat Form hanya tampil jika `auth.can.manageTemplates`. Tombol "Salin Link" dan "Embed" hanya tampil untuk form `published` (semua pengguna yang dapat membuka Kelola Form). Jika `auth.can.manageTelegram`, header Kelola Form juga menampilkan tombol **Bot Telegram** menuju `/admin/integrations/telegram`.

### 3.8 `/admin/forms/{form}/builder` — Builder

Layout 3 panel (desktop):

1. **Topbar**: tombol kembali, nama form, badge versi draft (`Draft vN`), status publikasi, tombol **Riwayat** (hanya jika `auth.can.viewHistory`; membuka Sheet timeline aktivitas form), **Simpan Draft**, **Preview**, **Publish** (primary; konfirmasi; hanya tampil jika `auth.can.publishForms`).
2. **Panel kiri — Palette** (lebar ~260px, scroll): field dikelompokkan:
    - Input: Teks, Teks Panjang, Email, Telepon, Angka, Currency (Rp), Counter, Tanggal (datepicker kalender)
    - Pilihan: Dropdown, Radio
    - Wilayah: Provinsi, Kabupaten/Kota, Kecamatan, Desa. Menambah field wilayah apa pun dari palette (klik/drag) otomatis membuat satu rantai lengkap Provinsi → Kabupaten/Kota → Kecamatan → Desa berurutan di posisi field dan saling tertaut; field yang ditambahkan menjadi field terpilih, dan setiap penambahan membuat blok rantai baru (cocok untuk dua alamat). Label field hasil pembuatan otomatis tetap dapat diubah manual.
    - File: Upload File/Gambar
    - Presentasi: Judul, Paragraf, Gambar, Informasi Pembayaran
      Setiap item dapat diklik (tambah ke section aktif/terakhir) atau di-drag ke canvas. Item **Informasi Pembayaran** menambahkan blok `payment_info` (lebar 12) yang kontennya diambil dari pengaturan global; kartu canvas menampilkan label "Informasi Pembayaran".
3. **Panel tengah — Canvas** (scroll): daftar section card; header section menampilkan judul/deskripsi, drag handle section, tombol tambah field/section. Di dalamnya grid 12 kolom berisi field card dengan lebar sesuai `width`.
    - Field card: ikon tipe, label (atau teks ringkas untuk blok presentasi), badge "Wajib", badge lebar (`6/12`), indikator "Logika" jika `visibleWhen` ada, tombol duplikat, hapus, drag handle. Klik memilih field.
    - Drag & drop dengan dnd-kit: PointerSensor (activation distance ≥ 6px) + KeyboardSensor; drag handle khusus; DragOverlay; field dapat diurutkan dalam section dan dipindah antar-section; section dapat diurutkan. Sediakan aksi keyboard/menu naik-turun sebagai fallback.
    - Duplikat field membuat ID baru dan membersihkan referensi `dependsOn`/`visibleWhen` yang menunjuk diri sendiri; key disarankan unik (mis. suffix `_copy`).
    - Hapus field: dialog konfirmasi; jika field direferensikan kondisi field lain, tampilkan peringatan bahwa kondisi terkait akan dihapus/dibersihkan atau harus diperbaiki sebelum publish. Jangan biarkan referensi menggantung setelah publish. Untuk field wilayah, menghapus field induk otomatis mengarahkan field anak ke kandidat induk lain yang sesuai di atasnya; jika tidak ada, `dependsOn` dikosongkan dan muncul peringatan.
    - Urutan wilayah: menambah field wilayah otomatis berurutan; memindahkan field/section manual yang membuat field induk berada di bawah field anak memunculkan peringatan urutan terbalik di builder dan publish ditolak sampai diperbaiki.
4. **Panel kanan — Inspector** (lebar ~340px, scroll): tab atas **Field** dan **Form**.
    - Tab Field (aktif saat field dipilih; jika belum ada, empty state "Pilih field untuk mengatur properti"):
        - Field answerable: Umum (label, placeholder, help text, required, lebar 1-12), Validasi (sesuai tipe: min/max length, min/max number/currency/stepper, min/max date, options editor untuk select/radio, layout radio 1-3 kolom, konfigurasi region level + dependsOn, file multiple/maxFiles/accept), Logika (`visibleWhen`: toggle aktif, logic all/any, daftar kondisi field+operator+value, validasi referensi). Key internal field tidak ditampilkan/diedit di UI; dibuat/dinormalisasi otomatis dari label atau tipe field. Untuk field wilayah, Inspector menampilkan ringkasan read-only Level dan Induk; kontrol ubah Level Wilayah dan Field Induk disembunyikan di bagian **Pengaturan lanjutan** yang tertutup secara default. Jika dibuka, Field Induk dapat diubah manual (kandidat di bawah field ditandai) dan mengubah Level Wilayah otomatis mengarahkan ulang Field Induk ke kandidat sesuai di atasnya.
        - Blok presentasi: teks/level, asset gambar (pilih dari `assets` atau upload baru), alt, caption, lebar. Untuk `payment_info`, Inspector hanya menampilkan catatan informasi bahwa konten berasal dari menu **Pembayaran** (bukan pertanyaan, tidak tersimpan dalam jawaban) dan kontrol lebar; tidak ada input konten di schema.
    - Tab Form: Pengaturan form:
        - Header: upload/pilih logo, judul, subjudul.
        - Tema: 5 warna hex (color picker + input hex), footer teks + warna, tombol submit label, pesan sukses.
        - Tombol & pesan: toggle **Arahkan tombol Kirim ke link** (default nonaktif) + input **URL pengalihan** (`https://`, maks 2048, contoh `https://wa.me/628123456789?text=Halo%20saya`) yang tampil saat toggle aktif; validasi client menandai URL kosong/tidak valid sebelum publish dan server menolak saat publish.
        - Ringkasan schema/issues (opsional) atau tombol validasi.
    - Section yang dipilih dapat diedit judul/deskripsinya di inspector (tab Field berganti menjadi Section) atau inline; hapus section hanya jika kosong atau konfirmasi memindahkan/menghapus field.
5. **State & aksi**:
    - State schema lokal; perubahan menandai "Belum disimpan".
    - Simpan Draft: `PUT` JSON dengan `{version_id, schema}`; tombol disabled saat request; sukses update `version` lokal (termasuk `updated_at`) dan toast; error 422 `errors.schema` ditampilkan sebagai daftar error di banner/dialog.
    - Preview: jika ada perubahan belum disimpan, arahkan pengguna menyimpan dulu (tombol simpan atau konfirmasi); preview membuka halaman preview di tab baru/route Inertia. Kontrak preview memakai draft tersimpan.
    - Publish: dialog konfirmasi yang menjelaskan form akan tersedia untuk CS; kirim `POST publish`; jika 422 `errors.schema`, tampilkan daftar error dan jangan ubah state; jika sukses, update state ke `published_version` + `working_draft` baru (versi draft naik) dan toast sukses. Form archived: semua aksi edit/simpan/publish disabled dengan banner.
    - Responsif: desktop-first; di bawah 1100px panel kiri/kanan dapat menjadi Sheet/Drawer; di bawah 768px tampilkan peringatan bahwa builder nyaman digunakan di desktop namun tetap dapat menggulir/menambah field.

### 3.9 `/admin/forms/{form}/preview` — Preview

- Banner "Mode Preview — data tidak disimpan".
- Render `FormRenderer` mode `preview` dengan schema draft, aset dari props, dan `paymentInfo` global. Field file upload ditampilkan disabled dengan keterangan. Blok `payment_info` menampilkan placeholder bila rekening dan panduan kosong.
- Tombol submit tidak mengirim apa pun (nonaktif atau menampilkan toast "Preview tidak mengirim data").
- Kembali ke builder.

### 3.10 `/admin/templates` — Template form (Admin)

- Header "Template Form" + deskripsi + tombol "Kelola Form"; Alert cara kerja template (snapshot draft kerja terbaru, salin aset, ganti judul header, ubah isi lewat buat form dari template → edit → jadikan template baru).
- Tabel: Nama Template, Deskripsi, Struktur (`N bagian · M field`), Terakhir Diperbarui, Aksi: "Gunakan Template", "Edit", "Hapus". Empty state mengarahkan ke Kelola Form.
- Dialog **Gunakan Template**: Nama form (wajib, prefill nama template) + Kategori (kategori aktif, default Umum); keterangan bahwa judul header memakai nama form baru dan pengaturan lain mengikuti template. Submit membuat draft v1 dan redirect ke builder. Jika tidak ada kategori aktif, tampilkan Alert dan tombol submit nonaktif.
- Dialog **Edit**: Nama template (wajib, unik) + Deskripsi opsional; hanya nama/deskripsi yang berubah.
- Dialog konfirmasi **Hapus** (destructive): menjelaskan template dihapus permanen dan form yang pernah dibuat tidak terpengaruh.
- Error validasi server tampil di field; flash sukses tampil sebagai toast. Hanya Admin.

### 3.11 `/admin/users` — Pengguna (permission `users.manage`)

- Tabel: Nama, Email, Role (badge dinamis), 2FA (badge metode `Authenticator`/`OTP Email` bila aktif, atau `Wajib diatur` untuk role wajib yang belum aktif / `Belum aktif`), Status (Aktif/Nonaktif + badge undangan `Diundang`/`Undangan kedaluwarsa`/`Belum diundang` dan waktu berlaku undangan), Dibuat, Aksi Edit + "Kirim ulang undangan" (hanya jika `can_resend_invitation`) + "Reset 2FA" (hanya bila pengguna lain memiliki 2FA aktif; memakai ConfirmDialog dan mencatat riwayat).
- Tombol "Tambah Pengguna" → Dialog: nama, email, role (Select dari daftar role), aktif; **tanpa input password**. Saat buat/edit tampil keterangan bahwa pengguna aktif menerima email undangan untuk membuat password sendiri; perubahan email/role atau aktivasi ulang pada pengguna yang belum membuat password akan mengirim undangan baru; menonaktifkan membatalkan undangan.
- Error validasi server tampil di field; proteksi self/last-admin tampil jelas. Tidak ada tombol hapus.

### 3.11a `/admin/roles` — Role & Akses (permission `roles.manage`)

- Alert aturan: role Admin adalah role sistem dengan semua permission dan tidak dapat diubah/dihapus; perubahan permission role langsung berlaku ke pengguna role tersebut; role yang masih dipakai tidak dapat dihapus.
- Tabel: Role (nama + badge Sistem, slug, deskripsi), Pengguna (`users_count`), Permission (badge daftar permission; role Admin menampilkan semua), Aksi Edit/Hapus (role sistem menampilkan "Terkunci").
- Dialog Tambah/Edit Role: Nama (wajib, unik), Deskripsi opsional, checkbox permission dikelompokkan per grup (Form/Submission/Administrasi/Integrasi) dengan label + deskripsi.
- Hapus role memakai ConfirmDialog; error role masih dipakai tampil di dialog.

### 3.11b `/admin/history` - Riwayat Aktivitas (permission `history.view`)

- Halaman internal berisi tabel aktivitas: Waktu (WIB), Pelaku (nama user / "Pengunjung publik" / "Sistem"), Aktivitas (badge label aksi + ringkasan), Objek (label yang bisa diklik hanya jika viewer punya permission objek terkait).
- Filter bar: Pengguna (Select), Aksi (Select), Objek (Select: Form/Submission/Pengguna/Role/Template), Dari/Sampai tanggal (Asia/Jakarta), Terapkan/Reset; filter disimpan di query string. Pagination server-side 20 baris.
- Empty state membedakan belum ada aktivitas vs tidak ada hasil filter; error validasi filter tampil di field/alert.
- Nama user hanya muncul di halaman/panel internal ini; halaman form publik tidak pernah menampilkan riwayat, nama pelaku, maupun atribusi copyright.

### 3.12 `/admin/forms/{form}/integrations/google-sheets` - Integrasi Google Sheets (Admin)

- Diakses dari aksi **Spreadsheet** di baris Kelola Form (butuh permission `google_sheets.manage`; tanpa permission ditolak 403 dan aksi tidak tampil).
- Header + tombol kembali; Alert peringatan kredensial Service Account bila diperlukan; Alert aturan sinkronisasi (multi-koneksi, OAuth/Google Picker, mapping header, kolom `submission_id` wajib ada, `RAW`, log + kirim ulang, email kegagalan pertama).
- **Akun Google Terhubung**: daftar akun Google Admin (email, nama, pemilik, waktu terhubung, badge “Perlu hubungkan ulang”), tombol **Hubungkan Akun Google** (redirect OAuth), dan **Putuskan** (ConfirmDialog; menonaktifkan koneksi OAuth terkait). Bila OAuth belum dikonfigurasi tampil Alert.
- **Daftar Koneksi**: nama, badge Aktif/Nonaktif, status sync, badge autentikasi (`Akun Google: email` atau `Service Account`), nama tab, jumlah kolom aplikasi, ID spreadsheet, terakhir sinkron, progres, error terakhir, tombol **Buka**, **Log**, **Edit**, **Sync semua**, **Hapus**. Polling ringan props `integrations` dan `logs` setiap 2 detik saat ada sync berjalan/log pending.
- **Form Tambah/Edit Koneksi**: **Nama koneksi**, **Jenis autentikasi** (Akun Google (OAuth) / Service Account legacy), **Akun Google** (Select, wajib untuk OAuth), **Link atau ID spreadsheet** dengan tombol **Pilih Spreadsheet** (Google Picker; butuh Picker API key) dan **Buat Spreadsheet Baru** (Dialog nama spreadsheet), **Nama tab** (datalist tab terdeteksi setelah Picker/buat), checkbox **Aktifkan integrasi**, checkbox **Sinkronkan submission lama saat aktivasi**, tombol **Simpan Koneksi/Simpan Perubahan**, **Test Koneksi**, **Batal Edit**.
- **Log Sinkronisasi**: maksimal 50 log terbaru koneksi terpilih: Submission, Waktu submit, Status (`Menunggu`/`Delivered`/`Gagal`/`Dihapus dari sheet`), Percobaan, Error terakhir, Terakhir dicoba, tombol **Kirim ulang**.
- Aktivasi hanya berhasil jika koneksi/tab/header/izin tulis valid; kegagalan menampilkan error di field dan tidak mengaktifkan koneksi. Opsi backfill menjadwalkan Sync semua otomatis saat aktivasi/perubahan konfigurasi.

### 3.12a `/admin/forms/{form}/integrations/google-tag-manager` - Integrasi Google Tag Manager (Admin)

- Diakses dari aksi **Google Tag Manager** di baris Kelola Form (butuh permission `google_tag_manager.manage`; tanpa permission tombol tidak tampil dan route ditolak 403). Halaman terpisah, bukan di dalam builder.
- Header + tombol kembali ke Kelola Form; Alert peringatan keamanan & privasi (GTM mengeksekusi script pihak ketiga, tidak ada banner consent bawaan, Admin bertanggung jawab, snippet hanya untuk tamu di halaman publik, jangan mengirim jawaban/PII ke dataLayer) dan Alert bila form belum `published`.
- Form pengaturan: checkbox **Aktifkan Google Tag Manager untuk form ini**, input **GTM Container ID** (format `GTM-XXXXXXX`, otomatis uppercase, tanpa input script), tombol **Simpan Pengaturan**, status tersimpan (Aktif/Nonaktif + ID). Pesan validasi tampil di field/alert.
- Panduan singkat di halaman: cara menyalin Container ID dari GTM, membuat trigger Custom Event `Almira.FormPageView` dan `Almira.FormSubmitted`, memasang tag Google Ads/GA4/Meta Pixel, dan menguji lewat GTM Preview/Tag Assistant di jendela incognito. Daftar event menjelaskan kapan masing-masing dikirim dan payload aman yang tersedia.

### 3.12b `/admin/forms/{form}/integrations/meta-pixel` - Integrasi Meta Pixel (Admin)

- Diakses dari aksi **Meta Pixel** di baris Kelola Form (butuh permission `meta_pixel.manage`; tanpa permission tombol tidak tampil dan route ditolak 403). Halaman terpisah, bukan di dalam builder.
- Header + tombol kembali ke Kelola Form; Alert peringatan keamanan, privasi & double-count (Meta Pixel adalah script pihak ketiga yang dapat membaca DOM dan memasang cookie; hanya aktifkan untuk Pixel yang dipercaya; aplikasi tidak mengirim jawaban/data pribadi responden; tidak ada banner consent bawaan di MVP sehingga Admin bertanggung jawab; jangan memasang Pixel ID yang sama lewat tag GTM sekaligus lewat integrasi ini agar PageView/submission tidak terhitung ganda; GTM dan Meta Pixel boleh aktif bersamaan untuk tag lain; snippet hanya untuk tamu di halaman publik; ad blocker/Do Not Track dapat membuat angka Meta berbeda dari jumlah submission) + peringatan Opsi B (semua event standar Meta kecuali `PageView` tersedia untuk event submit; pilih hanya event yang sesuai aksi nyata form; event e-commerce seperti `Purchase`, `AddPaymentInfo`, `AddCustomerInfo`, `AddToCart` membutuhkan data transaksi/produk yang mungkin tidak tersedia di form sehingga dapat membuat laporan/optimasi iklan tidak akurat) dan Alert bila form belum `published`.
- Form pengaturan: checkbox **Aktifkan Meta Pixel untuk form ini**, input **Pixel ID** (hanya angka 10-20 digit; non-digit ditolak/di-strip di input, `inputMode="numeric"`, `maxLength=20`, tanpa input script/OAuth/API key/test koneksi), dropdown single-select **Event Meta Pixel saat submit berhasil** (default `Custom — Almira.FormSubmitted`, lalu semua event standar Meta dari daftar Opsi B kecuali `PageView`: `ViewContent`, `AddToCart`, `InitiateCheckout`, `AddCustomerInfo`, `AddPaymentInfo`, `Purchase`, `AddToWishlist`, `Lead`, `CompleteRegistration`, `Contact`, `CustomizeProduct`, `Donate`, `FindLocation`, `Schedule`, `Search`, `StartTrial`, `Subscribe`), tombol **Simpan Pengaturan**, status tersimpan (Aktif/Nonaktif + ID + event). Pesan validasi tampil di field/alert. Hanya satu event submit yang dipilih (bukan checklist multi) agar tidak terjadi double-count.
- Panduan singkat di halaman: menyalin Pixel ID dari Meta Events Manager, menempel, mengaktifkan, memilih event submit, menguji di jendela incognito memakai Meta Pixel Helper atau Test Events di Events Manager, memastikan `PageView` muncul sekali di halaman normal dan event submit terpilih (custom `Almira.FormSubmitted` via `trackCustom` atau event standar via `track`) muncul sekali setelah submit tamu baru berhasil. Daftar event menjelaskan `PageView` (tidak dikirim di `?submitted=1`) dan event submit terpilih (`eventID` UUID, hanya dari submit tamu baru berhasil; tidak saat validasi gagal, retry idempotent, reload, edit, atau submit user login) beserta payload non-PII `form_id`, `form_slug`, `form_name`; snippet Embed memakai event yang sama.

### 3.12c `/admin/forms/{form}/integrations/telegram` - Integrasi Telegram per form (Admin)

- Diakses dari aksi **Telegram** di baris Kelola Form (butuh permission `telegram.manage`; tanpa permission tombol tidak tampil dan route ditolak 403). Halaman terpisah, bukan di dalam builder.
- Header + tombol kembali ke Kelola Form; Alert bila form belum `published`; Alert status bot global: jika aktif tampil nama/username bot, link `t.me/username`, tombol **Pengaturan Bot**; jika token tersimpan tetapi bot global nonaktif tampil peringatan **Bot Telegram sedang nonaktif** + tombol **Atur Bot Telegram** dan tombol Cari Chat ID/Tes Notifikasi dinonaktifkan; jika belum dikonfigurasi tampil peringatan + tombol **Atur Bot Telegram**; Alert pertimbangan privasi & pengiriman (pesan memuat semua jawaban termasuk data pribadi, pastikan anggota chat tepercaya; tanpa banner consent bawaan; hanya submission baru; queue; kegagalan tidak membatalkan submission; token terenkripsi).
- Form pengaturan: checkbox **Aktifkan notifikasi Telegram untuk form ini**; bagian **Chat tujuan notifikasi** dengan tombol **Cari Chat ID Otomatis** (panggil endpoint discover; tampilkan daftar chat ditemukan + chat tersimpan sebagai checkbox multi-pilih yang menampilkan nama, tipe chat, chat ID, username; error/notice bila kosong/gagal) dan tombol **Tes Notifikasi** (kirim pesan tes ke chat terpilih memakai token global tersimpan; tampilkan hasil sukses/gagal per chat); tombol **Simpan Pengaturan**, status tersimpan (Aktif/Nonaktif + jumlah chat), error validasi di field/alert.
- Card **Riwayat Pengiriman**: maksimal 25 log terbaru per form: Waktu, Submission (link ke detail), Tujuan (nama + chat ID), Status badge (`Menunggu`/`Terkirim`/`Gagal`/`Dibatalkan`), Percobaan (`Nx`), Error terakhir. Empty state bila belum ada log. Log `cancelled` muncul saat bot dinonaktifkan/dihapus sebelum notifikasi terkirim.

### 3.12d `/admin/integrations/telegram` - Bot Telegram global (Admin)

- Diakses dari tombol **Bot Telegram** di header Kelola Form atau tombol **Pengaturan Bot** di halaman Telegram per form; butuh `telegram.manage`.
- Header + kembali ke Kelola Form; panduan singkat @BotFather `/newBot`, menyimpan token, menambah bot ke grup/menekan Start, catatan privacy mode grup.
- Card **Status bot**: badge **Aktif**/**Nonaktif** (bila token tersimpan), token tersimpan dalam bentuk mask (mis. `••••••1234`, tidak pernah token utuh), nama/username bot + link `t.me/username`, terakhir diperbarui; atau pesan belum ada token. Jika token tersimpan: tombol **Nonaktifkan Bot** (saat aktif) / **Aktifkan Bot** (saat nonaktif) dengan status processing, tombol **Hapus Bot** (destructive) yang membuka ConfirmDialog berisi penjelasan dampak (token terenkripsi dihapus permanen, semua form Telegram dinonaktifkan, notifikasi belum terkirim dibatalkan, daftar chat & riwayat tetap disimpan, bot di Telegram tidak ikut terhapus) + input konfirmasi mengetik username/nama bot (tombol hapus aktif hanya jika cocok; error server tampil di dialog; dialog terkunci saat proses). Saat nonaktif tampil Alert **Bot sedang nonaktif** yang menjelaskan token tetap tersimpan dan pengiriman dihentikan; menyimpan token baru tidak mengubah status aktif/nonaktif.
- Form **Token Bot Telegram** (input password dengan tombol ikon mata untuk menampilkan/menyembunyikan token yang sedang diketik; token lama tidak pernah diisi ke input; placeholder menjelaskan isi untuk mengganti), tombol **Simpan Token Bot** (disabled saat kosong/processing), error validasi di field. Sukses redirect dengan flash; token pertama kali disimpan otomatis membuat bot aktif.

### 3.12e `/admin/forms/{form}/integrations/n8n` - Integrasi n8n per form (Admin)

- Diakses dari tombol **n8n** di baris Kelola Form (butuh permission `n8n.manage`; tanpa permission tombol tidak tampil dan route ditolak 403). Halaman terpisah, bukan di dalam builder dan bukan canvas workflow (workflow tetap dibuat di n8n).
- Header + tombol kembali ke Kelola Form; Alert bila form belum `published`; Alert keamanan & privasi (webhook mengirim jawaban/PII ke URL n8n; pastikan n8n/workflow aman; URL wajib `https://` publik, tanpa redirect, timeout 10 detik; secret header `X-Almira-Token` terenkripsi dan tidak ditulis ke log; pengiriman lewat queue dan gagal n8n tidak membatalkan submission).
- Form pengaturan: checkbox **Aktifkan integrasi n8n untuk form ini**; input **Webhook URL n8n** (placeholder `https://n8n.example.com/webhook/...`, maks 2048, error validasi URL); tombol **Simpan Pengaturan**, **Test Webhook** (mengirim `test.ping` sinkron; menampilkan hasil sukses HTTP/error aman secara inline; disabled jika URL/secret belum siap), dan status tersimpan (`Aktif`/`Nonaktif`, URL terisi, secret tersedia).
- Alert **Secret webhook baru — salin sekarang** muncul sekali setelah secret dibuat (tombol Tampilkan/Sembunyikan + **Salin Secret**; peringatan bahwa secret tidak ditampilkan ulang). Card **Secret webhook** menampilkan mask (`••••••abcd`) dan tombol **Buat Ulang Secret** dengan ConfirmDialog peringatan (secret lama langsung tidak berlaku, harus perbarui credential Header Auth di n8n; error tampil di dialog).
- Card **Riwayat Pengiriman**: 25 pengiriman terbaru (Waktu, link Submission, Status badge `Menunggu`/`Terkirim`/`Gagal`/`Dibatalkan`, Percobaan `Nx`, HTTP, Error, Aksi **Kirim Ulang** untuk baris dengan submission). Kirim Ulang disabled saat integrasi nonaktif/konfigurasi belum lengkap atau sedang memproses; membuat delivery baru dengan `event_id` baru. Polling ringan 2,5 detik saat ada status `Menunggu`.
- Card panduan singkat: langkah membuat workflow n8n dengan node Webhook POST, menyalin Production URL, menempel URL + menyalin secret ke credential Header Auth `X-Almira-Token`, Test Webhook, dan ringkasan payload `submission.created` (`event`, `event_id`, `sent_at`, `form`, `submission`, `answers`, `files` metadata) serta catatan file tanpa URL unduhan.

### 3.12f `/admin/settings/social-media` - Sosial Media global (Admin)

- Diakses dari item sidebar **Sosial Media** (grup Administrasi; butuh permission `social_media.manage`; tanpa permission item tidak tampil dan route ditolak 403).
- Header **Sosial Media** + deskripsi; Alert informasi menjelaskan tautan tampil di sisi kanan footer form (bar warna footer) pada halaman form mandiri `/{slug}` dan bar footer di layar sukses setelah submit, tidak tampil di mode embed, berlaku langsung tanpa publish ulang, dan URL kosong menyembunyikan ikon platform.
- Form **Tautan akun resmi** berisi lima input URL berlabel dengan ikon platform: Instagram, TikTok, Facebook, YouTube, LinkedIn (maks 2048, placeholder contoh URL resmi, `type="url"`, input font mono, error validasi tampil di bawah input terkait dengan `aria-invalid`/`aria-describedby`). Tombol **Simpan Tautan Sosial Media** disabled saat processing; tampilkan waktu terakhir diperbarui (Asia/Jakarta) bila ada.
- Card **Pratinjau footer** menampilkan mock bar footer oranye (`PT. Almira Berkah Abadi` di tengah) dengan ikon platform yang sedang terisi di pojok kanan sesuai urutan tampilan (Instagram, TikTok, Facebook, YouTube, LinkedIn); bila belum ada URL, bar footer tetap tampil tanpa ikon dan empty state menjelaskan footer form tetap tampil tanpa ikon sosial media. Pratinjau mengikuti isi input secara langsung.
- Perubahan sukses redirect ke halaman yang sama dengan flash.

### 3.12g `/admin/settings/payment` - Informasi Pembayaran global (Admin)

- Diakses dari item sidebar **Pembayaran** (grup Administrasi; butuh permission `payment.manage`; tanpa permission item tidak tampil dan route ditolak 403).
- Header **Pembayaran** + deskripsi; Alert informasi menjelaskan data rekening dan panduan dipakai bersama oleh semua form yang memiliki blok **Informasi Pembayaran**, hanya informasi (bukan pertanyaan; tidak masuk jawaban/revisi/export), berlaku langsung tanpa publish ulang, dan daftar kosong menyembunyikan blok di halaman publik. Tautan cepat ke menu blok pembayaran di builder.
- Form **Daftar rekening** (maks 30; daftar kosong diperbolehkan): setiap baris bernomor berisi input **Nama bank** (wajib, maks 80), **Cabang (opsional)** (maks 80), **Mata uang** (Select: IDR, USD, atau kosong), **Nomor rekening** (wajib, input mono, maks 40 karakter input; petunjuk 4–30 digit angka dan spasi/tanda hubung dihapus saat disimpan), **Nama pemilik rekening** (wajib, maks 100), serta tombol **Naik**, **Turun**, dan **Hapus** (dengan label aksesibel per baris). Tombol **Tambah Rekening** menonaktif/tersembunyi saat mencapai 30 rekening; error validasi server tampil di bawah input terkait dengan `aria-invalid`/`role="alert"`.
- Bagian **Panduan pembayaran (opsional)**: Textarea teks biasa 7 baris maks 5000 karakter; baris baru dipertahankan; kosong berarti panduan tidak ditampilkan. Tombol **Simpan Informasi Pembayaran** disabled saat processing; tampilkan waktu terakhir diperbarui (Asia/Jakarta) bila ada.
- Card **Pratinjau blok informasi pembayaran** merender `PaymentInfoBlock` dengan tema contoh memakai isian saat ini (rekening yang belum lengkap tidak ditampilkan); bila semua kosong tampil placeholder. Pratinjau diperbarui langsung saat input berubah.
- Perubahan sukses redirect ke halaman yang sama dengan flash `"Informasi pembayaran disimpan."`.

## 4. Komponen renderer per field

| Tipe                      | Komponen                                    | Catatan                                                                                                                                                                                                                                                                                     |
| ------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| text/textarea/email/phone | `Input` / `Textarea`                        | `type` sesuai; inputMode untuk phone; error + help                                                                                                                                                                                                                                          |
| number/currency           | `Input`                                     | number: integer; currency: prefix `Rp`, format ribuan, kirim integer                                                                                                                                                                                                                        |
| stepper                   | `Button` − / `Input` / `Button` +           | nilai integer, batas min/max                                                                                                                                                                                                                                                                |
| date_parts                | Datepicker: tombol pemicu + panel kalender  | tampilan shadcn-style (header bulan/tahun + navigasi, hari Min–Sab, 6/5 baris, hari luar bulan redup, tanggal terpilih/today, Hari ini & Hapus tanggal); minDate/maxDate menonaktifkan tanggal; klik luar/Esc menutup; di embed panel inline agar auto-height; nilai tetap ISO `YYYY-MM-DD` |
| select                    | `Select` atau `Combobox`                    | placeholder; opsi dari schema                                                                                                                                                                                                                                                               |
| radio                     | `RadioGroup`                                | grid 1–3 kolom sesuai `layout.optionColumns`                                                                                                                                                                                                                                                |
| region_select             | `Select` (province) / `Combobox` searchable | reset anak saat induk berubah; loading/empty/error state                                                                                                                                                                                                                                    |
| file_upload               | dropzone + tombol upload + daftar file      | progress, preview/download, hapus; single vs multiple; `accept`; maks 4 MB                                                                                                                                                                                                                  |
| heading/paragraph/image   | blok statis                                 | image via `assets[assetId].url`; tidak punya error                                                                                                                                                                                                                                          |
| payment_info              | `PaymentInfoBlock`                          | kartu rekening + salin nomor + accordion panduan dari `paymentInfo` global; hidden bila kosong (placeholder di preview); tanpa error                                                                                                                                                        |
| conditional               | wrapper                                     | field tidak dirender saat tidak terlihat; error field tersembunyi diabaikan                                                                                                                                                                                                                 |

## 5. State wajib di setiap halaman

- Loading (skeleton/spinner), empty state dengan penjelasan + aksi, error state (pesan + retry bila relevan), success toast, disabled/processing state, permission-denied (403) tidak menampilkan aksi terlarang.
- Aksi mengikuti `auth.can`: Hapus/Pulihkan/filter sampah hanya `deleteSubmissions`; Edit hanya `editSubmissions`; Export hanya `exportSubmissions`; menu dan aksi admin sesuai permission masing-masing (`manageForms`, `publishForms`, `manageCategories`, `manageTemplates`, `manageUsers`, `manageRoles`, `manageGoogleSheets`, `manageGoogleTagManager`, `manageMetaPixel`, `manageTelegram`, `manageN8n`, `manageSocialMedia`, `managePayment`). Backend tetap menolak 403 meski UI dilewati.
- Jangan menampilkan data/server error mentah (stack trace) ke pengguna; gunakan pesan yang ramah.

## 6. Aksesibilitas

- Setiap input memiliki label yang terhubung; error via `aria-describedby`/`aria-invalid`; required ditandai visual dan semantik.
- Semua aksi dapat dijangkau keyboard; drag & drop memiliki fallback menu naik/turun/pindah section.
- Dialog: focus trap, Esc menutup (kecuali konfirmasi yang sedang processing), fokus kembali ke pemicu.
- RadioGroup memakai role/aria dari Radix; tombol icon punya `aria-label`.
- Kontras teks minimal 4.5:1; status memakai teks + ikon/warna, bukan warna saja.
- Hormati `prefers-reduced-motion`; animasi singkat 120–180ms.
- Tabel: header semantik, tombol aksi berlabel, empty state di dalam tabel.

## 7. Responsif

- CS fill: mobile-first, satu kolom di bawah 768px; action bar tetap dapat dijangkau; tombol minimal 40px.
- Submissions: tabel dapat scroll horizontal di layar kecil atau berubah menjadi daftar kartu; filter dapat dibuka dalam Sheet.
- Builder: dioptimalkan untuk desktop ≥ 1280px; panel samping menjadi Drawer pada layar lebih kecil; tidak boleh ada data yang hilang saat berpindah layout.
- Halaman detail: dua kolom (jawaban + riwayat) di desktop, satu kolom di tablet/mobile.
