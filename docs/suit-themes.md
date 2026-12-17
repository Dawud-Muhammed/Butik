# Adding a page to Butik

## Use the existing view boundary

For an informational service article follow the published `services/measurements` entry in `App\Services\Discovery`, its route and the shared Blade partial in `resources/views/discovery`. Keep the search document and hydrated content on the same published facts. Use escaped output for merchant copy and respect the publication and branch checks. Test the canonical path, unavailable state, keyboard links and sitemap eligibility. Keep appearance data out of URLs and structured facts.

For a new interactive page, add an authorized server route and return an Inertia component in `resources/js/pages`. The page resolver in `app.tsx` supplies the public or desk layout, header, flash region and branch request headers. Retain route-specific permission checks. For example, a service already authorized to offer measurement bookings can render the following component.

```tsx
import { Head, Link } from "@inertiajs/react";

export default function Service({ title, summary }: { title: string; summary: string }) {
    return (
        <section className="page stack">
            <Head title={title} />
            <h1>{title}</h1>
            <div className="panel stack">
                <p>{summary}</p>
                <Link className="btn" href="/book">Book a measurement</Link>
            </div>
        </section>
    );
}
```

## Reuse the palette

Use `.page`, `.stack`, `.row`, `.panel`, `.btn`, `.btn.secondary`, `.muted` and existing labeled fields. For page-specific styles import a stylesheet from the page and use the semantic properties in `resources/css/theme.css`. Text uses `--ink` and `--muted`. Raised surfaces use `--surface`, inputs use `--field`, outlines use `--edge`, and separators use `--line`. Pair gold backgrounds with `--on-gold`. Pair `--danger`, `--warning`, `--success` and `--pending` with the corresponding `-bg` tokens and text or icons. Preserve native focus, forced colors and print behavior. Charts use `--chart-1` through `--chart-5`. Preserve the colors of actual uploads and product images.

The first paint uses `resources/views/theme.blade.php` and `resources/js/appearance.js`. `App\Services\Appearance` provides opaque installation and viewer identifiers. `theme.ts` validates suit slots and synchronizes the browser preference. Only subscribe with `useSuitSlot()` if actual content changes, such as a workshop photograph. A page styled with the tokens already follows the root. Use `ThemePicker` for a real appearance control. Use `selectSuit` only for an explicit published suit choice. Retain independent shoe, order and variant state.

Keep drafts and signed transaction identifiers mounted when appearance changes. Use a local `data-suit-theme` boundary with `brandStyle` for previews. Render any dialog inside that boundary. See `SharedControls.tsx` for native confirmation and file handling. Use the regional helpers in `shared.ts` and the document's frozen terms for historical money. Continue to authorize and revalidate all writes on the server.

## Verify locally

Use a disposable seeded copy for browser checks. Add the new route and distinct states to `tests/browser/theme-matrix.mjs`, including the intended access role. Run `node tests/browser/suit-resolver.mjs`, `npm run lint` and `npm run build`. Supply the isolated port using `BUTIK_PORT` to run `node tests/browser/theme-matrix.mjs` and `node tests/browser/suit-state.mjs`. Set `BUTIK_DEEP_LINKS=yes` to check the parser theme on direct reloads. The default screenshot directory is private. Use `BUTIK_SHOTS` for another private path.

To force a local effects mode, set session storage key `butik.effects` to `normal` or `light` and reload. Remove the key to restore automatic selection. The automatic path respects reduced motion, coarse pointers, forced colors and constrained data connections. Three slow sampled interactions disable optional effects. The observer stops on fallback, page exit or the sample limit. Test actions in each mode and separate the first response from completion.

The build generates `public/build/showroom.version`. Regenerate it with the build when packaged WebP media changes. The local PHP server and Apache configuration recognize versioned packaged artwork. Other static hosts need equivalent cache handling. Never apply the artwork cache policy to uploads, responses with user props or signed documents.
