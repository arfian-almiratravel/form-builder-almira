<?php

namespace App\Services\SubmissionImport;

use App\Enums\FieldType;
use App\Enums\RegionLevel;
use App\Services\FormSchemaReader;
use App\Services\RegionService;

/**
 * Normalisasi longgar nilai historis sesuai tipe field target.
 * Tidak menegakkan required/min/max/conditional logic form saat ini.
 */
final class ImportValueNormalizer
{
    public function __construct(
        private readonly FormSchemaReader $reader,
        private readonly RegionService $regions,
        private readonly ImportDateParser $dates,
    ) {}

    /**
     * @param  array<string, mixed>  $field
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    public function normalize(array $field, string $raw, ?string $parentRegionCode = null): array
    {
        $type = $this->reader->typeOf($field);

        if ($type === null) {
            return $this->error('Tipe field tidak didukung.');
        }

        $value = ImportText::trimValue($raw);

        if ($value === '') {
            return $this->success(null);
        }

        return match ($type) {
            FieldType::Text, FieldType::Textarea, FieldType::Phone => $this->success($value),
            FieldType::Email => $this->normalizeEmail($value),
            FieldType::Number, FieldType::Currency, FieldType::Stepper => $this->normalizeInteger($value),
            FieldType::DateParts => $this->normalizeDate($value),
            FieldType::Select, FieldType::Radio => $this->normalizeOption($field, $value),
            FieldType::RegionSelect => $this->normalizeRegion($field, $value, $parentRegionCode),
            FieldType::FileUpload => $this->error('Field unggah file tidak dapat diimpor.'),
            FieldType::Heading, FieldType::Paragraph, FieldType::Image, FieldType::PaymentInfo => $this->error('Tipe field tidak didukung.'),
        };
    }

    /**
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function normalizeEmail(string $value): array
    {
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->error('Format email tidak valid.');
        }

        return $this->success($value);
    }

    /**
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function normalizeInteger(string $value): array
    {
        $parsed = $this->parseInteger($value);

        if ($parsed === null) {
            return $this->error('Nilai bukan angka bulat yang valid.');
        }

        return $this->success($parsed);
    }

    /**
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function normalizeDate(string $value): array
    {
        $date = $this->dates->parseLocalDate($value);

        if ($date === null) {
            return $this->error('Tanggal tidak dikenali.');
        }

        return $this->success($date);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function normalizeOption(array $field, string $value): array
    {
        $options = $field['options'] ?? null;

        if (! is_array($options)) {
            return $this->error('Opsi field tidak valid.');
        }

        foreach ($options as $option) {
            if (is_array($option) && is_string($option['value'] ?? null) && trim($option['value']) === $value) {
                return $this->success($option['value']);
            }
        }

        $needle = ImportText::matchKey($value);

        foreach ($options as $option) {
            if (! is_array($option) || ! is_string($option['value'] ?? null)) {
                continue;
            }

            $optionValue = $option['value'];
            $optionLabel = is_string($option['label'] ?? null) ? $option['label'] : '';

            if (
                ImportText::matchKey($optionValue) === $needle
                || ImportText::matchKey($optionLabel) === $needle
            ) {
                return $this->success($optionValue);
            }
        }

        return $this->error('Pilihan tidak dikenali pada opsi field.');
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function normalizeRegion(array $field, string $value, ?string $parentRegionCode): array
    {
        $levelValue = $field['level'] ?? null;
        $level = is_string($levelValue) ? RegionLevel::tryFrom($levelValue) : null;

        if ($level === null) {
            return $this->error('Level wilayah tidak valid.');
        }

        $parent = $level === RegionLevel::Province || $parentRegionCode === '' ? null : $parentRegionCode;

        if ($this->regions->exists($level, $value)) {
            if ($parent !== null) {
                $expectedParent = $this->regions->parentCodeOf($level, $value);

                if ($expectedParent !== $parent) {
                    return $this->error('Kode wilayah tidak sesuai dengan induk yang dipilih.');
                }
            }

            return $this->success($value);
        }

        $label = ImportText::displayLabel($value);
        $codes = $this->regions->findCodesByName($level, $label, $parent);

        if (count($codes) === 1) {
            return $this->success($codes[0]);
        }

        if (count($codes) > 1) {
            return $this->error('Nama wilayah ambigu; petakan juga wilayah induknya.');
        }

        return $this->error(
            $parent !== null
                ? 'Wilayah tidak ditemukan pada induk yang dipilih.'
                : 'Nama wilayah tidak dikenali.',
        );
    }

    /**
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function success(mixed $value): array
    {
        return ['ok' => true, 'value' => $value, 'error' => null];
    }

    /**
     * @return array{ok: bool, value: mixed, error: string|null}
     */
    private function error(string $message): array
    {
        return ['ok' => false, 'value' => null, 'error' => $message];
    }

    public function parseInteger(string $raw): ?int
    {
        $value = ImportText::trimValue($raw);
        $value = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

        if (! is_string($value) || $value === '') {
            return null;
        }

        $negative = false;

        if (str_starts_with($value, '(') && str_ends_with($value, ')')) {
            $negative = true;
            $value = substr($value, 1, -1);
        }

        $withoutPrefix = preg_replace('/^(?:rp\.?|idr\.?)/iu', '', $value);
        $value = is_string($withoutPrefix) ? $withoutPrefix : $value;

        if ($value !== '' && ($value[0] === '-' || $value[0] === '+')) {
            if ($value[0] === '-') {
                $negative = ! $negative;
            }

            $value = substr($value, 1);

            $withoutPrefix = preg_replace('/^(?:rp\.?|idr\.?)/iu', '', $value);
            $value = is_string($withoutPrefix) ? $withoutPrefix : $value;
        }

        $withoutSuffix = preg_replace('/(?:,-|\.-)$/u', '', $value);
        $value = is_string($withoutSuffix) ? $withoutSuffix : $value;

        if ($value === '' || preg_match('/^\d[\d.,]*$/u', $value) !== 1) {
            return null;
        }

        $hasDot = str_contains($value, '.');
        $hasComma = str_contains($value, ',');
        $digits = null;

        if (! $hasDot && ! $hasComma) {
            $digits = $value;
        } elseif ($hasDot && $hasComma) {
            $lastDot = strrpos($value, '.');
            $lastComma = strrpos($value, ',');
            $decimalSeparator = $lastDot !== false && $lastComma !== false && $lastDot > $lastComma ? '.' : ',';
            $thousandsSeparator = $decimalSeparator === '.' ? ',' : '.';
            $decimalPosition = strrpos($value, $decimalSeparator);

            if ($decimalPosition === false) {
                return null;
            }

            $integerPart = substr($value, 0, $decimalPosition);
            $fractionPart = substr($value, $decimalPosition + 1);

            if (
                $fractionPart === ''
                || strlen($fractionPart) > 2
                || trim($fractionPart, '0') !== ''
                || ! $this->isGroupedDigits($integerPart, $thousandsSeparator)
            ) {
                return null;
            }

            $digits = str_replace($thousandsSeparator, '', $integerPart);
        } else {
            $separator = $hasDot ? '.' : ',';
            $quoted = preg_quote($separator, '/');

            if (preg_match('/^\d{1,3}(?:'.$quoted.'\d{3})+$/', $value) === 1) {
                $digits = str_replace($separator, '', $value);
            } elseif (preg_match('/^\d+'.$quoted.'\d{1,2}$/', $value) === 1) {
                [$integerPart, $fractionPart] = explode($separator, $value, 2);

                if (trim($fractionPart, '0') !== '') {
                    return null;
                }

                $digits = $integerPart;
            } else {
                return null;
            }
        }

        $normalized = ltrim($digits, '0');

        if ($normalized === '') {
            $normalized = '0';
        }

        $max = (string) PHP_INT_MAX;

        if (
            strlen($normalized) > strlen($max)
            || (strlen($normalized) === strlen($max) && strcmp($normalized, $max) > 0)
        ) {
            return null;
        }

        $integer = (int) $normalized;

        return $negative && $integer !== 0 ? -$integer : $integer;
    }

    private function isGroupedDigits(string $value, string $separator): bool
    {
        if (preg_match('/^\d+$/', $value) === 1) {
            return true;
        }

        return preg_match('/^\d{1,3}(?:'.preg_quote($separator, '/').'\d{3})+$/', $value) === 1;
    }
}
