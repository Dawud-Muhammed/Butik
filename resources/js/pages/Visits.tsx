import { Head, Link, router } from "@inertiajs/react";
import {
    CalendarDays,
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    Clock,
    MapPin,
    Scissors,
    Check,
    CircleAlert,
    Phone,
} from "lucide-react";
import { useEffect, useState } from "react";
import { useConfirmation } from "../SharedControls";
import { hasBranchPhone, useShop, region, localDate } from "../shared";
import "../../css/visits.css";

type Staff = { id: number; name: string };
type Place = Staff & {
    phone: string;
    address: string;
    opens_at: string;
    closes_at: string;
    closed_days: string;
};
type Day = {
    date: string;
    closed: boolean;
    slots: { time: string; staff: number[] }[];
};
type Event = {
    context: Record<string, any>;
    event: string;
    starts_at: string;
    reason?: string;
    created_at: string;
};
type Visit = Staff & {
    slips: { id: number; kind: string; number: string }[];
    context: Record<string, any>;
    phone: string;
    staff?: string;
    branch_name: string;
    kind: "measurement" | "fitting";
    event_date?: string;
    starts_at: string;
    ends_at: string;
    status: string;
    revision: number;
    history: Event[];
    job_id?: number;
    follow_up?: string;
};
type Props = {
    rules: Record<string, any>;
    places: Place[];
    place: Place | null;
    team: Staff[];
    roster: Staff[];
    week: Day[];
    offset: number;
    today: string;
    requestKey: string;
    desk: boolean;
    moving: Visit | null;
    kind: "measurement" | "fitting";
    filter: string;
    on: string;
    openPlanner: boolean;
    serverTime: number;
    search: string;
    job: {
        id: number;
        number: string;
        name: string;
        wearer: string;
        phone: string;
        due_date?: string;
    } | null;
    visits: {
        data: Visit[];
        total: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    blocks: {
        id: number;
        starts_at: string;
        ends_at: string;
        person: string | null;
        reason: string;
    }[];
};

const stamp = (s: string) =>
    new Date(s.replace(" ", "T") + (/Z$|[+-]\d\d:?\d\d$/.test(s) ? "" : "Z"));
const when = localDate;
const time = (s: string, r = region()) =>
    stamp(s).toLocaleTimeString("en-GB", {
        timeZone: r.timezone,
        hour: "2-digit",
        minute: "2-digit",
        hour12: r.clock === "12",
    });
const day = (s: string) => new Date(s + "T12:00:00Z");
function monthHeading(value: string, rules: Props["rules"]) {
    const month = day(value).toLocaleDateString("en", {
        month: "long",
        timeZone: "UTC",
    });
    const year = value.slice(0, 4);
    return rules.date_order === "YMD" ? year + " " + month : month + " " + year;
}
const clock = (s: string, r: Record<string, any>) =>
    time("2000-01-01 " + s.slice(0, 5), { ...r, timezone: "UTC" });
const base = (desk: boolean) => (desk ? "/desk/appointments" : "/book");
const states: Record<string, string> = {
    requested: "Awaiting confirmation",
    confirmed: "Confirmed",
    checked_in: "Checked in",
    no_show: "Missed",
    completed: "Completed",
    cancelled: "Cancelled",
};
const words = (value: string) => value.replaceAll("_", " ");

function Planner(p: Props) {
    const { user, can } = useShop();
    const { desk, team, week, place, places, offset, moving, job, kind } = p;
    const [staff, setStaff] = useState("");
    const [error, setError] = useState("");
    const [saving, setSaving] = useState(false);
    const [loading, load] = useState(false);
    const slots = (d: Day | undefined) =>
        d?.slots.filter((t) => !staff || t.staff.includes(+staff)) || [];
    const [selected, pick] = useState("");
    const [hour, choose] = useState("");
    const [walk, setWalk] = useState(false);
    const date =
        week.find((d) => d.date === selected) ||
        week.find((d) => slots(d).length) ||
        week[0];
    const show = !desk || !!moving || !!job || walk || p.openPlanner;
    function navigate(nextWeek: number, nextBranch?: number) {
        if (loading || saving) return;
        load(true);
        pick("");
        choose("");
        setError("");
        router.get(
            base(desk),
            {
                branch: nextBranch || place?.id,
                week: nextWeek,
                job: job?.id,
                move: moving?.id,
                new: desk ? 1 : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => load(false),
            },
        );
    }
    if (!place)
        return (
            <p className="panel">
                There are no active branches for this visit. Contact the shop
                for help.
            </p>
        );
    const contact = job?.wearer || job?.name || moving?.name;
    return (
        <details className="panel visits-planner" open={show || undefined}>
            <summary className="between">
                <span>
                    <Scissors size={18} />{" "}
                    {moving
                        ? "Move appointment"
                        : job
                          ? "Arrange a fitting"
                          : desk
                            ? "New visit or walk-in"
                            : "Choose your visit"}
                </span>
                <span className="muted">{p.rules[kind + "_minutes"]} min</span>
            </summary>
            <form
                className="visits-split"
                aria-busy={saving || loading}
                onSubmit={(e) => {
                    e.preventDefault();
                    if (saving || loading) return;
                    if (
                        !walk &&
                        (!hour ||
                            !date ||
                            !slots(date).some((slot) => slot.time === hour))
                    )
                        return setError("Select a day and time to continue.");
                    const form = new FormData(e.currentTarget);
                    const values = {
                        ...Object.fromEntries(form.entries()),
                        ...(staff ? { staff_id: staff } : {}),
                        ...(walk
                            ? { walk_in: 1 }
                            : { starts: date.date + " " + hour }),
                    };
                    const path =
                        base(desk) +
                        (moving ? "/" + moving.id + "/action" : "");
                    const data = moving
                        ? {
                              ...values,
                              revision: moving.revision,
                              branch_id: place.id,
                              action: "reschedule",
                          }
                        : {
                              ...values,
                              branch_id: place.id,
                              request_key: p.requestKey,
                              ...(job ? { job_id: job.id } : {}),
                          };
                    setSaving(true);
                    setError("");
                    router.post(path, data, {
                        onSuccess: () => {
                            if (!desk)
                                requestAnimationFrame(() =>
                                    document
                                        .getElementById("visit-register")
                                        ?.scrollIntoView(),
                                );
                        },
                        onFinish: () => setSaving(false),
                        onError: (errors) =>
                            setError(Object.values(errors).join(" ")),
                        preserveState: "errors",
                    });
                }}
            >
                <div className="stack">
                    {!desk && (!moving || kind === "measurement") && (
                        <label>
                            {"Branch"}
                            <select
                                value={place.id}
                                onChange={(e) => navigate(0, +e.target.value)}
                            >
                                {places.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {loading && (
                        <small role="status">Checking availability…</small>
                    )}
                    <div className="visits-location">
                        <MapPin size={20} />
                        <div>
                            <strong>{place.name}</strong>
                            <br />
                            {place.address}
                            <br />
                            <span>
                                {clock(place.opens_at, p.rules)} –{" "}
                                {clock(place.closes_at, p.rules)} ·{" "}
                                {p.rules.timezone}
                            </span>
                            {hasBranchPhone(place.phone) && (
                                <>
                                    {" "}
                                    ·{" "}
                                    <a href={"tel:" + place.phone}>
                                        {place.phone}
                                    </a>
                                </>
                            )}
                        </div>
                    </div>
                    {!desk && !moving && (
                        <small className="muted">
                            Book up to {p.rules.horizon_days}{" "}
                            {p.rules.horizon_days === 1 ? "day" : "days"} ahead
                            {p.rules.lead_minutes > 0 &&
                                ` with ${p.rules.lead_minutes} ${p.rules.lead_minutes === 1 ? "minute’s" : "minutes’"} notice`}
                            . You can have up to {p.rules.max_requests} upcoming
                            measurement{" "}
                            {p.rules.max_requests === 1 ? "visit" : "visits"}.{" "}
                            {p.rules.change_notice_minutes > 0
                                ? `Change or cancel at least ${p.rules.change_notice_minutes} ${p.rules.change_notice_minutes === 1 ? "minute" : "minutes"} before your visit.`
                                : "Change or cancel before your visit starts."}{" "}
                            Call ahead for walk-ins.
                        </small>
                    )}
                    {desk && (
                        <label>
                            Staff member
                            <select
                                value={staff}
                                onChange={(e) => {
                                    setStaff(e.target.value);
                                    choose("");
                                    pick("");
                                }}
                            >
                                <option value="">First available</option>
                                {team.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {desk && !moving && can("appointments.check_in") && (
                        <label className="visits-check">
                            <input
                                type="checkbox"
                                checked={walk}
                                onChange={(e) => {
                                    setWalk(e.target.checked);
                                    setError("");
                                }}
                            />
                            Walk-in now · check in immediately
                        </label>
                    )}
                    {walk ? (
                        <p>
                            Confirm that the wearer is here. This uses the
                            current time and checks branch hours, staff
                            availability and existing bookings.
                        </p>
                    ) : (
                        <>
                            <div className="between">
                                <button
                                    className="visits-arrow"
                                    type="button"
                                    disabled={!offset || loading || saving}
                                    onClick={() => navigate(offset - 1)}
                                    aria-label="Previous week"
                                >
                                    <ChevronLeft size={17} />
                                </button>
                                <strong>
                                    {date && monthHeading(date.date, p.rules)}
                                </strong>
                                <button
                                    className="visits-arrow"
                                    type="button"
                                    disabled={
                                        offset >= p.rules.max_week ||
                                        loading ||
                                        saving
                                    }
                                    onClick={() => navigate(offset + 1)}
                                    aria-label="Next week"
                                >
                                    <ChevronRight size={17} />
                                </button>
                            </div>
                            <div
                                className="visits-days"
                                role="group"
                                aria-label="Choose a date"
                            >
                                {week.map((d) => (
                                    <button
                                        type="button"
                                        key={d.date}
                                        aria-current={
                                            d.date === p.today
                                                ? "date"
                                                : undefined
                                        }
                                        data-closed={d.closed}
                                        aria-label={
                                            when(d.date, p.rules) +
                                            (d.date === p.today
                                                ? " · Today"
                                                : "") +
                                            (d.date < p.today
                                                ? " · Past"
                                                : d.closed
                                                  ? " · Closed"
                                                  : !slots(d).length
                                                    ? " · No open times"
                                                    : " · " +
                                                      slots(d).length +
                                                      " available times")
                                        }
                                        title={
                                            d.closed
                                                ? "Branch closed"
                                                : slots(d).length
                                                  ? "Choose " +
                                                    when(d.date, p.rules)
                                                  : "No open times"
                                        }
                                        disabled={
                                            loading ||
                                            saving ||
                                            !slots(d).length
                                        }
                                        aria-pressed={
                                            d.date === date?.date &&
                                            slots(d).length > 0
                                        }
                                        onClick={() => {
                                            pick(d.date);
                                            choose("");
                                        }}
                                    >
                                        <span>
                                            {day(d.date).toLocaleDateString(
                                                "en-GB",
                                                {
                                                    weekday: "short",
                                                    timeZone: "UTC",
                                                },
                                            )}
                                        </span>
                                        <b>{+d.date.slice(-2)}</b>
                                    </button>
                                ))}
                            </div>
                            <small className="muted">
                                Underlined day · Today. Crossed out ·
                                Unavailable. Dashed edge · Closed.
                            </small>
                            {slots(date).length > 0 ? (
                                <>
                                    <div className="row">
                                        <Clock size={15} /> {"Available times"}{" "}
                                        · {p.rules.timezone}
                                    </div>
                                    <div
                                        className="visits-times"
                                        role="group"
                                        aria-label="Choose a time"
                                    >
                                        {slots(date).map((t) => (
                                            <button
                                                type="button"
                                                key={t.time}
                                                disabled={loading || saving}
                                                aria-pressed={hour === t.time}
                                                onClick={() => {
                                                    choose(t.time);
                                                    setError("");
                                                }}
                                            >
                                                {clock(t.time, p.rules)}
                                            </button>
                                        ))}
                                    </div>
                                </>
                            ) : (
                                <p className="muted">
                                    No slots this week. Try another week or
                                    contact the branch.
                                </p>
                            )}
                        </>
                    )}
                </div>
                <div className="stack">
                    {contact ? (
                        <div>
                            <span className="eyebrow">
                                {job
                                    ? "Fitting · " + job.number
                                    : "Existing visit"}
                            </span>
                            <h3>{contact}</h3>
                            {job?.due_date && (
                                <p>Promised by {when(job.due_date, p.rules)}</p>
                            )}
                            {moving && (
                                <p>
                                    Original time ·{" "}
                                    {when(moving.starts_at, moving.context)}
                                </p>
                            )}
                        </div>
                    ) : (
                        <>
                            <label>
                                {"Full name"}
                                <input
                                    name="name"
                                    required
                                    autoComplete="name"
                                    maxLength={120}
                                    defaultValue={desk ? "" : user?.name || ""}
                                />
                            </label>
                            <label>
                                {"Phone number"}
                                <input
                                    name="phone"
                                    type="tel"
                                    required
                                    maxLength={32}
                                    autoComplete="tel"
                                    placeholder={p.rules.phone_code}
                                    defaultValue={desk ? "" : user?.phone || ""}
                                />
                            </label>
                            <label>
                                {"Event date (optional)"}
                                <input
                                    type="date"
                                    name="event_date"
                                    min={walk ? p.today : date?.date || p.today}
                                />
                            </label>
                        </>
                    )}
                    <div className="visits-summary" aria-live="polite">
                        <div className="row">
                            <CalendarDays size={17} />
                            <strong>
                                {walk
                                    ? "Today · walk-in"
                                    : hour
                                      ? when(date.date, p.rules) +
                                        " · " +
                                        clock(hour, p.rules) +
                                        " " +
                                        p.rules.timezone
                                      : "Choose a time"}
                            </strong>
                        </div>
                        <p>
                            {kind === "measurement"
                                ? "We take your measurements in person. Bring any cloth or style references. The tailor will confirm pricing and a delivery date at your visit."
                                : "Bring your fitting slip. Your original deadline stays in place unless a new date is agreed."}
                        </p>
                        {!desk && (
                            <small>
                                {
                                    "No payment today. Please wait for confirmation from the branch."
                                }
                            </small>
                        )}
                    </div>
                    {error && (
                        <p className="error" role="alert">
                            {error}
                        </p>
                    )}
                    <button
                        className="btn"
                        disabled={
                            loading ||
                            saving ||
                            (!walk &&
                                (!hour ||
                                    !slots(date).some(
                                        (slot) => slot.time === hour,
                                    )))
                        }
                    >
                        {saving
                            ? "Saving…"
                            : moving
                              ? "Reschedule visit"
                              : desk
                                ? walk
                                    ? "Check in now"
                                    : "Save appointment"
                                : "Request appointment"}
                        <ArrowRight size={16} />
                    </button>
                    {(moving || job) && (
                        <Link
                            href={
                                job ? "/desk/tailoring/" + job.id : base(desk)
                            }
                        >
                            {job ? "Back to job" : "Back to appointments"}
                        </Link>
                    )}
                </div>
            </form>
        </details>
    );
}

function VisitRow({ v, desk, now }: { v: Visit; desk: boolean; now: number }) {
    const { can } = useShop();
    const [mode, setMode] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const pending = ["requested", "confirmed"].includes(v.status);
    const start = stamp(v.starts_at).getTime();
    const permit = (action: string) =>
        desk
            ? can("appointments." + action)
            : start > now + (v.context.change_notice_minutes ?? 0) * 60000;
    const baseUrl = base(desk);
    function change(action: string, reason = "") {
        if (busy) return;
        setBusy(true);
        setError("");
        router.post(
            baseUrl + "/" + v.id + "/action",
            { revision: v.revision, action, reason },
            {
                preserveScroll: true,
                onError: (err) => setError(Object.values(err).join(" ")),
                onSuccess: () => setMode(""),
                onFinish: () => setBusy(false),
            },
        );
    }
    return (
        <article aria-busy={busy} className="visits-record stack">
            <div className="between">
                <div>
                    <span className="eyebrow">
                        {v.kind} &nbsp; / &nbsp; #{v.id}
                    </span>
                    <h3>{desk ? v.name : v.branch_name}</h3>
                    <div className="row">
                        <CalendarDays size={15} />{" "}
                        {when(v.starts_at, v.context)} –{" "}
                        {time(v.ends_at, v.context)} {v.context.timezone}
                    </div>
                    {desk && (
                        <div className="row">
                            <Phone size={14} />
                            <a href={"tel:" + v.phone}>{v.phone}</a> ·{" "}
                            {v.staff || "Unassigned"}
                        </div>
                    )}
                    {v.event_date && (
                        <small>
                            Event date · {when(v.event_date, v.context)}
                        </small>
                    )}
                </div>
                <span className={"badge visits-state-" + v.status}>
                    {states[v.status] || v.status}
                </span>
            </div>
            {v.slips.length > 0 && (
                <div className="row">
                    {v.slips.map((slip, i) => (
                        <a
                            className="linky"
                            target="_blank"
                            rel="noreferrer"
                            key={slip.id}
                            href={"/documents/" + slip.id}
                        >
                            {i ? "Previous" : "Print"} {slip.kind} ·{" "}
                            {slip.number}
                        </a>
                    ))}
                </div>
            )}
            {v.status === "no_show" && desk && (
                <div className="row">
                    <CircleAlert size={16} />
                    {v.follow_up ||
                        "Follow up with this customer and review the deadline."}
                </div>
            )}
            <div className="row">
                {desk &&
                    v.status === "requested" &&
                    permit("confirm") &&
                    start > now && (
                        <button
                            disabled={busy}
                            className="btn sm"
                            onClick={() => change("confirm")}
                        >
                            <Check size={14} /> Confirm
                        </button>
                    )}
                {desk &&
                    v.status === "confirmed" &&
                    permit("check_in") &&
                    start - now <= v.context.early_minutes * 60000 &&
                    now < stamp(v.ends_at).getTime() && (
                        <button
                            disabled={busy}
                            className="btn sm"
                            onClick={() => change("check_in")}
                        >
                            Check in
                        </button>
                    )}
                {pending && permit("reschedule") && (
                    <Link
                        className="btn sm secondary"
                        href={baseUrl + "?move=" + v.id}
                    >
                        Reschedule
                    </Link>
                )}
                {pending && permit("cancel") && (
                    <button
                        className="btn sm secondary"
                        onClick={() => setMode("cancel")}
                    >
                        Cancel visit
                    </button>
                )}
                {desk &&
                    v.status === "confirmed" &&
                    permit("no_show") &&
                    now >= start + v.context.grace_minutes * 60000 && (
                        <button
                            className="btn sm secondary"
                            onClick={() => setMode("no_show")}
                        >
                            Mark missed
                        </button>
                    )}
                {desk &&
                    v.status === "no_show" &&
                    !v.follow_up &&
                    permit("no_show") && (
                        <button
                            className="btn sm"
                            onClick={() => setMode("follow_up")}
                        >
                            Log follow-up
                        </button>
                    )}
                {desk &&
                    v.kind === "measurement" &&
                    v.status === "checked_in" &&
                    !v.job_id &&
                    can("jobs.create") && (
                        <Link
                            className="btn sm"
                            href={"/desk/tailoring?appointment=" + v.id}
                        >
                            Open tailoring job <ArrowRight size={14} />
                        </Link>
                    )}
                {desk &&
                    v.kind === "measurement" &&
                    v.status === "checked_in" &&
                    !v.job_id &&
                    permit("check_in") && (
                        <button
                            className="btn sm secondary"
                            onClick={() => setMode("close")}
                        >
                            Finish without job
                        </button>
                    )}
                {desk &&
                    v.job_id &&
                    (can("jobs.view") || can("jobs.view_assigned")) && (
                        <Link
                            className="btn sm secondary"
                            href={"/desk/tailoring/" + v.job_id}
                        >
                            View job
                        </Link>
                    )}
                {desk &&
                    v.job_id &&
                    v.status === "no_show" &&
                    can("fittings.schedule") && (
                        <Link
                            className="btn sm secondary"
                            href={"/desk/appointments?job=" + v.job_id}
                        >
                            New fitting
                        </Link>
                    )}
            </div>
            {busy && <p role="status">Updating visit…</p>}
            {mode && (
                <form
                    className="stack"
                    onSubmit={(e) => {
                        e.preventDefault();
                        change(
                            mode,
                            String(
                                new FormData(e.currentTarget).get("reason") ||
                                    "",
                            ),
                        );
                    }}
                >
                    {mode === "cancel" && (
                        <p>
                            This will release the appointment at{" "}
                            {when(v.starts_at, v.context)}. A new booking will
                            depend on availability.
                        </p>
                    )}
                    <label>
                        {mode === "follow_up"
                            ? "Contact outcome and next steps"
                            : mode === "close"
                              ? "Why is this visit ending without an order?"
                              : mode === "cancel"
                                ? "Why are you cancelling?"
                                : "Confirm the customer did not attend"}
                        <input
                            name="reason"
                            required
                            maxLength={280}
                            autoFocus
                        />
                    </label>
                    <div className="row">
                        <button
                            className={
                                "btn sm " +
                                (mode === "follow_up" ? "" : "danger")
                            }
                            disabled={busy}
                        >
                            {mode === "follow_up" ? null : (
                                <CircleAlert size={16} aria-hidden />
                            )}
                            {mode === "cancel"
                                ? "Confirm cancellation"
                                : mode === "no_show"
                                  ? "Confirm missed visit"
                                  : mode === "close"
                                    ? "Finish without job"
                                    : "Save follow-up"}
                        </button>
                        <button
                            type="button"
                            className="btn secondary sm"
                            onClick={() => setMode("")}
                        >
                            Go back
                        </button>
                    </div>
                </form>
            )}
            {error && (
                <p className="error" role="alert">
                    {error}
                </p>
            )}
            {!!v.history.length && (
                <details>
                    <summary>Visit history</summary>
                    {v.history.map((h, index) => (
                        <p className="muted" key={index}>
                            {when(
                                h.created_at,
                                h.context.timezone ? h.context : v.context,
                            )}{" "}
                            · {words(h.event)} ·{" "}
                            {when(
                                h.starts_at,
                                h.context.timezone ? h.context : v.context,
                            )}
                            {h.reason && " · " + h.reason}
                        </p>
                    ))}
                </details>
            )}
        </article>
    );
}

function Closures({ roster, blocks, today, rules }: Props) {
    const [error, setError] = useState("");
    const [busy, wait] = useState(false);
    const [confirmAction, confirmation] = useConfirmation();
    return (
        <details className="panel visits-planner">
            <summary>Manage time off and branch closures</summary>
            {confirmation}
            <p className="muted">
                Move existing visits first. Time off blocks that staff member’s
                calendar at all branches. Use 00:00 – 23:59 for a full day.
            </p>
            <form
                className="stack"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (busy) return;
                    const form = e.currentTarget;
                    setError("");
                    wait(true);
                    router.post(
                        "/desk/appointments/block",
                        Object.fromEntries(new FormData(form)),
                        {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                            onFinish: () => wait(false),
                            onError: (err) =>
                                setError(Object.values(err).join(" ")),
                        },
                    );
                }}
            >
                <div className="grid2">
                    <label>
                        Scope
                        <select name="staff_id">
                            <option value="">Entire branch</option>
                            {roster.map((s) => (
                                <option value={s.id} key={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Date
                        <input name="date" type="date" min={today} required />
                    </label>
                    <label>
                        From
                        <input
                            name="from"
                            type="time"
                            required
                            defaultValue="00:00"
                        />
                    </label>
                    <label>
                        Until
                        <input
                            name="until"
                            type="time"
                            required
                            defaultValue="23:59"
                        />
                    </label>
                </div>
                <label>
                    Reason
                    <input name="reason" required maxLength={180} />
                </label>
                {error && (
                    <p className="error" role="alert">
                        {error}
                    </p>
                )}
                <div>
                    <button className="btn sm" disabled={busy}>
                        {busy ? "Updating calendar…" : "Block time"}
                    </button>
                </div>
            </form>
            {blocks.map((b) => (
                <div className="between visits-record" key={b.id}>
                    <div>
                        <b>{b.person || "Branch closed"}</b> ·{" "}
                        {when(b.starts_at, rules)} – {time(b.ends_at, rules)}
                        <br />
                        {b.reason}
                    </div>
                    <button
                        className="btn sm secondary"
                        disabled={busy}
                        onClick={async () => {
                            if (
                                !(await confirmAction({
                                    title: "Release blocked time?",
                                    message:
                                        (b.person || "Entire branch") +
                                        " · " +
                                        when(b.starts_at, rules) +
                                        " – " +
                                        time(b.ends_at, rules) +
                                        ". Eligible times may become available for bookings.",
                                    action: "Release time",
                                    danger: true,
                                }))
                            )
                                return;
                            wait(true);
                            router.post(
                                "/desk/appointments/block/" + b.id,
                                {},
                                {
                                    preserveScroll: true,
                                    onFinish: () => wait(false),
                                },
                            );
                        }}
                    >
                        Release
                    </button>
                </div>
            ))}
        </details>
    );
}

export default function Visits(p: Props) {
    const { can } = useShop();
    const [now, setNow] = useState(p.serverTime);
    useEffect(() => {
        const offset = p.serverTime - Date.now();
        let timer: number | undefined;
        function resume() {
            clearInterval(timer);
            if (document.hidden) return;
            const update = () => setNow(Date.now() + offset);
            update();
            timer = window.setInterval(update, 15000);
        }
        resume();
        document.addEventListener("visibilitychange", resume);
        return () => {
            clearInterval(timer);
            document.removeEventListener("visibilitychange", resume);
        };
    }, [p.serverTime]);
    const title = p.desk ? "Appointments" : "Book a measurement";
    const { visits, desk } = p;
    return (
        <div className="page stack visits">
            <Head title={title} />
            <div className="page-head">
                <div>
                    <span className="eyebrow">
                        {p.desk ? p.place?.name : "Made to measure"}
                    </span>
                    <h1>{title}</h1>
                </div>
                {p.desk && can("jobs.create") && (
                    <Link className="btn secondary" href="/desk/tailoring">
                        Tailoring ledger <ArrowRight size={15} />
                    </Link>
                )}
            </div>
            {(!desk ||
                can("appointments.create") ||
                p.moving ||
                (p.job && can("fittings.schedule"))) && (
                <Planner
                    key={[p.place?.id, p.moving?.id, p.job?.id].join(".")}
                    {...p}
                />
            )}
            {desk && can("calendar.manage") && <Closures {...p} />}
            <section
                className="panel"
                id="visit-register"
                style={{ scrollMarginTop: "5rem" }}
            >
                <div className="between">
                    <h2>
                        {desk ? "Visit register" : "Your visits"}{" "}
                        <small className="muted">{visits.total}</small>
                    </h2>
                    {(!desk || can("appointments.view")) && (
                        <form
                            className="row"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get(
                                    base(desk),
                                    Object.fromEntries(
                                        new FormData(e.currentTarget),
                                    ),
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            {desk && (
                                <label>
                                    Search
                                    <input
                                        type="search"
                                        name="q"
                                        maxLength={100}
                                        placeholder="Name, phone or job no."
                                        defaultValue={p.search}
                                    />
                                </label>
                            )}
                            <label>
                                Date
                                <input
                                    type="date"
                                    name="on"
                                    defaultValue={p.on}
                                />
                            </label>
                            <label>
                                Status
                                <select name="filter" defaultValue={p.filter}>
                                    <option value="">All visits</option>
                                    {Object.entries(states).map(
                                        ([id, name]) => (
                                            <option key={id} value={id}>
                                                {name}
                                            </option>
                                        ),
                                    )}
                                    {desk && (
                                        <option value="follow_up">
                                            Needs follow-up
                                        </option>
                                    )}
                                </select>
                            </label>
                            <button className="btn sm secondary">Filter</button>
                            {(p.on || p.filter || p.search) && (
                                <Link href={base(desk)}>Clear</Link>
                            )}
                        </form>
                    )}
                </div>
                {!visits.total && (
                    <p className="muted">No appointments to display.</p>
                )}
                {visits.data.map((v) => (
                    <VisitRow
                        key={v.id + "-" + v.revision}
                        v={v}
                        desk={desk}
                        now={now}
                    />
                ))}
                <div className="between">
                    {visits.prev_page_url && (
                        <Link href={visits.prev_page_url}>
                            ← Previous visits
                        </Link>
                    )}
                    {visits.next_page_url && (
                        <Link href={visits.next_page_url}>More visits →</Link>
                    )}
                </div>
            </section>
        </div>
    );
}
