<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kode Verifikasi Keamanan Form Builder Almira</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.5;">
    <p>Halo {{ $userName }},</p>

    <p>
        Berikut kode verifikasi keamanan Anda untuk <strong>Form Builder Almira</strong>
        ({{ $purposeLabel }}):
    </p>

    <p style="margin: 24px 0;">
        <span style="display: inline-block; padding: 12px 22px; background: #0f766e; color: #ffffff; font-size: 24px; font-weight: 700; letter-spacing: 6px; border-radius: 8px;">
            {{ $code }}
        </span>
    </p>

    <p>
        Kode ini berlaku sampai <strong>{{ $expiresAt }}</strong> dan hanya dapat digunakan sekali.
        Jangan bagikan kode ini kepada siapa pun, termasuk staf lain.
    </p>

    <p style="font-size: 12px; color: #4b5563;">
        Jika Anda tidak sedang melakukan login atau perubahan keamanan, segera hubungi Admin
        dan ganti password Anda.
    </p>

    <p>Form Builder Almira</p>
</body>
</html>
