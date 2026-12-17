import { useState, useEffect } from "react";
import { Link, router } from "@inertiajs/react";
import { ArrowRight, CalendarDays } from "lucide-react";
import {
    asSuitSlot,
    selectSuit,
    useSuitSlot,
    useOutfitConfirmation,
} from "./theme";
import { best, Guide, available, mediaSource, post } from "./ProductCard";
import { useShop, money, addBag, bag } from "./shared";
import type { Props, Product, Variant } from "./pages/Store";

function Sizes({
    product,
    selected,
    onChange,
}: {
    product: Product;
    selected?: Variant;
    onChange: (value: string) => void;
}) {
    return (
        <div>
            <span>{product.category === "suit" ? "Suit" : "Shoe"} size</span>
            <div
                className="fit-picker"
                role="group"
                aria-label={product.name + " size"}
            >
                {product.variants.map((v) => (
                    <button
                        type="button"
                        title={available(v) ? v.sku : "Out of stock"}
                        aria-pressed={v.id === selected?.id}
                        key={v.id}
                        disabled={!available(v)}
                        onClick={() => onChange(v.size)}
                    >
                        {v.size}
                    </button>
                ))}
            </div>
            {!selected && (
                <small role="status">
                    {best(product, "")
                        ? "Previous size unavailable. Choose a size."
                        : "Sold out. Choose another piece."}
                </small>
            )}
            <Guide product={product} />
        </div>
    );
}

function Rail({
    list,
    piece,
    choose,
    label,
}: {
    list: Product[];
    piece: Product;
    choose: (value: string) => void;
    label: string;
}) {
    return (
        <div
            className={"look-rail " + piece.category}
            role="group"
            aria-label={label}
        >
            <span>{label}</span>
            {list.map((p) => (
                <button
                    type="button"
                    onClick={() => choose(p.showroom)}
                    key={p.id}
                    aria-pressed={p.id === piece.id}
                    aria-label={p.name}
                    title={p.name}
                    data-slot={p.category + "-" + p.showroom}
                >
                    <img
                        src={p.image}
                        {...mediaSource(p.image, "88px")}
                        alt={p.name}
                    />
                </button>
            ))}
        </div>
    );
}

const recent = new Map<string, HTMLImageElement>();
const lookSize = "(max-width: 760px) 56vw, 32vw";
// A key on the photo alone gives each decode its own lifetime, even on A → B → A.
function Outfit({
    src,
    suit,
    shoe,
}: {
    src?: string;
    suit: Product;
    shoe: Product;
}) {
    const [status, set] = useState<"loading" | "failed" | "ready">(
        !src ? "failed" : recent.get(src)?.naturalWidth ? "ready" : "loading",
    );
    function loaded(img: HTMLImageElement) {
        if (!src) return;
        img.decode().then(
            () => {
                if (!img.isConnected) return;
                recent.delete(src);
                // Do not retain detached React subtrees through image nodes.
                const cached = new Image();
                cached.src = img.currentSrc;
                recent.set(src, cached);
                if (recent.size > 4) recent.delete(recent.keys().next().value!);
                set("ready");
            },
            () => {
                if (img.isConnected && !img.naturalWidth) set("failed");
            },
        );
    }
    return (
        <>
            {status === "ready" && <div className="ground" aria-hidden />}
            {src && status !== "failed" && (
                <img
                    className="man"
                    fetchPriority="high"
                    decoding="async"
                    src={src}
                    {...mediaSource(src, lookSize)}
                    alt={suit.name + " with " + shoe.name}
                    style={{
                        visibility: status === "ready" ? "visible" : "hidden",
                    }}
                    onLoad={(e) => loaded(e.currentTarget)}
                    onError={() => set("failed")}
                />
            )}
            {status !== "ready" && (
                <div className="pair" role="status">
                    {[suit, shoe].map((p) => (
                        <img
                            key={p.id}
                            src={p.image}
                            {...mediaSource(p.image, "88px")}
                            alt={p.name}
                        />
                    ))}
                    <small>
                        {status === "loading"
                            ? "Loading look…"
                            : "Model preview unavailable"}
                    </small>
                </div>
            )}
        </>
    );
}

function selected(p: Product, size: string) {
    const candidate = best(p, size);
    return size && candidate?.size !== size ? undefined : candidate;
}
export default function Showroom({ products, locations, looks }: Props) {
    const { brand } = useShop();
    const choices = (category: string, slots: string[]) =>
        slots
            .map((slot) =>
                products.find(
                    (p) => p.category === category && p.showroom === slot,
                ),
            )
            .filter((v): v is Product => !!v);
    const jackets = choices("suit", ["black", "white", "blue"]),
        shoes = choices("shoe", ["black", "white", "gold"]);
    const slot = useSuitSlot(),
        confirm = useOutfitConfirmation();
    const [footwear, pickShoe] = useState("gold");
    const [coat, setCoat] = useState(""),
        [foot, setFoot] = useState("");
    const [busy, wait] = useState(false),
        [issue, fail] = useState("");
    const suit = jackets.find((p) => p.showroom === slot) ?? jackets[0],
        shoe = shoes.find((p) => p.showroom === footwear) ?? shoes[0];
    useEffect(() => fail(""), [suit?.id, shoe?.id, coat, foot]);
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
    const a = selected(suit, coat),
        b = selected(shoe, foot);
    const canPair =
        a &&
        b &&
        locations.some(
            (place) =>
                (place.pickup || place.delivery) &&
                a.stock[place.id] > 0 &&
                b.stock[place.id] > 0,
        );
    const photo = looks.find(
        (l) => l.suit === suit.showroom && l.shoe === shoe.showroom,
    )?.image;
    const studio = brand["studio_" + suit.showroom];
    const words: string[] = (brand[suit.showroom] || suit.name)
        .trim()
        .split(/\s+/);
    const [first, ...rest] = words;
    function choose(value: string) {
        const next = asSuitSlot(value);
        if (next) selectSuit(next);
    }
    async function buy(...choices: Variant[]) {
        if (busy || confirm) return;
        wait(true);
        fail("");
        try {
            const lines = bag();
            const items = choices.map((v) => ({
                id: v.id,
                price: v.price,
                qty: 1 + (lines.find((l) => l.id === v.id)?.qty ?? 0),
            }));
            await post(
                "/bag/check",
                items.length === 1
                    ? { ...items[0], branch: 0 }
                    : { items, branch: 0 },
            );
            if (!addBag(...choices.map((v) => v.id)))
                throw new Error("Allow site storage to add these pieces.");
            router.visit("/bag", { onFinish: () => wait(false) });
        } catch (error) {
            wait(false);
            fail((error as Error).message);
        }
    }
    return (
        <section
            className={"showroom " + suit.showroom}
            aria-label="Style your look"
        >
            <div className="scene">
                {studio && (
                    <img
                        className="studio-bg"
                        aria-hidden
                        src={studio}
                        {...mediaSource(studio, "100vw")}
                        key={studio}
                        alt=""
                        fetchPriority="high"
                        onError={(e) =>
                            (e.currentTarget.style.visibility = "hidden")
                        }
                    />
                )}
                <Outfit
                    key={[suit.id, shoe.id, photo].join(":")}
                    src={photo}
                    suit={suit}
                    shoe={shoe}
                />
                <small className="preview-caption">Model preview</small>
            </div>
            <div className="look-copy" aria-live="polite">
                <div className="collection-title">{brand.collection}</div>
                <h1
                    style={
                        {
                            "--longest": Math.max(
                                8,
                                ...words.map((w) =>
                                    w.length > 11
                                        ? w.length
                                        : Math.max(8, w.length * 0.82),
                                ),
                            ),
                        } as React.CSSProperties
                    }
                >
                    {first}
                    {rest.length > 0 && (
                        <em>
                            {" " + rest.join(" ")}
                            {/[.?!]$/.test(words.at(-1)!) ? "" : "."}
                        </em>
                    )}
                </h1>
                <p>
                    <Link href={"/piece/" + suit.slug}>{suit.name}</Link> with{" "}
                    <Link href={"/piece/" + shoe.slug}>{shoe.name}</Link>
                </p>
            </div>
            <Rail list={jackets} piece={suit} choose={choose} label="Suits" />
            <Rail list={shoes} piece={shoe} choose={pickShoe} label="Shoes" />
            <div className="look-sizes">
                <Sizes product={suit} selected={a} onChange={setCoat} />
                <Sizes product={shoe} selected={b} onChange={setFoot} />
            </div>
            <div className="look-buy">
                <div className="look-price" aria-live="polite">
                    {a && b ? money(a.price + b.price) : "Pair unavailable"}
                </div>
                {a && b && !canPair && (
                    <p>Select other sizes or buy separately.</p>
                )}
                {confirm && (
                    <div role="status">
                        Theme changed in another tab.{" "}
                        <button
                            className="linky"
                            onClick={() => choose(suit.showroom)}
                        >
                            Confirm {suit.name}
                        </button>
                    </div>
                )}
                <button
                    className="gold-btn"
                    disabled={busy || !canPair || confirm}
                    aria-busy={busy}
                    onClick={() => a && b && buy(a, b)}
                >
                    {busy ? "Checking…" : "Shop the look"}
                    <ArrowRight />
                </button>
                <div className="separate">
                    <button
                        disabled={!a || busy || confirm}
                        onClick={() => a && buy(a)}
                    >
                        Suit only
                    </button>
                    <span>·</span>
                    <button
                        disabled={!b || busy || confirm}
                        onClick={() => b && buy(b)}
                    >
                        Shoes only
                    </button>
                </div>
                {issue && <p role="alert">{issue}</p>}
                <Link href="/book" className="book-measure">
                    <CalendarDays />
                    Book a measurement
                </Link>
            </div>
        </section>
    );
}
