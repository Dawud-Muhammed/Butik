import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    ArrowLeft,
    ArrowRight,
    ArrowUpRight,
    Mail,
    MessageSquare,
    Phone,
    Search,
    Send,
    Users,
} from "lucide-react";
import { useState } from "react";
import { useShop } from "../shared";

type Customer = {
    id: number;
    name: string;
    phone: string | null;
    email: string;
    visits: number | null;
    orders: { id: number; number: string; status: string }[];
};
type List = {
    data: Customer[];
    next_page_url: string | null;
    prev_page_url: string | null;
    total: number;
    from: number | null;
    to: number | null;
};

function Contact({ person }: { person: Customer }) {
    const [open, setOpen] = useState(false);
    const message = useForm({ message: "" });
    return (
        <>
            <button
                className="btn sm secondary"
                aria-expanded={open}
                aria-controls={"contact-" + person.id}
                onClick={() => setOpen(!open)}
            >
                <MessageSquare size={15} />
                {open ? "Close message" : "Send a message"}
            </button>
            {open && (
                <form
                    className="stack"
                    id={"contact-" + person.id}
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (message.processing) return;
                        message.post(
                            "/desk/customers/" + person.id + "/contact",
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    message.reset();
                                    setOpen(false);
                                },
                            },
                        );
                    }}
                >
                    <label>
                        Message to {person.name}
                        <textarea
                            required
                            autoFocus
                            maxLength={500}
                            value={message.data.message}
                            placeholder="Write an update for the customer…"
                            onChange={(e) =>
                                message.setData("message", e.target.value)
                            }
                        />
                    </label>
                    <small className="muted">
                        Sent to the customer’s inbox and by email. Keep
                        measurements, private codes and payment details out of
                        messages.
                    </small>
                    {message.errors.message && (
                        <p className="error">{message.errors.message}</p>
                    )}
                    <div className="between">
                        <span className="muted">
                            {message.data.message.length} / 500
                        </span>
                        <button
                            className="btn sm"
                            type="submit"
                            disabled={
                                message.processing ||
                                !message.data.message.trim()
                            }
                        >
                            <Send size={15} />
                            {message.processing ? "Sending…" : "Send message"}
                        </button>
                    </div>
                </form>
            )}
        </>
    );
}

function CustomerCard({ person }: { person: Customer }) {
    const { can } = useShop();
    return (
        <article className="panel stack">
            <header className="between">
                <h2>{person.name}</h2>
                <span className="badge">#{person.id}</span>
            </header>
            <div>
                <div className="row">
                    <Mail size={15} />
                    <span>{person.email}</span>
                </div>
                {person.phone && (
                    <div className="row">
                        <Phone size={15} />
                        <span>{person.phone}</span>
                    </div>
                )}
            </div>
            <div className="between">
                {can("appointments.view") && (
                    <small className="muted">
                        {person.visits}{" "}
                        {person.visits === 1 ? "appointment" : "appointments"}
                    </small>
                )}
                {can("orders.view") && (
                    <small className="muted">
                        {person.orders.length}{" "}
                        {person.orders.length === 1 ? "order" : "orders"}
                    </small>
                )}
            </div>
            {can("orders.view") && person.orders.length > 0 && (
                <details>
                    <summary>Order history</summary>
                    {[...person.orders]
                        .sort((a, b) => b.id - a.id)
                        .map((order) => (
                            <Link
                                className="noteline between"
                                href={"/desk/orders/" + order.id}
                                key={order.id}
                            >
                                <span>{order.number}</span>
                                <span className="row">
                                    <span className="badge">
                                        {order.status.replaceAll("_", " ")}
                                    </span>
                                    <ArrowUpRight size={15} />
                                </span>
                            </Link>
                        ))}
                </details>
            )}
            {can("notifications.contact_customer") && (
                <Contact person={person} />
            )}
        </article>
    );
}

export default function Customers({
    items,
    query,
}: {
    items: List;
    query: string;
}) {
    const { branch, can } = useShop();
    const [q, setQ] = useState(query);
    const title = "Customers";
    return (
        <main className="page stack">
            <Head title={title} />
            <header className="page-head">
                <div>
                    <div className="eyebrow">{branch?.name}</div>
                    <h1>{title}</h1>
                </div>
                <span className="row muted" role="status">
                    <Users size={17} />
                    {items.total.toLocaleString()}{" "}
                    {items.total === 1 ? "account" : "accounts"}
                </span>
            </header>
            <p className="muted">
                Accounts linked to orders, appointments or tailoring jobs at
                this branch.
            </p>
            {can("customers.search") && (
                <form
                    role="search"
                    className="row desk-search"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get("/desk/customers", { q: q.trim() });
                    }}
                >
                    <label style={{ flex: "1 1 230px" }}>
                        Find customers
                        <input
                            type="search"
                            value={q}
                            maxLength={160}
                            onChange={(e) => setQ(e.target.value)}
                            aria-label="Find customers"
                            placeholder="Name, phone or email"
                        />
                    </label>
                    <button className="btn" type="submit">
                        <Search size={16} />
                        Search
                    </button>
                    {query && (
                        <Link href="/desk/customers" className="btn secondary">
                            Clear
                        </Link>
                    )}
                </form>
            )}
            {items.data.length ? (
                <div className="grid2">
                    {items.data.map((person) => (
                        <CustomerCard person={person} key={person.id} />
                    ))}
                </div>
            ) : (
                <div className="panel stack">
                    <h2>
                        {query
                            ? "No matching accounts"
                            : "No customer accounts here yet"}
                    </h2>
                    {query && (
                        <Link className="linky" href="/desk/customers">
                            Show all customers
                        </Link>
                    )}
                </div>
            )}
            {(items.prev_page_url || items.next_page_url) && (
                <nav className="between" aria-label="Customer directory pages">
                    <span className="muted">
                        {items.from}–{items.to} of {items.total}
                    </span>
                    <div className="row">
                        {items.prev_page_url && (
                            <Link
                                className="btn secondary sm"
                                href={items.prev_page_url}
                            >
                                <ArrowLeft size={16} />
                                Previous
                            </Link>
                        )}
                        {items.next_page_url && (
                            <Link
                                className="btn secondary sm"
                                href={items.next_page_url}
                            >
                                Next
                                <ArrowRight size={16} />
                            </Link>
                        )}
                    </div>
                </nav>
            )}
        </main>
    );
}
