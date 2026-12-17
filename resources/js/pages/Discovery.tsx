import { useEffect, useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowUpRight,
    Check,
    CircleAlert,
    RotateCcw,
    Search,
} from "lucide-react";
import { localDate, useShop } from "../shared";

type Values = Record<string, any>;
type Document = {
    key: string;
    path: string;
    name: string;
    date: string | null;
    edit: Values;
    generated: { title: string; description: string; image?: string };
    paragraphs: string[];
    article: boolean;
};
type Revision = {
    id: number;
    scope: string;
    base_id: number | null;
    created_at: string;
    published_at: string | null;
    data: Values;
    author: string;
    publisher: string | null;
    reason: string;
};
type Props = {
    pages: Record<string, Document>;
    history: Revision[];
    versions: Record<string, number>;
    options: Values;
    origin: string;
    live: boolean;
    verified: boolean;
    analytics: boolean;
    images: Record<string, string>;
    referrals: Record<string, number>;
    issues: { key: string; path: string; issue: string; fix?: string }[];
    archived: { id: number; name: string; slug: string }[];
    aliases: { slug: string; product_id: number }[];
};

export default function Discovery({
    pages,
    history,
    versions,
    options,
    origin,
    live,
    verified,
    analytics,
    images,
    referrals,
    issues,
    archived,
    aliases,
}: Props) {
    const { can, brand, errors } = useShop();
    const [scope, setScope] = useState("global");
    const [tab, select] = useState("Editor");
    const [values, setValues] = useState<Values>(options);
    const [reason, setReason] = useState("");
    const [dirty, mark] = useState(false);
    const [working, wait] = useState(false);
    const global = scope === "global";
    const page = pages[scope] ?? pages.home;
    const active = versions[scope] ?? null;
    const edit = global ? options : page.edit;
    const entries = Object.values(pages);
    const recent = history.filter((row) => row.scope === scope);
    const sitemap = entries.filter((p) => !p.edit.exclude);
    const draft = recent.find(
        (row) => !row.published_at && row.base_id === active,
    );
    const [selected, choose] = useState<number | null>(null);
    const review = recent.find((row) => row.id === selected);
    function set(key: string, value: unknown) {
        setValues((v) => ({ ...v, [key]: value }));
        mark(true);
        choose(null);
    }
    useEffect(() => {
        if (!dirty) return;
        const prevent = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener("beforeunload", prevent);
        const remove = router.on("before", (e) => {
            if (
                !e.detail.visit.url.pathname.startsWith("/desk/discovery") &&
                !confirm("Discard unsaved changes?")
            )
                e.preventDefault();
        });
        return () => {
            window.removeEventListener("beforeunload", prevent);
            remove();
        };
    }, [dirty]);
    function open(key: string, row?: Revision) {
        if (dirty && !confirm("Discard unsaved changes?")) return;
        select("Editor");
        setScope(key);
        setValues(row?.data ?? (key === "global" ? options : pages[key].edit));
        setReason("");
        mark(false);
        choose(row?.id ?? null);
    }
    function save() {
        if (working) return;
        wait(true);
        router.post(
            "/desk/discovery",
            { ...values, scope, reason, base_id: active },
            {
                preserveScroll: true,
                onSuccess: (response) => {
                    const item = (response.props.history as Revision[]).find(
                        (item) =>
                            item.id === response.props.savedRevision &&
                            item.scope === scope,
                    );
                    if (!item) return;
                    setValues(item.data);
                    choose(item.id);
                    mark(false);
                    setReason("");
                },
                onFinish: () => wait(false),
            },
        );
    }
    function publish(row: Revision) {
        if (!confirm("Publish this revision across the storefront?")) return;
        wait(true);
        router.post(
            "/desk/discovery/" + row.id + "/publish",
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    choose(null);
                    setValues(row.data);
                    mark(false);
                    setReason("");
                },
                onFinish: () => wait(false),
            },
        );
    }
    const input = (key: string, label: string, placeholder = "", lines = 0) => (
        <label>
            {label}
            {lines ? (
                <textarea
                    rows={lines}
                    name={key}
                    aria-invalid={!!errors[key]}
                    value={values[key] ?? ""}
                    placeholder={placeholder}
                    onChange={(e) => set(key, e.target.value)}
                />
            ) : (
                <input
                    name={key}
                    aria-invalid={!!errors[key]}
                    value={values[key] ?? ""}
                    placeholder={placeholder}
                    onChange={(e) => set(key, e.target.value)}
                />
            )}
            {errors[key] && <small role="alert">{errors[key]}</small>}
        </label>
    );
    const toggle = (key: string, label: string) => (
        <label>
            <input
                type="checkbox"
                checked={!!values[key]}
                onChange={(e) => set(key, e.target.checked)}
            />
            {label}
        </label>
    );
    const title = global
        ? page.edit.title || page.name + " · " + (values.suffix || brand.name)
        : values.title || page.generated.title;
    const description = global
        ? page.edit.description || values.description || brand.about
        : values.description || page.generated.description;
    const image = values.image || page.generated.image;
    const social = global ? page.edit : values;
    const fields = values.faq || [];
    const replacement = values.replacements || {};
    const pagesSelect = (
        <label>
            Page or scope
            <select value={scope} onChange={(e) => open(e.target.value)}>
                <option value="global">Storewide defaults</option>
                {entries.map((p) => (
                    <option key={p.key} value={p.key}>
                        {p.name} · {p.path}
                    </option>
                ))}
            </select>
        </label>
    );
    return (
        <div className="page stack">
            <Head title="SEO & discovery" />
            <header className="page-head">
                <div>
                    <div className="eyebrow">Public storefront</div>
                    <h1>SEO &amp; discovery</h1>
                </div>
                <button
                    className="btn secondary"
                    onClick={() => select("Health")}
                >
                    {issues.length ? (
                        <CircleAlert size={17} />
                    ) : (
                        <Check size={17} />
                    )}{" "}
                    {issues.length} to review
                </button>
            </header>
            <div className="panel between">
                <div>
                    <b>{live ? "Indexing enabled" : "Indexing off"}</b>
                    <p className="muted">
                        {origin} ·{" "}
                        {verified
                            ? "Domain confirmed by operator"
                            : "Domain verification pending"}
                    </p>
                </div>
                <Link className="linky" href="/desk/settings">
                    Business settings <ArrowUpRight size={15} />
                </Link>
            </div>
            <nav className="row" aria-label="Discovery tools">
                {["Editor", "Health", "Sitemap", "History"].map((t) => (
                    <button
                        className={"btn sm " + (tab === t ? "" : "secondary")}
                        type="button"
                        key={t}
                        aria-pressed={tab === t}
                        onClick={() => select(t)}
                    >
                        {t}
                    </button>
                ))}
            </nav>
            {tab === "Editor" && (
                <div className="discovery-layout">
                    <form
                        className="panel stack"
                        onSubmit={(e) => {
                            e.preventDefault();
                            save();
                        }}
                    >
                        {pagesSelect}
                        <div className="between">
                            <small>
                                {review
                                    ? (review.published_at
                                          ? "Past publication"
                                          : "Draft") +
                                      " #" +
                                      review.id
                                    : dirty
                                      ? "Unsaved changes"
                                      : active
                                        ? "Published #" + active
                                        : "Generated values"}
                            </small>
                            {draft && selected !== draft.id && (
                                <button
                                    type="button"
                                    className="linky"
                                    onClick={() => open(scope, draft)}
                                >
                                    Review draft #{draft.id}
                                </button>
                            )}
                        </div>
                        {global ? (
                            <>
                                {input(
                                    "suffix",
                                    "Default title suffix",
                                    brand.name,
                                )}
                                {input(
                                    "description",
                                    "Homepage description",
                                    brand.about,
                                    3,
                                )}
                            </>
                        ) : (
                            <>
                                {input(
                                    "title",
                                    "Search title",
                                    page.generated.title,
                                )}
                                {input(
                                    "description",
                                    "Search description",
                                    page.generated.description,
                                    3,
                                )}
                                {input("social_title", "Social title", title)}
                                {input(
                                    "social_description",
                                    "Social description",
                                    description,
                                    3,
                                )}
                                {toggle(
                                    "exclude",
                                    "Exclude this page from search and the sitemap",
                                )}
                            </>
                        )}
                        <label>
                            Sharing image
                            <select
                                value={values.image || ""}
                                onChange={(e) => set("image", e.target.value)}
                            >
                                <option value="">Automatic</option>
                                {Object.entries(images).map(([url, alt]) => (
                                    <option key={url} value={url}>
                                        {alt}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <small className="muted">
                            Leave overrides blank to use current business and
                            catalogue data. Editing a product photo or its
                            alternative text stays in the catalogue.
                        </small>
                        <div className="row">
                            <button
                                className="btn sm secondary"
                                type="button"
                                onClick={() => {
                                    for (const key of global
                                        ? ["suffix", "description", "image"]
                                        : [
                                              "title",
                                              "description",
                                              "social_title",
                                              "social_description",
                                              "image",
                                          ])
                                        set(key, "");
                                }}
                            >
                                <RotateCcw size={15} /> Reset metadata
                            </button>
                            {page.key.startsWith("piece-") && (
                                <Link
                                    className="linky"
                                    href={
                                        "/desk/products?item=" +
                                        page.key.slice(6)
                                    }
                                >
                                    Edit listing
                                </Link>
                            )}
                            {page.key.startsWith("branch-") && (
                                <Link className="linky" href="/desk/branches">
                                    Edit branch
                                </Link>
                            )}
                        </div>
                        {!global && page.article && (
                            <>
                                <h2>Guide content</h2>
                                {input(
                                    "body",
                                    "Additional information",
                                    "Write a note for customers",
                                    5,
                                )}
                                {fields.map((item: Values, i: number) => (
                                    <fieldset className="stack" key={i}>
                                        <legend>Question {i + 1}</legend>
                                        <label>
                                            Question
                                            <input
                                                required
                                                value={item.question}
                                                onChange={(e) =>
                                                    set(
                                                        "faq",
                                                        fields.map(
                                                            (
                                                                it: Values,
                                                                j: number,
                                                            ) =>
                                                                i === j
                                                                    ? {
                                                                          ...it,
                                                                          question:
                                                                              e
                                                                                  .target
                                                                                  .value,
                                                                      }
                                                                    : it,
                                                        ),
                                                    )
                                                }
                                            />
                                        </label>
                                        <label>
                                            Answer
                                            <textarea
                                                required
                                                value={item.answer}
                                                onChange={(e) =>
                                                    set(
                                                        "faq",
                                                        fields.map(
                                                            (
                                                                it: Values,
                                                                j: number,
                                                            ) =>
                                                                i === j
                                                                    ? {
                                                                          ...it,
                                                                          answer: e
                                                                              .target
                                                                              .value,
                                                                      }
                                                                    : it,
                                                        ),
                                                    )
                                                }
                                            />
                                        </label>
                                        <button
                                            type="button"
                                            className="linky"
                                            onClick={() =>
                                                set(
                                                    "faq",
                                                    fields.filter(
                                                        (
                                                            _: unknown,
                                                            j: number,
                                                        ) => i !== j,
                                                    ),
                                                )
                                            }
                                        >
                                            Remove
                                        </button>
                                    </fieldset>
                                ))}
                                <button
                                    type="button"
                                    className="btn secondary"
                                    onClick={() =>
                                        set("faq", [
                                            ...fields,
                                            { question: "", answer: "" },
                                        ])
                                    }
                                >
                                    Add question
                                </button>
                            </>
                        )}
                        {global && (
                            <>
                                <h2>Crawler access</h2>
                                {toggle(
                                    "indexing",
                                    "Allow public indexing after verification",
                                )}
                                <small className="muted">
                                    Requires an active, non-demo production
                                    installation. Confirm DNS, ownership and
                                    HTTPS before the operator sets the verified
                                    origin. Local copies always block crawlers.
                                </small>
                                <fieldset className="stack">
                                    <legend>Search</legend>
                                    {toggle("googlebot", "Googlebot")}
                                    {toggle("bingbot", "Bingbot")}
                                    {toggle("searchbot", "OAI-SearchBot")}
                                </fieldset>
                                <fieldset>
                                    <legend>Model training</legend>
                                    {toggle("gptbot", "GPTBot")}
                                </fieldset>
                                <h2>Retired product redirects</h2>
                                {archived.length === 0 && (
                                    <small>
                                        No retired listings. Changed slugs
                                        redirect automatically.
                                    </small>
                                )}
                                {[
                                    ...new Set([
                                        ...archived.map((a) => "piece-" + a.id),
                                        ...Object.keys(replacement),
                                    ]),
                                ].map((from) => (
                                    <label key={from}>
                                        {archived.find(
                                            (a) => "piece-" + a.id === from,
                                        )?.name || from}
                                        <select
                                            value={replacement[from] || ""}
                                            onChange={(e) => {
                                                const next = { ...replacement };
                                                if (e.target.value)
                                                    next[from] = e.target.value;
                                                else delete next[from];
                                                set("replacements", next);
                                            }}
                                        >
                                            <option value="">
                                                No replacement
                                            </option>
                                            {entries
                                                .filter((p) => p.key !== from)
                                                .map((p) => (
                                                    <option
                                                        key={p.key}
                                                        value={p.key}
                                                    >
                                                        {p.name} · {p.path}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                ))}
                                {analytics && (
                                    <>
                                        <h2>Verification and analytics</h2>
                                        <small>
                                            Use public IDs only. Search
                                            verification tags appear on the
                                            verified domain. External metrics
                                            and scripts are disconnected.
                                        </small>
                                        <div className="discovery-fields">
                                            {input(
                                                "google",
                                                "Google verification ID",
                                            )}
                                            {input(
                                                "bing",
                                                "Bing verification ID",
                                            )}
                                            {input(
                                                "analytics",
                                                "Analytics property ID",
                                                "G-…",
                                            )}
                                            {input(
                                                "merchant",
                                                "Merchant account ID",
                                            )}
                                        </div>
                                        {input(
                                            "profile",
                                            "Google business profile link",
                                            "https://maps.app.goo.gl/…",
                                        )}
                                        {toggle(
                                            "referrals",
                                            "Count anonymous search referrals locally",
                                        )}
                                        <small>
                                            Last 30 days in the business time
                                            zone. Totals count recognized
                                            referrer domains only. External
                                            rankings and citations are
                                            unavailable.
                                        </small>
                                        {Object.entries(referrals).map(
                                            ([source, count]) => (
                                                <div
                                                    key={source}
                                                    className="between"
                                                >
                                                    <b>{source}</b>
                                                    <span>{count}</span>
                                                </div>
                                            ),
                                        )}
                                        {!Object.keys(referrals).length && (
                                            <small>
                                                No recognized referrals
                                                recorded.
                                            </small>
                                        )}
                                    </>
                                )}
                            </>
                        )}
                        <label>
                            Reason for change
                            <input
                                required
                                maxLength={240}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </label>
                        {Object.keys(errors).length > 0 && (
                            <div role="alert">
                                {Object.values(errors).join(" ")}
                            </div>
                        )}
                        <button className="btn" disabled={working}>
                            Save draft
                        </button>
                    </form>
                    <aside className="stack">
                        {review && (
                            <div className="panel stack">
                                <b>
                                    Revision #{review.id} · {review.author}
                                </b>
                                <p>{review.reason}</p>
                                {Object.keys(values)
                                    .filter(
                                        (k) =>
                                            JSON.stringify(values[k]) !==
                                            JSON.stringify(edit[k]),
                                    )
                                    .map((k) => (
                                        <div key={k}>
                                            <small>
                                                {k.replaceAll("_", " ")}
                                            </small>
                                            <p>
                                                {JSON.stringify(edit[k])} →{" "}
                                                {JSON.stringify(values[k])}
                                            </p>
                                        </div>
                                    ))}
                                {!review.published_at &&
                                    (review.base_id !== active ? (
                                        <p>
                                            Superseded draft. Review the current
                                            version and save again.
                                        </p>
                                    ) : (
                                        can("seo.publish") && (
                                            <button
                                                className="btn"
                                                disabled={working}
                                                onClick={() => publish(review)}
                                            >
                                                Publish revision
                                            </button>
                                        )
                                    ))}
                            </div>
                        )}
                        <div className="panel stack">
                            <div className="between">
                                <h2>
                                    <Search size={17} /> Search preview
                                </h2>
                                <a
                                    className="linky"
                                    href={page.path}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    View live <ArrowUpRight size={15} />
                                </a>
                            </div>
                            <div className="discovery-card">
                                <section>
                                    <small>{origin + page.path}</small>
                                    <h3>{title}</h3>
                                    <p>{description}</p>
                                </section>
                            </div>
                            <h2>Social preview</h2>
                            <div className="discovery-card">
                                {image && (
                                    <img
                                        src={image}
                                        alt={images[image] || ""}
                                    />
                                )}
                                <section>
                                    <small>{origin}</small>
                                    <h3>{social.social_title || title}</h3>
                                    <p>
                                        {social.social_description ||
                                            description}
                                    </p>
                                </section>
                            </div>
                            <small className="muted">
                                Illustrative previews. Search and social
                                services choose what to display.
                            </small>
                            {!global && page.article && (
                                <>
                                    <h2>{page.name}</h2>
                                    {page.paragraphs.map((text, i) => (
                                        <p key={i}>{text}</p>
                                    ))}
                                    <p>{values.body}</p>
                                    {fields.map((item: Values, i: number) => (
                                        <div key={i}>
                                            <b>{item.question}</b>
                                            <p>{item.answer}</p>
                                        </div>
                                    ))}
                                </>
                            )}
                        </div>
                    </aside>
                </div>
            )}
            {tab === "Health" && (
                <div className="panel stack discovery-list">
                    <h2>Local checks</h2>
                    <p>
                        Checked {entries.length} public pages for missing or
                        duplicate metadata, broken media, URL and redirect
                        problems, stale branch details and product offer
                        mismatches.
                    </p>
                    {issues.length === 0 && <p>No local issues found.</p>}
                    {issues.map((problem, i) => (
                        <div className="stack" key={i}>
                            <a className="linky" href={problem.path}>
                                {problem.path}
                            </a>
                            <p>{problem.issue}</p>
                            <div className="row">
                                {problem.fix && (
                                    <Link
                                        className="btn sm secondary"
                                        href={problem.fix}
                                    >
                                        Review source
                                    </Link>
                                )}
                                <button
                                    className="btn sm"
                                    onClick={() => open(problem.key)}
                                >
                                    Edit details
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            )}
            {tab === "Sitemap" && (
                <div className="panel stack discovery-list">
                    <h2>
                        {sitemap.length} eligible pages ·{" "}
                        {live ? "published" : "local preview only"}
                    </h2>
                    <div className="row">
                        <a href="/robots.txt" className="linky">
                            robots.txt
                        </a>
                        <a href="/sitemap.xml" className="linky">
                            sitemap.xml
                        </a>
                    </div>
                    {sitemap.map((p) => (
                        <div className="between" key={p.path}>
                            <a href={p.path} className="linky">
                                {origin + p.path}
                            </a>
                            <small>{p.date}</small>
                        </div>
                    ))}
                    <h2>Changed product links</h2>
                    {aliases.map((a) => (
                        <p key={a.slug}>
                            /piece/{a.slug} →{" "}
                            {pages["piece-" + a.product_id]?.path ||
                                pages[
                                    options.replacements?.[
                                        "piece-" + a.product_id
                                    ]
                                ]?.path ||
                                "Unavailable"}
                        </p>
                    ))}
                    {!aliases.length && (
                        <small>No changed product links.</small>
                    )}
                </div>
            )}
            {tab === "History" && (
                <div className="panel stack discovery-list">
                    {pagesSelect}
                    <h2>Revision history</h2>
                    {!recent.length && (
                        <p>No revisions in the latest 100 changes.</p>
                    )}
                    {recent.map((r) => (
                        <div className="between" key={r.id}>
                            <div>
                                <b>
                                    #{r.id} · {r.author} ·{" "}
                                    {localDate(r.created_at)}
                                </b>
                                <p>{r.reason}</p>
                                <small>
                                    {r.published_at
                                        ? "Published by " +
                                          r.publisher +
                                          " · " +
                                          localDate(r.published_at)
                                        : "Draft"}
                                </small>
                            </div>
                            <button
                                className="btn sm secondary"
                                onClick={() => open(scope, r)}
                            >
                                Review
                            </button>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
