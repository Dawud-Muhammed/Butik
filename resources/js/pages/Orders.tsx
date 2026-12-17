import { Head, Link, router } from "@inertiajs/react";
import { ArrowUpRight, Plus } from "lucide-react";
import { money, useShop, localDate } from "../shared";
import "../../css/commerce.css";
export default function Orders({ staff, locations, rows, filters }: any) {
    const { can, branch } = useShop();
    const base = staff ? "/desk/orders" : "/orders";
    const title = staff ? "Orders" : "My orders";
    return (
        <div className="page stack commerce">
            <Head title={title} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        {staff ? branch?.name : "Account"}
                    </div>
                    <h1>{title}</h1>
                </div>
                <div className="row">
                    {staff && can("shifts.open") && (
                        <Link className="btn secondary" href="/desk/shifts">
                            Cash shifts
                        </Link>
                    )}
                    {staff && can("payment_accounts.manage") && (
                        <Link className="btn secondary" href="/desk/payments">
                            Payment accounts
                        </Link>
                    )}
                    {staff && can("orders.counter_sale") && (
                        <Link className="btn" href="/desk/counter">
                            <Plus size={17} />
                            Counter sale
                        </Link>
                    )}
                </div>
            </div>
            {staff && (
                <div className="row">
                    {[
                        ["All", ""],
                        ["Order requests", "?status=requested"],
                        ["Transfer checks", "?review=1"],
                        ["Cancellations", "?cancel=1"],
                        ["Refunds", "?refund=1"],
                        ["Ready", "?status=ready"],
                    ].map(([label, url]) => (
                        <Link
                            key={label}
                            href={base + url}
                            aria-current={
                                location.search === url ? "page" : undefined
                            }
                            className={
                                "btn sm " +
                                (location.search === url ? "" : "secondary")
                            }
                        >
                            {label}
                        </Link>
                    ))}
                </div>
            )}
            <form
                className="commerce-filter"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(
                        base,
                        Object.fromEntries(new FormData(e.currentTarget)),
                    );
                }}
            >
                <label>
                    Search orders
                    <input
                        type="search"
                        maxLength={120}
                        aria-label="Search orders"
                        name="q"
                        placeholder={
                            staff
                                ? "Name, phone, order or job number"
                                : "Search orders"
                        }
                        defaultValue={filters.q}
                    />
                </label>
                {["review", "cancel", "refund"].map((key) =>
                    filters[key] === "1" ? (
                        <input key={key} type="hidden" name={key} value="1" />
                    ) : null,
                )}
                {!staff && locations.length > 1 && (
                    <label>
                        Branch
                        <select
                            name="branch"
                            aria-label="Branch"
                            defaultValue={filters.branch}
                        >
                            <option value="">Every branch</option>
                            {locations.map((p: any) => (
                                <option value={p.id} key={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label>
                    Status
                    <select
                        name="status"
                        aria-label="Status"
                        defaultValue={filters.status}
                    >
                        <option value="">Any status</option>
                        {[
                            "requested",
                            "quoted",
                            "accepted",
                            "confirmed",
                            "preparing",
                            "ready",
                            "completed",
                            "rejected",
                            "cancelled",
                            "expired",
                        ].map((s) => (
                            <option key={s} value={s}>
                                {s[0].toUpperCase() + s.slice(1)}
                            </option>
                        ))}
                    </select>
                </label>
                <button className="btn">Search</button>
            </form>
            <section className="panel">
                {!rows.data.length && (
                    <div className="stack">
                        <h2>No orders found</h2>
                        <p>
                            Try a different filter or return to the collection.
                        </p>
                        <Link href={staff ? base : "/collection"}>
                            {staff ? "Clear filters" : "Browse collection"} →
                        </Link>
                    </div>
                )}
                {rows.data.map((o: any) => (
                    <Link
                        href={base + "/" + o.id}
                        key={o.id}
                        className="commerce-order"
                    >
                        <div>
                            <strong>{o.number}</strong>
                            <small>
                                {localDate(
                                    o.created_at,
                                    o.receipt_header,
                                    false,
                                )}{" "}
                                · {o.tailor_ref || o.kind}
                            </small>
                        </div>
                        <div>
                            {staff
                                ? o.name
                                : locations.find(
                                      (p: any) => p.id === o.branch_id,
                                  )?.name}
                            <small>
                                {o.cancellation
                                    ? "Cancellation requested"
                                    : o.needs_refund
                                      ? "Refund pending"
                                      : o.needs_review
                                        ? "Transfer submitted"
                                        : o.paid === o.total
                                          ? "Settled"
                                          : o.paid
                                            ? "Partly paid"
                                            : "Awaiting payment"}
                            </small>
                        </div>
                        <span className="badge">{o.status}</span>
                        <strong>
                            {money(o.total, o.receipt_header)}
                            {o.refunded > 0 && (
                                <small>
                                    Refunded{" "}
                                    {money(o.refunded, o.receipt_header)}
                                </small>
                            )}
                            {o.paid < o.total &&
                                ![
                                    "cancelled",
                                    "rejected",
                                    "expired",
                                    "completed",
                                ].includes(o.status) && (
                                    <small>
                                        Balance{" "}
                                        {money(
                                            o.total - o.paid,
                                            o.receipt_header,
                                        )}
                                    </small>
                                )}
                            {o.expires_at && o.status === "accepted" && (
                                <small>
                                    Due{" "}
                                    {localDate(o.expires_at, o.receipt_header)}{" "}
                                    {o.receipt_header.timezone}
                                </small>
                            )}
                        </strong>
                        <ArrowUpRight size={18} />
                    </Link>
                ))}
            </section>
            <div className="between">
                <span>{rows.total} orders</span>
                <div className="row">
                    {rows.prev_page_url && (
                        <Link href={rows.prev_page_url}>Previous</Link>
                    )}
                    {rows.next_page_url && (
                        <Link href={rows.next_page_url}>Next</Link>
                    )}
                </div>
            </div>
        </div>
    );
}
