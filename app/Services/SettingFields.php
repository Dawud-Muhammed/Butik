<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The setup wizard and settings editor share field labels, options and validation. */
final class SettingFields
{
    public const MEDIA = ['icon', 'logo', 'studio_black', 'studio_white', 'studio_blue', 'portrait', 'tailoring_image', 'workshop_black', 'workshop_blue', 'workshop_white'];

    public const SECTIONS = [
        'Identity' => [
            'name' => ['Trading name', 'text', 'required|string|max:40'],
            'legal_name' => ['Legal name', 'text', 'nullable|string|max:160'],
            'business_id' => ['Business registration or tax ID', 'text', 'nullable|string|max:80'],
            'monogram' => ['Monogram', 'text', 'nullable|string|max:4'],
            'logo' => ['Shop logo', 'image', '2 MB maximum'],
            'icon' => ['Browser icon', 'image', '800 KB maximum'],
            'phone' => ['Phone', 'tel', 'nullable|string|max:32'],
            'email' => ['Public email', 'email', 'nullable|email|max:180'],
            'address' => ['Business address', 'textarea', 'nullable|string|max:240'],
            'social' => ['Social profile', 'url', 'nullable|url:https,http|max:255'],
        ],
        'Region' => [
            'country' => ['Country code', 'text', 'required|string|size:2|alpha:ascii', 'Use the two-letter country code.'],
            'currency' => ['Selling currency', 'text', 'required|string|size:3|alpha:ascii', 'Use the three-letter currency code.'],
            'symbol' => ['Currency symbol or code', 'text', 'required|string|max:8'],
            'placement' => ['Currency placement', ['before', 'after']],
            'group' => ['Thousands separator', [',', '.', 'space', 'none']],
            'decimal' => ['Decimal separator', ['.', ',']],
            'timezone' => ['Time zone', 'timezone', 'required|timezone'],
            'date_order' => ['Date order', ['DMY', 'MDY', 'YMD']],
            'clock' => ['Clock format (hours)', ['12', '24']],
            'week_start' => ['First day of week', 'number', 'required|integer|between:1,7', 'Monday is 1 and Sunday is 7.'],
            'phone_code' => ['Calling code', 'tel', 'required|regex:/^\+[1-9]\d{0,3}$/D'],
            'units' => ['Measurement unit', ['cm', 'in']],
            'postal_required' => ['Require postal code for delivery', 'checkbox'],
        ],
        'Products' => [
            'suit_system' => ['Clothing sizes', ['EU', 'UK', 'US', 'Custom']],
            'shoe_system' => ['Footwear sizes', ['EU', 'UK', 'US', 'Custom']],
            'suit_chart' => ['Clothing chart', 'textarea', 'nullable|string|max:3000', 'One size per line, with measurements and units.'],
            'shoe_chart' => ['Footwear chart', 'textarea', 'nullable|string|max:3000', 'Use the manufacturer’s measurements.'],
            'size_guide' => ['Size guide introduction', 'textarea', 'required|string|max:1600'],
            'sku_prefix' => ['Required prefix for new SKUs', 'text', 'nullable|string|alpha_dash:ascii|max:20'],
        ],
        'Appointments' => [
            'measurement_minutes' => ['Measurement visit (minutes)', 'number', 'required|integer|between:5,300'],
            'fitting_minutes' => ['Fitting (minutes)', 'number', 'required|integer|between:5,300'],
            'lead_minutes' => ['Minimum notice (minutes)', 'number', 'required|integer|between:0,10080'],
            'horizon_days' => ['Booking horizon (days)', 'number', 'required|integer|between:1,365'],
            'buffer_minutes' => ['Time between visits (minutes)', 'number', 'required|integer|between:0,180'],
            'max_requests' => ['Upcoming measurements per customer', 'number', 'required|integer|between:1,20'],
            'change_notice_minutes' => ['Changes and cancellations (minutes)', 'number', 'required|integer|between:0,10080', 'Minimum notice for a customer to change or cancel their visit online.'],
            'early_minutes' => ['Early check-in (minutes)', 'number', 'required|integer|between:0,180'],
            'grace_minutes' => ['Late arrival grace (minutes)', 'number', 'required|integer|between:0,180'],
            'reminder_hours' => ['Reminder lead time (hours)', 'number', 'required|integer|between:1,168'],
            'capacity' => ['Concurrent visits', 'number', 'required|integer|between:0,500', 'Set 0 to use all available qualified staff.'],
            'holidays' => ['Closures and holidays', 'dates', 'array|max:365', 'One YYYY-MM-DD date per line. Review upcoming appointments before publishing.'],
        ],
        'Tailoring' => [
            'fitting_count' => ['Required fitting approvals per garment', 'number', 'required|integer|between:1,5'],
            'quote_discount_limit' => ['Discount before supervisor approval (%)', 'number', 'required|integer|between:0,100'],
            'deposit_percent' => ['Default deposit (%)', 'number', 'required|integer|between:1,100', 'A branch measurement template may set its own deposit. Existing quotes are unchanged.'],
            'event_buffer_days' => ['Event buffer (working days)', 'number', 'required|integer|between:0,90'],
            'measurement_template' => ['Additional required readings', 'textarea', 'nullable|string|max:900', 'One label per line. Keep customer readings in their private record.'],
            'tolerance' => ['Recheck changes above (mm)', 'number', 'required|integer|between:1,500'],
        ],
        'Sales' => [
            'hold_minutes' => ['Initial payment window (minutes)', 'number', 'required|integer|between:10,1440'],
            'free_delivery' => ['Free delivery from (minor units)', 'number', 'required|integer|between:0,100000000000', 'Set 0 to charge the branch delivery fee on all deliveries.'],
            'exchanges_enabled' => ['Allow equal-price exchanges', 'checkbox', '', 'Applies to new orders. Existing orders retain their original terms.'],
            'return_days' => ['Return window (days)', 'number', 'required|integer|between:0,365'],
            'promo_code' => ['Promotion code', 'text', 'nullable|string|alpha_dash:ascii|max:40'],
            'promo_bps' => ['Discount (basis points)', 'number', 'required|integer|between:0,9999', '100 basis points equal 1%. Clear the code and set 0 to disable.'],
            'pickup' => ['Collection instructions', 'textarea', 'required|string|max:700'],
            'delivery_areas' => ['Delivery areas', 'textarea', 'nullable|string|max:5000', 'One area per line. Leave blank for unrestricted delivery. All areas use the branch delivery fee and free delivery threshold.'],
            'delivery' => ['Delivery instructions', 'textarea', 'required|string|max:700'],
            'policies' => ['Returns, refunds and exchanges', 'textarea', 'required|string|max:5000'],
        ],
        'Finance' => [
            'cash_enabled' => ['Accept cash at the counter', 'checkbox'],
            'tax_label' => ['Tax name', 'text', 'required|string|max:40'],
            'tax_bps' => ['Tax rate (basis points)', 'number', 'required|integer|between:0,10000', 'Enter 1500 for 15%.'],
            'tax_inclusive' => ['Prices already include tax', 'checkbox'],
            'invoice_prefix' => ['Invoice prefix', 'text', 'required|alpha_dash:ascii|max:12'],
            'receipt_heading' => ['Receipt heading', 'text', 'nullable|string|max:100'],
            'footer' => ['Receipt footer', 'textarea', 'nullable|string|max:180'],
        ],
        'Appearance' => [
            'default_suit' => ['Starting suit', ['black', 'white', 'blue']],
            'workshop_title' => ['Workshop heading', 'text', 'required|string|max:60'],
            'workshop_label' => ['Workshop label', 'text', 'required|string|max:45'],
            'workshop_black' => ['Midnight workshop', 'image', '5 MB maximum'],
            'workshop_blue' => ['Royal workshop', 'image', '5 MB maximum'],
            'workshop_white' => ['Ivory workshop', 'image', '5 MB maximum'],
            'typography' => ['Type pairing', ['editorial', 'classic', 'modern']],
            'ink' => ['Dark background', 'color', 'required|regex:/^#[a-f0-9]{6}$/iD'],
            'paper' => ['Light background', 'color', 'required|regex:/^#[a-f0-9]{6}$/iD'],
            'accent' => ['Highlight', 'color', 'required|regex:/^#[a-f0-9]{6}$/iD'],
            'card_radius' => ['Card corner radius (px)', 'number', 'required|integer|between:0,36'],
            'web_footer' => ['Storefront footer', 'textarea', 'nullable|string|max:240'],
            'notice' => ['Announcement', 'textarea', 'nullable|string|max:130'],
            'featured_collection' => ['Featured collection name', 'text', 'nullable|string|max:150', 'Enter the exact collection name from your catalogue. Leave blank to include all collections.'],
            'portrait' => ['Sign-in portrait', 'image', '5 MB maximum'],
            'tailoring_image' => ['Tailoring example', 'image', '5 MB maximum'],
            'collection' => ['Featured collection heading', 'text', 'required|string|max:55'],
            'black' => ['Black suit headline', 'text', 'required|string|max:35'],
            'blue' => ['Blue suit headline', 'text', 'required|string|max:35'],
            'white' => ['Ivory suit headline', 'text', 'required|string|max:35'],
            'studio_black' => ['Black suit studio', 'image', '5 MB maximum'],
            'studio_blue' => ['Blue suit studio', 'image', '5 MB maximum'],
            'studio_white' => ['Ivory suit studio', 'image', '5 MB maximum'],
            'intro' => ['Tailoring introduction', 'textarea', 'required|string|max:350'],
            'show_collection' => ['Show featured products on the homepage', 'checkbox'],
            'show_tailoring' => ['Show tailoring on the homepage', 'checkbox'],
        ],
        'Communication' => [
            'sender_name' => ['Sender name', 'text', 'nullable|string|max:80'],
            'reply_to' => ['Reply address', 'email', 'nullable|email|max:180'],
            'email_notices' => ['Send email copies of inbox notices', 'checkbox'],
            'email_orders' => ['Email order updates', 'checkbox'],
            'email_appointments' => ['Email appointment updates', 'checkbox'],
            'email_workshop' => ['Email workshop updates', 'checkbox'],
            'reminder' => ['Visit reminder instructions', 'textarea', 'nullable|string|max:350', 'Short instructions to include with the scheduled appointment reminder.'],
            'email_intro' => ['Email introduction', 'textarea', 'nullable|string|max:500'],
            'email_footer' => ['Email signature', 'textarea', 'nullable|string|max:500'],
        ],
        'Security' => [
            'require_staff_otp' => ['Require email verification at every staff sign-in', 'checkbox', '', 'Owners and payment reviewers always require verification outside the demo.'],
        ],
        'Discovery' => [
            'website' => ['Preferred public origin', 'url', 'nullable|url:https|max:255', 'HTTPS origin only. DNS, certificates and domain ownership must be verified separately.'],
            'about' => ['About the business', 'textarea', 'required|string|max:2400'],
        ],
    ];

    public static function editor(): array
    {
        $sections = [];
        foreach (self::SECTIONS as $section => $fields) {
            foreach ($fields as $key => $field) {
                $sections[$section][$key] = [
                    'label' => $field[0], 'type' => $field[1],
                    'help' => $field[1] === 'image' ? $field[2] : ($field[3] ?? ''),
                ];
            }
        }

        return ['sections' => $sections, 'presets' => Settings::PRESETS, 'timezones' => timezone_identifiers_list()];
    }

    /** Only allow known types and values. Paths always come from an authorized existing revision or a new upload. */
    public static function read(Request $r, array $base, array $allowed, ?int $branchId = null): array
    {
        $all = array_merge(...array_values(self::SECTIONS));
        $input = $r->only($allowed);
        $rules = [];
        foreach ($allowed as $key) {
            $field = $all[$key];
            $type = $field[1];
            if ($type === 'image') {
                $limit = match ($key) {
                    'logo' => 2000, 'icon' => 800, default => 5120,
                };
                $r->validate([$key.'_upload' => 'nullable|image|mimes:jpg,jpeg,png,webp|dimensions:max_width=6400,max_height=6400|max:'.$limit]);
                unset($input[$key]);

                continue;
            }
            if (! array_key_exists($key, $input)) {
                continue;
            }
            $rules[$key] = match (true) {
                is_array($type) => ['required', Rule::in($type)],
                $type === 'checkbox' => 'required|boolean',
                default => $field[2],
            };
            if ($type === 'dates') {
                if (! is_array($input[$key])) {
                    $input[$key] = preg_split('/[\s,]+/', (string) $input[$key], flags: PREG_SPLIT_NO_EMPTY);
                }
                $rules[$key.'.*'] = 'distinct|date_format:Y-m-d';
            }
        }
        $data = Validator::make($input, $rules)->validate();
        foreach ($data as $key => $value) {
            $data[$key] = match ($all[$key][1]) {
                'checkbox' => (bool) $value, 'number' => (int) $value, 'dates' => array_values($value),
                default => (string) $value,
            };
        }
        foreach (['country', 'currency', 'promo_code'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = strtoupper($data[$key]);
            }
        }
        if ($branchId) {
            $inherit = $r->validate(['inherit' => 'sometimes|array', 'inherit.*' => 'in:'.implode(',', Settings::BRANCH)])['inherit'] ?? [];
            $data = Arr::except(array_replace($base, $data), $inherit);
            self::check(array_replace(Settings::get(), $data));
        } else {
            $data = Arr::only(array_replace($base, $data), array_keys($all));
            self::check($data);
        }
        foreach (array_intersect(self::MEDIA, $allowed) as $key) {
            if ($r->boolean('remove_'.$key)) {
                $data[$key] = Settings::defaults()[$key];
            } elseif ($file = $r->file($key.'_upload')) {
                $path = $file->store('pending-brand', 'local');
                abort_unless($path, 503, 'The private upload could not be saved.');
                $data[$key] = '/desk/settings/media/'.basename($path);
            }
        }

        return $data;
    }

    public static function check(array $data): void
    {
        $areas = Settings::deliveryAreas($data);
        if (count($areas) > 80 || count(array_unique(array_map('mb_strtolower', $areas))) !== count($areas)) {
            self::fail('delivery_areas', 'Enter up to 80 different delivery areas.');
        }
        foreach ($areas as $area) {
            if (mb_strlen($area) > 100 || preg_match('/[\p{Cc}]/u', $area)) {
                self::fail('delivery_areas', 'Use up to 100 characters per area without tabs or control characters.');
            }
        }
        if ($data['group'] === $data['decimal']) {
            self::fail('decimal', 'Use different decimal and thousands separators.');
        }
        if ($data['website'] && ! preg_match('~^https://[a-z0-9.-]+/?$~iD', $data['website'])) {
            self::fail('website', 'Enter an HTTPS origin without paths, credentials or query parameters.');
        }
        if ((bool) strlen($data['promo_code']) !== ($data['promo_bps'] > 0)) {
            self::fail('promo_code', 'Enter both a promotion code and a discount, or clear both.');
        }
        foreach (preg_split('/\R/', $data['measurement_template'], flags: PREG_SPLIT_NO_EMPTY) as $field) {
            if (! preg_match('/^[\pL ]{1,50}$/uD', $field) || ! trim($field)) {
                self::fail('measurement_template', 'Use letters and spaces only, up to 50 characters per label.');
            }
        }
        foreach (['paper', 'accent'] as $key) {
            if (self::lum($data[$key]) < self::lum($data['ink']) * 4.5) {
                self::fail($key, 'Choose a lighter color or darken the background to reach 4.5:1 contrast.');
            }
        }
    }

    private static function lum(string $color): float
    {
        $channels = array_map(function ($hex) {
            $value = hexdec($hex) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return 0.05 + 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function publishMedia(array $data): array
    {
        foreach (self::MEDIA as $key) {
            if (str_starts_with($data[$key] ?? '', '/desk/settings/media/')) {
                $name = basename($data[$key]);
                $source = Storage::disk('local')->readStream('pending-brand/'.$name);
                abort_unless($source && Storage::disk('public')->put('brand/'.$name, $source), 503, 'Re-upload this image to publish.');
                $data[$key] = '/storage/brand/'.$name;
            }
        }

        return $data;
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
