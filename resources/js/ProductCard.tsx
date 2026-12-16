import { Link, router } from "@inertiajs/react";
import { Check, Heart, ImageOff, LoaderCircle, Ruler, X } from "lucide-react";
import { useRef, useState, useEffect } from "react";
import { bag, addBag, money, useShop, storeKey } from "./shared";
import type { Product, Variant } from "./pages/Store";
import "../css/card.css";

function BagIcon() {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="M4 7h16l1.4 13a1.4 1.4 0 0 1-1.4 1.5H4A1.4 1.4 0 0 1 2.6 20L4 7Zm4 2V6a4 4 0 1 1 8 0v3" />
        </svg>
    );
}
export function Mark({ brand }: { brand: Record<string, any> }) {
    if (brand.logo) return <img src={brand.logo} alt="" />;
    const mark = brand.monogram || brand.name.slice(0, 1);
    return mark === "B" ? (
        <svg
            viewBox="0 0 54 46"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.85"
            aria-hidden="true"
        >
            <path d="M3 3h30c18 0 16 19 1 19H18C-3 22-4 43 14 43h23c20 0 19-21-4-21H17M12 3v40m6 0V3" />
        </svg>
    ) : (
        <b aria-hidden="true">{mark}</b>
    );
}
export function Guide({
    product,
    preview = false,
}: {
    product: Product;
    preview?: boolean;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    const { brand } = useShop();
    const shoe = product.category === "shoe";
    const system = product.size_system;
    const chart =
        system === brand[shoe ? "shoe_system" : "suit_system"] &&
        brand[shoe ? "shoe_chart" : "suit_chart"];
    return (
        <>
            <button
                className="linky size-link"
                type="button"
                onClick={() => ref.current?.showModal()}
            >
                <Ruler aria-hidden="true" />
                Size guide
            </button>
            <dialog className="panel guide" aria-label="Size guide" ref={ref}>
                <div className="stack">
                    <div className="between">
                        <h2>
                            {shoe ? "Footwear" : "Suit"} sizes · {system}
                        </h2>
                        <button
                            className="icn"
                            aria-label="Close"
                            onClick={() => ref.current?.close()}
                        >
                            <X />
                        </button>
                    </div>
                    <p>
                        {product.name} ·{" "}
                        {product.variants.map((v) => v.size).join(" / ")}
                    </p>
                    {chart && <p style={{ whiteSpace: "pre-line" }}>{chart}</p>}
                    <p>
                        {shoe
                            ? "Measure both feet from heel to longest toe while standing. Use the longer foot and allow room for socks."
                            : "Measure around the fullest part of your chest with the tape level. Leave enough room to move your shoulders."}
                    </p>
                    <p>{brand.size_guide}</p>
                    {!preview && (
                        <Link className="btn" href="/book">
                            Book a measurement
                        </Link>
                    )}
                </div>
            </dialog>
        </>
    );
}
export function available(v: Variant, branch = 0) {
    return branch
        ? v.stock[branch] > 0
        : Object.values(v.stock).some((q) => q > 0);
}
export function best(p: Product, size: string, branch = 0) {
    const active = p.variants.filter((v) => available(v, branch));
    return (
        active.find((v) => v.size === size) ??
        active.find((v) => v.size === p.attributes?.["Default size"]) ??
        active[0]
    );
}
export function mediaSource(
    src: string,
    sizes = "(max-width: 700px) 94vw, 36vw",
) {
    if (!/^\/showroom\/(looks|products|studios)\/[a-z-]+\.png$/.test(src))
        return {};
    const base = src.slice(0, -4);
    return {
        srcSet:
            base +
            "-sm.webp 480w, " +
            base +
            ".webp " +
            (base.includes("studios") ? 1600 : 960) +
            "w",
        sizes,
    };
}
export async function post(url: string, data: Record<string, unknown>) {
    const token =
        document.cookie
            .split("; ")
            .find((c) => c.startsWith("XSRF-TOKEN="))
            ?.split("=")[1] ?? "";
    const response = await fetch(url, {
        method: "POST",
        headers: {
            "X-XSRF-TOKEN": decodeURIComponent(token),
            "Content-Type": "application/json",
            Accept: "application/json",
        },
        body: JSON.stringify(data),
    });
    if (!response.ok)
        throw new Error(
            response.status === 422
                ? (await response.json()).message
                : "Could not update. Refresh and try again.",
        );
    return response.json();
}
export function ProductCard({
    product: p,
    branch = 0,
    initial = "",
    detail = false,
    preview = false,
    onSelect,
    onRemove,
}: {
    product: Product;
    branch?: number;
    initial?: string;
    detail?: boolean;
    preview?: boolean;
    onSelect?: (size: string) => void;
    onRemove?: (id: number) => void;
}) {
    const { brand, saved } = useShop();
    const [choice, select] = useState(initial);
    const v = best(p, choice, branch);
    const [added, setAdded] = useState(false),
        [busy, wait] = useState(false),
        [error, fail] = useState("");
    const [liked, like] = useState(saved?.includes(p.id) ?? false),
        [saving, lock] = useState(false);
    const [photo, show] = useState(0),
        [missing, hide] = useState(false);
    const start = useRef<number | null>(null);
    const gallery = p.gallery.length
        ? p.gallery
        : [{ url: p.image, alt: p.name }];
    const index = photo % gallery.length,
        image = gallery[index];
    const change = (n: number) => {
        hide(false);
        show((n + gallery.length) % gallery.length);
    };
    const handmade = p.category === "tailoring";
    const link = "/piece/" + p.slug;
    useEffect(() => {
        setAdded(false);
        fail("");
        onSelect?.(v?.size ?? "");
    }, [v?.id, branch]);
    useEffect(() => {
        if (added) {
            const timer = setTimeout(() => setAdded(false), 2200);
            return () => clearTimeout(timer);
        }
    }, [added]);
    async function save() {
        if (preview || saving) return;
        lock(true);
        fail("");
        try {
            await post("/wishlist/" + p.id, { saved: !liked });
            if (liked) onRemove?.(p.id);
            router.replaceProp("saved", (value: unknown) => {
                const ids = new Set<number>(Array.isArray(value) ? value : []);
                if (liked) ids.delete(p.id);
                else ids.add(p.id);
                return [...ids];
            });
            like(!liked);
        } catch (e) {
            fail((e as Error).message);
        } finally {
            lock(false);
        }
    }
    async function add() {
        if (preview || !v || busy || added) return;
        wait(true);
        fail("");
        try {
            await post("/bag/check", {
                id: v.id,
                price: v.price,
                qty: 1 + (bag().find((l) => l.id === v.id)?.qty ?? 0),
                branch,
            });
            if (branch)
                localStorage.setItem(storeKey("branch"), String(branch));
            if (!addBag(v.id))
                throw new Error("Allow site storage to add this item.");
            setAdded(true);
        } catch (e) {
            fail((e as Error).message);
        } finally {
            wait(false);
        }
    }
    const picture =
        image.url && !missing ? (
            <img
                key={image.url}
                src={image.url}
                {...mediaSource(image.url)}
                alt={image.alt || p.name}
                loading={detail ? "eager" : "lazy"}
                onError={() => hide(true)}
            />
        ) : (
            <span>
                <ImageOff /> Photo unavailable
            </span>
        );
    useEffect(() => hide(false), [image.url]);
    const title = preview ? (
        <h2>{p.name}</h2>
    ) : detail ? (
        <h1>{p.name}</h1>
    ) : (
        <h2>
            <Link href={link}>{p.name}</Link>
        </h2>
    );
    const stock = p.variants.some((x) => !available(x, branch));
    return (
        <article className="product-frame" aria-label={p.name}>
            <div className="product-card">
                <div
                    className="product-stage"
                    onKeyDown={(e) => {
                        if (["ArrowLeft", "ArrowRight"].includes(e.key)) {
                            e.preventDefault();
                            change(index + (e.key === "ArrowRight" ? 1 : -1));
                        }
                    }}
                    onTouchStart={(e) => (start.current = e.touches[0].clientX)}
                    onTouchEnd={(e) => {
                        if (start.current !== null) {
                            const dx =
                                e.changedTouches[0].clientX - start.current;
                            if (Math.abs(dx) > 45)
                                change(index + (dx < 0 ? 1 : -1));
                            start.current = null;
                        }
                    }}
                >
                    <div className="product-signature">
                        <Mark brand={brand} />
                        <span>{brand.name}</span>
                    </div>
                    <button
                        className="save-piece"
                        aria-label={
                            liked ? "Remove from wishlist" : "Save to wishlist"
                        }
                        aria-pressed={!!liked}
                        disabled={preview || saving}
                        onClick={save}
                        title={
                            liked ? "Remove from wishlist" : "Save to wishlist"
                        }
                    >
                        <Heart fill={liked ? "currentColor" : "none"} />
                    </button>
                    {preview ? (
                        <div
                            tabIndex={0}
                            className={"stage-link " + p.category}
                        >
                            {picture}
                        </div>
                    ) : (
                        <Link
                            href={link}
                            aria-label={"View " + p.name}
                            className={"stage-link " + p.category}
                        >
                            {picture}
                        </Link>
                    )}
                    {gallery.length > 1 && (
                        <div
                            className="gallery-dots"
                            role="group"
                            aria-label="Product photos"
                        >
                            {gallery.map((img, i) => (
                                <button
                                    key={i}
                                    aria-label={
                                        "Photo " +
                                        (i + 1) +
                                        " of " +
                                        gallery.length +
                                        " · " +
                                        img.alt
                                    }
                                    aria-pressed={index === i}
                                    onClick={() => change(i)}
                                />
                            ))}
                        </div>
                    )}
                </div>
                <div className="product-details">
                    {p.collection && <p className="edition">{p.collection}</p>}
                    <div className="product-title">
                        {title}
                        {!handmade && (
                            <strong>{money(v?.price ?? p.price)}</strong>
                        )}
                    </div>
                    <div className="product-spec">
                        {[
                            p.color,
                            p.material,
                            p.fit &&
                                (/fit$/i.test(p.fit) ? p.fit : p.fit + " fit"),
                        ]
                            .filter(Boolean)
                            .map((s, i) => (
                                <span key={i}>{s}</span>
                            ))}
                    </div>
                    {handmade ? (
                        preview ? (
                            <button className="satin" disabled>
                                Book a measurement
                            </button>
                        ) : (
                            <Link className="satin" href="/book">
                                Book a measurement
                            </Link>
                        )
                    ) : (
                        <>
                            <div className="product-sizes">
                                <span>Size {p.size_system}</span>
                                <div role="group" aria-label={p.name + " size"}>
                                    {p.variants.map((x) => (
                                        <button
                                            type="button"
                                            title={
                                                available(x, branch)
                                                    ? x.sku
                                                    : "Out of stock"
                                            }
                                            aria-pressed={v?.id === x.id}
                                            key={x.id}
                                            disabled={
                                                busy || !available(x, branch)
                                            }
                                            onClick={() => select(x.size)}
                                        >
                                            {x.size}
                                        </button>
                                    ))}
                                </div>
                                <Guide product={p} preview={preview} />
                            </div>
                            {stock && v && (
                                <small>
                                    Crossed-out sizes are out of stock
                                    {branch ? " here" : ""}.
                                </small>
                            )}
                            <button
                                className="satin"
                                onClick={add}
                                aria-live="polite"
                                disabled={preview || !v || busy || added}
                            >
                                {busy ? (
                                    <LoaderCircle />
                                ) : added ? (
                                    <Check />
                                ) : (
                                    <BagIcon />
                                )}
                                {!v
                                    ? "Sold out"
                                    : busy
                                      ? "Checking stock…"
                                      : added
                                        ? "Added to bag"
                                        : "Add to bag"}
                            </button>
                        </>
                    )}
                    {error && (
                        <p className="product-error" role="alert">
                            {error}
                        </p>
                    )}
                </div>
            </div>
        </article>
    );
}
