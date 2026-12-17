import { Head, Link } from "@inertiajs/react";
import { useState } from "react";
import { Scissors, Plus } from "lucide-react";
import { hasBranchPhone, useShop, money } from "../shared";
import {
    Post,
    Field,
    Check,
    Staff,
    Fold,
    stamp,
    type Row,
} from "./WorkshopForms";

const names: Record<string, string> = {
    draft: "Planning",
    quoted: "Quote accepted",
    cutting: "Cutting",
    sewing: "Sewing",
    alteration: "Alterations",
    fitting: "Fitting",
    inspection: "Final inspection",
    ready: "Ready to collect",
    completed: "Collected",
    cancelled: "Cancelled",
};

function MyTickets({ jobs }: { jobs: Row[] }) {
    return (
        <div className="page wm-board stack">
            <Head title="My tailoring" />
            <div className="page-head">
                <div>
                    <p className="eyebrow">Made to measure</p>
                    <h1>My tailoring</h1>
                </div>
                <Link className="btn" href="/book">
                    Appointments
                </Link>
            </div>
            {!jobs.length && (
                <div className="panel stack">
                    <Scissors />
                    <h2>Your first fitting starts here</h2>
                    <p>
                        Visit a branch for measurements. Your tailor will
                        confirm the fabric, price and dates with you.
                    </p>
                    <div>
                        <Link className="btn" href="/book">
                            Book a measurement
                        </Link>
                    </div>
                </div>
            )}
            {jobs.map((j) => (
                <section key={j.number} className="panel stack">
                    <div className="between">
                        <div>
                            <p className="eyebrow">
                                {j.number} · {j.branch}
                            </p>
                            <h2>{j.wearer}</h2>
                        </div>
                        <span className="badge">{names[j.status]}</span>
                    </div>
                    {j.status === "draft" ? (
                        <p>
                            We’ll confirm the details with you before you pay.
                        </p>
                    ) : (
                        <>
                            {j.due_date && (
                                <p>
                                    Agreed date · <b>{stamp(j.due_date)}</b>
                                    {j.original_due_date !== j.due_date && (
                                        <>
                                            {" "}
                                            (originally{" "}
                                            {stamp(j.original_due_date)})
                                        </>
                                    )}
                                </p>
                            )}
                            {j.details?.style && (
                                <>
                                    <p>
                                        {j.details.style} · {j.details.fit} ·{" "}
                                        {j.details.trim}
                                    </p>
                                    <p>Fittings · {j.details.fitting}</p>
                                    <p className="muted">{j.details.terms}</p>
                                    <p>
                                        Deposit{" "}
                                        {money(
                                            j.deposit,
                                            j.details?.terms_at_issue,
                                        )}{" "}
                                        · Total{" "}
                                        <b>
                                            {money(
                                                j.total,
                                                j.details?.terms_at_issue,
                                            )}
                                        </b>
                                    </p>
                                </>
                            )}
                        </>
                    )}
                    <div className="row">
                        {j.order_id && (
                            <Link
                                className="btn"
                                href={"/orders/" + j.order_id}
                            >
                                Order & payments
                            </Link>
                        )}
                        {hasBranchPhone(j.phone) && (
                            <a href={"tel:" + j.phone}>Call {j.branch}</a>
                        )}
                    </div>
                </section>
            ))}
        </div>
    );
}

function Intake({ measurers, visit, intakeKey, today }: Row) {
    const { can, user } = useShop();
    const self = can("jobs.view_assigned") && !can("jobs.assign");
    return (
        <div className="panel stack">
            <h2>{visit ? "Measurement visit #" + visit.id : "Walk-in"}</h2>
            <Post
                url="/desk/tailoring"
                hidden={{ intake_key: intakeKey, appointment: visit?.id ?? "" }}
                button="Open ticket"
            >
                <div className="grid3">
                    <Field name="name" label="Customer" value={visit?.name} />
                    <Field name="payer" label="Payer (if different)" optional />
                    {can("orders.view") && (
                        <>
                            <Field
                                name="stock_order"
                                label="Separate paid order number (optional)"
                                optional
                            />
                            <Check
                                name="stock_consent"
                                label="For a linked purchase, I checked the receipt, identity and consent. It stays on its own bill."
                                optional
                            />
                        </>
                    )}
                    <Field
                        name="phone"
                        label="Phone"
                        value={visit?.phone}
                        type="tel"
                    />
                    <Field name="wearer" label="Wearer" value={visit?.name} />
                    <Field
                        name="contact"
                        label="Preferred contact"
                        value="Phone"
                    />
                    <Field
                        name="party"
                        label="Group reference (optional)"
                        optional
                    />
                    <Field
                        name="event_date"
                        label="Event date (optional)"
                        type="date"
                        min={today}
                        value={visit?.event_date}
                        optional
                    />
                    <Staff
                        name="measurer_id"
                        label="Measurer"
                        list={self ? [user] : measurers}
                        value={self ? user?.id : visit?.staff_id}
                    />
                </div>
                {!visit && (
                    <details>
                        <summary>Link a registered customer</summary>
                        <div className="stack wm-inner">
                            <Field
                                name="email"
                                type="email"
                                label="Account email (optional)"
                                optional
                            />
                            <Check
                                name="link"
                                optional
                                label="The customer confirmed the email and phone number and agreed to link this job."
                            />
                        </div>
                    </details>
                )}
                <div className="row">
                    <b>Pieces</b>
                    {["Jacket", "Trousers", "Waistcoat"].map((p) => (
                        <Check
                            key={p}
                            label={p}
                            name="pieces"
                            value={p}
                            optional
                        />
                    ))}
                </div>
                <Field
                    name="summary"
                    type="area"
                    label="Occasion & preferences (optional)"
                    optional
                />
                <Check name="present" label="The wearer is here in person." />
            </Post>
        </div>
    );
}

function Calendar({ booked = [], tailors = [], limits = [], today }: Row) {
    const { can } = useShop();
    const staff = (id: number) =>
        tailors.find((u: Row) => u.id === id)?.name ?? "Former staff";
    return (
        <Fold
            title="Workload"
            sub={
                booked.reduce((a: number, r: Row) => a + r.hours, 0) +
                " hours reserved"
            }
        >
            <p className="muted">
                A tailor has up to eight hours a day across all branches.
                Scheduling also checks opening times, appointments and closures.
            </p>
            {booked.map((r: Row, i: number) => (
                <div className="between" key={i}>
                    <b>
                        {r.day} · {staff(r.staff_id)}
                    </b>
                    <span>
                        {r.number} · {r.hours} h
                    </span>
                </div>
            ))}
            {!booked.length && <p>No upcoming work reserved.</p>}
            {can("capacity.manage") && (
                <>
                    <h3>Daily overrides</h3>
                    {limits.map((r: Row) => (
                        <p key={r.id}>
                            {r.day} · {staff(r.staff_id)} · {r.hours} h
                        </p>
                    ))}
                    <Post
                        url="/desk/tailoring/capacity"
                        button="Set daily hours"
                    >
                        <div className="grid3">
                            <Staff
                                name="staff_id"
                                label="Tailor"
                                list={tailors}
                            />
                            <Field
                                type="date"
                                min={today}
                                name="day"
                                label="Working day"
                            />
                            <Field
                                type="number"
                                min={0}
                                max={16}
                                name="hours"
                                label="Limit across branches"
                                value={8}
                            />
                        </div>
                    </Post>
                </>
            )}
        </Fold>
    );
}

export default function Tailoring(props: Row) {
    const { jobs, personal, today, visit, settings } = props;
    const { can, branch } = useShop();
    const params = new URLSearchParams(window.location.search);
    const [open, setOpen] = useState(
        !!visit || (can("jobs.create") && params.get("new") === "1"),
    );
    const [search, setSearch] = useState("");
    const [filter, setFilter] = useState(params.get("filter") || "current");
    const [ticketPage, setTicketPage] = useState(0);
    if (personal) return <MyTickets jobs={jobs} />;
    const current = (j: Row) => !["cancelled", "completed"].includes(j.status);
    const late = (j: Row) =>
        j.due_date && j.due_date < today && current(j) && j.status !== "ready";
    const active = jobs.filter(current);
    const rows = jobs.filter(
        (j: Row) =>
            (filter === "all" ||
                (filter === "current" && current(j)) ||
                (filter === "open" && current(j) && j.status !== "ready") ||
                (filter === "late" && late(j)) ||
                (filter === "blocked" &&
                    j.blocked &&
                    current(j) &&
                    j.status !== "ready") ||
                j.status === filter) &&
            [j.number, j.wearer, j.name, j.phone, j.party]
                .join(" ")
                .toLowerCase()
                .includes(search.toLowerCase()),
    );
    const last = Math.max(0, Math.ceil(rows.length / 30) - 1);
    const page = Math.min(ticketPage, last);
    return (
        <div className="page stack wm-board">
            <Head title="Workshop" />
            <div className="page-head">
                <div>
                    <p className="eyebrow">{branch?.name} · Made to measure</p>
                    <h1>Workshop</h1>
                </div>
                <div className="row">
                    {can("materials.view_available") && (
                        <Link className="btn secondary" href="/desk/materials">
                            Materials
                        </Link>
                    )}
                    {can("jobs.create") && (
                        <button
                            className="btn"
                            aria-expanded={open}
                            onClick={() => setOpen(!open)}
                        >
                            {!open && <Plus size={17} />}
                            {open ? "Close form" : "New ticket"}
                        </button>
                    )}
                </div>
            </div>
            {open && <Intake {...props} />}
            <div className="wm-strip">
                {[
                    ["Current tickets", active.length],
                    [
                        "Blocked",
                        active.filter(
                            (j: Row) => j.blocked && j.status !== "ready",
                        ).length,
                    ],
                    ["Overdue", active.filter(late).length],
                    [
                        "Ready to collect",
                        active.filter((j: Row) => j.status === "ready").length,
                    ],
                ].map(([title, value], i) => (
                    <button
                        type="button"
                        key={title}
                        aria-pressed={
                            filter ===
                            ["current", "blocked", "late", "ready"][i]
                        }
                        onClick={() => {
                            setFilter(
                                ["current", "blocked", "late", "ready"][i],
                            );
                            setSearch("");
                            setTicketPage(0);
                        }}
                    >
                        <span>{title}</span>
                        <strong>{value}</strong>
                    </button>
                ))}
            </div>
            <div className="panel stack">
                <div className="grid2">
                    <label>
                        Search tickets
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                setSearch(e.target.value);
                                setTicketPage(0);
                            }}
                            placeholder="Ticket, wearer, phone or group"
                        />
                    </label>
                    <label>
                        Show
                        <select
                            value={filter}
                            onChange={(e) => {
                                setFilter(e.target.value);
                                setTicketPage(0);
                            }}
                        >
                            {Object.entries({
                                current: "Current tickets",
                                open: "Work in progress",
                                all: "All tickets",
                                late: "Overdue",
                                blocked: "Blocked",
                                ...names,
                            }).map(([key, title]) => (
                                <option key={key} value={key}>
                                    {title}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <div className="between">
                    <span role="status">{rows.length} matching tickets</span>
                    {last > 0 && (
                        <nav aria-label="Workshop pages" className="row">
                            <button
                                className="btn secondary sm"
                                disabled={page === 0}
                                onClick={() => setTicketPage(page - 1)}
                            >
                                Previous
                            </button>
                            <span>
                                Page {page + 1} of {last + 1}
                            </span>
                            <button
                                className="btn secondary sm"
                                disabled={page === last}
                                onClick={() => setTicketPage(page + 1)}
                            >
                                Next
                            </button>
                        </nav>
                    )}
                </div>
                {!rows.length ? (
                    <p className="muted">No tickets in this view.</p>
                ) : (
                    <div
                        className="table-wrap"
                        role="region"
                        tabIndex={0}
                        aria-label="Tailoring jobs"
                    >
                        <table>
                            <thead>
                                <tr>
                                    <th>Ticket</th>
                                    <th>Wearer</th>
                                    <th>Stage</th>
                                    <th>Deadline</th>
                                    <th>Event</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows
                                    .slice(page * 30, (page + 1) * 30)
                                    .map((j: Row) => (
                                        <tr key={j.id}>
                                            <td>
                                                <Link
                                                    href={
                                                        "/desk/tailoring/" +
                                                        j.id
                                                    }
                                                >
                                                    <b>{j.number}</b>
                                                </Link>
                                                <br />
                                                {j.party}
                                            </td>
                                            <td>
                                                {j.wearer ?? "—"}
                                                <br />
                                                {j.phone}
                                            </td>
                                            <td>
                                                {names[j.status]}
                                                {j.blocked && (
                                                    <span className="error">
                                                        {" "}
                                                        · Blocked
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className={
                                                    late(j) ? "error" : ""
                                                }
                                            >
                                                {late(j) && "Overdue · "}
                                                {j.due_date
                                                    ? stamp(j.due_date)
                                                    : "Unscheduled"}
                                            </td>
                                            <td>{stamp(j.event_date)}</td>
                                        </tr>
                                    ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
            {can("capacity.view") && <Calendar {...props} />}
            {settings && (
                <Fold
                    title="Measurement template"
                    sub={"Version " + settings.version}
                >
                    <Post
                        button="Publish template"
                        url="/desk/tailoring/settings"
                        hidden={{ version: settings.version }}
                    >
                        <Field
                            name="extra"
                            label="Extra required measurements for all garments, one per line"
                            type="area"
                            optional
                            value={settings.extra.join("\n")}
                        />
                        <Field
                            name="deposit"
                            type="number"
                            label="Default deposit (%)"
                            min={1}
                            max={100}
                            value={settings.deposit}
                        />
                    </Post>
                </Fold>
            )}
        </div>
    );
}
