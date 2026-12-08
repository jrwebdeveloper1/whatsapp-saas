<?php

namespace App\Services\Contacts;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class PhoneNormalizer
{
    public function toE164(string $raw, string $defaultCountryCode = '1'): ?string
    {
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim($raw));

        if ($cleaned === null || $cleaned === '') {
            return null;
        }

        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+' . substr($cleaned, 2);
        }

        $util = PhoneNumberUtil::getInstance();
        $region = $util->getRegionCodeForCountryCode((int) ltrim($defaultCountryCode, '+'));
        if ($region === 'ZZ' || $region === '') {
            $region = 'US';
        }

        $candidate = str_starts_with($cleaned, '+') ? $cleaned : '+' . ltrim($cleaned, '+');

        try {
            $proto = $util->parse(str_starts_with($cleaned, '+') ? $cleaned : $cleaned, $region);
            if ($util->isValidNumber($proto)) {
                return $util->format($proto, PhoneNumberFormat::E164);
            }
        } catch (NumberParseException) {
        }

        // Fallback for synthetic/test numbers (8..15 digits)
        $digits = preg_replace('/\D/', '', $candidate);
        if ($digits !== null && strlen($digits) === 10 && ! str_starts_with($cleaned, '+')) {
            $digits = ltrim($defaultCountryCode, '+') . $digits;
        }

        if ($digits === null || strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return '+' . $digits;
    }

    public function toWaId(string $e164): string
    {
        return ltrim($e164, '+');
    }

    public function canonicalWaId(string $raw, string $defaultCountryCode = '1'): string
    {
        $e164 = $this->toE164($raw, $defaultCountryCode);

        return $e164 !== null ? $this->toWaId($e164) : (preg_replace('/\D/', '', $raw) ?? $raw);
    }
}
