<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

final class Phone
{
    /** Keep original display input. This normalization is only for matching, never authentication. */
    public static function key(string $phone, ?array $s = null): string
    {
        $s ??= Settings::get();
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '+')) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }
        $local = in_array($s['country'], ['ET', 'GB', 'AE'], true) ? preg_replace('/^0/', '', $digits) : $digits;

        return $s['phone_code'].$local;
    }

    /** Add within a grouped search predicate after applying the record access scope. */
    public static function orWhereMatches(Builder $query, string $input, ?array $s = null): void
    {
        if (! preg_match('/^\+?[0-9() -]+$/D', $input)) {
            return;
        }
        $s ??= Settings::get();
        $digits = preg_replace('/\D/', '', $input);
        $code = ltrim($s['phone_code'], '+');
        $number = str_starts_with($digits, $code) ? '+'.$digits : self::key($input, $s);
        $local = str_starts_with($number, $s['phone_code']) ? substr($number, strlen($s['phone_code'])) : ltrim($number, '+');
        if (strlen($local) >= 4) {
            $query->orWhereRaw("regexp_replace(phone, '[^0-9]', '', 'g') LIKE ?", ['%'.$local.'%']);
        }
    }

    public static function check(?string $phone, ?array $s = null): void
    {
        if ($phone === null) {
            return;
        }
        $s ??= Settings::get();
        $key = self::key($phone, $s);
        $local = str_starts_with($key, $s['phone_code']);
        $length = strlen($key) - strlen($s['phone_code']);
        $range = match ($s['country']) {
            'ET' => [9, 9], 'GB' => [9, 10], 'AE' => [8, 9], default => [5, 14],
        };
        if (! preg_match('/^\+?[0-9() -]+$/D', $phone) || ! preg_match('/^\+[1-9]\d{6,14}$/D', $key)
            || ($local && ($length < $range[0] || $length > $range[1]))) {
            throw ValidationException::withMessages(['phone' => 'Enter a local phone number or an international number including the calling code.']);
        }
    }
}
