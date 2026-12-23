<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Sinkronisasi Google Sheets gagal</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.5;">
    <p>Halo,</p>

    <p>Sinkronisasi Google Sheets untuk form berikut mulai gagal:</p>

    <ul>
        <li><strong>Form:</strong> {{ $formName }}</li>
        <li><strong>Koneksi:</strong> {{ $connectionName }}</li>
        <li><strong>Spreadsheet:</strong> <a href="{{ $spreadsheetUrl }}">{{ $spreadsheetUrl }}</a></li>
        <li><strong>Error:</strong> {{ $errorMessage }}</li>
    </ul>

    <p>
        Perbaiki penyebabnya, lalu buka halaman integrasi:
        <a href="{{ $integrationUrl }}">{{ $integrationUrl }}</a>
    </p>

    <p>
        Email ini dikirim satu kali saat sinkronisasi mulai gagal. Notifikasi
        berikutnya baru dikirim lagi setelah sinkronisasi berhasil dan kemudian
        gagal kembali.
    </p>

    <p>Form Builder Almira</p>
</body>
</html>
