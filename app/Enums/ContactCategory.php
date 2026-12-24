<?php

namespace App\Enums;

/** What a contact is to the business. Decides how a referral from them is labelled by default. */
enum ContactCategory: string
{
    case ReferralPartner = 'referral_partner';
    case Agent = 'agent';
    case Corporate = 'corporate';
    case Hotel = 'hotel';
    case Transport = 'transport';
    case Tourism = 'tourism';
    case PastCustomer = 'past_customer';
    case Personal = 'personal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ReferralPartner => 'Referral partner',
            self::Agent => 'Travel agent',
            self::Corporate => 'Corporate contact',
            self::Hotel => 'Hotel or resort',
            self::Transport => 'Transport operator',
            self::Tourism => 'Local tourism',
            self::PastCustomer => 'Past customer',
            self::Personal => 'Personal contact',
            self::Other => 'Other',
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::ReferralPartner => 'Referral partners',
            self::Agent => 'Travel agents',
            self::Corporate => 'Corporate contacts',
            self::Hotel => 'Hotels and resorts',
            self::Transport => 'Transport operators',
            self::Tourism => 'Local tourism',
            self::PastCustomer => 'Past customers',
            self::Personal => 'Personal contacts',
            self::Other => 'Other contacts',
        };
    }

    public function hue(): string
    {
        return match ($this) {
            self::ReferralPartner => 'green',
            self::Agent => 'blue',
            self::Corporate => 'navy',
            self::Hotel, self::Transport => 'indigo',
            self::Tourism => 'purple',
            self::PastCustomer => 'amber',
            self::Personal, self::Other => 'slate',
        };
    }

    public function referralType(): ReferralType
    {
        return match ($this) {
            self::ReferralPartner, self::Hotel, self::Transport, self::Tourism, self::Corporate => ReferralType::Partner,
            self::Agent => ReferralType::Agent,
            self::PastCustomer => ReferralType::Customer,
            self::Personal => ReferralType::Personal,
            self::Other => ReferralType::Other,
        };
    }
}
