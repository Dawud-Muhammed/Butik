<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Request-local published values. Never cache drafts, account details or credentials here. */
final class Settings
{
    public const PRESETS = [
        'ET' => ['country' => 'ET', 'currency' => 'ETB', 'symbol' => 'ETB', 'placement' => 'after', 'timezone' => 'Africa/Addis_Ababa', 'phone_code' => '+251', 'clock' => '24', 'date_order' => 'DMY', 'units' => 'cm', 'week_start' => 1, 'group' => ',', 'decimal' => '.'],
        'GB' => ['country' => 'GB', 'currency' => 'GBP', 'symbol' => '£', 'placement' => 'before', 'timezone' => 'Europe/London', 'phone_code' => '+44', 'clock' => '24', 'date_order' => 'DMY', 'units' => 'in', 'week_start' => 1, 'group' => ',', 'decimal' => '.'],
        'AE' => ['country' => 'AE', 'currency' => 'AED', 'symbol' => 'AED', 'placement' => 'after', 'timezone' => 'Asia/Dubai', 'phone_code' => '+971', 'clock' => '12', 'date_order' => 'DMY', 'units' => 'cm', 'week_start' => 1, 'group' => ',', 'decimal' => '.'],
    ];

    public const BRANCH = [
        'phone', 'email', 'address', 'timezone', 'clock', 'week_start', 'date_order', 'units',
        'measurement_minutes', 'fitting_minutes', 'lead_minutes', 'horizon_days', 'max_requests', 'buffer_minutes', 'capacity',
        'early_minutes', 'grace_minutes', 'change_notice_minutes', 'reminder_hours', 'event_buffer_days', 'holidays', 'measurement_template',
        'fitting_count', 'quote_discount_limit', 'delivery_areas', 'receipt_heading', 'exchanges_enabled',
        'tolerance', 'deposit_percent', 'hold_minutes', 'free_delivery', 'pickup', 'delivery', 'tax_label', 'tax_bps',
        'tax_inclusive', 'footer', 'notice', 'cash_enabled', 'return_days', 'email_notices', 'email_intro', 'email_footer', 'email_orders', 'email_appointments', 'email_workshop', 'reminder',
    ];

    public const FINANCE = [
        'currency', 'symbol', 'placement', 'group', 'decimal', 'tax_bps', 'tax_inclusive', 'tax_label', 'cash_enabled',
        'invoice_prefix', 'receipt_heading', 'footer', 'exchanges_enabled', 'quote_discount_limit', 'deposit_percent', 'free_delivery', 'hold_minutes', 'promo_code', 'promo_bps', 'return_days',
    ];

    private const PRIVATE_FIELDS = [
        'promo_code', 'promo_bps', 'require_staff_otp', 'email_notices', 'email_intro', 'email_footer', 'email_orders', 'email_appointments', 'email_workshop', 'reminder', 'reply_to',
        'sender_name', 'measurement_template', 'tolerance', 'sku_prefix', 'quote_discount_limit',
    ];

    public static function demo(): bool
    {
        return app()->environment(['local', 'testing', 'demo']) && (bool) config('identity.demo');
    }

    public static function active(): bool
    {
        return DB::table('installations')->whereNotNull('activated_at')->exists();
    }

    public static function precision(string $currency): int
    {
        return match ($currency) {
            'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            default => 2,
        };
    }

    public static function defaults(): array
    {
        return self::PRESETS['ET'] + [
            'name' => self::demo() ? 'Butik' : 'Your shop', 'legal_name' => '', 'business_id' => '',
            'monogram' => self::demo() ? 'B' : '', 'logo' => null, 'icon' => null, 'accent' => '#e4ba77',
            'ink' => '#100f0e', 'paper' => '#fff9ee', 'typography' => 'editorial', 'card_radius' => 14,
            'default_suit' => 'black', 'workshop_label' => 'In the workshop', 'workshop_title' => 'Made to measure',
            'workshop_black' => null, 'workshop_blue' => null, 'workshop_white' => null,
            'studio_black' => '/showroom/studios/black.png', 'studio_white' => '/showroom/studios/white.png', 'studio_blue' => '/showroom/studios/blue.png',
            'portrait' => '/showroom/looks/black-gold.png', 'tailoring_image' => '/showroom/products/suit-blue.webp',
            'featured_collection' => '', 'collection' => 'The signature collection', 'show_collection' => true, 'show_tailoring' => true,
            'black' => 'Midnight Elegance', 'blue' => 'Royal Presence', 'white' => 'Pure Distinction',
            'intro' => 'Made to your measurements, from the first fitting to the final stitch.',
            'about' => 'Explore ready-made suits and footwear, or visit our workshop for a suit made to measure.',
            'email' => '', 'phone' => '', 'social' => '', 'website' => '', 'address' => '', 'postal_required' => false,
            'policies' => 'Contact your branch about returns and adjustments before collection.',
            'pickup' => 'Bring your collection code when we confirm your order is ready.',
            'delivery' => 'Our shop arranges delivery directly. Contact your branch for details.',
            'delivery_areas' => '', 'exchanges_enabled' => true, 'receipt_heading' => '', 'web_footer' => '',
            'fitting_count' => 1, 'quote_discount_limit' => 100,
            'footer' => 'Thank you for choosing our workshop.', 'hold_minutes' => 60, 'deposit_percent' => 50,
            'notice' => '', 'size_guide' => 'Sizes are listed by product. If you are between sizes, book an in-store fitting.',
            'suit_system' => 'EU', 'shoe_system' => 'EU', 'suit_chart' => '', 'shoe_chart' => '', 'sku_prefix' => '',
            'tax_bps' => 0, 'tax_label' => 'Tax', 'tax_inclusive' => true, 'cash_enabled' => true, 'invoice_prefix' => 'INV',
            'free_delivery' => 0, 'return_days' => 14, 'promo_code' => '', 'promo_bps' => 0,
            'sender_name' => '', 'reply_to' => '', 'email_notices' => true, 'email_intro' => '', 'email_footer' => '',
            'email_orders' => true, 'email_appointments' => true, 'email_workshop' => true, 'reminder' => '',
            'change_notice_minutes' => 0, 'measurement_minutes' => 45, 'fitting_minutes' => 30, 'lead_minutes' => 30, 'horizon_days' => 90,
            'max_requests' => 2, 'early_minutes' => 30, 'grace_minutes' => 15, 'buffer_minutes' => 0,
            'capacity' => 0, 'reminder_hours' => 24, 'event_buffer_days' => 3, 'holidays' => [],
            'measurement_template' => '', 'tolerance' => 30, 'require_staff_otp' => false,
        ];
    }

    /** Reset on publication, including for in-process previews and feature tests. */
    public static function forget(): void
    {
        request()->attributes->remove('shop.published');
    }

    public static function published(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has('shop.published')) {
            return $attributes->get('shop.published');
        }

        $live = [];
        $versions = DB::table('brand_versions')
            ->whereNotNull('published_at')->distinct('branch_id')
            ->orderBy('branch_id')->orderByDesc('published_at')->orderByDesc('id')
            ->get(['branch_id', 'data', 'id']);
        foreach ($versions as $version) {
            $data = json_decode($version->data, true, flags: JSON_THROW_ON_ERROR);
            $live[$version->branch_id ?? 0] = [
                'id' => $version->id, 'values' => $version->branch_id ? Arr::only($data, self::BRANCH) : $data,
            ];
        }
        $live['installation_id'] = DB::table('installations')->value('installation_id');
        // Queue workers have a long-lived console request.
        if (! app()->runningInConsole() || request()->route()) {
            $attributes->set('shop.published', $live);
        }

        return $live;
    }

    public static function baseVersion(?int $branchId): string
    {
        $live = self::published();

        return ($live[0]['id'] ?? 0).'.'.($branchId ? $live[$branchId]['id'] ?? 0 : 0);
    }

    public static function get(?int $branchId = null): array
    {
        $live = self::published();
        $defaults = self::defaults();
        $data = array_replace($defaults, array_intersect_key($live[0]['values'] ?? [], $defaults), $branchId ? $live[$branchId]['values'] ?? [] : []);

        return $data + ['precision' => self::precision($data['currency']), 'installation_id' => $live['installation_id']];
    }

    public static function deliveryAreas(array $settings): array
    {
        $lines = preg_split('/\R/u', $settings['delivery_areas'] ?? '');

        return array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));
    }

    public static function publicData(?int $branchId = null): array
    {
        return Arr::except(self::get($branchId), self::PRIVATE_FIELDS);
    }
}
