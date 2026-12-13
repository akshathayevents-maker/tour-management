<?php

namespace App\Enums;

enum IdDocumentType: string
{
    case Passport = 'passport';
    case Aadhaar = 'aadhaar';
    case DrivingLicence = 'driving_licence';
    case VoterId = 'voter_id';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Passport => 'Passport',
            self::Aadhaar => 'Aadhaar',
            self::DrivingLicence => 'Driving licence',
            self::VoterId => 'Voter ID',
            self::Other => 'Other ID',
        };
    }
}
