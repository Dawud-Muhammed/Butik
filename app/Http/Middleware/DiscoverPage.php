<?php

namespace App\Http\Middleware;

use App\Services\Discovery;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class DiscoverPage
{
    public function handle(Request $request, Closure $next)
    {
        Inertia::share('seo', null);
        if (! $request->isMethodSafe() || ! $request->is('/', 'visit', 'piece/*', 'collection', 'collection/*',
            'guides', 'guides/*', 'services/*', 'branches/*', 'policies/*')) {
            return $next($request);
        }
        $path = '/'.ltrim($request->path(), '/');
        if ($path === '/collection' && $request->has('category')) {
            $category = $request->query('category');
            if (in_array($category, ['suit', 'shoe'], true)) {
                $query = http_build_query($request->except('category'));

                return redirect('/collection/'.$category.'s'.($query ? '?'.$query : ''), 301);
            }
        }
        if ($request->has('page')) {
            if ($request->query('page') === '1') {
                return redirect($request->fullUrlWithoutQuery('page'), 301);
            }
            abort_unless($request->is('collection', 'collection/*') && is_string($request->query('page'))
                && preg_match('/^[1-9]\d{0,6}$/D', $request->query('page')), 404);
        }

        $site = Discovery::current();
        $page = $site->find($path);
        if (! $page && $request->is('piece/*')) {
            $slug = $request->route('slug');
            $id = DB::table('product_aliases')->where('slug', $slug)->value('product_id')
                ?? DB::table('products')->where(['slug' => $slug, 'status' => 'archived'])->value('id');
            if ($id) {
                $key = 'piece-'.$id;
                $target = $site->pages[$key] ?? $site->pages[$site->options['replacements'][$key] ?? ''] ?? null;
                if ($target && $target['path'] !== $path) {
                    return redirect($target['path'], 301);
                }
            }
        }
        if (! $page && preg_match('~^/branches/(\d+)-~', $path, $matches)) {
            $target = $site->pages['branch-'.$matches[1]] ?? null;
            if ($target) {
                return redirect($target['path'], 301);
            }
        }
        if (! $page) {
            $retired = isset($id) && DB::table('products')->where(['id' => $id, 'status' => 'archived'])->exists();

            return Inertia::render('Missing', [
                'heading' => $retired ? 'This piece has been retired' : 'Page not found',
                'message' => $retired ? 'Explore the current collection for available pieces.' : 'This link is unavailable. Check the address or visit the shop.',
            ])->toResponse($request)->setStatusCode(404);
        }
        $clean = ! $request->getQueryString() && $request->getSchemeAndHttpHost() === $site->origin;
        $metadata = $site->metadata($page, $clean);
        $request->attributes->set('search.indexable', $metadata['index']);
        $request->attributes->set('search.page', $page);
        Inertia::share('seo', $metadata);
        $response = $next($request);
        if ($response->isOk() && $request->isMethod('GET') && ! $request->user()
            && $site->options['referrals'] && ! $request->headers->has('Purpose') && ! $request->has('q')) {
            $host = strtolower((string) parse_url((string) $request->header('referer'), PHP_URL_HOST));
            // Aggregate recognized origins only. No customer IDs, URLs, search terms or cookies.
            $source = match ($host) {
                'www.google.com', 'google.com' => 'Google',
                'bing.com', 'www.bing.com' => 'Bing',
                'chatgpt.com', 'chat.openai.com' => 'ChatGPT',
                default => null,
            };
            if ($source) {
                DB::statement('INSERT INTO search_referrals (day, source, visits) VALUES (?, ?, 1)
                    ON CONFLICT (day, source) DO UPDATE SET visits = search_referrals.visits + 1', [today($site->brand['timezone'])->toDateString(), $source]);
            }
        }

        return $response;
    }
}
