import { useMemo, useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import { Check, MapPin, Minus, Plus, ShoppingBag, Truck } from "lucide-react";
import { useConfirmation } from "../SharedControls";
import { mediaSource } from "../ProductCard";
import { money, useShop, minor, step } from "../shared";
import "../../css/commerce.css";

type Line = {
    variant_id: number;
    sku: string;
    barcode?: string;
    size: string;
    name: string;
    image: string;
    price: number;
    quantity: number;
};
type Location = {
    id: number;
    name: string;
    address: string;
    pickup: boolean;
    delivery: boolean;
    delivery_fee: number;
    areas: string[];
    phone: string;
    terms: Record<string, any>;
    promotion: boolean;
};
type Stock = { branch_id: number; variant_id: number; available: number };
export default function Checkout({
    locations,
    lines,
    counter,
    inventory,
    preferred,
    token,
}: {
    locations: Location[];
    lines: Line[];
    counter: boolean;
    inventory: Stock[];
    preferred: number;
    token: string;
}) {
    const { user, can, brand } = useShop();
    const [items, setItems] = useState<Line[]>(counter ? [] : lines);
    const [term, setTerm] = useState("");
    const [confirmAction, confirmation] = useConfirmation();
    const [limit, show] = useState(24);
    const [notice, announce] = useState("");
    const [tendered, tender] = useState("");
    const stock = useMemo(
        () =>
            new Map(
                inventory.map((x) => [
                    x.branch_id + "." + x.variant_id,
                    x.available,
                ]),
            ),
        [inventory],
    );
    const qty = (branch: number, id: number) =>
        stock.get(branch + "." + id) ?? 0;
    const index = useMemo(
        () =>
            counter
                ? lines.map((i) => ({
                      line: i,
                      text: [i.name, i.sku, i.size, i.barcode]
                          .join(" ")
                          .toLowerCase(),
                  }))
                : [],
        [lines, counter],
    );
    const query = term.trim().toLowerCase();
    const results = useMemo(
        () => (query ? index.filter((i) => i.text.includes(query)) : index),
        [index, query],
    );
    const valid = (b: Location) =>
        (counter || b.delivery || b.pickup) &&
        items.every((i) => qty(b.id, i.variant_id) >= i.quantity);
    const defaults =
        locations.find((b) => b.id === preferred && valid(b)) ??
        locations.find(valid) ??
        locations[0];
    const [place, setPlace] = useState(defaults?.id);
    const b = locations.find((x) => x.id === place) ?? defaults;
    const [delivery, setDelivery] = useState(
        !counter && !defaults?.pickup && defaults?.delivery,
    );
    const [area, setArea] = useState("");
    const areaRequired = delivery && b?.areas?.length > 0;
    const missingArea = areaRequired && !b.areas.includes(area);
    const [release, setRelease] = useState(false);
    const [cash, setCash] = useState(false);
    const [busy, setBusy] = useState(false);
    const [checking, check] = useState(false);
    const amount = items.reduce((sum, i) => sum + i.price * i.quantity, 0);
    const [promo, code] = useState("");
    const [applied, apply] = useState<{ key: string; discount: number } | null>(
        null,
    );
    const [feedback, say] = useState("");
    const selection = items
        .map((i) => i.variant_id + ":" + i.quantity)
        .join(",");
    const key = JSON.stringify([selection, b?.id, promo, delivery, area]);
    const discount = applied?.key === key ? applied.discount : 0;
    const rules = b?.terms ?? brand;
    const charge =
        rules.free_delivery && amount - discount >= rules.free_delivery
            ? 0
            : (b?.delivery_fee ?? 0);
    const net = amount - discount + (delivery ? charge : 0);
    const denominator = BigInt(
        10000 + (rules.tax_inclusive ? rules.tax_bps : 0),
    );
    const tax = Number(
        (BigInt(net) * BigInt(rules.tax_bps) + denominator / 2n) / denominator,
    );
    const total = net + (rules.tax_inclusive ? 0 : tax);
    const change = cash && tendered ? minor(tendered) - total : 0;
    const blocked =
        busy ||
        checking ||
        !items.length ||
        !b ||
        !valid(b) ||
        missingArea ||
        (!!promo && !discount && !!b?.promotion) ||
        !Number.isFinite(change) ||
        change < 0;
    async function checkCode() {
        if (busy || checking) return;
        check(true);
        say("");
        try {
            const token =
                document.cookie
                    .split("; ")
                    .find((c) => c.startsWith("XSRF-TOKEN="))
                    ?.slice(11) ?? "";
            const response = await fetch("/checkout/total", {
                method: "POST",
                headers: {
                    "X-XSRF-TOKEN": decodeURIComponent(token),
                    "Content-Type": "application/json",
                    Accept: "application/json",
                },
                body: JSON.stringify({
                    items: selection,
                    branch_id: b.id,
                    promo,
                    delivery,
                    delivery_area: areaRequired ? area : null,
                }),
            });
            if (!response.ok)
                throw Error(
                    "Could not apply that promotion. Check the code and items.",
                );
            apply({ key, discount: (await response.json()).discount });
        } catch (e) {
            say((e as Error).message);
        } finally {
            check(false);
        }
    }
    const adjust = (i: Line, n: number) =>
        setItems((current) =>
            current.find((x) => x.variant_id === i.variant_id)
                ? current
                      .map((x) =>
                          x.variant_id === i.variant_id
                              ? { ...x, quantity: x.quantity + n }
                              : x,
                      )
                      .filter((x) => x.quantity > 0)
                : [...current, { ...i, quantity: 1 }],
        );
    function canAdd(i: Line) {
        const count =
            items.find((x) => x.variant_id === i.variant_id)?.quantity ?? 0;
        return (
            !busy &&
            (count > 0 || items.length < 40) &&
            count < Math.min(99, qty(b.id, i.variant_id))
        );
    }
    function scan() {
        const exact = results.filter(
            ({ line: i }) =>
                i.sku.toLowerCase() === query ||
                i.barcode?.toLowerCase() === query,
        );
        if (exact.length !== 1) {
            announce("Choose a size below or enter a unique SKU or barcode.");
            return;
        }
        const i = exact[0].line;
        if (!canAdd(i)) {
            announce("No more of this size can be added.");
            return;
        }
        adjust(i, 1);
        announce("Added " + i.name + " · " + i.size);
        setTerm("");
        show(24);
    }
    const title = counter ? "Counter sale" : "Checkout";
    if (!b)
        return (
            <div className="page">
                <h1>{title}</h1>
                <p>No branch is currently open for sales.</p>
            </div>
        );
    return (
        <form
            className="page stack commerce"
            aria-busy={busy}
            onSubmit={async (e) => {
                e.preventDefault();
                if (blocked) return;
                const data = Object.fromEntries(new FormData(e.currentTarget));
                if (
                    counter &&
                    cash &&
                    !(await confirmAction({
                        title:
                            release && !delivery
                                ? "Record cash and complete handover?"
                                : "Record a cash sale?",
                        message:
                            "Confirm receipt of " +
                            money(total) +
                            " at " +
                            b.name +
                            (release && !delivery
                                ? " and physical handover to " + data.name
                                : " for " + data.name) +
                            ".",
                        action:
                            release && !delivery
                                ? "Complete handover"
                                : "Record cash",
                    }))
                )
                    return;
                setBusy(true);
                router.post(
                    counter ? "/desk/counter" : "/checkout",
                    {
                        ...data,
                        branch_id: b.id,
                        total,
                        promo: discount ? promo : "",
                        token,
                        method: delivery ? "delivery" : "pickup",
                        cashNow: cash,
                        items: items
                            .map((i) => i.variant_id + ":" + i.quantity)
                            .join(","),
                    },
                    { onFinish: () => setBusy(false) },
                );
            }}
        >
            {confirmation}
            <Head title={title} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        {brand.name} / {counter ? b.name : "01 — Order details"}
                    </div>
                    <h1>{title}</h1>
                </div>
                <Link
                    className="btn secondary"
                    href={counter ? "/desk/orders" : "/bag"}
                >
                    {counter ? "Orders" : "Edit bag"}
                </Link>
            </div>
            <div className="grid2 commerce-grid">
                <div className="stack">
                    {counter && (
                        <section className="panel stack">
                            <h2>Choose a size</h2>
                            <label>
                                Search catalogue
                                <input
                                    type="search"
                                    aria-label="Search catalogue"
                                    placeholder="Name, SKU, size or barcode"
                                    value={term}
                                    autoComplete="off"
                                    onChange={(e) => {
                                        setTerm(e.target.value);
                                        announce("");
                                        show(24);
                                    }}
                                    onKeyDown={(e) => {
                                        if (
                                            e.key === "Enter" &&
                                            !e.nativeEvent.isComposing
                                        ) {
                                            e.preventDefault();
                                            if (query && !e.repeat) scan();
                                        }
                                    }}
                                />
                            </label>
                            <small role="status">
                                {notice} {results.length} sizes found
                            </small>
                            <div
                                className="commerce-list"
                                role="region"
                                aria-label="Available sizes"
                                tabIndex={0}
                            >
                                {results.slice(0, limit).map(({ line: i }) => (
                                    <button
                                        key={i.variant_id}
                                        type="button"
                                        className="commerce-item"
                                        onClick={() => adjust(i, 1)}
                                        disabled={!canAdd(i)}
                                    >
                                        <img
                                            src={i.image}
                                            {...mediaSource(i.image, "88px")}
                                            loading="lazy"
                                            alt=""
                                        />
                                        <span>
                                            {i.name} · {i.size}
                                            <small>
                                                {i.sku} /{" "}
                                                {qty(b.id, i.variant_id)} in
                                                stock
                                            </small>
                                        </span>
                                        <b>{money(i.price)}</b>
                                        <Plus size={17} />
                                    </button>
                                ))}
                                {results.length > limit && (
                                    <button
                                        className="btn secondary sm"
                                        type="button"
                                        onClick={() => show(limit + 24)}
                                    >
                                        Show more sizes
                                    </button>
                                )}
                            </div>
                        </section>
                    )}
                    <section className="panel stack">
                        <h2>{"Your details"}</h2>
                        <div className="grid2">
                            <label>
                                {"Full name"}
                                <input
                                    name="name"
                                    autoComplete="name"
                                    defaultValue={
                                        counter ? "Walk-in" : (user?.name ?? "")
                                    }
                                    required
                                    maxLength={120}
                                />
                            </label>
                            <label>
                                {"Phone"}
                                <input
                                    name="phone"
                                    maxLength={30}
                                    type="tel"
                                    autoComplete="tel"
                                    defaultValue={
                                        counter ? "" : (user?.phone ?? "")
                                    }
                                    required={
                                        !counter ||
                                        delivery ||
                                        !cash ||
                                        !release
                                    }
                                    placeholder={brand.phone_code}
                                />
                            </label>
                        </div>
                        <h2>{"Collection"}</h2>
                        {!counter && (
                            <label>
                                {"Branch"}
                                <select
                                    value={b.id}
                                    onChange={(e) => {
                                        const id = Number(e.target.value);
                                        setPlace(id);
                                        setArea("");
                                        setDelivery(
                                            !locations.find((x) => x.id === id)
                                                ?.pickup,
                                        );
                                    }}
                                >
                                    {locations.map((place) => (
                                        <option
                                            key={place.id}
                                            value={place.id}
                                            disabled={!valid(place)}
                                        >
                                            {place.name}
                                            {!valid(place)
                                                ? " — unavailable"
                                                : ""}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <div className="row">
                            <button
                                type="button"
                                className={
                                    "btn " + (delivery ? "secondary" : "")
                                }
                                aria-pressed={!delivery}
                                disabled={!b.pickup && !counter}
                                onClick={() => setDelivery(false)}
                            >
                                <MapPin size={16} />
                                {"Pick up"}
                            </button>
                            {b.delivery && (
                                <button
                                    type="button"
                                    className={
                                        "btn " + (!delivery ? "secondary" : "")
                                    }
                                    aria-pressed={delivery}
                                    onClick={() => {
                                        setDelivery(true);
                                        setRelease(false);
                                    }}
                                >
                                    <Truck size={16} />
                                    {"Delivery"} + {money(charge)}
                                </button>
                            )}
                        </div>
                        <p className="muted">
                            {b.name} / {b.address} / {b.phone}
                        </p>
                        {areaRequired && (
                            <label>
                                Delivery area
                                <select
                                    name="delivery_area"
                                    value={area}
                                    required
                                    onChange={(e) => setArea(e.target.value)}
                                >
                                    <option value="">
                                        Choose a delivery area
                                    </option>
                                    {b.areas.map((name) => (
                                        <option key={name} value={name}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {delivery && (
                            <label>
                                {"Delivery address and landmark"}
                                <textarea
                                    name="address"
                                    required
                                    maxLength={500}
                                />
                            </label>
                        )}
                        {delivery && brand.postal_required && (
                            <label>
                                Postal code
                                <input
                                    name="postal"
                                    autoComplete="postal-code"
                                    maxLength={20}
                                    required
                                />
                            </label>
                        )}
                        <small>
                            {delivery ? rules.delivery : rules.pickup}
                        </small>
                    </section>
                </div>
                <aside className="panel stack">
                    <h2 className="row">
                        <ShoppingBag size={22} /> {"Order summary"}
                    </h2>
                    {!items.length && (
                        <p className="muted">Select the products to sell.</p>
                    )}
                    {items.map((i) => (
                        <div className="commerce-item" key={i.variant_id}>
                            <img
                                src={i.image}
                                {...mediaSource(i.image, "88px")}
                                alt=""
                            />
                            <div>
                                {i.name}
                                <small>
                                    {i.size} / {i.sku}
                                </small>
                                {counter && (
                                    <div className="row">
                                        <button
                                            aria-label="Decrease"
                                            type="button"
                                            className="btn secondary sm"
                                            onClick={() => adjust(i, -1)}
                                        >
                                            <Minus size={14} />
                                        </button>
                                        {i.quantity}
                                        <button
                                            aria-label="Increase"
                                            type="button"
                                            className="btn secondary sm"
                                            disabled={
                                                i.quantity >=
                                                Math.min(
                                                    qty(b.id, i.variant_id),
                                                    99,
                                                )
                                            }
                                            onClick={() => adjust(i, 1)}
                                        >
                                            <Plus size={14} />
                                        </button>
                                    </div>
                                )}
                            </div>
                            <b>
                                {i.quantity} × {money(i.price)}
                            </b>
                        </div>
                    ))}
                    <div className="between">
                        <span>Items subtotal</span>
                        <b>{money(amount)}</b>
                    </div>
                    {delivery && (
                        <div className="between">
                            <span>
                                Delivery{areaRequired && area && " · " + area}
                            </span>
                            <b>{money(charge)}</b>
                        </div>
                    )}
                    {b.promotion && (
                        <div className="stack">
                            <label>
                                Promotion code
                                <input
                                    autoComplete="off"
                                    value={promo}
                                    onChange={(e) => {
                                        code(e.target.value);
                                        say("");
                                    }}
                                    maxLength={80}
                                />
                            </label>
                            <button
                                type="button"
                                disabled={
                                    !promo ||
                                    checking ||
                                    busy ||
                                    !items.length ||
                                    missingArea
                                }
                                className="btn secondary sm"
                                onClick={checkCode}
                            >
                                {checking ? "Checking code…" : "Apply code"}
                            </button>
                            {feedback && (
                                <p role="alert" className="error">
                                    {feedback}
                                </p>
                            )}
                        </div>
                    )}
                    {discount > 0 && (
                        <div className="between">
                            <span>Discount</span>
                            <b>−{money(discount)}</b>
                        </div>
                    )}
                    {tax > 0 && (
                        <div className="between">
                            <span>
                                {rules.tax_label}{" "}
                                {rules.tax_inclusive ? "(included)" : ""}
                            </span>
                            <b>{money(tax)}</b>
                        </div>
                    )}
                    <div className="between commerce-total">
                        <span>{"Total"}</span>
                        <strong aria-live="polite">{money(total)}</strong>
                    </div>
                    {!valid(b) && (
                        <p className="error">
                            No eligible branch has this selection. Update sizes,
                            reduce quantities or split your order.
                        </p>
                    )}
                    {counter &&
                        rules.cash_enabled &&
                        can("payments.record_cash") && (
                            <>
                                <label className="commerce-check">
                                    <input
                                        type="checkbox"
                                        checked={cash}
                                        onChange={(e) => {
                                            setCash(e.target.checked);
                                            setRelease(false);
                                            tender("");
                                        }}
                                    />
                                    Full cash amount received now
                                </label>
                                {cash && (
                                    <>
                                        <label>
                                            Cash tendered ({brand.currency},
                                            optional)
                                            <input
                                                type="number"
                                                inputMode="decimal"
                                                min="0"
                                                step={step()}
                                                value={tendered}
                                                onChange={(e) =>
                                                    tender(e.target.value)
                                                }
                                            />
                                        </label>
                                        {tendered && (
                                            <p role="status">
                                                {change >= 0
                                                    ? "Change due · " +
                                                      money(change)
                                                    : "Collect the full cash amount before recording this sale."}
                                            </p>
                                        )}
                                    </>
                                )}
                                {cash &&
                                    !delivery &&
                                    can("orders.handover") && (
                                        <label className="commerce-check">
                                            <input
                                                type="checkbox"
                                                checked={release}
                                                onChange={(e) =>
                                                    setRelease(e.target.checked)
                                                }
                                                name="releaseNow"
                                                value="1"
                                            />
                                            Goods handed over now
                                        </label>
                                    )}
                            </>
                        )}
                    {!counter && (
                        <p>
                            {
                                "Your branch will confirm availability and price before you pay."
                            }
                        </p>
                    )}
                    {delivery && rules.free_delivery > 0 && (
                        <small>
                            Free delivery on items totaling{" "}
                            {money(rules.free_delivery)} or more after
                            discounts.
                        </small>
                    )}
                    {rules.exchanges_enabled === false && (
                        <small>Exchanges are unavailable for this order.</small>
                    )}
                    {brand.policies && (
                        <details>
                            <summary>Order policies</summary>
                            <p>{brand.policies}</p>
                        </details>
                    )}
                    <button className="btn" disabled={blocked}>
                        <Check size={16} />
                        {busy
                            ? "Saving…"
                            : counter
                              ? "Record sale"
                              : "Request order"}
                    </button>
                </aside>
            </div>
        </form>
    );
}
