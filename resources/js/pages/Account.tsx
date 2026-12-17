import ThemePicker from "../ThemePicker";
import { Heart } from "lucide-react";
import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowUpRight,
    Bell,
    CalendarDays,
    LogOut,
    Scissors,
    ShoppingBag,
    UserRound,
} from "lucide-react";
import { money, useShop, localDate, region } from "../shared";

type Order = {
    id: number;
    number: string;
    total: number;
    format: Record<string, unknown>;
    paid: number;
    status: string;
    created_at: string;
};
type Visit = {
    id: number;
    name: string;
    starts_at: string;
    timezone: string;
    kind: string;
    status: string;
};

export default function Account({
    orders,
    visits,
}: {
    orders: Order[];
    visits: Visit[];
}) {
    const { user, unread } = useShop();
    const title = "My account";
    const shortcuts = [
        {
            href: "/orders",
            label: "Orders",
            Icon: ShoppingBag,
            info: "Payments & receipts",
        },
        {
            href: "/tailoring",
            label: "Tailoring",
            Icon: Scissors,
            info: "Follow your suit",
        },
        {
            href: "/book",
            label: "Visits",
            Icon: CalendarDays,
            info: "Book or change a visit",
        },
        {
            href: "/inbox",
            label: "Inbox",
            Icon: Bell,
            info: unread ? unread + " unread" : "All messages",
        },
    ];
    return (
        <main className="page stack">
            <Head title={title} />
            <header className="page-head">
                <div>
                    <span className="eyebrow">{title}</span>
                    <h1>{user?.name}</h1>
                </div>
                <div className="row">
                    <Link className="btn secondary sm" href="/wishlist">
                        <Heart size={16} /> Saved pieces
                    </Link>
                    <Link className="btn secondary sm" href="/profile">
                        <UserRound size={16} /> {"Profile & security"}
                    </Link>
                    <button
                        className="btn secondary sm"
                        onClick={() => router.post("/logout")}
                    >
                        <LogOut size={16} /> {"Sign out"}
                    </button>
                </div>
            </header>
            <nav className="quickcards" aria-label={title}>
                {shortcuts.map(({ href, label, Icon, info }) => (
                    <Link href={href} key={href} className="panel">
                        <div className="between">
                            <Icon size={22} />
                            <ArrowUpRight size={17} strokeWidth={1.5} />
                        </div>
                        <strong>{label}</strong>
                        <span className="muted">{info}</span>
                    </Link>
                ))}
            </nav>
            <ThemePicker />
            <div className="grid2">
                <section className="panel">
                    <div className="between">
                        <h2>{"Recent orders"}</h2>
                        {!!orders.length && (
                            <Link className="linky" href="/orders">
                                {"View all"}
                            </Link>
                        )}
                    </div>
                    {orders.map((o) => (
                        <Link
                            className="noteline between"
                            href={"/orders/" + o.id}
                            key={o.id}
                        >
                            <div>
                                <strong>{o.number}</strong>
                                <div className="muted">
                                    {money(o.total, {
                                        ...region(),
                                        ...o.format,
                                    })}
                                </div>
                            </div>
                            <div className="row">
                                <span className="badge">
                                    {o.status.replaceAll("_", " ")}
                                </span>
                                <ArrowUpRight size={16} />
                            </div>
                        </Link>
                    ))}
                    {!orders.length && (
                        <div className="noteline stack">
                            <p className="muted">
                                {
                                    "New orders and payment updates will appear here."
                                }
                            </p>
                            <Link href="/collection" className="btn secondary">
                                {"Shop the collection"}{" "}
                                <ArrowUpRight size={16} />
                            </Link>
                        </div>
                    )}
                </section>
                <section className="panel">
                    <div className="between">
                        <h2>{"Your visits"}</h2>
                        {!!visits.length && (
                            <Link href="/book" className="linky">
                                {"Manage visits"}
                            </Link>
                        )}
                    </div>
                    {visits.map((v) => (
                        <Link
                            key={v.id}
                            className="noteline between"
                            href="/book"
                        >
                            <div>
                                <strong>
                                    {v.name} ·{" "}
                                    {v.kind === "measurement"
                                        ? "Measurement"
                                        : "Fitting"}
                                </strong>
                                <div className="muted">
                                    {localDate(v.starts_at, {
                                        ...region(),
                                        timezone: v.timezone,
                                    })}{" "}
                                    {v.timezone}
                                </div>
                            </div>
                            <span className="badge">
                                {v.status.replaceAll("_", " ")}
                            </span>
                        </Link>
                    ))}
                    {!visits.length && (
                        <div className="noteline stack">
                            <p className="muted">
                                {
                                    "For a made-to-measure suit, start with a visit to your nearest branch."
                                }
                            </p>
                            <Link className="btn" href="/book">
                                {"Book a measurement"}{" "}
                                <ArrowUpRight size={16} />
                            </Link>
                        </div>
                    )}
                </section>
            </div>
        </main>
    );
}
