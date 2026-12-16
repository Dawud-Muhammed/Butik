<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class Money
{
    /** HTML numeric inputs use a decimal point, independent of the receipt separators. */
    public static function parse(string|int $input, ?array $settings = null, string $field = 'amount'): int
    {
        $places = ($settings ?? Settings::get())['precision'];
        $parts = explode('.', trim((string) $input), 2);
        if (! preg_match('/^\d{1,12}(?:\.\d+)?$/D', trim((string) $input)) || strlen(rtrim($parts[1] ?? '', '0')) > $places) {
            throw ValidationException::withMessages([$field => "Use a non-negative amount with up to $places decimal places."]);
        }

        return (int) ($parts[0].str_pad(substr($parts[1] ?? '', 0, $places), $places, '0'));
    }

    public static function major(int|string $value, ?array $settings = null): string
    {
        $places = ($settings ?? Settings::get())['precision'];
        $digits = str_pad(ltrim((string) $value, '-'), $places + 1, '0', STR_PAD_LEFT);

        return ($value < 0 ? '-' : '').($places ? substr($digits, 0, -$places).'.'.substr($digits, -$places) : $digits);
    }

    public static function format(int|string $value, ?array $settings = null): string
    {
        $s = $settings ?? Settings::get();
        $symbol = $s['symbol'] ?? $s['currency'];
        $group = match ($s['group'] ?? ',') {
            'space' => ' ', 'none' => '', default => $s['group'] ?? ','
        };
        $parts = explode('.', self::major($value, $s));
        $number = preg_replace('/\B(?=(\d{3})+(?!\d))/', $group, ltrim($parts[0], '-'));
        if ((int) ($parts[1] ?? 0)) {
            $number .= ($s['decimal'] ?? '.').$parts[1];
        }

        return ($value < 0 ? '-' : '').(($s['placement'] ?? 'after') === 'before' ? $symbol.$number : $number.' '.$symbol);
    }

    /** Round half up without multiplying the entire minor-unit amount by the rate. */
    public static function portion(int $amount, int $rate, int $scale = 10000): int
    {
        return intdiv($amount, $scale) * $rate + intdiv(($amount % $scale) * $rate + intdiv($scale, 2), $scale);
    }
}
