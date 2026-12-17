import {
    FilePicker,
    UploadProgress,
    useFilePreview,
    useConfirmation,
} from "../SharedControls";
import { FormEvent, useEffect, useMemo, useRef, useState } from "react";
import { router, Link, usePage } from "@inertiajs/react";
import {
    Plus,
    ArrowLeft,
    Upload,
    ArrowUp,
    ArrowDown,
    Search,
} from "lucide-react";
import { money, minor, major, region, step, useShop } from "../shared";
import { asSuitSlot, suitThemes } from "../theme";
import { ProductCard, mediaSource } from "../ProductCard";
import type { Product } from "./Store";
import "./merch.css";

type Option = { id: number; kind: string; name: string; active: boolean };
type Item = Omit<Product, "variants" | "gallery" | "image" | "showroom"> & {
    id: number;
    category: string;
    slug: string;
    name: string;
    price: number;
    showroom: string | null;
    image: string | null;
    status: string;
    description: string;
    attributes: Record<string, string>;
    updated_at: string;
    media: Asset[];
    variants: Array<Record<string, any>>;
} & Record<string, any>;
type Asset = { url: string; id?: number; alt: string; photo?: File };
type Pair = {
    id: number;
    shoe: string;
    suit: string;
    enabled: boolean;
    image: string | null;
};
type Props = { products: Item[]; terms: Option[]; looks: Pair[] };
const baseAttrs = ["material", "fit", "color", "brand", "collection"];
const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    return Object.fromEntries(new FormData(e.currentTarget)) as Record<
        string,
        string
    >;
};
function fileUrl(file: File) {
    return URL.createObjectURL(file);
}

function Preview({ item, photos }: { item: Item; photos: Asset[] }) {
    const { branch } = useShop();
    const slot =
        item.category === "suit" ? asSuitSlot(item.showroom) : undefined;
    const product: Product = {
        ...item,
        showroom: item.showroom ?? "",
        image: photos[0]?.url || "",
        gallery: photos,
        variants: item.variants
            .filter((v) => v.active)
            .map((v) => ({
                id: v.id,
                size: v.size,
                sku: v.sku,
                price: v.price,
                stock: v.available ? { [branch!.id]: 1 } : {},
            })),
    };
    return (
        <section className="stack">
            <div className="between">
                <span className="eyebrow">Collection preview</span>
                {item.status === "published" && (
                    <a
                        className="linky"
                        href={"/piece/" + item.slug}
                        target="_blank"
                        rel="noopener"
                    >
                        Open listing
                    </a>
                )}
            </div>
            <div data-suit-theme={slot && suitThemes[slot]}>
                <ProductCard product={product} preview />
            </div>
            <small className="muted">
                Saved details and availability at {branch?.name}. Shopping
                actions are disabled in this preview.
            </small>
        </section>
    );
}

function Gallery({ item, editable }: { item: Item; editable: boolean }) {
    const [photos, set] = useState(item.media);
    const { errors } = useShop();
    const [warning, message] = useState("");
    const dirty =
        photos.length !== item.media.length ||
        photos.some((photo, index) => {
            const original = item.media[index];
            return (
                photo.photo ||
                photo.url !== original.url ||
                photo.id !== original.id ||
                photo.alt !== original.alt
            );
        });
    useEffect(() => {
        if (!dirty) return;
        const protect = (e: BeforeUnloadEvent) => e.preventDefault();
        const remove = router.on("before", (e) => {
            if (
                !e.detail.visit.url.pathname.endsWith("/media") &&
                !confirm("Discard unsaved gallery changes?")
            )
                e.preventDefault();
        });
        window.addEventListener("beforeunload", protect);
        return () => {
            remove();
            window.removeEventListener("beforeunload", protect);
        };
    }, [dirty]);
    const urls = useRef(new Set<string>());
    function previewUrl(photo: File) {
        const url = fileUrl(photo);
        urls.current.add(url);
        return url;
    }
    useEffect(() => {
        const created = urls.current;
        return () => created.forEach((url) => URL.revokeObjectURL(url));
    }, []);
    const [progress, track] = useState<number | null>(null);
    function release(url: string) {
        if (urls.current.delete(url)) URL.revokeObjectURL(url);
    }
    function add(files: FileList | null) {
        message("");
        if (!files) return;
        if (files.length + photos.length > 12) {
            message(
                "A gallery can have up to 12 photos. Remove a photo or select fewer files.",
            );
            return;
        }
        if (
            Array.from(files).some(
                (f) =>
                    f.size > 8 * 1024 * 1024 ||
                    !["image/jpeg", "image/png", "image/webp"].includes(f.type),
            )
        ) {
            message("Choose JPEG, PNG or WebP files up to 8 MB each.");
            return;
        }
        set(
            [
                ...photos,
                ...Array.from(files).map((photo) => ({
                    url: previewUrl(photo),
                    photo,
                    alt: item.name,
                })),
            ].slice(0, 12),
        );
    }
    function move(i: number, d: number) {
        const a = photos.slice();
        [a[i], a[i + d]] = [a[i + d], a[i]];
        set(a);
    }
    function edit(i: number, data: Partial<Asset>) {
        set(photos.map((p, j) => (i === j ? { ...p, ...data } : p)));
    }
    function save() {
        router.post(
            "/desk/products/" + item.id + "/media",
            {
                updated_at: item.updated_at,
                gallery: photos.map(({ id, photo, alt }) => ({
                    id: id ?? null,
                    photo: photo ?? null,
                    alt,
                })),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => track(0),
                onProgress: (p) => track(p?.percentage ?? 0),
                onFinish: () => track(null),
            },
        );
    }
    if (!editable) return <Preview item={item} photos={photos} />;
    return (
        <>
            <Preview item={item} photos={photos} />
            <section className="panel stack">
                <div className="between">
                    <h2>Product photographs</h2>
                    <small>{photos.length} of 12</small>
                </div>
                <label
                    className="merch-upload"
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={(e) => {
                        e.preventDefault();
                        add(e.dataTransfer.files);
                    }}
                >
                    <Upload size={20} /> Drop up to 12 images here, or choose
                    files
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        onChange={(e) => {
                            add(e.target.files);
                            e.target.value = "";
                        }}
                    />
                    <span className="muted">
                        JPEG, PNG or WebP · 180–6000 px · 8 MB each
                    </span>
                </label>
                {warning && (
                    <p className="merch-alert" role="alert">
                        {warning}
                    </p>
                )}
                {photos.map((p, i) => (
                    <div key={p.id ?? p.url} className="row">
                        <img
                            alt={p.alt}
                            src={p.url}
                            {...mediaSource(p.url, "88px")}
                            loading="lazy"
                            className="merch-small"
                        />
                        <label style={{ flex: "1 1 175px" }}>
                            {i ? "Gallery " + (i + 1) : "Cover"} · alternative
                            text
                            <input
                                required
                                maxLength={150}
                                value={p.alt}
                                onChange={(e) =>
                                    edit(i, { alt: e.target.value })
                                }
                            />
                            {p.photo && (
                                <small className="muted">
                                    {p.photo.name} ·{" "}
                                    {Math.ceil(p.photo.size / 1024)} KB
                                </small>
                            )}
                            {errors["gallery." + i + ".alt"] && (
                                <small role="alert">
                                    {errors["gallery." + i + ".alt"]}
                                </small>
                            )}
                            {errors["gallery." + i + ".photo"] && (
                                <small role="alert">
                                    {errors["gallery." + i + ".photo"]}
                                </small>
                            )}
                        </label>
                        <div className="row">
                            <button
                                className="btn secondary sm"
                                disabled={!i}
                                aria-label="Move earlier"
                                onClick={() => move(i, -1)}
                            >
                                <ArrowUp size={16} />
                            </button>
                            <button
                                className="btn secondary sm"
                                disabled={i === photos.length - 1}
                                aria-label="Move later"
                                onClick={() => move(i, 1)}
                            >
                                <ArrowDown size={16} />
                            </button>
                            <label className="btn secondary sm replace-photo">
                                Replace
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={(e) => {
                                        const photo = e.target.files?.[0];
                                        if (photo) {
                                            if (p.photo) release(p.url);
                                            edit(i, {
                                                photo,
                                                url: previewUrl(photo),
                                            });
                                        }
                                    }}
                                />
                            </label>
                            <button
                                className="btn secondary sm"
                                onClick={() => {
                                    if (p.photo) release(p.url);
                                    set(photos.filter((q) => q !== p));
                                }}
                            >
                                Remove
                            </button>
                        </div>
                    </div>
                ))}
                <div className="row">
                    <button
                        className="btn"
                        aria-busy={progress !== null}
                        disabled={
                            !photos.length ||
                            progress !== null ||
                            photos.some((p) => !p.alt.trim())
                        }
                        onClick={save}
                    >
                        {progress === null ? "Save gallery" : "Saving…"}
                    </button>
                    {progress !== null && (
                        <UploadProgress progress={progress} />
                    )}
                    <span className="muted">
                        The first image appears in the collection.
                    </span>
                </div>
            </section>
        </>
    );
}

function Editor({ product: p, terms }: { product?: Item; terms: Option[] }) {
    const { can } = useShop();
    const { skuPrefix } = useShop();
    const [ask, confirmation] = useConfirmation();
    const [busy, wait] = useState(false);
    const [type, kind] = useState(p?.category ?? "suit");
    const [variants, set] = useState(p?.variants ?? []);
    const [name, title] = useState(p?.name ?? "");
    const [price, amount] = useState(p ? major(p.price) : "");
    const galleryKey = useMemo(() => JSON.stringify(p?.media), [p?.media]);
    const attrs = Array.from(
        new Set([
            ...baseAttrs,
            ...terms.filter((t) => t.active).map((t) => t.kind),
            ...Object.keys(p?.attributes ?? {}),
        ]),
    );
    const allowed =
        can(p ? "catalog.edit" : "catalog.create") &&
        (p?.status !== "published" || can("catalog.publish"));
    function save(e: FormEvent<HTMLFormElement>) {
        const result = submit(e);
        if (busy) return;
        const attributes: Record<string, string> = {};
        for (const attr of attrs)
            if (!baseAttrs.includes(attr) && result["opt_" + attr])
                attributes[attr] = result["opt_" + attr];
        const sizes =
            type === "tailoring"
                ? []
                : variants.map((v, i) => ({
                      id: v.id ?? null,
                      sku: result["sku" + i],
                      size: result["size" + i],
                      price: minor(result["price" + i]),
                      active: !!result["active" + i],
                      barcode: result["barcode" + i] || null,
                      ...(can("stock.see_cost")
                          ? { cost: minor(result["cost" + i] || "0") }
                          : {}),
                  }));
        router.post(
            "/desk/products/save",
            {
                ...result,
                attributes,
                category: type,
                variants: sizes,
                id: p?.id ?? null,
                updated_at: p?.updated_at ?? null,
                price: minor(price),
            },
            {
                preserveScroll: true,
                onStart: () => wait(true),
                onFinish: () => wait(false),
            },
        );
    }
    async function state(status: string) {
        if (busy || !p) return;
        const action =
            status === "archived"
                ? "Archive"
                : status === "published"
                  ? "Publish"
                  : "Restore as draft";
        if (
            await ask({
                title: action + " · " + p.name + "?",
                message:
                    "The listing will be " +
                    status +
                    ". " +
                    (status === "published"
                        ? "Customers will be able to view it."
                        : "Customers won’t be able to order this listing."),
                action,
                danger: status === "archived",
            })
        )
            router.post(
                "/desk/products/" + p?.id + "/state",
                {
                    status,
                    updated_at: p.updated_at,
                },
                { onStart: () => wait(true), onFinish: () => wait(false) },
            );
    }
    return (
        <div className="stack">
            {confirmation}
            <div className="between">
                <Link href="/desk/products" className="row">
                    <ArrowLeft size={16} /> All products
                </Link>
                {p && (
                    <div className="row">
                        <span className="badge">{p.status}</span>
                        {can("catalog.publish") && p.status !== "published" && (
                            <button
                                className="btn sm"
                                disabled={busy}
                                onClick={() => state("published")}
                            >
                                Publish
                            </button>
                        )}
                        {can("catalog.archive") && p.status !== "archived" && (
                            <button
                                className="btn danger sm"
                                disabled={busy}
                                onClick={() => state("archived")}
                            >
                                Archive
                            </button>
                        )}
                        {can("catalog.archive") && p.status === "archived" && (
                            <button
                                className="btn secondary sm"
                                disabled={busy}
                                onClick={() => state("draft")}
                            >
                                Restore as draft
                            </button>
                        )}
                    </div>
                )}
            </div>
            <div className="merch-editor">
                <form className="panel stack" onSubmit={save}>
                    <h2>{p ? "Product details" : "Create draft"}</h2>
                    <fieldset disabled={busy || !allowed} className="stack">
                        <div className="grid2">
                            <label>
                                Name
                                <input
                                    name="name"
                                    value={name}
                                    required
                                    onChange={(e) => title(e.target.value)}
                                />
                            </label>
                            <label>
                                Product type
                                <select
                                    value={type}
                                    disabled={!!p}
                                    onChange={(e) => kind(e.target.value)}
                                >
                                    <option value="suit">Suit</option>
                                    <option value="shoe">Shoes</option>
                                    <option value="tailoring">
                                        Tailoring example
                                    </option>
                                </select>
                            </label>
                            <label>
                                URL slug
                                <input
                                    name="slug"
                                    defaultValue={p?.slug}
                                    required
                                    pattern="[a-z0-9_\-]+"
                                    placeholder="midnight-two-piece"
                                />
                            </label>
                            <label>
                                Starting price in {region().currency}
                                <input
                                    type="number"
                                    required
                                    value={price}
                                    min={type === "tailoring" ? 0 : step()}
                                    step={step()}
                                    onChange={(e) => amount(e.target.value)}
                                />
                            </label>
                        </div>
                        <label>
                            Description
                            <textarea
                                rows={3}
                                required
                                name="description"
                                defaultValue={p?.description}
                            />
                        </label>
                        <div className="grid2">
                            {attrs.map((a, i) => (
                                <label key={a} className="merch-attr">
                                    {a}
                                    <input
                                        name={
                                            baseAttrs.includes(a)
                                                ? a
                                                : "opt_" + a
                                        }
                                        list={"term" + i}
                                        defaultValue={
                                            baseAttrs.includes(a)
                                                ? p?.[a]
                                                : p?.attributes?.[a]
                                        }
                                    />
                                    <datalist id={"term" + i}>
                                        {terms
                                            .filter(
                                                (t) => t.kind === a && t.active,
                                            )
                                            .map((t) => (
                                                <option key={t.id}>
                                                    {t.name}
                                                </option>
                                            ))}
                                    </datalist>
                                </label>
                            ))}
                            <label>
                                Pieces included
                                <input
                                    name="included"
                                    defaultValue={p?.included}
                                />
                            </label>
                            <label>
                                Size system
                                <input
                                    key={type}
                                    name="size_system"
                                    defaultValue={
                                        p?.size_system ??
                                        region()[
                                            type === "shoe"
                                                ? "shoe_system"
                                                : "suit_system"
                                        ]
                                    }
                                />
                            </label>
                        </div>
                        <label>
                            Care instructions
                            <textarea name="care" defaultValue={p?.care} />
                        </label>
                        {type !== "tailoring" && (
                            <>
                                <h2>Sizes &amp; pricing</h2>
                                <p className="muted">
                                    Create one SKU per size.{" "}
                                    {skuPrefix
                                        ? "Start new SKUs with " +
                                          skuPrefix +
                                          ". "
                                        : ""}{" "}
                                    To retire a stocked size, turn off sales.
                                </p>
                                {variants.map((v, i) => (
                                    <div
                                        className="merch-size grid3"
                                        key={v.id ?? v.temp}
                                    >
                                        <label>
                                            Size
                                            <input
                                                name={"size" + i}
                                                required
                                                defaultValue={v.size}
                                            />
                                        </label>
                                        <label>
                                            SKU
                                            <input
                                                name={"sku" + i}
                                                required
                                                defaultValue={v.sku}
                                            />
                                        </label>
                                        <label>
                                            Barcode
                                            <input
                                                name={"barcode" + i}
                                                defaultValue={v.barcode}
                                            />
                                        </label>
                                        <label>
                                            Price · {region().currency}
                                            <input
                                                name={"price" + i}
                                                type="number"
                                                min={step()}
                                                step={step()}
                                                required
                                                defaultValue={
                                                    v.id
                                                        ? major(v.price)
                                                        : price
                                                }
                                            />
                                        </label>
                                        {can("stock.see_cost") && (
                                            <label>
                                                Cost · {region().currency}
                                                <input
                                                    name={"cost" + i}
                                                    type="number"
                                                    min="0"
                                                    step={step()}
                                                    defaultValue={major(
                                                        v.cost ?? 0,
                                                    )}
                                                />
                                            </label>
                                        )}
                                        <label className="row">
                                            <input
                                                type="checkbox"
                                                name={"active" + i}
                                                defaultChecked={
                                                    v.active ?? true
                                                }
                                            />{" "}
                                            On sale
                                        </label>
                                        {!v.id && (
                                            <button
                                                type="button"
                                                className="btn sm secondary"
                                                onClick={() =>
                                                    set(
                                                        variants.filter(
                                                            (x) => x !== v,
                                                        ),
                                                    )
                                                }
                                            >
                                                Remove
                                            </button>
                                        )}
                                    </div>
                                ))}
                                <div>
                                    <button
                                        type="button"
                                        className="btn secondary sm"
                                        onClick={() =>
                                            set([
                                                ...variants,
                                                { temp: crypto.randomUUID() },
                                            ])
                                        }
                                    >
                                        <Plus size={16} /> Add size
                                    </button>
                                </div>
                            </>
                        )}
                        {allowed && (
                            <button className="btn" aria-busy={busy}>
                                {busy
                                    ? "Saving…"
                                    : p
                                      ? "Save details"
                                      : "Create draft and add photographs"}
                            </button>
                        )}
                    </fieldset>
                </form>
                <aside className="stack">
                    {p ? (
                        <Gallery
                            key={galleryKey}
                            item={p}
                            editable={
                                can("catalog.media") &&
                                (p.status !== "published" ||
                                    can("catalog.publish"))
                            }
                        />
                    ) : (
                        <div className="panel stack">
                            <span className="eyebrow">New draft</span>
                            <h2>{name || "New product"}</h2>
                            <span>
                                {price && Number.isFinite(minor(price))
                                    ? money(minor(price))
                                    : ""}
                            </span>
                            <p className="muted">
                                Save the draft to upload photographs and preview
                                the listing privately.
                            </p>
                        </div>
                    )}
                </aside>
            </div>
        </div>
    );
}

function Options({ terms }: { terms: Option[] }) {
    const [item, set] = useState<Option>();
    return (
        <section className="panel stack">
            <h2>Product options</h2>
            <p className="muted">
                Use an existing field or create a new attribute such as lapel
                style. Retiring an option preserves previously saved details.
            </p>
            <form
                key={item?.id ?? 0}
                onSubmit={(e) => {
                    const o = submit(e);
                    router.post(
                        "/desk/products/term",
                        { ...o, id: item?.id ?? null, active: !!o.active },
                        { onSuccess: () => set(undefined) },
                    );
                }}
                className="row"
            >
                <label>
                    Field
                    <input
                        required
                        name="kind"
                        list="opts"
                        defaultValue={item?.kind}
                    />
                    <datalist id="opts">
                        {Array.from(
                            new Set([
                                ...baseAttrs,
                                ...terms.map((t) => t.kind),
                            ]),
                        ).map((t) => (
                            <option key={t}>{t}</option>
                        ))}
                    </datalist>
                </label>
                <label>
                    Option
                    <input required name="name" defaultValue={item?.name} />
                </label>
                <label className="row">
                    <input
                        type="checkbox"
                        name="active"
                        defaultChecked={item?.active ?? true}
                    />{" "}
                    Active
                </label>
                <button className="btn">{item ? "Save" : "Add option"}</button>
                {item && (
                    <button
                        type="button"
                        className="btn secondary"
                        onClick={() => set(undefined)}
                    >
                        Cancel
                    </button>
                )}
            </form>
            <div className="row">
                {terms.map((t) => (
                    <button
                        key={t.id}
                        className="btn secondary sm"
                        onClick={() => set(t)}
                    >
                        {t.kind} · {t.name}
                        {!t.active ? " (retired)" : ""}
                    </button>
                ))}
            </div>
        </section>
    );
}

function Showroom({ looks, products }: { looks: Pair[]; products: Item[] }) {
    const [suit, s] = useState("black"),
        [shoe, f] = useState("gold");
    const pair = looks.find((l) => l.suit === suit && l.shoe === shoe);
    const [file, img] = useState<File | null>(null),
        [busy, wait] = useState(false),
        [progress, track] = useState<number | null>(null),
        [mobile, resize] = useState(false);
    const preview = useFilePreview(file);
    const studio = region()["studio_" + suit];
    const slot = asSuitSlot(suit);
    return (
        <section className="panel stack">
            <h2>Outfit photograph</h2>
            <p className="muted">
                Replacing a product clears the three affected previews to
                prevent showing a different design. Upload a matching
                transparent image for each pair.
            </p>
            <div className="grid2">
                <div className="stack">
                    <div className="grid2">
                        <label>
                            Suit slot
                            <select
                                value={suit}
                                disabled={busy}
                                onChange={(e) => {
                                    s(e.target.value);
                                    img(null);
                                }}
                            >
                                {["black", "white", "blue"].map((c) => (
                                    <option key={c}>{c}</option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Shoe slot
                            <select
                                value={shoe}
                                disabled={busy}
                                onChange={(e) => {
                                    f(e.target.value);
                                    img(null);
                                }}
                            >
                                {["black", "white", "gold"].map((c) => (
                                    <option key={c}>{c}</option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <form
                        key={suit + shoe + pair?.image}
                        className="stack"
                        onSubmit={(e) =>
                            router.post(
                                "/desk/products/look",
                                {
                                    ...submit(e),
                                    photo:
                                        e.currentTarget.photo.files?.[0] ??
                                        null,
                                    shoe,
                                    suit,
                                    enabled: e.currentTarget.enabled.checked,
                                },
                                {
                                    forceFormData: true,
                                    onStart: () => wait(true),
                                    onProgress: (p) =>
                                        track(p?.percentage ?? null),
                                    onFinish: () => {
                                        track(null);
                                        wait(false);
                                    },
                                    onSuccess: () => img(null),
                                },
                            )
                        }
                    >
                        {["suit", "shoe"].map((c) => {
                            const slot = c === "suit" ? suit : shoe;
                            return (
                                <label key={c}>
                                    Linked {c}
                                    <select
                                        name={c + "_id"}
                                        required
                                        defaultValue={
                                            products.find(
                                                (p) =>
                                                    p.category === c &&
                                                    p.showroom === slot &&
                                                    p.status === "published",
                                            )?.id || ""
                                        }
                                    >
                                        <option value="">
                                            Choose a listing
                                        </option>
                                        {products
                                            .filter(
                                                (p) =>
                                                    p.category === c &&
                                                    p.status === "published" &&
                                                    (!p.showroom ||
                                                        p.showroom === slot),
                                            )
                                            .map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.name}
                                                </option>
                                            ))}
                                    </select>
                                </label>
                            );
                        })}
                        <FilePicker
                            label="New cutout (optional)"
                            hint="Transparent PNG or WebP · 180–6000 px · 8 MB maximum"
                            file={file}
                            preview={false}
                            progress={progress}
                            disabled={busy}
                            accept="image/png,image/webp"
                            name="photo"
                            onClear={() => img(null)}
                            onChange={(e) =>
                                img(e.currentTarget.files?.[0] ?? null)
                            }
                        />
                        <label className="row">
                            <input
                                type="checkbox"
                                name="enabled"
                                defaultChecked={pair?.enabled}
                            />{" "}
                            Show this look
                        </label>
                        <button
                            className="btn"
                            disabled={busy}
                            aria-busy={busy}
                        >
                            {busy ? "Updating…" : "Update pairing"}
                        </button>
                    </form>
                </div>
                <div className="stack">
                    <div className="row">
                        <button
                            className={"btn sm " + (mobile ? "secondary" : "")}
                            aria-pressed={!mobile}
                            onClick={() => resize(false)}
                        >
                            Desktop
                        </button>
                        <button
                            className={"btn sm " + (!mobile ? "secondary" : "")}
                            aria-pressed={mobile}
                            onClick={() => resize(true)}
                        >
                            Phone
                        </button>
                    </div>
                    <div
                        className="merch-studio"
                        data-suit-theme={slot && suitThemes[slot]}
                        style={{
                            margin: "0 auto",
                            width: mobile ? "min(100%,235px)" : "100%",
                        }}
                    >
                        {studio && (
                            <img
                                key={studio}
                                className="merch-backdrop"
                                alt=""
                                src={studio}
                                {...mediaSource(studio, "560px")}
                            />
                        )}
                        {!preview && !pair?.image && (
                            <span className="panel">
                                No photograph for this pairing.
                            </span>
                        )}
                        {(preview || pair?.image) && (
                            <img
                                src={preview || pair?.image || ""}
                                {...mediaSource(preview || pair?.image || "")}
                                alt="Selected pairing"
                            />
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}

export default function Products({ products, terms, looks }: Props) {
    const { can } = useShop();
    const [tab, set] = useState("catalog"),
        [q, search] = useState("");
    const page = usePage();
    const chosen = new URLSearchParams(page.url.split("?")[1]).get("item");
    const item = products.find((p) => p.id === Number(chosen));
    const variantKey = useMemo(
        () => JSON.stringify(item?.variants),
        [item?.variants],
    );
    const [index, setIndex] = useState(0);
    const filtered = useMemo(
        () =>
            products.filter((p) =>
                [
                    p.name,
                    p.category,
                    p.color,
                    p.status,
                    p.brand,
                    ...p.variants.map((v) => v.sku),
                ]
                    .join(" ")
                    .toLowerCase()
                    .includes(q.trim().toLowerCase()),
            ),
        [q, products],
    );
    const perPage = 24;
    const activePage = Math.min(
        index,
        Math.max(0, Math.ceil(filtered.length / perPage) - 1),
    );
    useEffect(() => set("catalog"), [chosen]);
    return (
        <div className="page stack merch">
            <div className="page-head">
                <div>
                    <span className="eyebrow">Merchandising</span>
                    <h1>Catalogue</h1>
                </div>
                {!chosen && can("catalog.create") && (
                    <Link href="/desk/products?item=new" className="btn">
                        <Plus size={16} /> New product
                    </Link>
                )}
            </div>
            {chosen && !item && chosen !== "new" ? (
                <div className="panel stack">
                    <h2>Listing unavailable</h2>
                    <Link className="linky" href="/desk/products">
                        Back to catalogue
                    </Link>
                </div>
            ) : chosen ? (
                <Editor
                    key={String(chosen) + item?.status + variantKey}
                    product={item}
                    terms={terms}
                />
            ) : (
                <>
                    <div className="row">
                        {[
                            "catalog",
                            ...(can("catalog.edit") ? ["options"] : []),
                            ...(can("showroom.manage_links") &&
                            can("showroom.publish")
                                ? ["showroom"]
                                : []),
                        ].map((t) => (
                            <button
                                key={t}
                                aria-pressed={tab === t}
                                className={
                                    "btn sm merch-attr " +
                                    (tab === t ? "" : "secondary")
                                }
                                onClick={() => set(t)}
                            >
                                {t}
                            </button>
                        ))}
                    </div>
                    {tab === "options" ? (
                        <Options terms={terms} />
                    ) : tab === "showroom" ? (
                        <Showroom products={products} looks={looks} />
                    ) : (
                        <>
                            <label className="merch-search">
                                <Search size={17} /> Find a product
                                <input
                                    type="search"
                                    aria-label="Find a product"
                                    placeholder="Search by name, color, status or SKU"
                                    value={q}
                                    onChange={(e) => {
                                        search(e.target.value);
                                        setIndex(0);
                                    }}
                                />
                            </label>
                            <div className="between">
                                <span role="status">
                                    {filtered.length} matching listings
                                </span>
                                {filtered.length > perPage && (
                                    <nav
                                        aria-label="Catalogue pages"
                                        className="row"
                                    >
                                        <button
                                            className="btn secondary sm"
                                            disabled={!activePage}
                                            onClick={() =>
                                                setIndex(activePage - 1)
                                            }
                                        >
                                            Previous
                                        </button>
                                        <span>
                                            Page {activePage + 1} of{" "}
                                            {Math.ceil(
                                                filtered.length / perPage,
                                            )}
                                        </span>
                                        <button
                                            className="btn secondary sm"
                                            disabled={
                                                (activePage + 1) * perPage >=
                                                filtered.length
                                            }
                                            onClick={() =>
                                                setIndex(activePage + 1)
                                            }
                                        >
                                            Next
                                        </button>
                                    </nav>
                                )}
                            </div>
                            <div className="grid3">
                                {filtered
                                    .slice(
                                        activePage * perPage,
                                        (activePage + 1) * perPage,
                                    )
                                    .map((p) => (
                                        <Link
                                            className="panel stack merch-card"
                                            key={p.id}
                                            href={"/desk/products?item=" + p.id}
                                        >
                                            {p.image ? (
                                                <img
                                                    className="merch-cover"
                                                    src={p.image}
                                                    {...mediaSource(p.image)}
                                                    alt={
                                                        p.media[0]?.alt ||
                                                        p.name
                                                    }
                                                    loading="lazy"
                                                />
                                            ) : (
                                                <div className="merch-empty">
                                                    Awaiting photography
                                                </div>
                                            )}
                                            <div className="between">
                                                <span className="eyebrow">
                                                    {p.category}
                                                </span>
                                                <span className="badge">
                                                    {p.status}
                                                </span>
                                            </div>
                                            <h2>{p.name}</h2>
                                            <div className="between muted">
                                                <span>
                                                    {p.color} ·{" "}
                                                    {p.variants.length} sizes
                                                </span>
                                                <span>
                                                    {p.category === "tailoring"
                                                        ? "Made to measure"
                                                        : money(p.price)}
                                                </span>
                                            </div>
                                        </Link>
                                    ))}
                            </div>
                            {!filtered.length && (
                                <p className="panel">No matching listings.</p>
                            )}
                        </>
                    )}
                </>
            )}
        </div>
    );
}
