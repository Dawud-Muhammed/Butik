<?php

namespace App\Http\Controllers;

use App\Services\Discovery;
use App\Services\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GuideController extends Controller
{
    public function article(Request $request)
    {
        $site = Discovery::current();
        $doc = $request->attributes->get('search.page');
        abort_unless($doc, 404);

        return Inertia::render('Guide', ['article' => view('discovery.article', compact('site', 'doc'))->render()]);
    }

    public function collection(Request $request, string $kind)
    {
        $request->merge(['category' => $kind === 'suits' ? 'suit' : 'shoe']);

        return app(BoutiqueController::class)->store($request);
    }

    public function mark()
    {
        $brand = Settings::active() ? Settings::publicData() : Settings::defaults();
        $mark = $brand['monogram'] ?: mb_substr($brand['name'], 0, 1);

        return response()->view('discovery.mark', compact('brand', 'mark'), 200, [
            'Content-Type' => 'image/svg+xml', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function robots()
    {
        return response(Discovery::current()->robots(), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function sitemap(Request $request)
    {
        $site = Discovery::current();
        $pages = $site->live ? $site->indexable() : [];
        $request->attributes->set('search.indexable', $site->live);

        return response()->view('discovery.sitemap', compact('site', 'pages'), 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }
}
