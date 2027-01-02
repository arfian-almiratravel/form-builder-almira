<?php

namespace App\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Email = 'email';
    case Phone = 'phone';
    case Number = 'number';
    case Currency = 'currency';
    case Stepper = 'stepper';
    case DateParts = 'date_parts';
    case Select = 'select';
    case Radio = 'radio';
    case RegionSelect = 'region_select';
    case FileUpload = 'file_upload';
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case Image = 'image';
    case PaymentInfo = 'payment_info';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function isAnswerable(): bool
    {
        return ! $this->isPresentation();
    }

    public function isPresentation(): bool
    {
        return in_array($this, [self::Heading, self::Paragraph, self::Image, self::PaymentInfo], true);
    }
}
