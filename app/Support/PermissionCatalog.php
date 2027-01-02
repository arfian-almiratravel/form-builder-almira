<?php

namespace App\Support;

final class PermissionCatalog
{
    public const FORMS_MANAGE = 'forms.manage';

    public const FORMS_PUBLISH = 'forms.publish';

    public const FORMS_CATEGORIES_MANAGE = 'forms.categories.manage';

    public const FORMS_TEMPLATES_MANAGE = 'forms.templates.manage';

    public const SUBMISSIONS_VIEW = 'submissions.view';

    public const SUBMISSIONS_EXPORT = 'submissions.export';

    public const SUBMISSIONS_EDIT = 'submissions.edit';

    public const SUBMISSIONS_DELETE = 'submissions.delete';

    public const SUBMISSIONS_IMPORT = 'submissions.import';

    public const USERS_MANAGE = 'users.manage';

    public const ROLES_MANAGE = 'roles.manage';

    public const GOOGLE_SHEETS_MANAGE = 'google_sheets.manage';

    public const GOOGLE_TAG_MANAGER_MANAGE = 'google_tag_manager.manage';

    public const META_PIXEL_MANAGE = 'meta_pixel.manage';

    public const TELEGRAM_MANAGE = 'telegram.manage';

    public const N8N_MANAGE = 'n8n.manage';

    public const SOCIAL_MEDIA_MANAGE = 'social_media.manage';

    public const PAYMENT_MANAGE = 'payment.manage';

    public const HISTORY_VIEW = 'history.view';

    /**
     * @return array<string, array{group: string, label: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            self::FORMS_MANAGE => [
                'group' => 'Form',
                'label' => 'Kelola form',
                'description' => 'Melihat Kelola Form, membuat dan mengedit draft, membuka builder, pratinjau, serta mengunggah aset form.',
            ],
            self::FORMS_PUBLISH => [
                'group' => 'Form',
                'label' => 'Publish dan arsipkan form',
                'description' => 'Menerbitkan versi draft dan mengarsipkan form.',
            ],
            self::FORMS_CATEGORIES_MANAGE => [
                'group' => 'Form',
                'label' => 'Kelola kategori form',
                'description' => 'Menambah dan mengubah kategori form.',
            ],
            self::FORMS_TEMPLATES_MANAGE => [
                'group' => 'Form',
                'label' => 'Kelola template form',
                'description' => 'Melihat, membuat, memakai, mengubah, dan menghapus template form.',
            ],
            self::SUBMISSIONS_VIEW => [
                'group' => 'Submission',
                'label' => 'Lihat submission',
                'description' => 'Melihat daftar dan detail submission.',
            ],
            self::SUBMISSIONS_EXPORT => [
                'group' => 'Submission',
                'label' => 'Export submission',
                'description' => 'Mengekspor submission ke Excel atau CSV.',
            ],
            self::SUBMISSIONS_EDIT => [
                'group' => 'Submission',
                'label' => 'Edit submission',
                'description' => 'Mengedit jawaban submission menjadi revisi baru.',
            ],
            self::SUBMISSIONS_DELETE => [
                'group' => 'Submission',
                'label' => 'Hapus, pulihkan, dan lihat sampah',
                'description' => 'Memindahkan submission ke sampah, memulihkannya, dan melihat filter sampah.',
            ],
            self::SUBMISSIONS_IMPORT => [
                'group' => 'Submission',
                'label' => 'Import data submission',
                'description' => 'Mengunggah file CSV/XLSX, memetakan kolom, dan mengimpor submission historis ke form.',
            ],
            self::USERS_MANAGE => [
                'group' => 'Administrasi',
                'label' => 'Kelola pengguna',
                'description' => 'Menambah, mengubah, dan mengirim ulang undangan pengguna.',
            ],
            self::ROLES_MANAGE => [
                'group' => 'Administrasi',
                'label' => 'Kelola role dan permission',
                'description' => 'Membuat, mengubah, dan menghapus role beserta hak aksesnya.',
            ],
            self::GOOGLE_SHEETS_MANAGE => [
                'group' => 'Integrasi',
                'label' => 'Kelola integrasi Google Sheets',
                'description' => 'Mengatur koneksi Google Sheets, akun Google, dan sinkronisasi.',
            ],
            self::GOOGLE_TAG_MANAGER_MANAGE => [
                'group' => 'Integrasi',
                'label' => 'Kelola integrasi Google Tag Manager',
                'description' => 'Mengatur Container ID dan status Google Tag Manager pada form publik.',
            ],
            self::META_PIXEL_MANAGE => [
                'group' => 'Integrasi',
                'label' => 'Kelola integrasi Meta Pixel',
                'description' => 'Mengatur Pixel ID dan status Meta Pixel pada form publik.',
            ],
            self::TELEGRAM_MANAGE => [
                'group' => 'Integrasi',
                'label' => 'Kelola integrasi Telegram',
                'description' => 'Mengatur bot dan notifikasi Telegram untuk submission form.',
            ],
            self::N8N_MANAGE => [
                'group' => 'Integrasi',
                'label' => 'Kelola integrasi n8n',
                'description' => 'Mengatur webhook n8n per form dan riwayat pengirimannya.',
            ],
            self::SOCIAL_MEDIA_MANAGE => [
                'group' => 'Administrasi',
                'label' => 'Kelola sosial media',
                'description' => 'Mengatur tautan akun sosial media resmi Almira Travel yang tampil di halaman form publik.',
            ],
            self::PAYMENT_MANAGE => [
                'group' => 'Administrasi',
                'label' => 'Kelola informasi pembayaran',
                'description' => 'Mengatur daftar rekening bank dan panduan pembayaran yang tampil pada blok informasi pembayaran di form.',
            ],
            self::HISTORY_VIEW => [
                'group' => 'Administrasi',
                'label' => 'Lihat riwayat aktivitas',
                'description' => 'Melihat halaman riwayat aktivitas internal serta panel riwayat pada form dan submission.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * Permission yang membuka akses ke area /admin.
     *
     * @return list<string>
     */
    public static function adminAreaKeys(): array
    {
        return [
            self::FORMS_MANAGE,
            self::FORMS_PUBLISH,
            self::FORMS_CATEGORIES_MANAGE,
            self::FORMS_TEMPLATES_MANAGE,
            self::USERS_MANAGE,
            self::ROLES_MANAGE,
            self::GOOGLE_SHEETS_MANAGE,
            self::GOOGLE_TAG_MANAGER_MANAGE,
            self::META_PIXEL_MANAGE,
            self::TELEGRAM_MANAGE,
            self::N8N_MANAGE,
            self::SOCIAL_MEDIA_MANAGE,
            self::PAYMENT_MANAGE,
            self::HISTORY_VIEW,
        ];
    }

    public static function isValid(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    /**
     * @return list<array{key: string, group: string, label: string, description: string}>
     */
    public static function list(): array
    {
        $items = [];

        foreach (self::definitions() as $key => $definition) {
            $items[] = [
                'key' => $key,
                'group' => $definition['group'],
                'label' => $definition['label'],
                'description' => $definition['description'],
            ];
        }

        return $items;
    }
}
