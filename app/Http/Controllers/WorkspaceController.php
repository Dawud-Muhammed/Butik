<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Money;
use App\Services\Phone;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class WorkspaceController extends Controller
{
    public function selectBranch(Request $r)
    {
        Desk::check('branches.switch');
        $id = $r->integer('branch_id');
        abort_unless(in_array($id, array_column(Desk::branches(), 'id'), true), 403);
        $old = Desk::branch();
        session(['branch_id' => $id]);
        Desk::audit('branches.switch', 'branch', $id, ['previous' => $old], $id);

        return redirect('/desk');
    }

    public function inbox()
    {
        return Inertia::render('Inbox', ['messages' => Desk::notices()->orderByDesc('id')->paginate(25)]);
    }

    public function read(Request $r)
    {
        Desk::notices()->whereNull('read_at')->when($r->filled('id'), fn ($q) => $q->where('id', $r->integer('id')))->update(['read_at' => now()]);

        return back();
    }

    public function account(Request $r)
    {
        if ($r->user()->kind !== 'customer') {
            return redirect('/desk');
        }
        $id = $r->user()->id;
        $orders = DB::table('orders')->where('user_id', $id)->latest('id')->limit(5)
            ->get(['id', 'number', 'total', 'paid', 'status', 'created_at', 'receipt_header'])
            ->each(function ($order) {
                $order->format = array_intersect_key(json_decode($order->receipt_header, true),
                    array_flip(['currency', 'symbol', 'precision', 'group', 'decimal', 'placement']));
                unset($order->receipt_header);
            });
        $visits = DB::table('appointments AS a')->join('branches AS b', 'b.id', '=', 'a.branch_id')->where('a.user_id', $id)
            ->whereIn('a.status', ['requested', 'confirmed', 'checked_in'])->orderBy('a.starts_at')->get(['a.id', 'a.starts_at', 'a.kind', 'a.status', 'b.name', 'a.context', 'a.branch_id'])
            ->each(function ($visit) {
                $visit->timezone = json_decode($visit->context, true)['timezone'] ?? Settings::get($visit->branch_id)['timezone'];
                unset($visit->context);
            });

        return Inertia::render('Account', compact('orders', 'visits'));
    }

    public function overview(Request $r)
    {
        $id = Desk::branch();
        $region = Settings::get($id);
        $day = CarbonImmutable::now($region['timezone'])->startOfDay();
        $date = $day->toDateString();
        $cards = [];
        $add = function ($name, $value, $href, $hint) use (&$cards) {
            $cards[] = compact('name', 'value', 'href', 'hint');
        };
        $orders = Desk::can('orders.view');
        if ($orders && Desk::can('payments.approve')) {
            $count = DB::table('payments')->where('branch_id', $id)->whereIn('status', ['submitted', 'review'])->distinct()->count('order_id');
            $add('Transfer reviews', $count, '/desk/orders?review=1', 'Payments');
        }
        if ($orders && (Desk::can('refunds.approve') || Desk::can('refunds.record_payout'))) {
            $count = DB::table('refunds')->where('branch_id', $id)->whereIn('status', ['requested', 'approved'])->distinct()->count('order_id');
            $add('Orders with open refunds', $count, '/desk/orders?refund=1', 'Aftercare');
        }
        if (Desk::can('appointments.view')) {
            $q = DB::table('appointments')->where('branch_id', $id);
            $count = (clone $q)->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())->count();
            $add('Visits today', $count, '/desk/appointments?on='.$date, 'Calendar');
            $add('Waiting for confirmation', (clone $q)->where('status', 'requested')->count(), '/desk/appointments?filter=requested', 'Calendar');
            $missed = (clone $q)->where('status', 'no_show')->whereNull('follow_up')->count();
            if ($missed) {
                $add('Missed visits to follow up', $missed, '/desk/appointments?filter=follow_up', 'Calendar');
            }
        }
        if ($orders) {
            $q = DB::table('orders')->where('branch_id', $id);
            $counts = (clone $q)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
            $states = [];
            if (Desk::can('orders.accept')) {
                $states['requested'] = 'Review requests';
            }
            if (Desk::can('payments.record_cash')) {
                $states['accepted'] = 'Awaiting payment';
            }
            if (Desk::can('orders.prepare')) {
                $states['confirmed'] = 'Confirmed orders';
            }
            if (Desk::can('orders.mark_ready')) {
                $states['preparing'] = 'In preparation';
            }
            if (Desk::can('orders.handover')) {
                $states['ready'] = 'Ready for handover';
            }
            foreach ($states as $state => $label) {
                $add($label, $counts[$state] ?? 0, '/desk/orders?status='.$state, 'Orders');
            }
            if (Desk::can('orders.cancel')) {
                $add('Cancellation requests', $q->whereNotNull('cancellation')->count(), '/desk/orders?cancel=1', 'Aftercare');
            }
        }
        if (Desk::can('jobs.view') || Desk::can('jobs.view_assigned') || Desk::can('materials.reserve')) {
            $q = DB::table('jobs')->where('branch_id', $id)->whereNotIn('status', ['ready', 'completed', 'cancelled']);
            // Match the workshop's visibility, including measurers who also hold jobs.view.
            $assigned = Desk::can('jobs.view_assigned') && ! Desk::can('jobs.assign');
            if ($assigned) {
                $uid = $r->user()->id;
                $q->where(fn ($q) => $q->where('measurer_id', $uid)->orWhere('staff_id', $uid)->orWhere('inspector_id', $uid));
            }
            $stats = $q->selectRaw("COUNT(*) AS open_count, COUNT(*) FILTER (WHERE due_date < ?) AS late,
                COUNT(*) FILTER (WHERE blocker IS NOT NULL) AS blocked,
                COUNT(*) FILTER (WHERE status='inspection') AS inspection", [$date])->first();
            $add($assigned ? 'My open jobs' : 'Open tailoring jobs', $stats->open_count, '/desk/tailoring?filter=open', 'Workshop');
            $add('Past the due date', $stats->late, '/desk/tailoring?filter=late', 'Workshop');
            $add('Blocked jobs', $stats->blocked, '/desk/tailoring?filter=blocked', 'Workshop');
            if (Desk::can('inspections.pass')) {
                $add('Awaiting inspection', $stats->inspection, '/desk/tailoring?filter=inspection', 'Workshop');
            }
        }
        if (Desk::can('stock.view')) {
            $q = DB::table('inventory as i')->where('i.branch_id', $id);
            $low = (clone $q)->join('variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('i.enabled', true)->where('v.active', true)->where('p.status', '!=', 'archived')
                ->whereRaw('i.physical - i.reserved - i.unavailable <= i.threshold')->count();
            $add('Running low', $low, '/desk/stock?filter=low', 'Inventory');
            $add('Reserved units', $q->sum('i.reserved'), '/desk/stock?filter=reserved', 'Inventory');
        }
        if (Desk::can('reports.cash')) {
            $paid = DB::table('payments as p')->join('orders as o', 'p.order_id', '=', 'o.id')
                ->where('p.branch_id', $id)->where('p.status', 'verified')
                ->where('p.verified_at', '>=', $day->utc())->where('p.verified_at', '<', $day->addDay()->utc())
                ->selectRaw("o.receipt_header->>'currency' currency, (o.receipt_header->>'precision')::int AS precision, SUM(p.verified_amount) amount")
                ->groupByRaw("o.receipt_header->>'currency', (o.receipt_header->>'precision')::int")->get();
            $amounts = $paid->map(fn ($row) => Money::format($row->amount, array_replace($region, [
                'symbol' => $row->currency ?? $region['symbol'],
                'currency' => $row->currency ?? $region['currency'],
                'precision' => $row->precision ?? $region['precision'],
            ])));
            $add('Applied today', $amounts->isEmpty() ? Money::format(0, $region) : $amounts->join(' · '),
                "/desk/reports?report=payments&from=$date&to=$date", 'Receipts');
        }

        return Inertia::render('Overview', [
            'cards' => $cards, 'day' => $day->toDateString(),
            'updates' => Desk::notices()->latest('id')->limit(7)->get(['id', 'title', 'body', 'url', 'read_at', 'created_at']),
        ]);
    }

    private function people()
    {
        $id = Desk::branch();

        return DB::table('users')->where('kind', 'customer')->where(function ($q) use ($id) {
            foreach (['orders', 'appointments', 'jobs'] as $t) {
                $q->orWhereIn('id', DB::table($t)->where('branch_id', $id)->whereNotNull('user_id')->select('user_id'));
            }
        });
    }

    public function customers(Request $r)
    {
        Desk::check('customers.view');
        $q = $this->people();
        $search = trim($r->string('q'));
        if ($search !== '') {
            Desk::check('customers.search');
            $needle = '%'.addcslashes($search, '\\%_').'%';
            $q->where(function ($q) use ($needle, $search) {
                $q->where('name', 'ilike', $needle)->orWhere('phone', 'ilike', $needle)->orWhere('email', 'ilike', $needle);
                Phone::orWhereMatches($q, $search, Settings::get(Desk::branch()));
            });
        }
        $id = Desk::branch();
        $items = $q->orderBy('name')->orderBy('id')->paginate(30, ['id', 'name', 'email', 'phone'])->withQueryString();
        $ids = $items->pluck('id');
        $visits = Desk::can('appointments.view')
            ? DB::table('appointments')->where('branch_id', $id)->whereIn('user_id', $ids)
                ->groupBy('user_id')->selectRaw('user_id, count(*) visits')->pluck('visits', 'user_id')
            : null;
        $orders = Desk::can('orders.view')
            ? DB::table('orders')->where('branch_id', $id)->whereIn('user_id', $ids)
                ->latest('id')->get(['id', 'number', 'status', 'user_id'])->groupBy('user_id')
            : collect();
        foreach ($items as $row) {
            $row->visits = $visits?->get($row->id, 0);
            $row->orders = $orders->get($row->id, []);
        }

        return Inertia::render('Customers', ['items' => $items, 'query' => $search]);
    }

    public function contact(Request $r, int $id)
    {
        Desk::check('customers.view');
        Desk::check('notifications.contact_customer');
        abort_unless($this->people()->where('id', $id)->exists(), 404);
        $message = $r->validate(['message' => 'required|string|max:500'])['message'];
        $location = collect(Desk::branches())->firstWhere('id', Desk::branch());
        Desk::notify($id, 'Message from '.$location->name, $message, '/account');
        Desk::audit('customer.contact', 'user', $id);

        return back()->with('success', 'Message added to the customer inbox.');
    }
}
