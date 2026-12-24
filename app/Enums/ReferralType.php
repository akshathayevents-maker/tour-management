<?php

namespace App\Enums;

/** How an enquiry was referred. Set from the contact's category unless staff choose. */
enum ReferralType: string
{
    case Partner = 'partner';
    case Agent = 'agent';
    case Customer = 'customer';
    case Personal = 'personal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Partner => 'Partner referral',
            self::Agent => 'Agent referral',
            self::Customer => 'Customer referral',
            self::Personal => 'Personal contact',
            self::Other => 'Other referral',
        };
    }
}
