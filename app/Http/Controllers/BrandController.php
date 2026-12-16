<?php

namespace App\Http\Controllers;

use App\Services\CurrencyCutover;
use App\Services\Desk;
use App\Services\SettingFields;
use App\Services\Settings;
use App\Services\SettingsHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class BrandController extends Controller
{
    private function scope(Request $r): ?int
    {
        Desk::check('brand.manage');
        $r->validate(['branch_id' => 'nullable|integer|min:1']);
        if (! $r->filled('branch_id')) {
            Desk::check('business.view');

            return null;
        }
        Desk::check('business.override');
        abort_unless($r->integer('branch_id') === Desk::branch(), 403);

        return Desk::branch();
    }

    public function index(Request $r)
    {
        $scope = $this->scope($r);
        $business = Settings::get();
        $current = SettingsHistory::current($scope);
        $plan = ! $scope && CurrencyCutover::allowed()
            ? CurrencyCutover::preview() : null;
        $versions = Desk::can('business.history') ? DB::table('brand_versions as v')
            ->join('users as u', 'u.id', 'v.user_id')->leftJoin('users as p', 'p.id', 'v.publisher_id')
            ->where('v.branch_id', $scope)->orderByDesc('v.id')->limit(100)
            ->get(['v.*', 'u.name as author', 'p.name as publisher'])->map(function ($version) use ($plan) {
                $version->data = json_decode($version->data, true);
                $version->changes = json_decode($version->changes, true);
                $version->cutover = $plan && $version->cutover ? json_decode($version->cutover) : null;
                if (! Desk::can('business.finance')) {
                    unset($version->data['promo_code']);
                }

                return $version;
            }) : [];
        if (! Desk::can('business.finance')) {
            unset($business['promo_code'], $current['promo_code']);
        }

        return Inertia::render('Settings', SettingFields::editor() + compact('versions', 'scope', 'business', 'current', 'plan') + [
            'revision' => SettingsHistory::token($scope), 'branchFields' => Settings::BRANCH, 'financeFields' => Settings::FINANCE,
            'publishedKeys' => array_keys(Settings::published()[0]['values'] ?? []),
        ]);
    }

    public function save(Request $r)
    {
        $scope = $this->scope($r);
        Desk::check('business.edit');
        $r->validate(['source' => 'nullable|integer', 'reason' => 'nullable|string|max:240', 'prices' => 'sometimes|array', 'fingerprint' => 'nullable|string|size:64']);
        DB::transaction(function () use ($r, $scope) {
            SettingsHistory::lock($r, $scope);
            $old = SettingsHistory::current($scope);
            $base = $old;
            if ($r->filled('source')) {
                Desk::check('business.history');
                $row = SettingsHistory::row($r->integer('source'), $scope);
                if ($row->published_at) {
                    Desk::check('business.restore');
                    SettingFields::fail('source', 'Use Restore on a published revision.');
                }
                if ($row->base_version !== Settings::baseVersion($scope)) {
                    SettingFields::fail('source', 'This draft is out of date. Start from the published settings.');
                }
                $base = $row->data;
            }
            $allowed = array_keys(Settings::defaults());
            if ($scope) {
                abort_if(array_intersect(array_keys($r->all()), array_diff($allowed, Settings::BRANCH)), 403);
                $allowed = Settings::BRANCH;
            }
            $data = SettingFields::read($r, $base, $allowed, $scope);
            $changes = SettingsHistory::changes($old, $data);
            SettingsHistory::authorize($changes, false);
            $plan = null;
            if (isset($changes['currency'])) {
                if ($old['free_delivery'] && (! $r->has('free_delivery') || $data['free_delivery'] === $old['free_delivery'])) {
                    SettingFields::fail('free_delivery', 'Enter a replacement threshold or reset it to zero before switching currencies.');
                }
                $plan = CurrencyCutover::prepare($r->input('prices', []), $r->input('fingerprint'));
            }
            $id = DB::table('brand_versions')->insertGetId([
                'user_id' => $r->user()->id, 'data' => json_encode($data, JSON_THROW_ON_ERROR), 'created_at' => now(),
                'branch_id' => $scope, 'base_version' => Settings::baseVersion($scope),
                'reason' => $r->input('reason') ?: 'Settings update',
                'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                'cutover' => $plan ? json_encode($plan, JSON_THROW_ON_ERROR) : null,
            ]);
            Desk::audit('brand.draft', 'brand', $id, ['fields' => array_keys($changes), 'scope' => $scope ?? 'business'], $scope);
        });

        return back()->with('success', 'Draft saved. Review the changes before publishing.');
    }

    public function publish(Request $r, int $id)
    {
        $scope = $this->scope($r);
        Desk::check('business.publish');
        DB::transaction(fn () => SettingsHistory::publish($r, $id, $scope));

        return back()->with('success', $scope ? 'Branch settings published.' : 'Business settings published.');
    }

    public function media(string $name)
    {
        Desk::check('brand.manage');
        Desk::check('brand.preview');
        $path = 'pending-brand/'.$name;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
