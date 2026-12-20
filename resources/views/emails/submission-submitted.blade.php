<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Konfirmasi pengiriman form</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.5;">
    <p>Halo,</p>

    <p>Jawaban Anda untuk form berikut telah berhasil dikirim:</p>

    <ul>
        <li><strong>Form:</strong> {{ $formName }}</li>
        <li><strong>ID Submission:</strong> #{{ $submissionId }}</li>
        <li><strong>Waktu pengiriman:</strong> {{ $submittedAt }}</li>
    </ul>

    <p>Anda dapat membuka detail submission melalui aplikasi Form Builder Almira.</p>

    <p>Terima kasih,<br>Form Builder Almira</p>
</body>
</html>
