import {
    ProductCard,
    best,
    Guide,
    available,
    mediaSource,
    post,
} from "../ProductCard";
import { Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    ArrowUpRight,
    CalendarDays,
    MapPin,
    Minus,
    Plus,
    Trash2,
    ShoppingBag,
} from "lucide-react";
import { useEffect, useState } from "react";
import {
    money,
    storeKey,
    bag,
    saveBag,
    addBag,
    Line,
    useShop,
} from "../shared";
import "../../css/shop.css";

type Shop = {
    timezone: string;
    id: number;
    name: string;
    phone: string;
    address: string;
    opens_at: string;
    closes_at: string;
    closed_days: string;
    pickup: boolean;
    delivery: boolean;
    delivery_fee: number;
};
export type Variant = {
    id: number;
    sku: string;
    price: number;
    stock: Record<number, number>;
    size: string;
};
export type Product = {
    id: number;
    slug: string;
    name: string;
    collection: string;
    description: string;
    brand: string;
    material: string;
    fit: string;
    image: string;
    category: string;
    price: number;
    showroom: string;
    color: string;
    care: string;
    size_system: string;
    included: string;
    variants: Variant[];
    attributes: Record<string, any>;
    gallery: { url: string; alt: string }[];
};
type Props = {
    products: Product[];
    locations: Shop[];
    looks: { suit: string; shoe: string; image: string }[];
    view: string;
    slug: string;
    category: string;
    query: string;
};
function Sizes({
    product,
    selected,
    onChange,
}: {
    product: Product;
    selected?: Variant;
    onChange: (size: string) => void;
}) {
    return (
        <div
            className="fit-picker"
            role="group"
            aria-label={product.name + " size"}
        >
            {product.variants.map((v) => (
                <button
                    key={v.id}
                    type="button"
                    title={available(v) ? v.sku : "Out of stock"}
                    aria-pressed={v.id === selected?.id}
                    disabled={!available(v)}
                    onClick={() => onChange(v.size)}
                >
                    {v.size}
                </button>
            ))}
            {!selected && <small>Sold out</small>}
        </div>
    );
}
function Showroom({ products, locations, looks }: Props) {
    const { brand } = useShop();
    const choices = (category: string, slots: string[]) =>
        slots
            .map((s) =>
                products.find(
                    (p) => p.category === category && p.showroom === s,
                ),
            )
            .filter((p): p is Product => !!p);
    const jackets = choices("suit", ["black", "white", "blue"]),
        shoes = choices("shoe", ["black", "white", "gold"]);
    const [j, setJ] = useState("black"),
        [f, setF] = useState("gold"),
        [coat, setCoat] = useState(""),
        [foot, setFoot] = useState("");
    const [busy, wait] = useState(false),
        [issue, setIssue] = useState("");
    async function buy(...choices: Variant[]) {
        if (busy) return;
        wait(true);
        setIssue("");
        try {
            await Promise.all(
                choices.map((v) =>
                    post("/bag/check", {
                        id: v.id,
                        qty: 1 + (bag().find((l) => l.id === v.id)?.qty ?? 0),
                        branch: 0,
                        price: v.price,
                    }),
                ),
            );
            if (!addBag(...choices.map((v) => v.id)))
                throw new Error("Allow site storage to add these pieces.");
            router.visit("/bag");
        } catch (e) {
            setIssue((e as Error).message);
        } finally {
            wait(false);
        }
    }
    const [failed, setFailed] = useState("");
    const suit = jackets.find((p) => p.showroom === j) ?? jackets[0],
        shoe = shoes.find((p) => p.showroom === f) ?? shoes[0];
    useEffect(() => {
        document
            .querySelector(".shop-nav")
            ?.classList.toggle("daylight", suit?.showroom === "white");
        return () =>
            document.querySelector(".shop-nav")?.classList.remove("daylight");
    }, [suit?.showroom]);
    if (!suit || !shoe)
        return (
            <section className="empty-studio stack">
                <div className="eyebrow">{brand.collection}</div>
                <h1>{brand.name}</h1>
                <p>{brand.intro}</p>
                <Link href="/book" className="btn">
                    Book a measurement
                </Link>
            </section>
        );
    const a = best(suit, coat),
        b = best(shoe, foot);
    const canPair =
        a &&
        b &&
        locations.some(
            (place) =>
                (place.pickup || place.delivery) &&
                a.stock[place.id] > 0 &&
                b.stock[place.id] > 0,
        );
    const current = looks.find(
        (l) => l.suit === suit.showroom && l.shoe === shoe.showroom,
    )?.image;
    const title = brand[suit.showroom] || suit.name;
    const rail = (
        list: Product[],
        piece: Product,
        set: (s: string) => void,
        label: string,
    ) => (
        <div
            className={"look-rail " + piece.category}
            role="group"
            aria-label={label}
        >
            <span>{label}</span>
            {list.map((p) => (
                <button
                    type="button"
                    onClick={() => set(p.showroom)}
                    key={p.id}
                    aria-pressed={p.id === piece.id}
                    aria-label={p.name}
                    title={p.name}
                    data-slot={p.category + "-" + p.showroom}
                >
                    <img
                        src={p.image}
                        {...mediaSource(p.image, "130px")}
                        alt={p.name}
                    />
                </button>
            ))}
        </div>
    );
    const name = (p: Product) => (
        <Link href={"/piece/" + p.slug}>{p.name}</Link>
    );
    return (
        <section
            className={"showroom " + suit.showroom}
            aria-label="Style your look"
        >
            <div className="scene">
                <small className="preview-caption">Model preview</small>
                <img
                    className="studio-bg"
                    aria-hidden
                    src={brand["studio_" + suit.showroom]}
                    {...mediaSource(brand["studio_" + suit.showroom], "100vw")}
                    key={suit.showroom}
                    alt=""
                    fetchPriority="high"
                />
                {current && failed !== current ? (
                    <>
                        <div className="ground" aria-hidden />
                        <img
                            key={current}
                            className="man"
                            fetchPriority="high"
                            src={current}
                            {...mediaSource(
                                current,
                                "(max-width: 700px) 80vw, 48vw",
                            )}
                            alt={suit.name + " with " + shoe.name}
                            onError={() => setFailed(current)}
                        />
                    </>
                ) : (
                    <div className="pair">
                        <img
                            src={suit.image}
                            {...mediaSource(suit.image)}
                            alt={suit.name}
                        />
                        <img
                            src={shoe.image}
                            {...mediaSource(shoe.image)}
                            alt={shoe.name}
                        />
                    </div>
                )}
            </div>
            <div className="styling">
                {rail(jackets, suit, setJ, "Suits")}
                {rail(shoes, shoe, setF, "Shoes")}
            </div>
            <div className="look-copy" aria-live="polite">
                <div className="collection-title">{brand.collection}</div>
                <h1
                    key={title}
                    style={
                        {
                            "--longest": Math.max(
                                8,
                                ...title
                                    .split(" ")
                                    .map((w: string) => w.length),
                            ),
                            "--words": Math.max(2, title.split(" ").length),
                        } as any
                    }
                >
                    {title.split(" ").map((word: string, i: number) =>
                        i ? (
                            <span className="more-word" key={i}>
                                {" " + word}
                            </span>
                        ) : (
                            word
                        ),
                    )}
                    <span>.</span>
                </h1>
                <p>
                    {name(suit)} {"paired with"} {name(shoe)}
                    {""}.
                </p>
            </div>
            <div className="look-sizes">
                <div>
                    <span>{"Suit size"}</span>
                    <Sizes product={suit} selected={a} onChange={setCoat} />
                </div>
                <div>
                    <span>{"Shoe size"}</span>
                    <Sizes product={shoe} selected={b} onChange={setFoot} />
                </div>
                <Guide product={suit} />
                <Guide product={shoe} />
            </div>
            <div className="look-buy">
                <div className="look-price" aria-live="polite">
                    {a && b ? money(a.price + b.price) : "Sold out"}
                </div>
                {a && b && !canPair && (
                    <p>Choose other sizes or shop each piece separately.</p>
                )}
                <button
                    className="gold-btn"
                    disabled={busy || !canPair}
                    onClick={() => {
                        if (a && b) buy(a, b);
                    }}
                >
                    {busy ? "Checking…" : "Shop the Look"}
                    <ArrowRight />
                </button>
                <div className="separate">
                    <button disabled={!a || busy} onClick={() => a && buy(a)}>
                        Suit only
                    </button>
                    <span>·</span>
                    <button disabled={!b || busy} onClick={() => b && buy(b)}>
                        Shoes only
                    </button>
                </div>
                {issue && <p role="alert">{issue}</p>}
                <Link href="/book" className="book-measure">
                    <CalendarDays />
                    {"Book a measurement"}
                </Link>
            </div>
        </section>
    );
}
function Cards({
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
function Wishlist({ products }: Props) {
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
function Collection({ products, category, query, locations }: Props) {
    const [q, search] = useState(query),
        [cat, choose] = useState(category),
        [size, setSize] = useState(""),
        [sort, setSort] = useState(""),
        [place, setPlace] = useState(0),
        [color, setColor] = useState("");
    const all = products.filter((p) => !cat || p.category === cat);
    const list = all.filter(
        (p) =>
            (!color || p.color === color) &&
            (!(place || size) ||
                p.variants.some(
                    (v) => (!size || v.size === size) && available(v, place),
                )) &&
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
                .join(" ")
                .toLowerCase()
                .includes(q.toLowerCase().trim()),
    );
    const price = (p: Product) => best(p, size, place)?.price ?? p.price;
    if (sort)
        list.sort((a, b) => (price(a) - price(b)) * (sort === "asc" ? 1 : -1));
    return (
        <div className="page stack">
            <div className="page-head">
                <h1>{"The collection"}</h1>
                <div className="row">
                    {[
                        ["", "All"],
                        ["suit", "Suits"],
                        ["shoe", "Shoes"],
                        ["tailoring", "Tailoring"],
                    ]
                        .filter(
                            ([c]) =>
                                !c || products.some((p) => p.category === c),
                        )
                        .map(([key, label]) => (
                            <button
                                key={key}
                                aria-pressed={key === cat}
                                className={
                                    "btn sm " + (key === cat ? "" : "secondary")
                                }
                                onClick={() => {
                                    choose(key);
                                    setSize("");
                                    setColor("");
                                }}
                            >
                                {label}
                            </button>
                        ))}
                </div>
            </div>
            <div className="browse-filters">
                <input
                    type="search"
                    value={q}
                    onChange={(e) => search(e.target.value)}
                    placeholder="Search collection"
                    aria-label="Search"
                />
                <select
                    aria-label="Available at"
                    value={place}
                    onChange={(e) => setPlace(+e.target.value)}
                >
                    <option value="0">All branches</option>
                    {locations.map((p) => (
                        <option value={p.id} key={p.id}>
                            {p.name}
                        </option>
                    ))}
                </select>
                <select
                    aria-label="Color"
                    value={color}
                    onChange={(e) => setColor(e.target.value)}
                >
                    <option value="">All colors</option>
                    {[...new Set(all.map((p) => p.color).filter(Boolean))].map(
                        (c) => (
                            <option key={c}>{c}</option>
                        ),
                    )}
                </select>
                <select
                    aria-label="Size"
                    value={size}
                    onChange={(e) => setSize(e.target.value)}
                >
                    <option value="">All sizes</option>
                    {[
                        ...new Set(
                            all.flatMap((p) => p.variants.map((v) => v.size)),
                        ),
                    ]
                        .sort()
                        .map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                </select>
                <select
                    aria-label="Order by"
                    value={sort}
                    onChange={(e) => setSort(e.target.value)}
                >
                    <option value="">Featured</option>
                    <option value="asc">Price ↑</option>
                    <option value="desc">Price ↓</option>
                </select>
            </div>
            {list.length ? (
                <Cards products={list} branch={place} initial={size} />
            ) : (
                <div className="panel stack">
                    <h2>No matches</h2>
                    <Link href="/collection" className="linky">
                        Clear search and filters
                    </Link>
                </div>
            )}
        </div>
    );
}
function Detail({ products, locations, slug }: Props) {
    const p = products.find((x) => x.slug === slug)!;
    const params = new URLSearchParams(location.search);
    const [branch, setBranch] = useState(Number(params.get("branch")) || 0),
        [size, setSize] = useState(params.get("size") || "");
    const v = best(p, size, branch);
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
                    {similar.length > 0 && (
                        <div className="row">
                            <span>Explore colors</span>
                            {[p, ...similar].map((x) => (
                                <Link
                                    key={x.id}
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
                                {v && <p className="eyebrow">{v.sku}</p>}
                                {locations.map((b) => (
                                    <div key={b.id} className="between">
                                        <span>{b.name}</span>
                                        <span>
                                            {v && v.stock[b.id] > 0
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
function Bag({ products, locations }: Props) {
    const { user } = useShop();
    const [lines, setLines] = useState<Line[]>(bag);
    useEffect(() => {
        const update = () => setLines(bag());
        window.addEventListener("storage", update);
        return () => window.removeEventListener("storage", update);
    }, []);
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
    const update = (id: number, qty: number) =>
        saveBag(
            lines
                .map((row) => (row.id === id ? { id, qty } : row))
                .filter((row) => row.qty > 0),
        );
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
            {!lines.length ? (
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
                                    <div className="row">
                                        <button
                                            aria-label="Decrease quantity"
                                            className="icn"
                                            disabled={qty <= 1}
                                            onClick={() => update(id, qty - 1)}
                                        >
                                            <Minus />
                                        </button>
                                        {qty}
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
                            <b>
                                {money(
                                    items.reduce(
                                        (a, b) => a + b.qty * (b.v?.price ?? 0),
                                        0,
                                    ),
                                )}
                            </b>
                        </div>
                        {chosen ? (
                            <>
                                <label>
                                    Branch
                                    <select
                                        value={chosen.id}
                                        onChange={(e) =>
                                            choose(+e.target.value)
                                        }
                                    >
                                        {valid.map((b) => (
                                            <option value={b.id} key={b.id}>
                                                {b.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <small className="muted">
                                    {chosen.address} · {chosen.phone}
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
function Visit({ locations, products }: Props) {
    const { brand } = useShop();
    const examples = products.filter((p) => p.category === "tailoring");
    const day = ["", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    return (
        <div className="page stack">
            <div
                className="visit-banner"
                style={
                    {
                        "--tailoring-image":
                            'url("' + brand.tailoring_image + '")',
                    } as React.CSSProperties
                }
            >
                <div className="stack">
                    <div className="collection-title">
                        {brand.name} · Tailoring
                    </div>
                    <h1>Made to measure.</h1>
                    <p>{brand.intro}</p>
                    <Link className="gold-btn" href="/book">
                        {"Book a measurement"}
                        <ArrowRight />
                    </Link>
                </div>
            </div>
            <div className="grid3">
                {[
                    [
                        "01",
                        "Meet your tailor",
                        "Choose a branch and time or walk in. We take your measurements at the shop.",
                    ],
                    [
                        "02",
                        "Choose the details",
                        "Agree on fabric, price, fittings and a collection date before you pay a deposit.",
                    ],
                    [
                        "03",
                        "Try it on",
                        "Return for fittings and adjustments. We’ll let you know when your suit is ready.",
                    ],
                ].map(([number, title, text]) => (
                    <div className="stack panel" key={number}>
                        <div className="eyebrow">{number}</div>
                        <h2>{title}</h2>
                        <p>{text}</p>
                    </div>
                ))}
            </div>
            {!!examples.length && <Cards products={examples} />}
            <h2>{"Our branches"}</h2>
            <p>{brand.about}</p>
            <div className="grid2">
                {locations.map((b) => (
                    <section className="stack panel" key={b.id}>
                        <div className="between">
                            <h2>{b.name}</h2>
                            <MapPin />
                        </div>
                        <p>{b.address}</p>
                        <div>
                            <b>
                                {b.opens_at.slice(0, 5)} –{" "}
                                {b.closes_at.slice(0, 5)}
                            </b>{" "}
                            · {b.timezone}
                            <br />
                            {JSON.parse(b.closed_days).length
                                ? "Closed " +
                                  JSON.parse(b.closed_days)
                                      .map((n: number) => day[n])
                                      .join(", ")
                                : "Open daily"}
                        </div>
                        <div className="row">
                            <a className="linky" href={"tel:" + b.phone}>
                                {b.phone}
                            </a>
                            {b.pickup && <span className="badge">Pickup</span>}
                            {b.delivery && (
                                <span className="badge">
                                    Delivery · {money(b.delivery_fee)}
                                </span>
                            )}
                        </div>
                    </section>
                ))}
            </div>
            <section id="policies" className="panel stack">
                <h2>Shop policies</h2>
                {[brand.policies, brand.pickup, brand.delivery].map(
                    (text, i) => (
                        <p key={i} style={{ whiteSpace: "pre-wrap" }}>
                            {text}
                        </p>
                    ),
                )}
            </section>
        </div>
    );
}
export default function Store(props: Props) {
    const { brand } = useShop();
    switch (props.view) {
        case "wishlist":
            return <Wishlist {...props} />;
        case "piece":
            return <Detail {...props} />;
        case "bag":
            return <Bag {...props} />;
        case "collection":
            return <Collection {...props} />;
        case "visit":
            return <Visit {...props} />;
        default:
            return (
                <>
                    <Showroom {...props} />
                    <section className="home-edit page stack">
                        {brand.show_collection && (
                            <div className="page-head">
                                <div>
                                    <div className="eyebrow">{brand.name}</div>
                                    <h1>{"Shop the pieces"}</h1>
                                </div>
                                <Link className="row" href="/collection">
                                    {"All pieces"}
                                    <ArrowRight size={18} />
                                </Link>
                            </div>
                        )}
                        {brand.show_collection && (
                            <Cards
                                products={props.products
                                    .filter(
                                        (p) =>
                                            p.category !== "tailoring" &&
                                            (!brand.featured_collection ||
                                                p.collection ===
                                                    brand.featured_collection),
                                    )
                                    .slice(0, 6)}
                            />
                        )}
                        {brand.show_tailoring && (
                            <Link href="/visit" className="tailor-link between">
                                <div>
                                    <div className="eyebrow">
                                        In the workshop
                                    </div>
                                    <h2>Made to measure</h2>
                                </div>
                                <ArrowUpRight />
                            </Link>
                        )}
                    </section>
                </>
            );
    }
}
