<?php

namespace App\Services\GoogleSheets;

use RuntimeException;

final class GoogleSheetsException extends RuntimeException
{
    public static function fromThrowable(\Throwable $exception, string $fallback): self
    {
        if ($exception instanceof self) {
            return $exception;
        }

        $message = $exception->getMessage();
        $code = (int) $exception->getCode();
        $lower = strtolower($message);

        if ($code === 404 || str_contains($lower, 'notfound') || str_contains($lower, 'not found')) {
            return new self('Spreadsheet tidak ditemukan. Periksa link/ID spreadsheet.', 0, $exception);
        }

        if (
            $code === 403
            || str_contains($lower, 'permission')
            || str_contains($lower, 'permission_denied')
            || str_contains($lower, 'forbidden')
            || str_contains($lower, 'insufficient')
        ) {
            return new self(
                'Akses ke spreadsheet ditolak. Pastikan spreadsheet sudah dibagikan ke akun Google/Service Account yang dipakai sebagai Editor.',
                0,
                $exception,
            );
        }

        if (
            str_contains($lower, 'invalid_grant')
            || str_contains($lower, 'invalid_client')
            || str_contains($lower, 'unauthorized_client')
            || str_contains($lower, 'invalid_request')
        ) {
            return new self(
                'Kredensial Google tidak valid atau izin sudah dicabut. Hubungkan ulang akun Google atau periksa Service Account.',
                0,
                $exception,
            );
        }

        return new self($fallback, 0, $exception);
    }
}
