<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A report has one scoped source for the grid, summaries and export.
 * All SQL identifiers and aggregate expressions below are application constants.
 */
final class ReportData
{
    // Permission, menu section, title, local date filter, explanation.
    public const CATALOGUE = [
        'sales' => ['reports.branch_sales', 'Sales', 'Completed sales', 'Handover', 'Each collected order counts once at the agreed total. Payments and refunds have separate ledgers.'],
        'orders' => ['reports.branch_sales', 'Sales', 'Order book', 'Order', 'Current state of orders opened in this period. Requested and quoted amounts are still provisional.'],
        'branches' => ['reports.branch_sales', 'Sales', 'Branch performance', 'Handover', 'Completed orders and gross sales by branch and sales channel, including delivery and price adjustments.'],
        'products' => ['reports.branch_sales', 'Sales', 'Product performance', 'Handover', 'Original item prices before order adjustments and delivery. Returns show all units returned to date against those sales.'],
        'payments' => ['reports.cash', 'Money', 'Verified payments', 'Verification', 'Confirmed receipts include deposits. Excess is money received above the balance and is separate from the amount applied.'],
        'outstanding' => ['reports.cash', 'Money', 'Outstanding balances', null, 'Accepted orders with money still due. Proof under review does not reduce the balance until verified.'],
        'refunds' => ['reports.cash', 'Money', 'Refunds', 'Payout', 'Only completed payouts affect the amount returned. Pending decisions are listed separately under Refund requests.'],
        'refund-requests' => ['reports.cash', 'Money', 'Refund requests', 'Request', 'Review active and resolved claims by request date. Approved amounts still await payment.'],
        'shifts' => ['reports.cash', 'Money', 'Cash shifts', 'Opening', 'Cash is counted against the expected amount at close. A negative difference indicates a shortage.'],
        'inventory' => ['reports.inventory', 'Stock', 'Inventory valuation', null, 'Physical units at current prices. Retail value includes reserved and unavailable stock. Cost requires separate permission.'],
        'low-stock' => ['reports.inventory', 'Stock', 'Low stock', null, 'Enabled variants at or below the branch threshold. Available stock excludes holds and unavailable units.'],
        'movements' => ['reports.inventory', 'Stock', 'Stock movements', 'Movement', 'The quantity belongs to the operation shown. Physical, held and unavailable counts are the balances after that operation.'],
        'workshop' => ['reports.workshop', 'Workshop', 'Workshop performance', 'Original promise', 'On time means marked ready by the original promised date at the branch. Only jobs already marked ready enter this rate.'],
        'uncollected' => ['reports.workshop', 'Workshop', 'Awaiting collection', null, 'Handmade orders marked ready that are still at the shop. Waiting time is counted in local calendar days.'],
        'materials' => ['reports.workshop', 'Workshop', 'Material use', 'Reconciliation', 'Each settled issue separates cloth used, waste and returned remnants. Metres and pieces have separate totals.'],
        'visits' => ['reports.workshop', 'Workshop', 'Appointments', 'Visit', 'Scheduled measurements and fittings by local visit date, including cancellations and missed visits.'],
        'activity' => ['reports.branch_sales', 'Operations', 'Staff activity', 'Activity', 'Staff actions grouped by actor and record type. Only the audit viewer shows individual changes.'],
        'audit' => ['audit.view_branch', 'Operations', 'Audit history', 'Activity', 'Recorded actions and selected changes. Private evidence, credentials and measurement values are excluded.'],
    ];

    private const MONEY = [
        'total', 'delivery', 'adjustment', 'gross', 'paid', 'due', 'received', 'applied', 'excess',
        'amount', 'opening', 'expected', 'counted', 'difference', 'retail', 'cost', 'payout',
    ];

    private readonly Builder $query;

    public readonly array $columns;

    public readonly ?string $facet;

    private array $metrics;

    private array $sort;

    private readonly bool $hasMoney;

    /** @var array<int, string> */
    private array $zones = [];

    public function __construct(
        private readonly string $name,
        private readonly array $branches,
        private readonly array $filters,
        private readonly bool $showCost,
        private readonly bool $includeGlobal,
    ) {
        foreach ($branches as $id) {
            $this->zones[$id] = Settings::get($id)['timezone'];
        }
        [$query, $labels, $this->metrics, $this->facet, $this->sort] = match ($name) {
            'sales', 'orders', 'branches', 'products', 'outstanding' => $this->orders(),
            'payments' => $this->payments(),
            'refunds', 'refund-requests' => $this->refunds(),
            'shifts' => $this->shifts(),
            'inventory', 'low-stock', 'movements' => $this->inventory(),
            'workshop', 'uncollected' => $this->workshop(),
            'materials' => $this->materials(),
            'visits' => $this->visits(),
            'activity', 'audit' => $this->history(),
        };
        // Snapshot currency belongs to the issued order, including subsequent refunds.
        // Group at the source as well as in the summaries to avoid merging old and new prices.
        $this->hasMoney = (bool) array_intersect(self::MONEY, array_keys($labels));
        if ($this->hasMoney) {
            $live = Settings::get();
            if ($name === 'inventory') {
                $query->selectRaw('?::text currency, ?::int AS precision', [$live['currency'], $live['precision']]);
            } else {
                $currency = $name === 'shifts' ? 's.currency' : "o.receipt_header->>'currency'";
                $precision = $name === 'shifts' ? 's.precision' : "(o.receipt_header->>'precision')::int";
                $query->selectRaw("COALESCE($currency, ?) currency, COALESCE($precision, ?) AS precision", [$live['currency'], $live['precision']]);
                if (in_array($name, ['branches', 'products'], true)) {
                    $query->groupByRaw("$currency, $precision");
                }
            }
            $labels['currency'] = 'Currency';
        }
        if (array_filter(array_keys($labels), fn ($key) => str_ends_with($key, '_at'))) {
            [$zone, $bindings] = $this->zoneExpression();
            $query->selectRaw("$zone timezone", $bindings);
            $labels['timezone'] = 'Time zone';
        }

        $this->columns = array_map(fn ($key, $label) => [
            'key' => $key, 'label' => $label, 'type' => match (true) {
                in_array($key, self::MONEY, true) => 'money',
                str_ends_with($key, '_at') => 'datetime',
                $key === 'status' => 'status',
                default => 'text',
            },
        ], array_keys($labels), array_values($labels));

        $this->query = DB::query()->fromSub($query, 'report_rows');
        if ($filters['q'] !== '') {
            $needle = '%'.addcslashes($filters['q'], '\\%_').'%';
            $this->query->where(function (Builder $q) use ($labels, $needle) {
                foreach (array_keys($labels) as $key) {
                    if (in_array($key, ['details', 'ip'], true)) {
                        continue;
                    }
                    $q->orWhereRaw('CAST("'.$key.'" AS text) ILIKE ?', [$needle]);
                }
            });
        }
    }

    public function options(): array
    {
        if (! $this->facet) {
            return [];
        }

        return (clone $this->query)->whereNotNull($this->facet)
            ->distinct()->orderBy($this->facet)->pluck($this->facet)->all();
    }

    public function rows(): Builder
    {
        $rows = clone $this->query;
        if ($this->facet && $this->filters['value'] !== '') {
            $rows->where($this->facet, $this->filters['value']);
        }
        foreach ($this->sort as $key => $direction) {
            $rows->orderBy($key, $direction);
        }

        return $rows->orderByDesc('row_id');
    }

    public function totals(): array
    {
        $q = $this->rows()->reorder();
        foreach ($this->metrics as $index => [, $expression]) {
            $q->selectRaw("$expression AS m$index");
        }
        if ($this->hasMoney) {
            $q->addSelect(['currency', 'precision'])->groupBy('currency', 'precision')->orderBy('currency');
        }
        $rows = $q->get();
        $result = [];
        // Retain useful zero metrics when the selected period is empty.
        foreach ($rows->isEmpty() ? [(object) []] : $rows as $row) {
            foreach ($this->metrics as $index => $metric) {
                $type = $metric[2] ?? 'number';
                $result[] = [
                    'label' => $metric[0].($rows->count() > 1 ? ' · '.$row->currency : ''),
                    'value' => $row->{'m'.$index} ?? ($type === 'rate' ? null : 0),
                    'type' => $type,
                    'currency' => $row->currency ?? null,
                    'precision' => $row->precision ?? null,
                ];
            }
        }

        return $result;
    }

    private function zoneExpression(): array
    {
        // All values are bindings. Report queries always alias the branch table to b.
        $sql = 'CASE b.id';
        $values = [];
        foreach ($this->zones as $id => $zone) {
            $sql .= ' WHEN ?::bigint THEN ?::text';
            array_push($values, $id, $zone);
        }
        $values[] = Settings::get()['timezone'];

        return [$sql.' ELSE ?::text END', $values];
    }

    // Convert local midnights to UTC independently for each zone, including 23/25-hour days.
    // Keep comparisons on bare timestamp columns so the branch/time indexes remain usable.
    private function source(string $table, string $branch, ?string $date = null): Builder
    {
        $byZone = [];
        foreach ($this->zones as $id => $zone) {
            $byZone[$zone][] = $id;
        }
        $global = Settings::get()['timezone'];
        if ($this->includeGlobal && $this->name === 'audit') {
            $byZone[$global] ??= [];
        }

        return DB::table($table)->leftJoin('branches as b', 'b.id', '=', $branch)
            ->where(function (Builder $query) use ($byZone, $branch, $date, $global) {
                foreach ($byZone as $zone => $ids) {
                    $query->orWhere(function (Builder $q) use ($ids, $zone, $branch, $date, $global) {
                        $q->where(function (Builder $scope) use ($ids, $branch, $zone, $global) {
                            $scope->whereIn($branch, $ids);
                            if ($this->includeGlobal && $this->name === 'audit' && $zone === $global) {
                                $scope->orWhereNull($branch);
                            }
                        });
                        if (! $date) {
                            return;
                        }
                        foreach (['from', 'to'] as $bound) {
                            if (! $this->filters[$bound]) {
                                continue;
                            }
                            $at = CarbonImmutable::parse($this->filters[$bound], $zone)->startOfDay();
                            if ($bound === 'to') {
                                $at = $at->addDay();
                            }
                            $q->where($date, $bound === 'from' ? '>=' : '<',
                                str_ends_with($date, '_date') ? $at->toDateString() : $at->utc());
                        }
                    });
                }
            });
    }

    private function orders(): array
    {
        $date = match ($this->name) {
            'orders' => 'o.created_at',
            'outstanding' => null,
            default => 'o.completed_at',
        };
        $q = $this->source('orders as o', 'o.branch_id', $date);
        $base = ['number' => 'Order', 'branch' => 'Branch', 'channel' => 'Channel'];
        if ($this->name === 'orders') {
            return [
                $q->selectRaw('o.id row_id, o.created_at, o.number, b.name branch, o.kind channel, o.status, o.method, o.total, o.completed_at'),
                ['created_at' => 'Opened'] + $base + ['status' => 'Status', 'method' => 'Handover', 'total' => 'Order amount', 'completed_at' => 'Completed'],
                [['Orders', 'COUNT(*)'], ['Completed', "COUNT(*) FILTER (WHERE status = 'completed')"],
                    ['Cancelled', "COUNT(*) FILTER (WHERE status = 'cancelled')"], ['Awaiting acceptance', "COUNT(*) FILTER (WHERE status IN ('requested','quoted'))"]],
                'status', ['created_at' => 'desc'],
            ];
        }
        if ($this->name === 'outstanding') {
            return [
                $q->whereIn('o.status', Sales::WAITING)->whereColumn('o.paid', '<', 'o.total')
                    ->selectRaw('o.id row_id, o.number, b.name branch, o.kind channel, o.status, o.total, o.paid, o.total-o.paid due, o.created_at'),
                $base + ['status' => 'Status', 'total' => 'Agreed', 'paid' => 'Applied', 'due' => 'Due', 'created_at' => 'Opened'],
                [['Orders', 'COUNT(*)'], ['Agreed', 'SUM(total)', 'money'], ['Applied', 'SUM(paid)', 'money'], ['Still due', 'SUM(due)', 'money']],
                'status', ['due' => 'desc'],
            ];
        }
        $q->where('o.status', 'completed')->whereNotNull('o.completed_at');
        if ($this->name === 'branches') {
            return [
                $q->selectRaw('MAX(o.id) row_id, b.name branch, b.code, o.kind channel, COUNT(*) orders, SUM(o.total) gross, SUM(o.delivery_fee) delivery, SUM(o.adjustment) adjustment')
                    ->groupBy('b.id', 'o.kind'),
                ['branch' => 'Branch', 'code' => 'Code', 'channel' => 'Channel', 'orders' => 'Orders', 'gross' => 'Gross sales', 'delivery' => 'Delivery', 'adjustment' => 'Adjustments'],
                [['Branches', 'COUNT(DISTINCT code)'], ['Orders', 'SUM(orders)'], ['Gross sales', 'SUM(gross)', 'money'], ['Delivery', 'SUM(delivery)', 'money']],
                'channel', ['gross' => 'desc'],
            ];
        }
        if ($this->name === 'products') {
            return [
                $q->join('order_lines as l', 'l.order_id', '=', 'o.id')
                    ->selectRaw('MAX(l.id) row_id, b.name branch, l.sku, l.name product, l.size, SUM(l.quantity) units, SUM(l.returned) returned, SUM(l.quantity*l.price) gross')
                    ->groupBy('b.id', 'l.variant_id', 'l.sku', 'l.name', 'l.size'),
                ['product' => 'Product', 'sku' => 'SKU', 'size' => 'Size', 'branch' => 'Branch', 'units' => 'Sold', 'returned' => 'Returned', 'gross' => 'Item sales'],
                [['Units sold', 'SUM(units)'], ['Returned', 'SUM(returned)'], ['Kept', 'SUM(units-returned)'], ['Item sales', 'SUM(gross)', 'money']],
                'size', ['units' => 'desc', 'gross' => 'desc'],
            ];
        }

        return [
            $q->selectRaw('o.id row_id, o.completed_at, o.number, b.name branch, o.kind channel, o.method, o.delivery_fee delivery, o.adjustment, o.total'),
            ['completed_at' => 'Completed'] + $base + ['method' => 'Handover', 'delivery' => 'Delivery', 'adjustment' => 'Adjustment', 'total' => 'Gross sales'],
            [['Gross sales', 'SUM(total)', 'money'], ['Completed orders', 'COUNT(*)'], ['Delivery', 'SUM(delivery)', 'money'], ['Adjustments', 'SUM(adjustment)', 'money']],
            'channel', ['completed_at' => 'desc'],
        ];
    }

    private function payments(): array
    {
        $q = $this->source('payments as p', 'p.branch_id', 'p.verified_at')
            ->join('orders as o', 'o.id', '=', 'p.order_id')->whereColumn('p.branch_id', 'o.branch_id')
            ->where('p.status', 'verified')->whereNotNull('p.verified_at')
            ->leftJoin('users as u', 'u.id', '=', 'p.verified_by');

        return [
            $q->selectRaw('p.id row_id, p.verified_at, p.receipt, o.number, b.name branch, p.provider, u.name verifier,
                p.verified_amount+p.excess received, p.verified_amount applied, p.excess'),
            ['verified_at' => 'Verified', 'receipt' => 'Receipt', 'number' => 'Order', 'branch' => 'Branch', 'provider' => 'Provider', 'verifier' => 'Verified by', 'received' => 'Received', 'applied' => 'Applied', 'excess' => 'Excess'],
            [['Received', 'SUM(received)', 'money'], ['Applied', 'SUM(applied)', 'money'], ['Excess', 'SUM(excess)', 'money'], ['Receipts', 'COUNT(*)']],
            'provider', ['verified_at' => 'desc'],
        ];
    }

    private function refunds(): array
    {
        $settled = $this->name === 'refunds';
        $date = $settled ? 'r.refunded_at' : 'r.created_at';
        $q = $this->source('refunds as r', 'r.branch_id', $date)
            ->join('orders as o', 'o.id', '=', 'r.order_id')->whereColumn('r.branch_id', 'o.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.paid_by')
            ->when($settled, fn ($q) => $q->where('r.status', 'refunded')->whereNotNull('r.refunded_at'));

        return [
            $q->selectRaw("r.id row_id, $date event_at, o.number, b.name branch, r.status, r.amount, u.name cashier,
                CASE WHEN r.status = 'refunded' THEN r.amount ELSE 0 END payout"),
            ['event_at' => $settled ? 'Paid' : 'Requested', 'number' => 'Order', 'branch' => 'Branch', 'status' => 'Status', 'amount' => 'Amount', 'cashier' => 'Paid by'],
            $settled ? [['Paid out', 'SUM(payout)', 'money'], ['Refunds', 'COUNT(*)'], ['Orders', 'COUNT(DISTINCT number)']]
                : [['Requests', 'COUNT(*)'], ['In review', "SUM(amount) FILTER (WHERE status='requested')", 'money'],
                    ['Awaiting payout', "SUM(amount) FILTER (WHERE status='approved')", 'money'], ['Paid out', 'SUM(payout)', 'money']],
            $settled ? null : 'status', ['event_at' => 'desc'],
        ];
    }

    private function shifts(): array
    {
        $q = $this->source('shifts as s', 's.branch_id', 's.created_at')
            ->join('users as u', 'u.id', '=', 's.user_id');

        return [
            $q->selectRaw("s.id row_id, s.created_at, s.closed_at, b.name branch, u.name cashier, s.opening, s.expected, s.counted, s.counted-s.expected difference,
                CASE WHEN s.closed_at IS NULL THEN 'open' WHEN s.reviewer_id IS NOT NULL THEN 'reviewed'
                WHEN s.counted<>s.expected THEN 'discrepancy' ELSE 'balanced' END status"),
            ['created_at' => 'Opened', 'cashier' => 'Cashier', 'branch' => 'Branch', 'status' => 'Status', 'opening' => 'Opening', 'expected' => 'Expected', 'counted' => 'Counted', 'difference' => 'Difference', 'closed_at' => 'Closed'],
            [['Shifts', 'COUNT(*)'], ['Open', "COUNT(*) FILTER (WHERE status='open')"], ['Need review', "COUNT(*) FILTER (WHERE status='discrepancy')"], ['Net difference', 'SUM(difference)', 'money']],
            'status', ['created_at' => 'desc'],
        ];
    }

    private function inventory(): array
    {
        $base = ['sku' => 'SKU', 'product' => 'Product', 'size' => 'Size', 'branch' => 'Branch'];
        $counts = ['physical' => 'Physical', 'reserved' => 'Held', 'unavailable' => 'Unavailable'];
        $history = $this->name === 'movements';
        $q = $this->source($history ? 'stock_movements as i' : 'inventory as i', 'i.branch_id', $history ? 'i.created_at' : null)
            ->join('variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->selectRaw('i.id row_id, b.name branch, v.sku, v.size, p.name product, i.physical, i.reserved, i.unavailable');

        if ($history) {
            return [
                $q->leftJoin('users as u', 'u.id', '=', 'i.user_id')
                    ->selectRaw('i.created_at, i.type operation, i.quantity, i.reference, u.name actor'),
                ['created_at' => 'Recorded', 'operation' => 'Operation', 'quantity' => 'Quantity'] + $base + $counts + ['reference' => 'Reference', 'actor' => 'Actor'],
                [['Entries', 'COUNT(*)'], ['SKUs', 'COUNT(DISTINCT sku)'], ['Received', "SUM(quantity) FILTER (WHERE operation='receive')"], ['Issued', "SUM(quantity) FILTER (WHERE operation='issue')"]],
                'operation', ['created_at' => 'desc'],
            ];
        }
        $q->selectRaw('p.category, i.physical-i.reserved-i.unavailable available, i.threshold');
        $labels = $base + ['category' => 'Category', 'available' => 'Available'] + $counts + ['threshold' => 'Threshold'];
        if ($this->name === 'low-stock') {
            return [
                $q->where('i.enabled', true)->where('v.active', true)->where('p.status', '!=', 'archived')
                    ->whereRaw('i.physical-i.reserved-i.unavailable <= i.threshold'),
                $labels,
                [['Stock lines', 'COUNT(*)'], ['Out of stock', 'COUNT(*) FILTER (WHERE available=0)'], ['Held units', 'SUM(reserved)'], ['Unavailable', 'SUM(unavailable)']],
                'category', ['available' => 'asc', 'sku' => 'asc'],
            ];
        }
        $metrics = [['Physical units', 'SUM(physical)'], ['Available', 'SUM(available)'], ['Retail value', 'SUM(retail)', 'money']];
        $q->selectRaw('i.physical * v.price retail');
        $labels['retail'] = 'Retail value';
        if ($this->showCost) {
            $q->selectRaw('i.physical * v.cost cost');
            $labels['cost'] = 'Cost value';
            $metrics[] = ['Cost value', 'SUM(cost)', 'money'];
        }

        return [$q, $labels, $metrics, 'category', ['retail' => 'desc']];
    }

    private function workshop(): array
    {
        $waiting = $this->name === 'uncollected';
        $q = $this->source('jobs as j', 'j.branch_id', $waiting ? null : 'j.original_due_date')
            ->leftJoin('users as u', 'u.id', '=', 'j.staff_id')
            ->selectRaw('j.id row_id, b.name branch, j.number, j.status, j.ready_at, j.due_date, j.original_due_date, u.name lead');
        $labels = ['number' => 'Job', 'branch' => 'Branch', 'lead' => 'Lead tailor', 'original_due_date' => 'Original promise', 'due_date' => 'Current due', 'ready_at' => 'Ready'];
        [$zone, $params] = $this->zoneExpression();
        $localReady = "(j.ready_at AT TIME ZONE 'UTC' AT TIME ZONE ($zone))::date";
        $localToday = "(?::timestamp AT TIME ZONE 'UTC' AT TIME ZONE ($zone))::date";
        $bindings = [now('UTC'), ...$params, ...$params];
        if ($waiting) {
            return [
                $q->where('j.status', 'ready')->selectRaw("$localToday - $localReady waiting", $bindings),
                $labels + ['waiting' => 'Days waiting'],
                [['Uncollected', 'COUNT(*)'], ['Over a week', 'COUNT(*) FILTER (WHERE waiting>7)'], ['Longest wait in days', 'MAX(waiting)']],
                null, ['waiting' => 'desc'],
            ];
        }

        return [
            $q->whereNotNull('j.original_due_date')->selectRaw("
                CASE WHEN j.status='cancelled' THEN 'cancelled'
                    WHEN j.ready_at IS NULL THEN CASE WHEN j.original_due_date < $localToday THEN 'overdue' ELSE 'pending' END
                    WHEN $localReady <= j.original_due_date THEN 'on time' ELSE 'late' END timeliness,
                (SELECT COUNT(*) FROM workshop_events w WHERE w.job_id = j.id AND w.action LIKE '%→ alteration') rework",
                $bindings),
            ['number' => 'Job', 'status' => 'Stage', 'timeliness' => 'Original promise met'] + $labels + ['rework' => 'Rework cycles'],
            [['Jobs', 'COUNT(*)'], ['Ready on time', "ROUND(100.0 * COUNT(*) FILTER (WHERE timeliness='on time') / NULLIF(COUNT(*) FILTER (WHERE timeliness IN ('late','on time')),0),1)", 'rate'],
                ['Overdue', "COUNT(*) FILTER (WHERE timeliness='overdue')"], ['Rework cycles', 'SUM(rework)']],
            'timeliness', ['original_due_date' => 'desc'],
        ];
    }

    private function materials(): array
    {
        $q = $this->source('jobs as j', 'j.branch_id', 'm.updated_at')
            ->join('job_materials as m', 'm.job_id', '=', 'j.id')->join('cloth_rolls as r', 'r.id', '=', 'm.roll_id')
            ->whereColumn('j.branch_id', 'r.branch_id')->where('m.state', 'settled');

        return [
            $q->selectRaw('m.id row_id, m.updated_at, b.name branch, j.number, r.code, r.unit,
                ROUND(m.quantity/1000.0,3) issued, ROUND(m.used/1000.0,3) consumed, ROUND(m.waste/1000.0,3) waste, ROUND(m.remnant/1000.0,3) remnant'),
            ['updated_at' => 'Settled', 'number' => 'Job', 'branch' => 'Branch', 'code' => 'Roll', 'unit' => 'Unit', 'issued' => 'Issued', 'consumed' => 'Used', 'waste' => 'Waste', 'remnant' => 'Remnant'],
            [['Issues', 'COUNT(*)'], ['Used (m)', "SUM(consumed) FILTER (WHERE unit='m')"], ['Waste (m)', "SUM(waste) FILTER (WHERE unit='m')"], ['Wasted pieces', "SUM(waste) FILTER (WHERE unit<>'m')"]],
            'unit', ['updated_at' => 'desc'],
        ];
    }

    private function visits(): array
    {
        $q = $this->source('appointments as a', 'a.branch_id', 'a.starts_at')
            ->leftJoin('users as u', 'u.id', '=', 'a.staff_id');

        return [
            $q->selectRaw('a.id row_id, a.id, b.name branch, a.starts_at, a.kind, a.status, u.name host, a.checked_in_at, a.completed_at'),
            ['starts_at' => 'Scheduled', 'id' => 'Visit', 'branch' => 'Branch', 'kind' => 'Visit type', 'host' => 'Staff', 'status' => 'Status', 'checked_in_at' => 'Checked in', 'completed_at' => 'Completed'],
            [['Visits', 'COUNT(*)'], ['Completed', "COUNT(*) FILTER (WHERE status='completed')"], ['Missed', "COUNT(*) FILTER (WHERE status='no_show')"], ['Cancelled', "COUNT(*) FILTER (WHERE status='cancelled')"]],
            'status', ['starts_at' => 'desc'],
        ];
    }

    private function history(): array
    {
        $q = $this->source('audit_entries as a', 'a.branch_id', 'a.created_at')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            // Freeze the upper bound before recording this download, including grouped activity.
            ->where('a.id', '<=', DB::table('audit_entries')->max('id') ?? 0);
        if ($this->name === 'activity') {
            return [
                $q->whereIn('u.kind', ['staff', 'owner'])
                    ->selectRaw('MAX(a.id) row_id, u.id, u.name actor, b.name branch, a.subject, COUNT(*) actions, MAX(a.created_at) last_at')
                    ->groupBy('u.id', 'b.id', 'a.subject'),
                ['actor' => 'Staff', 'id' => 'Staff ID', 'branch' => 'Branch', 'subject' => 'Record type', 'actions' => 'Actions', 'last_at' => 'Most recent'],
                [['Staff', 'COUNT(DISTINCT id)'], ['Record types', 'COUNT(DISTINCT subject)'], ['Actions', 'SUM(actions)']],
                'subject', ['actions' => 'desc'],
            ];
        }

        return [
            $q->selectRaw("a.id row_id, a.id, a.created_at, a.user_id, COALESCE(u.name,'System') actor,
                COALESCE(b.name,'Business') branch, a.action, a.subject, a.reference, a.details, a.ip"),
            ['created_at' => 'Recorded', 'actor' => 'Actor', 'branch' => 'Branch', 'action' => 'Action', 'subject' => 'Record type', 'reference' => 'Record', 'details' => 'Changes', 'ip' => 'Client IP', 'id' => 'Entry', 'user_id' => 'User ID'],
            [['Events', 'COUNT(*)'], ['People', 'COUNT(DISTINCT user_id)'], ['Record types', 'COUNT(DISTINCT subject)'], ['Exports', "COUNT(*) FILTER (WHERE action IN ('reports.export','audit.export'))"]],
            'subject', ['created_at' => 'desc'],
        ];
    }
}
