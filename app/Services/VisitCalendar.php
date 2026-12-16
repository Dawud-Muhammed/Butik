<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VisitCalendar
{
    public static function zone(?int $branch = null): string
    {
        return Settings::get($branch)['timezone'];
    }

    /** A local wall time must identify exactly one instant. Suppress both copies of a repeated slot. */
    public static function wall(string $wall, string $zone, bool $required = true): ?Date
    {
        $local = Date::createFromFormat('!Y-m-d H:i', $wall, 'UTC');
        $stamp = $local->getTimestamp();
        $offsets = array_unique(array_column((new \DateTimeZone($zone))->getTransitions($stamp - 86400, $stamp + 86400) ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = Date::createFromTimestampUTC($stamp - $offset)->setTimezone($zone);
            if ($candidate->format('Y-m-d H:i') === $wall) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) === 1) {
            return $matches[0];
        }
        if ($required) {
            self::fail('This time is skipped or repeated by a clock change. Choose another time.');
        }

        return null;
    }

    public static function context(object $branch): string
    {
        return json_encode(['branch_id' => $branch->id, 'branch_name' => $branch->name, 'branch_address' => $branch->address] +
            array_intersect_key(Settings::get($branch->id), array_flip(['name', 'logo', 'timezone', 'clock', 'date_order', 'change_notice_minutes', 'early_minutes', 'grace_minutes', 'buffer_minutes', 'measurement_minutes', 'fitting_minutes', 'units'])), JSON_THROW_ON_ERROR);
    }

    public static function label(object $visit): string
    {
        $settings = json_decode($visit->context ?? '{}', true) + Settings::get($visit->branch_id);
        $date = match ($settings['date_order']) {
            'YMD' => 'Y M j', 'MDY' => 'M j, Y', default => 'j M Y'
        };

        return Date::parse($visit->starts_at, 'UTC')->setTimezone($settings['timezone'])
            ->format($date.($settings['clock'] === '12' ? ', g:i A' : ', H:i')).' '.$settings['timezone'];
    }

    public const BUSY = ['requested', 'confirmed', 'checked_in'];

    public static function fail(string $message, string $field = 'visit'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Serialize only booking mutations, including across branches for employees on two rosters. */
    public static function lock(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(427103, 3)');
    }

    public static function team(int $branchId, string $kind): array
    {
        $ids = Access::staffIds($branchId, $kind === 'fitting' ? 'fittings.record_outcome' : 'measurements.record');

        return User::whereIn('id', $ids)->where('active', true)->whereIn('kind', ['staff', 'owner'])
            ->orderByRaw("CASE WHEN kind='owner' THEN 2 WHEN id=(SELECT manager_id FROM branches WHERE id=?) THEN 1 ELSE 0 END", [$branchId])->orderBy('id')
            ->get(['id', 'name'])->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name])->all();
    }

    /** Return the actual branch-local appointment window as two instants. */
    public static function hours(object $branch, Date $day): ?array
    {
        $closed = json_decode($branch->closed_days ?? '[]', true) ?: [];
        $rules = Settings::get($branch->id);
        if (! $branch->active || in_array($day->dayOfWeekIso, $closed) || in_array($day->toDateString(), $rules['holidays'])) {
            return null;
        }
        $start = self::wall($day->toDateString().' '.substr($branch->opens_at, 0, 5), $rules['timezone'], false);
        $end = self::wall($day->toDateString().' '.substr($branch->closes_at, 0, 5), $rules['timezone'], false);

        return $start && $end && $start->lt($end) ? [$start, $end] : null;
    }

    /** Fetch overlapping periods in bulk. Names, phone numbers and absence reasons never go to the customer. */
    public static function busy(int $branchId, array $team, ?int $user, Date $start, Date $end, ?int $ignore = null): array
    {
        $rules = Settings::get($branchId);
        $buffer = $rules['buffer_minutes'] * 60;
        $ids = array_column($team, 'id');
        $active = DB::table('appointments')->whereIn('status', self::BUSY)
            ->where('starts_at', '<', $end->utc()->addHours(3))->where('ends_at', '>', $start->utc()->subHours(3))
            ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))
            ->where(function ($q) use ($ids, $user, $branchId) {
                $q->whereIn('staff_id', $ids)->orWhere('branch_id', $branchId);
                if ($user) {
                    $q->orWhere('user_id', $user);
                }
            })->get(['branch_id', 'staff_id', 'user_id', 'starts_at', 'ends_at', 'context']);
        $blocks = DB::table('appointment_blocks')->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())
            ->where(fn ($q) => $q->whereIn('staff_id', $ids)->orWhere(fn ($b) => $b->whereNull('staff_id')->where('branch_id', $branchId)))
            ->get(['staff_id', 'starts_at', 'ends_at']);
        $busy = [];
        foreach ($active->concat($blocks) as $item) {
            $global = ! $item->staff_id || ($user && ($item->user_id ?? null) == $user);
            $gap = isset($item->context) ? max($buffer, (int) (json_decode($item->context, true)['buffer_minutes'] ?? 0) * 60) : 0;
            $range = [Date::parse($item->starts_at, 'UTC')->timestamp - $gap, Date::parse($item->ends_at, 'UTC')->timestamp + $gap];
            $busy[$global ? 0 : $item->staff_id][] = $range;
            if ($rules['capacity'] && ($item->branch_id ?? null) === $branchId) {
                $busy['capacity'] = $rules['capacity'];
                $busy['bookings'][] = $range;
            }
        }

        return $busy;
    }

    public static function free(array $busy, int $staffId, Date $start, Date $end): bool
    {
        if (isset($busy['capacity'])) {
            $events = [];
            foreach ($busy['bookings'] as [$a, $b]) {
                if ($a < $end->timestamp && $b > $start->timestamp) {
                    $events[] = [max($a, $start->timestamp), 1];
                    $events[] = [$b, -1];
                }
            }
            sort($events);
            $count = 0;
            foreach ($events as [, $delta]) {
                if (($count += $delta) >= $busy['capacity']) {
                    return false;
                }
            }
        }
        foreach ([0, $staffId] as $key) {
            foreach ($busy[$key] ?? [] as [$a,$b]) {
                if ($a < $end->timestamp && $b > $start->timestamp) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function week(object $branch, Date $day, array $team, string $kind, ?int $user, ?int $ignore, bool $desk): array
    {
        $rules = Settings::get($branch->id);
        $duration = $rules[$kind.'_minutes'];
        $now = Date::now($rules['timezone']);
        $busy = self::busy($branch->id, $team, $user, $day, $day->addDays(7), $ignore);
        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $day->addDays($i);
            if ($d->gt($now->addDays($rules['horizon_days']))) {
                break;
            }
            $hours = self::hours($branch, $d);
            $slots = [];
            if ($hours) {
                [$open,$close] = $hours;
                for ($at = $open; $at->addMinutes($duration)->lte($close); $at = $at->addMinutes(30)) {
                    if (! self::wall($at->format('Y-m-d H:i'), $rules['timezone'], false) || $at->lt($now->addMinutes($desk ? 0 : $rules['lead_minutes']))) {
                        continue;
                    }
                    $ids = [];
                    foreach ($team as $s) {
                        if (self::free($busy, $s['id'], $at, $at->addMinutes($duration))) {
                            $ids[] = $s['id'];
                        }
                    }
                    if ($ids) {
                        $slots[] = ['time' => $at->format('H:i'), 'staff' => $desk ? $ids : []];
                    }
                }
            }
            $out[] = ['date' => $d->toDateString(), 'closed' => ! $hours, 'slots' => $slots];
        }

        return $out;
    }

    public static function allocate(object $branch, string $kind, ?int $user, Date $start, ?int $preferred, bool $desk, ?int $ignore = null, bool $walk = false): array
    {
        $rules = Settings::get($branch->id);
        $duration = $rules[$kind.'_minutes'];
        $now = Date::now($rules['timezone']);
        $end = $start->addMinutes($duration);
        $hours = self::hours($branch, $start);
        if (! $hours || $start->lt($hours[0]) || $end->gt($hours[1])) {
            self::fail('Choose a visit within this branch’s opening hours.');
        }
        if (! $walk && ($start->lt($now->addMinutes($desk ? 0 : $rules['lead_minutes'])) || $start->gt($now->addDays($rules['horizon_days'])->endOfDay()) || ($start->timestamp - $hours[0]->timestamp) % 1800 !== 0)) {
            self::fail('That time is no longer available. Select a new time.');
        }
        $team = self::team($branch->id, $kind);
        $busy = self::busy($branch->id, $team, $user, $start, $end, $ignore);
        foreach ($team as $person) {
            $id = $person['id'];
            if ((! $preferred || $preferred === $id) && self::free($busy, $id, $start, $end)) {
                return [$id, $end];
            }
        }
        self::fail('This time conflicts with an existing visit or staff availability. Choose a different slot or another staff member.');
    }
}
