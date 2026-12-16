<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Desk;
use App\Services\Money;
use App\Services\ReportData;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    public function reports(Request $request): Response|StreamedResponse
    {
        return $this->show($request, false);
    }

    public function audit(Request $request): Response|StreamedResponse
    {
        return $this->show($request, true);
    }

    private function show(Request $request, bool $audit): Response|StreamedResponse
    {
        $catalogue = [];
        foreach (ReportData::CATALOGUE as $key => [$permission, $group, $title]) {
            if (($key === 'audit') !== $audit) {
                continue;
            }
            if (Desk::can($permission) || ($audit && Desk::can('audit.view_all'))) {
                $catalogue[$key] = compact('title', 'group');
            }
        }

        $name = $audit ? 'audit' : $request->query('report', array_key_first($catalogue));
        abort_unless(is_string($name) && isset($catalogue[$name]), 403);
        [$permission, , , $dateLabel, $description] = ReportData::CATALOGUE[$name];
        $input = $request->validate([
            'scope' => ['nullable', 'string', 'regex:/^(all|[1-9]\d{0,17})$/'],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:9999-12-31'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:9999-12-31', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'value' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ]);
        $scope = $input['scope'] ?? (string) Desk::branch();
        [$locations, $ids, $canExport, $cost] = $this->scope($request, $permission, $scope, $audit);
        $exporting = $request->routeIs('desk.*.csv');
        abort_if($exporting && ! $canExport, 403);

        $today = CarbonImmutable::now(Settings::get($scope === 'all' ? null : $ids[0])['timezone']);
        $defaultPeriod = $dateLabel && ! $request->hasAny(['from', 'to']);
        $filters = [
            'scope' => $scope,
            'from' => $defaultPeriod ? $today->subDays(29)->toDateString() : ($dateLabel ? ($input['from'] ?? '') : ''),
            'to' => $defaultPeriod ? $today->toDateString() : ($dateLabel ? ($input['to'] ?? '') : ''),
            'q' => $input['q'] ?? '',
            'value' => $input['value'] ?? '',
        ];
        $global = $scope === 'all' && $request->user()->kind === 'owner';
        $data = new ReportData($name, $ids, $filters, $cost, $global);
        if ($exporting) {
            return $this->csv($data, $name, $filters, $ids, $audit);
        }

        $page = $data->rows()->paginate(20);
        $columns = $data->columns;
        $records = array_map(fn ($row) => $this->present($row, $columns), $page->items());
        $pageInfo = [
            'page' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(),
        ];

        return Inertia::render('Reports', compact(
            'catalogue', 'name', 'dateLabel', 'description', 'columns', 'locations', 'filters', 'records', 'canExport', 'pageInfo'
        ) + [
            'today' => $today->toDateString(),
            'metrics' => $data->totals(),
            'facet' => $data->facet,
            'options' => $data->options(),
        ]);
    }

    /** Check the section grant and extended access in each branch independently. */
    private function scope(Request $request, string $permission, string $scope, bool $audit): array
    {
        $combined = $audit ? 'audit.view_all' : 'reports.all_branches';
        $expand = Desk::can($combined);
        $owner = $request->user()->kind === 'owner';
        $candidates = $owner
            ? DB::table('branches')->orderBy('name')->get(['id', 'name', 'active'])
            : collect(Desk::branches());
        $grants = Access::permissionsByBranch($request->user(), array_column($candidates->all(), 'id'));
        $can = fn (string $key, int $id) => in_array($key, $grants[$id] ?? [], true);
        $locations = [];
        $eligible = [];
        foreach ($candidates as $branch) {
            $id = (int) $branch->id;
            if ($id !== Desk::branch() && (! $expand || ! $can($combined, $id))) {
                continue;
            }
            if (! $can($permission, $id) && ! ($audit && $can('audit.view_all', $id))) {
                continue;
            }
            $eligible[] = $id;
            $locations[] = ['value' => (string) $id, 'label' => $branch->name.($branch->active ? '' : ' (closed)')];
        }
        if ($expand) {
            array_unshift($locations, ['value' => 'all', 'label' => $owner ? 'All branches' : 'All permitted branches']);
        }
        abort_unless(in_array($scope, array_column($locations, 'value'), true), 403);
        $ids = $scope === 'all' ? $eligible : [(int) $scope];
        $export = $audit ? 'audit.export' : ($scope === 'all' ? 'reports.export_all' : 'reports.export_branch');
        $allow = true;
        $cost = true;
        foreach ($ids as $id) {
            $allow = $allow && $can($export, $id);
            $cost = $cost && $can('stock.see_cost', $id);
        }

        return [$locations, $ids, $allow, $cost];
    }

    /** Project only displayed fields, even when a subquery carries additional sort or aggregate values. */
    private function present(object $row, array $columns): array
    {
        $result = isset($row->precision) ? ['precision' => (int) $row->precision] : [];
        foreach ($columns as $column) {
            $key = $column['key'];
            $value = $row->$key;
            if ($value !== null && $column['type'] === 'datetime') {
                $instant = CarbonImmutable::parse($value, 'UTC');
                $result[$key.'_utc'] = $instant->format('Y-m-d H:i:s');
                $value = $instant->setTimezone($row->timezone)->format('Y-m-d H:i:s');
            } elseif ($key === 'details') {
                $safe = $this->safeChanges(json_decode($value, true, flags: JSON_THROW_ON_ERROR), $row->timezone);
                $value = $safe ? json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /** Positive list for audit display and export, including nested before/after values. */
    private function safeChanges(array $details, string $zone): array
    {
        $keys = [
            'before', 'after', 'previous', 'new', 'old', 'reason', 'action', 'status', 'active', 'enabled', 'threshold',
            'revision', 'quantity', 'variant_id', 'staff_id', 'role_id', 'branch_id', 'starts_at', 'date', 'from', 'to',
            'total', 'paid', 'amount', 'adjustment', 'received', 'expected', 'counted', 'security_changed', 'scope',
            'version', 'report', 'grants', 'invitation', 'previous_ids', 'name', 'fields', 'reference', 'role', 'key',
        ];
        $result = [];
        foreach ($details as $key => $value) {
            if (! is_int($key) && ! in_array($key, $keys, true)) {
                continue;
            }
            if (is_array($value)) {
                $result[$key] = $this->safeChanges($value, $zone);
            } elseif (in_array($key, ['total', 'paid', 'amount', 'adjustment'], true) && is_int($value)) {
                // A historical event without a snapshot must never be relabelled in today's currency.
                $result[$key] = isset($details['currency'], $details['precision'])
                    ? Money::major($value, ['precision' => $details['precision']]).' '.$details['currency']
                    : $value.' minor units';
            } elseif ($key === 'starts_at' && $value) {
                $result[$key] = CarbonImmutable::parse($value, 'UTC')->setTimezone($zone)->format('Y-m-d H:i:s');
            } elseif (! is_string($value) || ! preg_match('~https?://|/storage/|/private/~i', $value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function csv(ReportData $data, string $name, array $filters, array $ids, bool $audit): StreamedResponse
    {
        $rows = $data->rows();
        $branch = $filters['scope'] === 'all' ? Desk::branch() : $ids[0];
        Desk::audit($audit ? 'audit.export' : 'reports.export', 'report', $name,
            array_intersect_key($filters, array_flip(['scope', 'from', 'to'])), $branch);

        $file = $name.'-'.$filters['scope'].'-'.now(Settings::get($branch)['timezone'])->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows, $data) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $headers = array_column($data->columns, 'label');
            fputcsv($out, $headers, ',', '"', '', "\r\n");
            foreach ($rows->cursor() as $row) {
                $record = $this->present($row, $data->columns);
                $fields = [];
                foreach ($data->columns as $column) {
                    $value = $record[$column['key']];
                    if ($value !== null && $column['type'] === 'money') {
                        $value = Money::major($value, ['precision' => $record['precision']]);
                    } elseif (is_string($value) && preg_match('/^[\p{Z}\p{C}]*[=+@\-]/u', $value)) {
                        $value = "'".$value;
                    }
                    $fields[] = $value;
                }
                fputcsv($out, $fields, ',', '"', '', "\r\n");
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
