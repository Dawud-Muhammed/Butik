import { Link, router } from "@inertiajs/react";
import { ArrowRight, Minus, Plus, Trash2, ShoppingBag, X } from "lucide-react";
import { useEffect, useState, useRef, useMemo, useDeferredValue } from "react";
import { best, ProductCard, mediaSource, available } from "./ProductCard";
import {
    hasBranchPhone,
    money,
    storeKey,
    bag,
    saveBag,
    useShop,
    minor,
    step,
    type Line,
} from "./shared";
import { selectSuit, asSuitSlot, useSuitSlot } from "./theme";
import type { Product, Props } from "./pages/Store";
import "../css/collection.css";
export function Cards({
    products,
    branch,
    initial,
    onRemove,
}: {
    products: Product[];
    branch?: number;
    initial?: string;
    onRemove?: (id: number) => void;
}) {
    return (
        <div className="pieces">
            {products.map((p) => (
                <ProductCard
                    product={p}
                    key={p.id + "-" + initial}
                    branch={branch}
                    initial={initial}
                    onRemove={onRemove}
                />
            ))}
        </div>
    );
}
export function Wishlist({ products }: Props) {
    const { saved, user } = useShop();
    const [removed, remove] = useState<number[]>([]);
    const items = products.filter(
        (p) => saved.includes(p.id) && !removed.includes(p.id),
    );
    return (
        <section className="page stack">
            <h1>Saved pieces</h1>
            {!user && (
                <p>
                    <Link className="linky" href="/login?next=/wishlist">
                        Sign in
                    </Link>{" "}
                    to keep these pieces with your account.
                </p>
            )}
            {items.length ? (
                <Cards
                    products={items}
                    onRemove={(id) => remove((r) => [...r, id])}
                />
            ) : (
                <div className="panel stack">
                    <h2>Your wishlist is empty</h2>
                    <Link className="linky" href="/collection">
                        Explore the collection
                    </Link>
                </div>
            )}
        </section>
    );
}
type Filters = {
    q: string;
    category: string;
    branch: string;
    size: string;
    color: string;
    sort: string;
    min: string;
    max: string;
};
type Pagination = {
    page: number;
    pages: number;
    total: number;
    sizes: string[];
    colors: string[];
    categories: string[];
};
const empty: Filters = {
    q: "",
    category: "",
    branch: "",
    size: "",
    color: "",
    sort: "",
    min: "",
    max: "",
};
function urlFor(filters: Filters, page = 1) {
    const entries = Object.entries(filters).filter(([, value]) => value !== "");
    const params = new URLSearchParams(entries);
    let path = "/collection";
    if (["suit", "shoe"].includes(filters.category)) {
        path += "/" + filters.category + "s";
        params.delete("category");
    }
    if (page > 1) params.set("page", String(page));
    return path + (params.size ? "?" + params.toString() : "");
}

function initialFilters(): Filters {
    const params = new URLSearchParams(location.search);
    const f = { ...empty };
    for (const key of Object.keys(empty) as (keyof Filters)[])
        f[key] = (params.get(key) ?? "").slice(0, 150);
    if (location.pathname === "/collection/shoes") f.category = "shoe";
    if (location.pathname === "/collection/suits") f.category = "suit";
    return f;
}

export function Collection({
    products,
    locations,
    pagination,
}: Props & { pagination?: Pagination | null }) {
    const { brand } = useShop();
    const [filters, set] = useState(initialFilters);
    const [pending, wait] = useState(false);
    const request = useRef<{ cancel: () => void } | null>(null);
    const timer = useRef<number | undefined>(undefined);
    useEffect(
        () => () => {
            clearTimeout(timer.current);
            request.current?.cancel();
        },
        [],
    );
    function update(changes: Partial<Filters>, delay = false) {
        const next = { ...filters, ...changes };
        set(next);
        clearTimeout(timer.current);
        request.current?.cancel();
        const url = urlFor(next);
        const load = () => {
            if (url === location.pathname + location.search) {
                wait(false);
                return;
            }
            if (!pagination) {
                router.replace({
                    url,
                    preserveState: true,
                    preserveScroll: true,
                });
                return;
            }
            wait(true);
            router.get(
                url,
                {},
                {
                    only: [
                        "products",
                        "category",
                        "query",
                        "pagination",
                        "seo",
                        "locations",
                        "saved",
                    ],
                    replace: true,
                    preserveState: true,
                    preserveScroll: true,
                    onCancelToken: (token) => (request.current = token),
                    onFinish: () => {
                        wait(false);
                        request.current = null;
                    },
                },
            );
        };
        if (delay && pagination) {
            wait(true);
            timer.current = window.setTimeout(load, 180);
        } else load();
    }
    const { q, category, size, color, sort, branch, min, max } = filters;
    const place = Number(branch) || 0;
    const minimum = minor(min),
        maximum = minor(max);
    const invalidRange = !!(
        (min && !Number.isFinite(minimum)) ||
        (max && !Number.isFinite(maximum)) ||
        (min && max && minimum > maximum)
    );
    const all = products.filter((p) => !category || p.category === category);
    const index = useMemo(
        () =>
            new Map(
                products.map((p) => [
                    p.id,
                    [
                        p.name,
                        p.material,
                        p.description,
                        p.color,
                        p.collection,
                        p.brand,
                        p.fit,
                        ...p.variants.map((v) => v.sku),
                    ]
                        .filter(Boolean)
                        .join(" ")
                        .toLowerCase(),
                ]),
            ),
        [products],
    );
    const search = useDeferredValue(q.trim().toLowerCase());
    const price = (p: Product) => best(p, size, place)?.price ?? p.price;
    const list = pagination
        ? products
        : all.filter(
              (p) =>
                  (!color || p.color === color) &&
                  (!(place || size) ||
                      p.variants.some(
                          (v) =>
                              (!size || v.size === size) && available(v, place),
                      )) &&
                  (!min ||
                      (p.category !== "tailoring" && price(p) >= minimum)) &&
                  (!max ||
                      (p.category !== "tailoring" && price(p) <= maximum)) &&
                  index.get(p.id)?.includes(search),
          );
    if (sort && !pagination)
        list.sort((a, b) => (price(a) - price(b)) * (sort === "asc" ? 1 : -1));
    const categories =
        pagination?.categories ?? products.map((p) => p.category);
    const colors = pagination?.colors ?? [
        ...new Set(all.map((p) => p.color).filter(Boolean)),
    ];
    const sizes =
        pagination?.sizes ??
        [...new Set(all.flatMap((p) => p.variants.map((v) => v.size)))].sort();
    const labels = {
        q: "Search",
        category: "Category",
        branch: "Branch",
        size: "Size",
        color: "Color",
        sort: "Order",
        min: "Minimum",
        max: "Maximum",
    };
    const chips = (Object.keys(filters) as (keyof Filters)[]).filter(
        (key) => filters[key],
    );
    const count = pagination?.total ?? list.length;
    return (
        <div className="page stack">
            <div className="page-head">
                <h1>The collection</h1>
                <div className="row" role="group" aria-label="Category">
                    {[
                        ["", "All"],
                        ["suit", "Suits"],
                        ["shoe", "Shoes"],
                        ["tailoring", "Tailoring"],
                    ]
                        .filter(([key]) => !key || categories.includes(key))
                        .map(([key, label]) => (
                            <button
                                key={key}
                                aria-pressed={key === category}
                                className={
                                    "btn sm " +
                                    (key === category ? "" : "secondary")
                                }
                                onClick={() =>
                                    update({
                                        category: key,
                                        size: "",
                                        color: "",
                                    })
                                }
                            >
                                {label}
                            </button>
                        ))}
                </div>
            </div>
            <form
                role="search"
                className="browse-filters panel"
                onSubmit={(e) => {
                    e.preventDefault();
                    update({});
                }}
            >
                <label className="browse-search">
                    Search
                    <input
                        type="search"
                        value={q}
                        maxLength={150}
                        onChange={(e) =>
                            update({ q: e.target.value }, !!e.target.value)
                        }
                        list="piece-suggestions"
                        placeholder="Name, fabric or SKU"
                        aria-label="Search"
                    />
                    <datalist id="piece-suggestions">
                        {!pending &&
                            list
                                .slice(0, 8)
                                .map((p) => (
                                    <option value={p.name} key={p.id} />
                                ))}
                    </datalist>
                </label>
                <label>
                    Available at
                    <select
                        aria-label="Available at"
                        value={branch}
                        onChange={(e) => update({ branch: e.target.value })}
                    >
                        <option value="">All branches</option>
                        {locations.map((p) => (
                            <option value={p.id} key={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Color
                    <select
                        aria-label="Color"
                        value={color}
                        onChange={(e) => update({ color: e.target.value })}
                    >
                        <option value="">All colors</option>
                        {colors.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </select>
                </label>
                <label>
                    Size
                    <select
                        aria-label="Size"
                        value={size}
                        onChange={(e) => update({ size: e.target.value })}
                    >
                        <option value="">All sizes</option>
                        {sizes.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                </label>
                <label>
                    Order by
                    <select
                        aria-label="Order by"
                        value={sort}
                        onChange={(e) => update({ sort: e.target.value })}
                    >
                        <option value="">Featured</option>
                        <option value="asc">Price ↑</option>
                        <option value="desc">Price ↓</option>
                    </select>
                </label>
                <details
                    className="browse-price"
                    open={Boolean(min || max) || undefined}
                >
                    <summary>Price range · {brand.currency}</summary>
                    <div className="row">
                        <label>
                            Minimum
                            <input
                                type="number"
                                min={0}
                                step={step()}
                                value={min}
                                onChange={(e) =>
                                    update(
                                        { min: e.target.value },
                                        !!e.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Maximum
                            <input
                                type="number"
                                min={0}
                                step={step()}
                                value={max}
                                onChange={(e) =>
                                    update(
                                        { max: e.target.value },
                                        !!e.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                    {invalidRange && (
                        <p role="alert" className="error">
                            Enter a valid price range with the lower price
                            first.
                        </p>
                    )}
                </details>
                <button className="btn secondary sm" type="submit">
                    Apply filters
                </button>
            </form>
            <div className="between browse-summary">
                <span role="status">
                    {pending
                        ? "Updating results…"
                        : invalidRange
                          ? "Check your prices"
                          : count + (count === 1 ? " piece" : " pieces")}
                </span>
                {!!chips.length && (
                    <div className="row">
                        {chips.map((key) => {
                            const name =
                                key === "branch"
                                    ? locations.find((l) => l.id === place)
                                          ?.name
                                    : key === "sort"
                                      ? sort === "asc"
                                          ? "Price ↑"
                                          : "Price ↓"
                                      : filters[key];
                            return (
                                <button
                                    key={key}
                                    className="btn sm secondary"
                                    aria-label={
                                        "Remove " + labels[key] + " " + name
                                    }
                                    onClick={() =>
                                        update(
                                            key === "category"
                                                ? {
                                                      category: "",
                                                      size: "",
                                                      color: "",
                                                  }
                                                : { [key]: "" },
                                        )
                                    }
                                >
                                    {labels[key]} · {name}
                                    <X size={14} />
                                </button>
                            );
                        })}
                        <button className="linky" onClick={() => update(empty)}>
                            Clear all
                        </button>
                    </div>
                )}
            </div>
            <div aria-busy={pending}>
                {list.length && !invalidRange ? (
                    <Cards products={list} branch={place} initial={size} />
                ) : (
                    <section className="panel stack">
                        <h2>No matches</h2>
                        <button className="linky" onClick={() => update(empty)}>
                            Clear search and filters
                        </button>
                    </section>
                )}
            </div>
            {pagination &&
                pagination.pages > 1 &&
                !pending &&
                !invalidRange && (
                    <nav className="between" aria-label="Collection pages">
                        {pagination.page > 1 && (
                            <Link
                                className="btn secondary"
                                href={urlFor(filters, pagination.page - 1)}
                            >
                                Previous
                            </Link>
                        )}
                        <span>
                            Page {pagination.page} of {pagination.pages}
                        </span>
                        {pagination.page < pagination.pages && (
                            <Link
                                className="btn secondary"
                                href={urlFor(filters, pagination.page + 1)}
                            >
                                Next
                            </Link>
                        )}
                    </nav>
                )}
        </div>
    );
}
export function Detail({ products, locations, slug }: Props) {
    const p = products.find((x) => x.slug === slug)!;
    const active = useSuitSlot();
    const slot = p.category === "suit" ? asSuitSlot(p.showroom) : undefined;
    const params = new URLSearchParams(location.search);
    const [branch, setBranch] = useState(Number(params.get("branch")) || 0);
    const [size, setSize] = useState(
        () => params.get("size") || best(p, "", branch)?.size || "",
    );
    // An unavailable explicit size must never show another variant's SKU.
    const v = p.variants.find(
        (variant) => variant.size === size && available(variant, branch),
    );
    const similar = products.filter(
        (x) => x.category === p.category && x.id !== p.id,
    );
    const matches = products.filter(
        (x) => x.category !== p.category && x.category !== "tailoring",
    );
    return (
        <div className="page stack">
            <Link href="/collection" className="muted">
                ← Collection
            </Link>
            <div className="item-detail">
                <ProductCard
                    key={p.id}
                    product={p}
                    detail
                    initial={params.get("size") || ""}
                    branch={branch}
                    onSelect={setSize}
                />
                <div className="stack">
                    <div className="eyebrow">{p.collection || p.category}</div>
                    <h2>About this piece</h2>
                    <p>{p.description}</p>
                    {slot && (
                        <div className="style-piece stack">
                            <button
                                type="button"
                                className="btn secondary"
                                aria-pressed={slot === active}
                                onClick={() => selectSuit(slot)}
                            >
                                Style this suit
                            </button>
                            <small role="status" className="muted">
                                {slot === active
                                    ? "This suit sets your current theme."
                                    : "Change the shop theme without adding anything to your bag."}
                            </small>
                        </div>
                    )}
                    {similar.length > 0 && (
                        <div className="row">
                            <span>
                                {slot ? "Choose a suit" : "Explore colors"}
                            </span>
                            {[p, ...similar].map((x) => (
                                <Link
                                    key={x.id}
                                    aria-current={
                                        x.id === p.id ? "page" : undefined
                                    }
                                    onSuccess={(page) => {
                                        const item = (
                                            page.props.products as
                                                Product[] | undefined
                                        )?.find(
                                            (row) =>
                                                row.id === x.id &&
                                                row.category === "suit",
                                        );
                                        const chosen = asSuitSlot(
                                            item?.showroom,
                                        );
                                        if (slot && chosen) selectSuit(chosen);
                                    }}
                                    className={
                                        "btn sm " + (x === p ? "" : "secondary")
                                    }
                                    href={
                                        "/piece/" +
                                        x.slug +
                                        "?branch=" +
                                        branch +
                                        "&size=" +
                                        encodeURIComponent(size)
                                    }
                                >
                                    {x.color || x.name}
                                </Link>
                            ))}
                        </div>
                    )}
                    {p.category !== "tailoring" && (
                        <>
                            <label>
                                Check availability
                                <select
                                    value={branch}
                                    onChange={(e) => setBranch(+e.target.value)}
                                >
                                    <option value={0}>All branches</option>
                                    {locations.map((b) => (
                                        <option value={b.id} key={b.id}>
                                            {b.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div aria-live="polite">
                                {v ? (
                                    <p className="eyebrow">{v.sku}</p>
                                ) : best(p, "", branch) ? (
                                    <p>
                                        Choose a size to compare availability.
                                    </p>
                                ) : (
                                    <p>No sizes are available here.</p>
                                )}
                                {v &&
                                    locations.map((b) => (
                                        <div key={b.id} className="between">
                                            <span>{b.name}</span>
                                            <span>
                                                {v.stock[b.id] > 0
                                                    ? "In stock"
                                                    : "Unavailable"}
                                            </span>
                                        </div>
                                    ))}
                            </div>
                        </>
                    )}
                    <div>
                        {Object.entries({
                            Color: p.color,
                            Material: p.material,
                            Fit: p.fit,
                            Includes: p.included,
                            Care: p.care,
                            ...p.attributes,
                        }).map(([k, val]) =>
                            val && k !== "Default size" ? (
                                <div key={k} className="between noteline">
                                    <span className="muted">{k}</span>
                                    <span>{String(val)}</span>
                                </div>
                            ) : null,
                        )}
                    </div>
                    <Link href="/visit" className="linky">
                        Fittings, pickup and delivery
                    </Link>
                </div>
            </div>
            {!!matches.length && (
                <>
                    <h2>Complete the look</h2>
                    <Cards products={matches.slice(0, 3)} branch={branch} />
                </>
            )}
        </div>
    );
}
function Quantity({
    qty,
    change,
    label,
}: {
    qty: number;
    change: (n: number) => void;
    label: string;
}) {
    const [draft, setDraft] = useState(String(qty));
    useEffect(() => setDraft(String(qty)), [qty]);
    return (
        <label className="bag-quantity">
            Qty
            <input
                type="number"
                aria-label={"Quantity for " + label}
                inputMode="numeric"
                min={1}
                max={99}
                value={draft}
                onBlur={() => setDraft(String(qty))}
                onChange={(e) => {
                    setDraft(e.target.value);
                    const n = e.target.valueAsNumber;
                    if (Number.isInteger(n) && n >= 1 && n <= 99 && n !== qty)
                        change(n);
                }}
            />
        </label>
    );
}

export function Bag({
    products,
    locations,
    bagIds = [],
}: Props & { bagIds?: number[] }) {
    const { user } = useShop();
    const [lines, setLines] = useState<Line[]>(bag);
    useEffect(() => {
        const update = (event: Event) => {
            if (
                event instanceof StorageEvent &&
                event.key !== null &&
                event.key !== storeKey("bag")
            )
                return;
            setLines(bag());
        };
        window.addEventListener("storage", update);
        return () => window.removeEventListener("storage", update);
    }, []);
    const [removed, undo] = useState<Line | null>(null);
    const [retry, refresh] = useState(0);
    const [failed, setFailed] = useState(false);
    const manifest = lines.map((l) => l.id).join(",");
    const loading =
        lines.length <= 200 &&
        lines.some(
            (l) =>
                !bagIds.includes(l.id) &&
                !products.some((p) => p.variants.some((v) => v.id === l.id)),
        );
    useEffect(() => {
        if (!loading) return;
        let active = true;
        let cancel: (() => void) | undefined;
        setFailed(false);
        router.reload({
            only: ["products", "bagIds", "locations"],
            headers: { "X-Butik-Bag": manifest },
            onCancelToken: (token) => (cancel = () => token.cancel()),
            onFinish: () => {
                if (active) setFailed(true);
            },
        });
        return () => {
            active = false;
            cancel?.();
        };
    }, [manifest, loading, retry]);
    const items = lines.map((l) => {
        const p = products.find((p) => p.variants.some((v) => v.id === l.id));
        return { ...l, p, v: p?.variants.find((v) => v.id === l.id) };
    });
    const [branch, choose] = useState(() => {
        try {
            return Number(localStorage.getItem(storeKey("branch")));
        } catch {
            return 0;
        }
    });
    function update(id: number, qty: number, nextId = id) {
        const current = bag();
        // A different tab may have changed the bag after this row was rendered.
        if (JSON.stringify(current) !== JSON.stringify(lines)) {
            setLines(current);
            return;
        }
        if (!qty) undo(lines.find((row) => row.id === id) ?? null);
        saveBag(
            current
                .map((row) => (row.id === id ? { id: nextId, qty } : row))
                .filter((row) => row.qty > 0),
        );
    }
    const valid = locations.filter(
        (b) =>
            (b.delivery || b.pickup) &&
            items.every((i) => i.v && i.v.stock[b.id] >= i.qty),
    );
    const chosen = valid.find((b) => b.id === branch) ?? valid[0];
    const checkout =
        "/checkout?items=" +
        lines.map((l) => l.id + ":" + l.qty).join(",") +
        "&branch=" +
        chosen?.id;
    return (
        <div className="page stack">
            <div className="page-head">
                <h1>{"Shopping bag"}</h1>
                <Link className="linky" href="/collection">
                    Continue shopping
                </Link>
            </div>
            {removed && !lines.some((l) => l.id === removed.id) && (
                <div role="status" className="row">
                    Removed from your bag.{" "}
                    <button
                        className="linky"
                        onClick={() => {
                            const current = bag();
                            if (!current.some((l) => l.id === removed.id))
                                saveBag([...current, removed]);
                            undo(null);
                        }}
                    >
                        Undo
                    </button>
                </div>
            )}
            {loading ? (
                <section className="panel" role="status">
                    {failed ? (
                        <div className="row">
                            Couldn’t refresh this bag.{" "}
                            <button
                                className="btn secondary"
                                onClick={() => refresh((n) => n + 1)}
                            >
                                Retry
                            </button>
                        </div>
                    ) : (
                        "Checking sizes and availability…"
                    )}
                </section>
            ) : !lines.length ? (
                <div className="panel stack">
                    <ShoppingBag />
                    <h2>Your bag is empty</h2>
                    <Link className="btn" href="/">
                        Style a look
                    </Link>
                </div>
            ) : (
                <div className="bag-layout">
                    <div>
                        {items.map(({ p, v, id, qty }) => (
                            <div key={id} className="bag-item">
                                {p && (
                                    <Link href={"/piece/" + p.slug}>
                                        <img
                                            onError={(e) => {
                                                e.currentTarget.style.display =
                                                    "none";
                                            }}
                                            src={p.image}
                                            {...mediaSource(p.image, "130px")}
                                            alt={p.name}
                                        />
                                    </Link>
                                )}
                                <div>
                                    <h3>
                                        {p?.name || "Item no longer available"}
                                    </h3>
                                    <p className="muted">
                                        {v && p
                                            ? p.color +
                                              " · " +
                                              p.size_system +
                                              " " +
                                              v.size
                                            : ""}
                                    </p>
                                    {p && v && (
                                        <label className="bag-size">
                                            Size
                                            <select
                                                value={id}
                                                onChange={(e) =>
                                                    update(
                                                        id,
                                                        qty,
                                                        +e.target.value,
                                                    )
                                                }
                                            >
                                                {p.variants.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                        disabled={
                                                            option.id !== id &&
                                                            (lines.some(
                                                                (l) =>
                                                                    l.id ===
                                                                    option.id,
                                                            ) ||
                                                                !Object.values(
                                                                    option.stock,
                                                                ).some(
                                                                    (n) =>
                                                                        n >=
                                                                        qty,
                                                                ))
                                                        }
                                                    >
                                                        {option.size}
                                                        {option.id !== id &&
                                                        lines.some(
                                                            (l) =>
                                                                l.id ===
                                                                option.id,
                                                        )
                                                            ? " · in bag"
                                                            : ""}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                    <div className="row">
                                        <button
                                            aria-label="Decrease quantity"
                                            className="icn"
                                            disabled={qty <= 1}
                                            onClick={() => update(id, qty - 1)}
                                        >
                                            <Minus />
                                        </button>
                                        <Quantity
                                            qty={qty}
                                            change={(n) => update(id, n)}
                                            label={
                                                (p?.name ?? "item") +
                                                " " +
                                                (v?.size ?? "")
                                            }
                                        />
                                        <button
                                            aria-label="Increase quantity"
                                            disabled={qty >= 99}
                                            className="icn"
                                            onClick={() => update(id, qty + 1)}
                                        >
                                            <Plus />
                                        </button>
                                        <button
                                            className="icn"
                                            aria-label="Remove item"
                                            onClick={() => update(id, 0)}
                                        >
                                            <Trash2 />
                                        </button>
                                    </div>
                                </div>
                                {v && <strong>{money(v.price * qty)}</strong>}
                            </div>
                        ))}
                    </div>
                    <div className="panel stack">
                        <h2>{"Summary"}</h2>
                        <div className="between">
                            <span>Subtotal</span>
                            <b aria-live="polite">
                                {money(
                                    items.reduce(
                                        (a, b) => a + b.qty * (b.v?.price ?? 0),
                                        0,
                                    ),
                                )}
                            </b>
                        </div>
                        {lines.length > 40 ? (
                            <p role="alert" className="error">
                                A single order can contain up to 40 different
                                sizes or pieces. Split this bag before checking
                                out.
                            </p>
                        ) : chosen ? (
                            <>
                                <label>
                                    Branch
                                    <select
                                        value={chosen.id}
                                        onChange={(e) => {
                                            choose(+e.target.value);
                                            try {
                                                localStorage.setItem(
                                                    storeKey("branch"),
                                                    e.target.value,
                                                );
                                            } catch {}
                                        }}
                                    >
                                        {valid.map((b) => (
                                            <option value={b.id} key={b.id}>
                                                {b.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <small className="muted">
                                    {chosen.address}
                                    {hasBranchPhone(chosen.phone) &&
                                        ` · ${chosen.phone}`}
                                </small>
                                <p>
                                    We’ll confirm availability before you pay.{" "}
                                    {chosen.delivery &&
                                        "Delivery is available at checkout."}
                                </p>
                                {user && user.kind !== "customer" ? (
                                    <Link className="btn" href="/desk">
                                        Switch to staff workspace
                                    </Link>
                                ) : (
                                    <Link className="btn" href={checkout}>
                                        {user
                                            ? "Checkout"
                                            : "Sign in to checkout"}{" "}
                                        <ArrowRight size={16} />
                                    </Link>
                                )}
                            </>
                        ) : (
                            <p className="error">
                                No branch can fill this bag as selected. Reduce
                                the quantity, change sizes or order separately.
                            </p>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
