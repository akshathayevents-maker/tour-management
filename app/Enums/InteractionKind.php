<?php

namespace App\Enums;

enum InteractionKind: string
{
    case Call = 'call';
    case WhatsApp = 'whatsapp';
    case Meeting = 'meeting';
    case Email = 'email';
    case Introduction = 'introduction';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Call',
            self::WhatsApp => 'WhatsApp',
            self::Meeting => 'Meeting',
            self::Email => 'Email',
            self::Introduction => 'Introduction',
            self::Other => 'Other',
        };
    }

    /** Past tense, for the timeline: "Called", "Met". */
    public function done(): string
    {
        return match ($this) {
            self::Call => 'Called',
            self::WhatsApp => 'WhatsApp chat',
            self::Meeting => 'Met',
            self::Email => 'Emailed',
            self::Introduction => 'Introduction',
            self::Other => 'Note',
        };
    }
}
