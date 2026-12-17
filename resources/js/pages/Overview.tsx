import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    ArrowUpRight,
    CalendarDays,
    CalendarPlus,
    CircleDollarSign,
    Coins,
    Inbox,
    Package,
    ReceiptText,
    RotateCcw,
    Scissors,
    Search,
    ShoppingBag,
    ShoppingBasket,
    type LucideIcon,
} from "lucide-react";
import { useState } from "react";
import { useShop, localDate, region } from "../shared";

type Card = {
    name: string;
    value: number | string;
    href: string;
    hint: string;
};
type Update = {
    id: number;
    title: string;
    body: string;
    url: string;
    created_at: string;
    read_at: string | null;
};
type OverviewProps = { cards: Card[]; updates: Update[]; day: string };
const icons: Record<string, LucideIcon> = {
    Receipts: ReceiptText,
    Payments: CircleDollarSign,
    Aftercare: RotateCcw,
    Calendar: CalendarDays,
    Inventory: Package,
    Workshop: Scissors,
    Orders: ShoppingBag,
};

function DeskSearch() {
    const { can } = useShop();
    const [q, setQ] = useState("");
    const searchOrders = can("orders.view");
    const searchCustomers = can("customers.view") && can("customers.search");
    const [kind, setKind] = useState(searchOrders ? "orders" : "customers");
    if (!searchOrders && !searchCustomers) return null;
    return (
        <form
            className="row desk-search"
            role="search"
            onSubmit={(e) => {
                e.preventDefault();
                router.get("/desk/" + kind, { q: q.trim() });
            }}
        >
            {searchOrders && searchCustomers && (
                <label>
                    Search in
                    <select
                        aria-label="Search in"
                        style={{ width: "auto" }}
                        value={kind}
                        onChange={(e) => setKind(e.target.value)}
                    >
                        <option value="orders">Orders</option>
                        <option value="customers">Customers</option>
                    </select>
                </label>
            )}
            <label style={{ flex: "1 1 220px" }}>
                Find {kind}
                <input
                    type="search"
                    aria-label={"Find " + kind}
                    maxLength={120}
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder={
                        kind === "orders"
                            ? "Order or job number, name or phone"
                            : "Name, phone or email"
                    }
                />
            </label>
            <button className="btn secondary" type="submit">
                <Search size={17} />
                Search
            </button>
        </form>
    );
}

function Highlights({ cards }: { cards: Card[] }) {
    if (!cards.length) return null;
    return (
        <section aria-label="Today at a glance" className="quickcards">
            {cards.map((card) => {
                const Icon = icons[card.hint] ?? ShoppingBag;
                return (
                    <Link className="panel" key={card.name} href={card.href}>
                        <span className="between">
                            <span className="row muted" style={{ gap: 8 }}>
                                <Icon size={16} />
                                <small>{card.hint}</small>
                            </span>
                            <ArrowUpRight size={16} aria-hidden="true" />
                        </span>
                        <strong style={{ fontVariantNumeric: "tabular-nums" }}>
                            {card.value}
                        </strong>
                        <span>{card.name}</span>
                    </Link>
                );
            })}
        </section>
    );
}

function WorkList({ cards }: { cards: Card[] }) {
    const groups = Array.from(new Set(cards.map((c) => c.hint)));
    return (
        <section className="panel stack">
            <h2>Branch activity</h2>
            {groups.map((group) => (
                <div key={group}>
                    <h3 className="eyebrow">{group}</h3>
                    {cards
                        .filter((c) => c.hint === group)
                        .map((c) => (
                            <Link
                                className="between noteline"
                                style={{ paddingBlock: 10 }}
                                key={c.name}
                                href={c.href}
                            >
                                <span>{c.name}</span>
                                <span className="row">
                                    <strong
                                        style={{
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {c.value}
                                    </strong>
                                    <ArrowRight size={15} />
                                </span>
                            </Link>
                        ))}
                </div>
            ))}
        </section>
    );
}

function Updates({ updates }: { updates: Update[] }) {
    const { unread } = useShop();
    function open(item: Update) {
        const path = /^\/(?![\\/])/.test(item.url) ? item.url : "/inbox";
        if (item.read_at) router.visit(path);
        else
            router.post(
                "/inbox/read",
                { id: item.id },
                { preserveScroll: true, onSuccess: () => router.visit(path) },
            );
    }
    return (
        <section className="panel">
            <div className="between">
                <h2>Latest updates</h2>
                <Link href="/inbox" className="row" style={{ gap: 6 }}>
                    Inbox{" "}
                    {unread > 0 && <span className="badge">{unread}</span>}
                    <ArrowRight size={16} />
                </Link>
            </div>
            {updates.map((item) => (
                <button
                    key={item.id}
                    type="button"
                    onClick={() => open(item)}
                    className="noteline"
                    style={{
                        textAlign: "left",
                        display: "block",
                        width: "100%",
                        overflowWrap: "anywhere",
                    }}
                >
                    <span className="between">
                        <strong>{item.title}</strong>
                        {!item.read_at && <span className="badge">New</span>}
                    </span>
                    <span style={{ display: "block", marginBlock: 5 }}>
                        {item.body}
                    </span>
                    <small className="muted">
                        {localDate(item.created_at)} {region().timezone}
                    </small>
                </button>
            ))}
            {!updates.length && (
                <div className="noteline row muted">
                    <Inbox size={20} />
                    No recent messages.
                </div>
            )}
        </section>
    );
}

export default function Overview({ cards, updates, day }: OverviewProps) {
    const { can, branch } = useShop();
    const where = branch?.name ?? "Overview";
    const create =
        can("jobs.create") &&
        (can("jobs.view") ||
            can("jobs.view_assigned") ||
            can("materials.reserve"));
    // Put queues with actual work first. Avoid filling every highlight with the same department.
    const ranked = [...cards].sort(
        (a, b) => Number(!!b.value) - Number(!!a.value),
    );
    const first = ranked.filter(
        (c, i) => ranked.findIndex((x) => x.hint === c.hint) === i,
    );
    const highlights = [...new Set([...first, ...ranked])].slice(0, 4);
    const rest = cards.filter((c) => !highlights.includes(c));
    return (
        <main className="page stack">
            <Head title="Overview" />
            <header className="page-head">
                <div>
                    <div className="eyebrow">{localDate(day)}</div>
                    <h1>{where}</h1>
                </div>
                <div className="row">
                    {can("orders.counter_sale") && (
                        <Link href="/desk/counter" className="btn">
                            <ShoppingBasket size={17} />
                            New sale
                        </Link>
                    )}
                    {create && (
                        <Link
                            href="/desk/tailoring?new=1"
                            className="btn secondary"
                        >
                            <Scissors size={17} />
                            New tailoring job
                        </Link>
                    )}
                    {can("appointments.view") && can("appointments.create") && (
                        <Link
                            href="/desk/appointments?new=1"
                            className="btn secondary"
                        >
                            <CalendarPlus size={17} />
                            Book a visit
                        </Link>
                    )}
                    {can("shifts.open") && !create && (
                        <Link href="/desk/shifts" className="btn secondary">
                            <Coins size={17} />
                            Cash shifts
                        </Link>
                    )}
                </div>
            </header>
            <DeskSearch />
            <Highlights cards={highlights} />
            <div className={rest.length ? "grid2" : "stack"}>
                {rest.length > 0 && <WorkList cards={rest} />}
                <Updates updates={updates} />
            </div>
        </main>
    );
}
