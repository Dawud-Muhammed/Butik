<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A request-local index. Only canonical, public resources may be resolved here. */
final class Discovery
{
    public const GLOBALS = [
        'suffix' => '', 'description' => '', 'image' => '', 'indexing' => false,
        'googlebot' => true, 'bingbot' => true, 'searchbot' => true, 'gptbot' => false,
        'google' => '', 'bing' => '', 'analytics' => '', 'merchant' => '', 'profile' => '',
        'referrals' => false, 'replacements' => [],
    ];

    public const EDITABLE = [
        'title' => '', 'description' => '', 'social_title' => '', 'social_description' => '',
        'image' => '', 'body' => '', 'exclude' => false, 'faq' => [],
    ];

    public readonly array $brand;

    public readonly array $options;

    public readonly string $origin;

    public readonly bool $verified;

    public readonly bool $live;

    public readonly Collection $versions;

    public readonly Collection $products;

    public readonly array $images;

    public readonly Collection $locations;

    public array $pages = [];

    private array $paths = [];

    private ?string $updated;

    private ?string $fallbackImage;

    public static function current(): self
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, new self);
        }

        return $attributes->get(self::class);
    }

    private function __construct()
    {
        $this->brand = Settings::publicData();
        $this->versions = DB::table('discovery_revisions')->whereNotNull('published_at')
            ->selectRaw('DISTINCT ON (scope) id, scope, data, published_at')->orderBy('scope')->orderByDesc('id')->get()
            ->keyBy('scope')->map(function ($row) {
                $row->data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);

                return $row;
            });
        $this->options = array_replace(self::GLOBALS, $this->versions->get('global')?->data ?? []);
        $site = rtrim($this->brand['website'] ?? '', '/');
        // Never construct metadata from an untrusted Host or forwarded header.
        $origin = preg_match('~^https://[a-z0-9.-]+$~iD', $site) ? $site : rtrim(config('app.url'), '/');
        $this->verified = $site === $origin && str_starts_with($origin, 'https://')
            && $origin === rtrim((string) config('discovery.verified_origin'), '/');
        $this->origin = $origin;
        $this->live = app()->isProduction() && ! Settings::demo() && DB::table('installations')->where('demo', false)->whereNotNull('activated_at')->exists()
            && $this->verified && $this->options['indexing'];
        $this->updated = max(DB::table('brand_versions')->max('published_at'), $this->versions->get('global')?->published_at);
        $catalogue = PublicCatalogue::read();
        $this->products = $catalogue['products'];
        $images = $this->products->flatMap(fn ($item) => $item->gallery->pluck('alt', 'url'))->all()
            + ($this->brand['logo'] ? [$this->brand['logo'] => $this->brand['name']] : []);
        // Social artwork may legitimately belong to another page of the collection.
        $missing = $this->versions->map(fn ($v) => $v->data['image'] ?? null)->filter()->diff(array_keys($images));
        if ($missing->isNotEmpty()) {
            $images += DB::table('product_media')->whereIn('url', $missing)
                ->whereIn('product_id', DB::table('products')->where('status', 'published')->select('id'))
                ->pluck('alt', 'url')->all();
        }
        $this->images = $images;
        $this->fallbackImage = $this->brand['logo'] ?: ($this->products->first()?->image
            ?? DB::table('products')->where('status', 'published')->orderBy('id')->value('image'));
        $this->locations = $catalogue['locations'];
        $this->build();
    }

    private function build(): void
    {
        $brand = $this->brand;
        $latest = max($this->products->max('updated_at'), $this->locations->max('updated_at'));
        $this->add('home', '/', $brand['collection'], [$this->options['description'] ?: $brand['about']], $latest);
        $this->add('collection', '/collection', 'The collection', ['Explore current pieces, sizes and branch availability.'], $latest);
        $this->add('suits', '/collection/suits', 'Suits', ['Compare suit cuts, cloth, included pieces and available sizes.'], $latest);
        $this->add('shoes', '/collection/shoes', 'Shoes', ['Explore footwear by material, color and available size.'], $latest);
        $this->add('visit', '/visit', 'Visit our branches', ['Find opening hours and contact details for our branches. '.$this->locations->pluck('name')->join(' · ')], $latest);

        foreach (Guidebook::entries($brand) as $path => $entry) {
            $heading = array_shift($entry);
            $this->add($path, $path, $heading, $entry, $latest);
        }
        foreach ($this->locations as $branch) {
            $path = '/branches/'.$branch->id.'-'.(Str::slug($branch->name) ?: 'shop');
            $this->add('branch-'.$branch->id, $path, $branch->name, [
                $branch->address.' · '.$branch->phone,
                'Regular opening hours are shown in branch local time. Check the schedule before booking a visit.',
            ], $branch->updated_at, branch: $branch);
        }
        foreach ($this->products as $product) {
            $this->add('piece-'.$product->id, '/piece/'.$product->slug, $product->name, [$product->description],
                max($product->updated_at, $product->variants->max('updated_at'), $this->locations->max('updated_at')), product: $product);
        }
    }

    private function add(string $key, string $path, string $name, array $paragraphs, ?string $updated,
        ?object $branch = null, ?object $product = null): void
    {
        $version = $this->versions->get($key);
        $edit = array_replace(self::EDITABLE, $version?->data ?? []);
        $generated = [
            'title' => $name.' · '.($this->options['suffix'] ?: $this->brand['name']),
            'description' => Str::limit(Str::squish($paragraphs[0]), 165),
            'image' => $product?->image ?: (isset($this->images[$this->options['image']]) ? $this->options['image'] : $this->fallbackImage),
        ];
        $modified = max($updated, $this->updated, $version?->published_at);
        $date = $modified ? substr($modified, 0, 10) : null;
        $this->paths[$path] = $key;
        $this->pages[$key] = compact('key', 'path', 'name', 'paragraphs', 'generated', 'edit', 'date', 'branch', 'product');
    }

    public function find(string $path): ?array
    {
        return $this->pages[$this->paths[$path] ?? ''] ?? null;
    }

    public function breadcrumbs(array $page): array
    {
        $crumbs = ['/' => $this->brand['name']];
        if ($page['product'] || in_array($page['key'], ['suits', 'shoes'])) {
            $crumbs['/collection'] = 'Collection';
        } elseif ($page['branch']) {
            $crumbs['/visit'] = 'Branches';
        } elseif (str_starts_with($page['key'], '/') && $page['path'] !== '/guides') {
            $crumbs['/guides'] = 'Guides';
        }
        $crumbs[$page['path']] = $page['name'];

        return $crumbs;
    }

    public function metadata(array $page, bool $clean): array
    {
        ['path' => $path, 'generated' => $base, 'edit' => $edit] = $page;
        $url = $this->origin.$path;
        $title = $edit['title'] ?: $base['title'];
        $description = $edit['description'] ?: $base['description'];
        $image = isset($this->images[$edit['image']]) ? $edit['image'] : $base['image'];
        $index = $clean && $this->live && ! $edit['exclude'];
        $meta = [
            'description' => $description, 'robots' => $index ? 'index,follow' : 'noindex,nofollow',
            'og:type' => 'website', 'og:site_name' => $this->brand['name'], 'og:url' => $url,
            'og:title' => $edit['social_title'] ?: $title,
            'og:description' => $edit['social_description'] ?: $description,
            'twitter:card' => $image ? 'summary_large_image' : 'summary',
        ];
        if ($image) {
            $meta['og:image'] = $this->origin.$image;
            $meta['og:image:alt'] = $this->images[$image] ?? $page['name'];
        }
        if ($path === '/' && $this->verified) {
            $meta += array_filter(['google-site-verification' => $this->options['google'], 'msvalidate.01' => $this->options['bing']]);
        }
        $json = StructuredFacts::graph($this, $page);

        return compact('title', 'url', 'meta', 'json', 'index');
    }

    public function indexable(): array
    {
        return array_filter($this->pages, fn ($page) => ! $page['edit']['exclude']);
    }

    public function robots(): string
    {
        if (! $this->live) {
            return "User-agent: *\nDisallow: /\n";
        }
        $rules = '';
        foreach (['*' => true, 'Googlebot' => $this->options['googlebot'], 'Bingbot' => $this->options['bingbot'],
            'OAI-SearchBot' => $this->options['searchbot'], 'GPTBot' => $this->options['gptbot']] as $bot => $allow) {
            $rules .= "User-agent: $bot\nDisallow: /\n";
            if ($allow) {
                foreach ($this->indexable() as $page) {
                    $rules .= 'Allow: '.$page['path']."$\n";
                }
                $rules .= "Allow: /showroom/\nAllow: /build/\nAllow: /storage/\n";
            }
            $rules .= "\n";
        }

        return $rules.'Sitemap: '.$this->origin."/sitemap.xml\n";
    }
}
