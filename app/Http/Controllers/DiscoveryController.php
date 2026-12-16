<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Discovery;
use App\Services\DiscoveryHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class DiscoveryController extends Controller
{
    private const PROTECTED = ['google', 'bing', 'analytics', 'merchant', 'profile', 'referrals'];

    public function index()
    {
        Desk::check('seo.manage');
        $site = Discovery::current();
        $analytics = Desk::can('analytics.manage');
        $history = DB::table('discovery_revisions as v')
            ->join('users as author', 'author.id', '=', 'v.author_id')
            ->leftJoin('users as publisher', 'publisher.id', '=', 'v.publisher_id')
            ->orderByDesc('v.id')->limit(100)
            ->get(['v.*', 'author.name as author', 'publisher.name as publisher'])
            ->map(function ($row) use ($analytics) {
                $row->data = json_decode($row->data, true);
                if (! $analytics) {
                    $row->data = Arr::except($row->data, self::PROTECTED);
                }

                return $row;
            });
        $pages = collect($site->pages)->map(fn ($page) => Arr::only($page, ['key', 'name', 'path', 'generated', 'edit', 'date', 'paragraphs'])
            + ['article' => (bool) $page['branch'] || str_starts_with($page['key'], '/')]);
        $referrals = $analytics ? DB::table('search_referrals')->where('day', '>=', today($site->brand['timezone'])->subDays(29)->toDateString())
            ->selectRaw('source, sum(visits) AS count')->groupBy('source')->pluck('count', 'source') : [];

        return Inertia::render('Discovery', [
            'savedRevision' => session('discovery.revision'),
            'pages' => $pages, 'history' => $history, 'referrals' => $referrals, 'origin' => $site->origin,
            'analytics' => $analytics, 'options' => $analytics ? $site->options : Arr::except($site->options, self::PROTECTED),
            'versions' => $site->versions->pluck('id', 'scope'), 'images' => $site->images,
            'live' => $site->live, 'verified' => $site->verified, 'issues' => DiscoveryHealth::issues($site),
            'aliases' => DB::table('product_aliases')->get(),
            'archived' => DB::table('products')->where('status', 'archived')->get(['id', 'name', 'slug']),
        ]);
    }

    private function checkChanges(string $scope, array $data, Discovery $site): void
    {
        if ($scope === 'global') {
            if (Arr::only($site->options, self::PROTECTED) != Arr::only($data, self::PROTECTED)) {
                Desk::check('analytics.manage');
            }
            $archived = DB::table('products')->where('status', 'archived')->pluck('id')->map(fn ($id) => 'piece-'.$id);
            foreach ($data['replacements'] as $from => $to) {
                if (! $archived->containsStrict($from) || ! isset($site->pages[$to]) || isset($data['replacements'][$to]) || $from === $to) {
                    throw ValidationException::withMessages(['replacements' => 'Select a retired listing and a current destination. Remove chained redirects.']);
                }
            }
        } elseif (! isset($site->pages[$scope])) {
            throw ValidationException::withMessages(['scope' => 'The page is no longer published.']);
        }
        if ($data['image'] && ! isset($site->images[$data['image']])) {
            throw ValidationException::withMessages(['image' => 'Choose an image from the current published gallery.']);
        }
    }

    public function save(Request $request)
    {
        Desk::check('seo.manage');
        $revision = DB::transaction(function () use ($request) {
            DB::select('SELECT pg_advisory_xact_lock(5081732)');
            $site = Discovery::current();
            $header = $request->validate([
                'scope' => ['required', 'string', Rule::in(['global', ...array_keys($site->pages)])],
                'base_id' => 'present|nullable|integer', 'reason' => 'required|string|max:240',
            ]);
            $scope = $header['scope'];
            $this->checkBase($site, $scope, $header['base_id']);
            $global = $scope === 'global';
            $rules = $global ? [
                'suffix' => 'nullable|string|max:100', 'description' => 'nullable|string|max:300',
                'indexing' => 'boolean', 'googlebot' => 'boolean', 'bingbot' => 'boolean', 'searchbot' => 'boolean', 'gptbot' => 'boolean',
                'referrals' => 'boolean', 'google' => 'nullable|string|alpha_dash:ascii|max:128',
                'bing' => 'nullable|string|alpha_num:ascii|max:128',
                'analytics' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{5,24}$/D'],
                'merchant' => ['nullable', 'string', 'regex:/^[0-9]{4,20}$/D'],
                'profile' => ['nullable', 'url:https', 'max:350', 'regex:~^https://(?:maps\.app\.goo\.gl/|(?:www\.)?google\.com/maps/|g\.page/)[^\s]+$~D'],
                'replacements' => 'array|max:500', 'replacements.*' => 'string|max:150',
            ] : [
                'title' => 'nullable|string|max:180', 'description' => 'nullable|string|max:350',
                'social_title' => 'nullable|string|max:180', 'social_description' => 'nullable|string|max:350',
                'exclude' => 'boolean', 'body' => 'nullable|string|max:6000', 'faq' => 'array|max:20',
                'faq.*' => 'array:question,answer', 'faq.*.question' => 'required|string|max:240',
                'faq.*.answer' => 'required|string|max:1500',
            ];
            $rules['image'] = 'nullable|string|max:500';
            $input = $request->validate($rules);
            $data = $global ? $site->options : $site->pages[$scope]['edit'];
            foreach ($input as $field => $value) {
                $data[$field] = is_bool($data[$field]) ? $request->boolean($field) : ($value ?? '');
            }
            $this->checkChanges($scope, $data, $site);
            $id = DB::table('discovery_revisions')->insertGetId($header + ['author_id' => $request->user()->id, 'data' => json_encode($data, JSON_THROW_ON_ERROR)]);
            Desk::audit('seo.draft', 'discovery', $id, $header);

            return $id;
        });

        return back()->with('discovery.revision', $revision)->with('success', 'Draft saved. Review the preview before publishing.');
    }

    private function checkBase(Discovery $site, string $scope, ?int $base): void
    {
        if ($site->versions->get($scope)?->id !== $base) {
            throw ValidationException::withMessages(['scope' => 'This page changed. Reload the published version and review your changes.']);
        }
    }

    public function publish(Request $request, int $id)
    {
        Desk::check('seo.manage');
        Desk::check('seo.publish');
        DB::transaction(function () use ($request, $id) {
            DB::select('SELECT pg_advisory_xact_lock(5081732)');
            $row = DB::table('discovery_revisions')->lockForUpdate()->find($id);
            abort_unless($row && ! $row->published_at, 404);
            $site = Discovery::current();
            $this->checkBase($site, $row->scope, $row->base_id);
            $data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
            $this->checkChanges($row->scope, $data, $site);
            DB::table('discovery_revisions')->where('id', $id)->update(['published_at' => now(), 'publisher_id' => $request->user()->id]);
            Desk::audit('seo.publish', 'discovery', $id, ['scope' => $row->scope, 'reason' => $row->reason, 'previous' => $row->base_id]);
        });

        return back()->with('success', 'Published. Metadata and the sitemap now use this version.');
    }
}
