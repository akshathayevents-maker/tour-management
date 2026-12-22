<?php

namespace App\Support;

/**
 * Indian GST helpers: state codes, GSTIN checks and the CGST + SGST or
 * IGST split. Everything here is optional — a company without a GSTIN
 * keeps printing a single plain "Tax" line.
 */
class Gst
{
    /** Tour operator services. */
    public const TOUR_OPERATOR_SAC = '998555';

    public const GSTIN_PATTERN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    /** GST state codes, as printed in the first two digits of a GSTIN. */
    public const STATES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
    ];

    /** Uppercase with spaces removed, or null when empty. */
    public static function normalize(?string $gstin): ?string
    {
        $gstin = strtoupper(preg_replace('/\s+/', '', (string) $gstin));

        return $gstin === '' ? null : $gstin;
    }

    public static function isValid(?string $gstin): bool
    {
        $gstin = self::normalize($gstin);

        return $gstin !== null
            && preg_match(self::GSTIN_PATTERN, $gstin) === 1
            && array_key_exists(substr($gstin, 0, 2), self::STATES);
    }

    /** The state code a GSTIN was registered in. */
    public static function stateOf(?string $gstin): ?string
    {
        $gstin = self::normalize($gstin);

        return $gstin && array_key_exists($code = substr($gstin, 0, 2), self::STATES) ? $code : null;
    }

    public static function stateName(?string $code): ?string
    {
        return $code ? (self::STATES[$code] ?? null) : null;
    }

    /** "33 – Tamil Nadu" */
    public static function stateLabel(?string $code): ?string
    {
        $name = self::stateName($code);

        return $name ? "{$code} – {$name}" : null;
    }

    /**
     * How the tax is shown. Within the company's own state it is half
     * CGST and half SGST; to another state it is all IGST. With no
     * company GSTIN it stays one plain tax line.
     *
     * @return array{cgst: ?float, sgst: ?float, igst: ?float}
     */
    public static function split(?float $taxAmount, ?string $companyGstin, ?string $companyState, ?string $placeOfSupply): array
    {
        $none = ['cgst' => null, 'sgst' => null, 'igst' => null];

        if ($taxAmount === null || blank($companyGstin)) {
            return $none;
        }

        $placeOfSupply = $placeOfSupply ?: $companyState;

        if ($companyState && $placeOfSupply !== $companyState) {
            return [...$none, 'igst' => round($taxAmount, 2)];
        }

        $cgst = round($taxAmount / 2, 2);

        return ['cgst' => $cgst, 'sgst' => round($taxAmount - $cgst, 2), 'igst' => null];
    }
}
