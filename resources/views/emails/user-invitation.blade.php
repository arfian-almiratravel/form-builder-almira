<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Undangan akses Form Builder Almira</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.5;">
    <p>Halo {{ $userName }},</p>

    <p>
        Anda diundang untuk bergabung dengan <strong>Form Builder Almira</strong>
        sebagai <strong>{{ $roleName }}</strong>.
    </p>

    <p>
        Untuk mulai menggunakan aplikasi, buat password akun Anda melalui tautan berikut:
    </p>

    <p>
        <a href="{{ $invitationUrl }}" style="display: inline-block; padding: 10px 18px; background: #0f766e; color: #ffffff; text-decoration: none; border-radius: 6px;">
            Buat Password
        </a>
    </p>

    <p style="font-size: 12px; color: #4b5563;">
        Atau salin tautan ini ke browser Anda:<br>
        <a href="{{ $invitationUrl }}">{{ $invitationUrl }}</a>
    </p>

    <p>
        Tautan ini hanya dapat digunakan sekali dan berlaku sampai <strong>{{ $expiresAt }}</strong>.
        Jika tautan sudah kedaluwarsa, minta Admin mengirim ulang undangan.
    </p>

    <p style="font-size: 12px; color: #4b5563;">
        Jika Anda tidak merasa diundang ke aplikasi ini, abaikan email ini.
    </p>

    <p>Form Builder Almira</p>
</body>
</html>
