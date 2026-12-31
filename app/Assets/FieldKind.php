<?php

namespace App\Assets;

enum FieldKind: string
{
    case Text = 'text';
    case LongText = 'long_text';
    case Number = 'number';
    case Date = 'date';
    case Boolean = 'boolean';
    case Select = 'select';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::LongText => 'Long text',
            self::Number => 'Number',
            self::Date => 'Date',
            self::Boolean => 'Yes or no',
            self::Select => 'Choice from a list',
            self::Employee => 'Employee',
        };
    }

    /** Whether a field for this target may be of this kind: Employee is for locations only. */
    public function allowedOn(string $appliesTo): bool
    {
        return $this !== self::Employee || $appliesTo === 'location';
    }
}
