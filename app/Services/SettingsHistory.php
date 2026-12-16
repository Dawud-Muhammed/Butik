<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SettingsHistory
{
    public static function token(?int $scope): string
    {
        return Settings::baseVersion($scope).'.'.(DB::table('brand_versions')->where('branch_id', $scope)->max('id') ?? 0);
    }

    public static function lockCurrency(bool $exclusive): void
    {
        DB::select($exclusive
            ? 'SELECT pg_advisory_xact_lock(9810271)'
            : 'SELECT pg_advisory_xact_lock_shared(9810271)');
        Settings::forget();
    }

    public static function lock(Request $r, ?int $scope): void
    {
        self::lockCurrency(true);
        if (($r->has('revision') || $r->header('X-Inertia')) && $r->input('revision') !== self::token($scope)) {
            SettingFields::fail('revision', 'Another editor saved changes. Reload and review their work before saving.');
        }
    }

    public static function changes(array $old, array $values): array
    {
        $changes = [];
        foreach (array_keys($values + $old) as $key) {
            $before = $old[$key] ?? null;
            $after = $values[$key] ?? null;
            if ($before !== $after) {
                $changes[$key] = $key === 'promo_code'
                    ? ['before' => $before ? 'Set' : 'None', 'after' => $after ? 'Updated' : 'None']
                    : compact('before', 'after');
            }
        }

        return $changes;
    }

    public static function authorize(array $changes, bool $publish): void
    {
        Desk::check($publish ? 'business.publish' : 'business.edit');
        if (array_intersect(array_keys($changes), Settings::FINANCE)) {
            Desk::check('business.finance');
        }
        if (isset($changes['require_staff_otp'])) {
            Desk::check('business.security');
        }
        if (isset($changes['policies'])) {
            Desk::check($publish ? 'policies.publish' : 'policies.edit');
        }
        if (isset($changes['currency'])) {
            abort_unless(CurrencyCutover::allowed(), 403);
        }
    }

    public static function row(int $id, ?int $scope): object
    {
        $row = DB::table('brand_versions')->where('branch_id', $scope)->find($id);
        abort_unless($row, 404);
        $row->data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);

        return $row;
    }

    public static function current(?int $scope): array
    {
        return $scope ? (Settings::published()[$scope]['values'] ?? []) : Arr::only(Settings::get(), array_keys(Settings::defaults()));
    }

    private static function checkVisits(?int $scope, array $data, array $changes): void
    {
        if (! array_intersect(['timezone', 'holidays'], array_keys($changes))) {
            return;
        }
        VisitCalendar::lock();
        $visits = DB::table('appointments')->whereIn('status', VisitCalendar::BUSY)->where('starts_at', '>', now())
            ->when($scope, fn ($q) => $q->where('branch_id', $scope))->orderBy('starts_at')->get();
        $affected = [];
        foreach ($visits as $visit) {
            $effective = $scope ? array_replace(Settings::get(), $data) : array_replace($data, Settings::published()[$visit->branch_id]['values'] ?? []);
            $day = CarbonImmutable::parse($visit->starts_at, 'UTC')->setTimezone($effective['timezone'])->toDateString();
            if (in_array($day, $effective['holidays']) || $effective['timezone'] !== Settings::get($visit->branch_id)['timezone']) {
                $affected[] = '#'.$visit->id.' on '.$day.' at branch #'.$visit->branch_id;
            }
        }
        if ($affected) {
            SettingFields::fail('holidays', 'Review and reschedule these visits in Appointments first. '.implode(', ', array_slice($affected, 0, 15)));
        }
    }

    public static function publish(Request $r, int $id, ?int $scope): void
    {
        self::lock($r, $scope);
        $row = self::row($id, $scope);
        $old = self::current($scope);
        $data = $row->data;
        $restore = (bool) $row->published_at;
        if ($restore) {
            Desk::check('business.restore');
            // Restoration is never a way to reactivate access, external identities, payment details or a retired promotion.
            foreach (['currency', 'symbol', 'placement', 'group', 'decimal', 'free_delivery', 'cash_enabled', 'require_staff_otp', 'website', 'reply_to', 'sender_name', 'promo_code', 'promo_bps'] as $key) {
                unset($data[$key]);
                if (array_key_exists($key, $old)) {
                    $data[$key] = $old[$key];
                }
            }
        } elseif ($row->base_version !== Settings::baseVersion($scope)) {
            SettingFields::fail('revision', 'A newer version is live. Review the current settings and save a new draft.');
        }
        SettingFields::check($scope ? array_replace(Settings::get(), $data) : $data);
        $changes = self::changes($old, $data);
        self::authorize($changes, true);
        self::checkVisits($scope, $data, $changes);
        if (isset($changes['currency'])) {
            if (! $row->cutover) {
                SettingFields::fail('currency', 'Save the new currency with replacement prices first.');
            }
            CurrencyCutover::apply(json_decode($row->cutover, true));
        }
        $data = SettingFields::publishMedia($data);
        $updates = [
            'published_at' => now(), 'publisher_id' => $r->user()->id,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'changes' => json_encode(self::changes($old, $data), JSON_THROW_ON_ERROR),
        ];
        if ($restore) {
            $new = DB::table('brand_versions')->insertGetId($updates + [
                'user_id' => $r->user()->id, 'created_at' => now(), 'branch_id' => $scope,
                'reason' => 'Restored revision #'.$id, 'base_version' => Settings::baseVersion($scope),
            ]);
        } else {
            DB::table('brand_versions')->where('id', $id)->update($updates);
            $new = $id;
        }
        Settings::forget();
        Desk::audit($restore ? 'brand.restore' : 'brand.publish', 'brand', $new, [
            'source' => $id, 'scope' => $scope ?? 'business', 'fields' => array_keys($changes),
        ], $scope);
    }
}
