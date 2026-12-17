import { useConfirmation } from "../SharedControls";
import { mediaSource } from "../ProductCard";
import { FormEvent, useState, useEffect, useMemo } from "react";
import { Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    Boxes,
    Search,
    ArrowLeftRight,
    History,
    ClipboardCheck,
    Truck,
} from "lucide-react";
import {
    money,
    useShop,
    localDate,
    minor,
    major,
    step,
    region,
} from "../shared";
import "./merch.css";

type Row = {
    id: number;
    stock_id: number | null;
    sku: string;
    size: string;
    name: string;
    image?: string;
    barcode: string;
    active: boolean;
    status: string;
    physical: number;
    reserved: number;
    committed: number;
    unavailable: number;
    threshold: number;
    enabled: boolean;
    cost?: number;
};
type Supplier = { id: number; name: string; contact?: string; active: boolean };
type Entry = {
    id: number;
    variant_id: number;
    reason: string;
    created_at: string;
};
type Count = Entry & { expected: number; counted: number; status: string };
type Transfer = Entry & {
    from_branch_id: number;
    to_branch_id: number;
    quantity: number;
    received: number | null;
    status: string;
    resolution?: string;
};
type Movement = Entry & {
    physical: number;
    reserved: number;
    unavailable: number;
    quantity: number;
    actor: string | null;
    type: string;
    reference: string;
    supplier_id?: number;
    unit_cost?: number;
    currency?: string;
    precision?: number;
};
type Props = {
    rows: Row[];
    suppliers: Supplier[];
    destinations: { id: number; name: string; active: boolean }[];
    grants: Record<string, string>;
    counts: Count[];
    transfers: Transfer[];
    movements: {
        data: Movement[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
};
type Selection = { action: string; id?: number };
const names: Record<string, string> = {
    receive: "Receive purchase",
    opening: "Opening stock",
    count: "Submit count",
    adjust: "Propose adjustment",
    damage: "Quarantine",
    restore: "Release quarantine",
    discard: "Write off quarantined units",
    request: "Request transfer",
    configure: "Sales & alerts",
    approve: "Approve count",
    decline: "Reject count",
    authorize: "Approve transfer",
    reject: "Reject transfer",
    dispatch: "Dispatch",
    cancel: "Cancel transfer",
    receive_transfer: "Receive transfer",
    resolve: "Resolve shortage",
    supplier: "New supplier",
    supplier_edit: "Edit supplier",
};
const free = (i: Row) => i.physical - i.reserved - i.unavailable;
const tabs = [
    ["Inventory", Boxes],
    ["Transfers", ArrowLeftRight],
    ["Counts", ClipboardCheck],
    ["Suppliers", Truck],
    ["History", History],
] as const;

export default function Stock(props: Props) {
    const { branch } = useShop();
    return <Ledger key={branch?.id} {...props} />;
}

function Ledger({
    rows,
    suppliers,
    destinations,
    grants,
    counts,
    transfers,
    movements,
}: Props) {
    const { branch, can } = useShop();
    const [ask, confirmation] = useConfirmation();
    const b = branch!.id;
    const allow = (key: string) => can(grants[key]);
    const [tab, go] = useState(
        new URLSearchParams(location.search).has("page")
            ? "History"
            : "Inventory",
    );
    const [q, search] = useState(""),
        [mode, filter] = useState(
            new URLSearchParams(location.search).get("filter") ?? "all",
        );
    const [sel, pick] = useState<Selection>({ action: "" });
    const [busy, wait] = useState(false);
    const [token, renew] = useState(() => crypto.randomUUID());
    const { action, id } = sel;
    const isRow = tab === "Inventory";
    const count = tab === "Counts" ? counts.find((c) => c.id === id) : null;
    const transfer =
        tab === "Transfers" ? transfers.find((t) => t.id === id) : null;
    const supplier =
        tab === "Suppliers" ? suppliers.find((s) => s.id === id) : null;
    const item = rows.find(
        (i) =>
            i.id === (isRow ? id : (count?.variant_id ?? transfer?.variant_id)),
    );
    const rowName = (vid: number) => rows.find((i) => i.id === vid)?.sku;
    const outlet = (bid: number) =>
        destinations.find((d) => d.id === bid)?.name;
    const dangerous = ["discard", "cancel", "decline", "reject"].includes(
        action,
    );
    const [page, setPage] = useState(0);
    const [limit, setLimit] = useState(25);
    const visible = useMemo(
        () =>
            rows.filter(
                (i) =>
                    (mode === "low"
                        ? i.stock_id &&
                          i.active &&
                          i.enabled &&
                          i.status !== "archived" &&
                          free(i) <= i.threshold
                        : mode === "reserved"
                          ? i.reserved > 0
                          : true) &&
                    [i.name, i.sku, i.barcode]
                        .join(" ")
                        .toLowerCase()
                        .includes(q.toLowerCase()),
            ),
        [rows, mode, q],
    );
    const end = Math.max(0, Math.ceil(visible.length / limit) - 1);
    const current = Math.min(page, end);
    const actions = [
        "receive",
        "opening",
        "count",
        "adjust",
        "request",
        "damage",
        "restore",
        "discard",
        "configure",
    ].filter(allow);
    const links = (keys: string[], key: number) => (
        <div className="row">
            {keys.filter(allow).map((a) => (
                <button
                    className="btn secondary sm"
                    key={a}
                    onClick={() => choose(a, key)}
                >
                    {names[a]}
                </button>
            ))}
        </div>
    );
    function choose(a: string, i?: number) {
        pick({ action: a, id: i });
    }
    useEffect(() => {
        if (!action) return;
        const panel = document.getElementById("stock-action");
        panel?.focus({ preventScroll: true });
        if (window.innerWidth <= 950) panel?.scrollIntoView({ block: "start" });
    }, [action, id]);
    async function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (busy) return;
        const fields = Object.fromEntries(new FormData(e.currentTarget));
        if (
            dangerous &&
            !(await ask({
                title: names[action] + "?",
                message:
                    branch?.name +
                    " · " +
                    (item?.sku || "#" + id) +
                    (fields.quantity
                        ? " · " + fields.quantity + " units"
                        : "") +
                    ". " +
                    fields.reason,
                action: names[action],
                danger: true,
            }))
        )
            return;
        router.post(
            "/desk/stock",
            {
                ...fields,
                branch: b,
                token,
                action,
                unit_cost: fields.unit_cost
                    ? minor(String(fields.unit_cost))
                    : null,
                id: id ?? null,
                variant: item?.id ?? null,
                active: !!fields.active,
                enabled: !!fields.enabled,
            },
            {
                preserveScroll: true,
                onStart: () => wait(true),
                onSuccess: () => {
                    choose("");
                    renew(crypto.randomUUID());
                    if (action === "request") go("Transfers");
                    if (["adjust", "count"].includes(action)) go("Counts");
                },
                onFinish: () => wait(false),
            },
        );
    }
    const controls = action && (
        <aside
            className="panel stack merch-action"
            key={action + "-" + id}
            id="stock-action"
            tabIndex={-1}
            aria-label={names[action]}
        >
            <div className="between">
                <span className="eyebrow">{branch?.name}</span>
                <button
                    className="btn sm secondary"
                    disabled={busy}
                    onClick={() => choose("")}
                >
                    Close
                </button>
            </div>
            {item && (
                <div className="row">
                    {item.image && (
                        <img
                            className="merch-small"
                            src={item.image}
                            {...mediaSource(item.image, "88px")}
                            alt=""
                        />
                    )}
                    <div>
                        <strong>{item.name}</strong>
                        <p>
                            {item.sku} · {item.size}
                        </p>
                        {item.cost !== undefined && (
                            <p className="muted">{money(item.cost)} cost</p>
                        )}
                    </div>
                </div>
            )}
            {isRow && item ? (
                <>
                    <p>
                        {item.physical} on hand · {free(item)} available
                    </p>
                    <label>
                        Stock action
                        <select
                            value={action}
                            onChange={(e) => choose(e.target.value, id)}
                        >
                            {actions.map((a) => (
                                <option key={a} value={a}>
                                    {names[a]}
                                </option>
                            ))}
                        </select>
                    </label>
                </>
            ) : (
                <h2>{names[action]}</h2>
            )}
            {count && (
                <p>
                    Change physical stock from {count.expected} to{" "}
                    {count.counted}.
                </p>
            )}
            {transfer && (
                <p>
                    TR-{transfer.id} · {outlet(transfer.from_branch_id)} to{" "}
                    {outlet(transfer.to_branch_id)} · {transfer.quantity} units
                </p>
            )}
            <form className="stack" onSubmit={submit}>
                {tab === "Suppliers" ? (
                    <>
                        <label>
                            Name
                            <input
                                required
                                name="name"
                                defaultValue={supplier?.name}
                            />
                        </label>
                        <label>
                            Contact
                            <input
                                name="contact"
                                defaultValue={supplier?.contact ?? ""}
                            />
                        </label>
                        <label className="row">
                            <input
                                name="active"
                                type="checkbox"
                                defaultChecked={supplier?.active ?? true}
                            />{" "}
                            Active supplier
                        </label>
                    </>
                ) : null}
                {action === "configure" && (
                    <>
                        <label>
                            Low stock threshold
                            <input
                                required
                                type="number"
                                name="threshold"
                                min="0"
                                defaultValue={item?.threshold}
                            />
                        </label>
                        <label className="row">
                            <input
                                name="enabled"
                                type="checkbox"
                                defaultChecked={item?.enabled}
                            />{" "}
                            Sell at this branch
                        </label>
                    </>
                )}
                {action === "request" && (
                    <label>
                        Destination
                        <select required name="destination" defaultValue="">
                            <option value="">Choose branch</option>
                            {destinations
                                .filter((d) => d.active && d.id !== b)
                                .map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                )}
                {action === "receive" && (
                    <>
                        {can("stock.see_cost") && (
                            <label>
                                Unit cost · {region().currency}
                                <input
                                    name="unit_cost"
                                    type="number"
                                    min="0"
                                    step={step()}
                                    defaultValue={
                                        item?.cost !== undefined
                                            ? major(item.cost)
                                            : undefined
                                    }
                                    placeholder="Use recorded cost"
                                />
                            </label>
                        )}
                        <label>
                            Damaged on arrival
                            <input
                                type="number"
                                min="0"
                                name="damaged"
                                defaultValue="0"
                            />
                        </label>
                        <label>
                            Invoice or purchase reference
                            <input required name="reference" maxLength={80} />
                        </label>
                        {can("suppliers.view") && (
                            <label>
                                Supplier
                                <select name="supplier">
                                    <option value="">No supplier linked</option>
                                    {suppliers
                                        .filter((s) => s.active)
                                        .map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                </select>
                            </label>
                        )}
                    </>
                )}
                {action === "resolve" && (
                    <label>
                        Missing units
                        <select required name="resolution" defaultValue="">
                            <option value="">Select outcome</option>
                            <option value="recovered">
                                Returned to origin
                            </option>
                            <option value="lost">Confirmed lost</option>
                        </select>
                    </label>
                )}
                {((isRow && action !== "configure") ||
                    action === "receive_transfer") && (
                    <label>
                        {["count", "adjust"].includes(action)
                            ? "Total physical count, including holds"
                            : transfer
                              ? "Units actually received"
                              : "Quantity"}
                        <input
                            required
                            type="number"
                            min={
                                [
                                    "count",
                                    "adjust",
                                    "receive_transfer",
                                ].includes(action)
                                    ? 0
                                    : 1
                            }
                            max={transfer?.quantity ?? 1000000}
                            name="quantity"
                        />
                    </label>
                )}
                <label>
                    Reason or note
                    <textarea name="reason" maxLength={400} required rows={2} />
                </label>
                <button
                    className={dangerous ? "btn danger" : "btn"}
                    aria-busy={busy}
                    disabled={busy}
                >
                    {busy ? "Saving…" : names[action]}
                </button>
            </form>
        </aside>
    );
    const pending = counts.filter((c) => c.status === "pending").length;
    const transit = transfers.filter((t) => t.status === "dispatched").length;
    return (
        <div className="page stack merch">
            {confirmation}
            <div className="page-head">
                <div>
                    <span className="eyebrow">{branch?.name} · Operations</span>
                    <h1>Stock ledger</h1>
                </div>
                {can("catalog.view") && (
                    <Link href="/desk/products" className="btn secondary sm">
                        Catalogue <ArrowRight size={16} />
                    </Link>
                )}
            </div>
            <div className="row">
                {tabs
                    .filter(([k]) => k !== "Suppliers" || can("suppliers.view"))
                    .map(([name, Icon]) => (
                        <button
                            key={name}
                            aria-pressed={name === tab}
                            disabled={busy}
                            className={
                                "btn sm " + (tab === name ? "" : "secondary")
                            }
                            onClick={() => {
                                go(name);
                                choose("");
                            }}
                        >
                            <Icon size={16} />
                            {name}
                            {name === "Counts" && pending
                                ? " · " + pending
                                : name === "Transfers" && transit
                                  ? " · " + transit
                                  : ""}
                        </button>
                    ))}
            </div>
            <div className={controls ? "merch-split" : "stack"}>
                <section className="panel stack">
                    {isRow && (
                        <>
                            <div className="between">
                                <label className="merch-search">
                                    <Search size={17} /> Find size
                                    <input
                                        type="search"
                                        aria-label="Find size"
                                        value={q}
                                        onChange={(e) => {
                                            search(e.target.value);
                                            setPage(0);
                                        }}
                                        placeholder="Name, SKU or barcode"
                                    />
                                </label>
                                <label>
                                    Stock filter
                                    <select
                                        aria-label="Stock filter"
                                        value={mode}
                                        onChange={(e) => {
                                            filter(e.target.value);
                                            setPage(0);
                                        }}
                                    >
                                        <option value="all">All sizes</option>
                                        <option value="low">
                                            Low stock only
                                        </option>
                                        <option value="reserved">
                                            Held and paid
                                        </option>
                                    </select>
                                </label>
                            </div>
                            <div className="between">
                                <span role="status">
                                    {visible.length} matching sizes
                                </span>
                                {visible.length > 25 && (
                                    <nav
                                        aria-label="Inventory pages"
                                        className="row"
                                    >
                                        <label>
                                            Rows per page
                                            <select
                                                value={limit}
                                                onChange={(e) => {
                                                    setLimit(
                                                        Number(e.target.value),
                                                    );
                                                    setPage(0);
                                                }}
                                            >
                                                {[25, 50, 100].map((n) => (
                                                    <option key={n}>{n}</option>
                                                ))}
                                            </select>
                                        </label>
                                        <button
                                            className="btn secondary sm"
                                            disabled={current === 0}
                                            onClick={() => setPage(current - 1)}
                                        >
                                            Previous
                                        </button>
                                        <span>
                                            {current + 1} of {end + 1}
                                        </span>
                                        <button
                                            className="btn secondary sm"
                                            disabled={current === end}
                                            onClick={() => setPage(current + 1)}
                                        >
                                            Next
                                        </button>
                                    </nav>
                                )}
                            </div>
                            <div
                                className="table-wrap stock-list"
                                tabIndex={0}
                                role="region"
                                aria-label="Inventory by size"
                            >
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Product &amp; size</th>
                                            <th>On hand</th>
                                            <th>Held</th>
                                            <th>Paid</th>
                                            <th>Quarantine</th>
                                            <th>Available</th>
                                            <th>Sales</th>
                                            {!!actions.length && <th />}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {visible
                                            .slice(
                                                current * limit,
                                                (current + 1) * limit,
                                            )
                                            .map((i) => (
                                                <tr
                                                    key={i.id}
                                                    className={
                                                        id === i.id
                                                            ? "merch-current"
                                                            : ""
                                                    }
                                                >
                                                    <td>
                                                        <strong>
                                                            {i.name} · {i.size}
                                                        </strong>
                                                        <div className="muted">
                                                            {i.sku}
                                                        </div>
                                                    </td>
                                                    <td>{i.physical}</td>
                                                    <td>
                                                        {i.reserved -
                                                            i.committed}
                                                    </td>
                                                    <td>{i.committed}</td>
                                                    <td>{i.unavailable}</td>
                                                    <td>
                                                        <strong
                                                            className={
                                                                free(i) <=
                                                                i.threshold
                                                                    ? "merch-alert"
                                                                    : ""
                                                            }
                                                        >
                                                            {free(i)}
                                                        </strong>
                                                    </td>
                                                    <td>
                                                        {!i.enabled
                                                            ? "Off here"
                                                            : !i.active
                                                              ? "Retired"
                                                              : i.status ===
                                                                  "published"
                                                                ? "Listed"
                                                                : i.status}
                                                    </td>
                                                    {!!actions.length && (
                                                        <td>
                                                            <button
                                                                className="btn sm secondary"
                                                                onClick={() =>
                                                                    choose(
                                                                        actions[0],
                                                                        i.id,
                                                                    )
                                                                }
                                                            >
                                                                Manage
                                                            </button>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                            </div>
                            {!visible.length && <p>No matching sizes.</p>}
                            <p className="muted">
                                Available units exclude holds, paid orders
                                awaiting collection, and quarantine. Select a
                                size to record stock or send a transfer.
                            </p>
                        </>
                    )}
                    {tab === "Counts" && (
                        <>
                            <h2>Physical counts &amp; adjustments</h2>
                            {!counts.length && (
                                <p>
                                    Choose a size in Inventory to record your
                                    first count.
                                </p>
                            )}
                            {counts.map((c) => (
                                <div className="between merch-size" key={c.id}>
                                    <div className="stack">
                                        <strong>
                                            #{c.id} · {rowName(c.variant_id)} ·{" "}
                                            {c.expected} → {c.counted}
                                        </strong>
                                        <span>{c.reason}</span>
                                        <span className="muted">
                                            {localDate(c.created_at)} ·{" "}
                                            {c.status}
                                        </span>
                                    </div>
                                    {c.status === "pending" &&
                                        links(["approve", "decline"], c.id)}
                                </div>
                            ))}
                        </>
                    )}
                    {tab === "Transfers" && (
                        <>
                            <h2>Branch transfers</h2>
                            {!transfers.length && (
                                <p>
                                    No transfers. Select a size in Inventory to
                                    request one.
                                </p>
                            )}
                            {transfers.map((t) => (
                                <div className="between merch-size" key={t.id}>
                                    <div className="stack">
                                        <strong>
                                            TR-{t.id} ·{" "}
                                            {outlet(t.from_branch_id)} →{" "}
                                            {outlet(t.to_branch_id)}
                                        </strong>
                                        <span>
                                            {rowName(t.variant_id)} ×{" "}
                                            {t.quantity} · {t.reason}
                                        </span>
                                        <span className="muted">
                                            {localDate(t.created_at)} ·{" "}
                                            {t.status}
                                            {[
                                                "received",
                                                "shortage",
                                                "resolved",
                                            ].includes(t.status)
                                                ? " · " +
                                                  t.received +
                                                  " received"
                                                : ""}
                                            {t.resolution
                                                ? " · " + t.resolution
                                                : ""}
                                        </span>
                                    </div>
                                    {links(
                                        t.from_branch_id === b
                                            ? t.status === "requested"
                                                ? [
                                                      "authorize",
                                                      "reject",
                                                      "cancel",
                                                  ]
                                                : t.status === "authorized"
                                                  ? [
                                                        "dispatch",
                                                        ...(allow("authorize")
                                                            ? ["cancel"]
                                                            : []),
                                                    ]
                                                  : t.status === "shortage"
                                                    ? ["resolve"]
                                                    : []
                                            : t.status === "dispatched"
                                              ? ["receive_transfer"]
                                              : [],
                                        t.id,
                                    )}
                                </div>
                            ))}
                        </>
                    )}
                    {tab === "Suppliers" && (
                        <>
                            <div className="between">
                                <h2>Suppliers</h2>
                                {allow("supplier") && (
                                    <button
                                        className="btn sm"
                                        onClick={() => choose("supplier")}
                                    >
                                        New supplier
                                    </button>
                                )}
                            </div>
                            {!suppliers.length && (
                                <p>No suppliers added for this branch.</p>
                            )}
                            {suppliers.map((s) => (
                                <div className="between merch-size" key={s.id}>
                                    <div>
                                        <strong>{s.name}</strong>
                                        <p>
                                            {s.contact}{" "}
                                            {!s.active && "· Inactive"}
                                        </p>
                                    </div>
                                    {links(["supplier_edit"], s.id)}
                                </div>
                            ))}
                        </>
                    )}
                    {tab === "History" && (
                        <>
                            <div className="between">
                                <h2>Stock movements</h2>
                                <div className="row">
                                    {movements.prev_page_url && (
                                        <Link
                                            preserveState
                                            className="btn sm secondary"
                                            href={movements.prev_page_url}
                                        >
                                            Newer
                                        </Link>
                                    )}{" "}
                                    {movements.current_page} /{" "}
                                    {movements.last_page}{" "}
                                    {movements.next_page_url && (
                                        <Link
                                            preserveState
                                            className="btn sm secondary"
                                            href={movements.next_page_url}
                                        >
                                            Older
                                        </Link>
                                    )}
                                </div>
                            </div>
                            <div
                                className="table-wrap"
                                role="region"
                                tabIndex={0}
                                aria-label="Stock movement history"
                            >
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Time · {region().timezone}</th>
                                            <th>Size</th>
                                            <th>Action</th>
                                            <th>Units</th>
                                            <th>
                                                After · hand / held / quarantine
                                            </th>
                                            <th>Reference &amp; note</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {movements.data.map((m) => (
                                            <tr key={m.id}>
                                                <td>
                                                    {localDate(m.created_at)}
                                                    <div className="muted">
                                                        {m.actor ?? "System"}
                                                    </div>
                                                </td>
                                                <td>{rowName(m.variant_id)}</td>
                                                <td className="merch-attr">
                                                    {m.type.replaceAll(
                                                        "_",
                                                        " ",
                                                    )}
                                                </td>
                                                <td>{m.quantity}</td>
                                                <td>
                                                    {m.physical} / {m.reserved}{" "}
                                                    / {m.unavailable}
                                                </td>
                                                <td>
                                                    {m.reference}
                                                    {m.unit_cost != null &&
                                                        " · " +
                                                            money(
                                                                m.unit_cost,
                                                                m.currency
                                                                    ? {
                                                                          ...region(),
                                                                          currency:
                                                                              m.currency,
                                                                          symbol: m.currency,
                                                                          precision:
                                                                              m.precision,
                                                                      }
                                                                    : region(),
                                                            ) +
                                                            " each"}
                                                    <div className="muted">
                                                        {
                                                            suppliers.find(
                                                                (s) =>
                                                                    s.id ===
                                                                    m.supplier_id,
                                                            )?.name
                                                        }{" "}
                                                        {m.reason}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {!movements.data.length && (
                                <p>
                                    Movements will appear as you receive or sell
                                    stock.
                                </p>
                            )}
                        </>
                    )}
                </section>
                {controls}
            </div>
        </div>
    );
}
