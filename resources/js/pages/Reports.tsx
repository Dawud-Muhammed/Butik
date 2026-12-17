import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowLeft,
    ArrowRight,
    CalendarDays,
    Download,
    Printer,
    FileSearch,
    Filter,
    RotateCcw,
    Search,
    ShieldCheck,
} from "lucide-react";
import { useState, type FormEvent } from "react";
import { money, localDate, region } from "../shared";
import "./reports.css";

type Cell = string | number | null;
type Filters = {
    scope: string;
    from: string;
    to: string;
    q: string;
    value: string;
};
type Column = {
    key: string;
    label: string;
    type: "datetime" | "money" | "text" | "status";
};
type ReportPage = {
    catalogue: Record<string, { group: string; title: string }>;
    name: string;
    dateLabel: string | null;
    description: string;
    columns: Column[];
    locations: { value: string; label: string }[];
    filters: Filters;
    records: Record<string, Cell>[];
    canExport: boolean;
    pageInfo: {
        page: number;
        last: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    today: string;
    metrics: {
        label: string;
        type: "money" | "number" | "rate";
        value: Cell;
        currency?: string;
        precision?: number;
    }[];
    facet: string | null;
    options: string[];
};

function amount(value: string | number, currency?: Cell, precision?: Cell) {
    return money(
        value,
        currency && currency !== region().currency
            ? {
                  ...region(),
                  currency,
                  symbol: currency,
                  placement: "after",
                  precision: Number(precision),
              }
            : region(),
    );
}
function formatMetric(
    value: Cell,
    type: string,
    currency?: string,
    precision?: number,
) {
    if (value === null) return "—";
    if (type === "money") return amount(value, currency, precision);
    return (
        Number(value).toLocaleString("en-US", { maximumFractionDigits: 3 }) +
        (type === "rate" ? "%" : "")
    );
}

function humanize(value: string) {
    return value.replaceAll("_", " ").replace(/^\w/, (c) => c.toUpperCase());
}

function Changes({ text }: { text: string }) {
    const changes = Object.entries(JSON.parse(text) as Record<string, unknown>);
    return (
        <details className="rp-details">
            <summary>
                {changes.length === 1
                    ? humanize(changes[0][0])
                    : changes.length + " fields"}
            </summary>
            <dl>
                {changes.map(([k, v]) => (
                    <div key={k}>
                        <dt>{humanize(k)}</dt>
                        <dd>
                            {v === null
                                ? "—"
                                : typeof v === "object"
                                  ? JSON.stringify(v)
                                  : String(v)}
                        </dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}

function Value({
    column,
    record,
}: {
    column: Column;
    record: Record<string, Cell>;
}) {
    const value = record[column.key];
    if (value === null || value === "") return <span className="muted">—</span>;
    if (column.key === "details") return <Changes text={String(value)} />;
    if (column.type === "money")
        return (
            <span className="money">
                {amount(value, record.currency, record.precision)}
            </span>
        );
    if (column.type === "datetime") {
        const utc = String(record[column.key + "_utc"]);
        return (
            <time dateTime={utc.replace(" ", "T") + "Z"}>
                {localDate(utc, { ...region(), timezone: record.timezone })}
            </time>
        );
    }
    if (column.key.endsWith("_date"))
        return <time dateTime={String(value)}>{localDate(String(value))}</time>;
    if (column.type === "status" || column.key === "timeliness") {
        return (
            <span className="badge" data-state={value}>
                {humanize(String(value))}
            </span>
        );
    }
    if (
        [
            "channel",
            "method",
            "kind",
            "category",
            "operation",
            "subject",
        ].includes(column.key)
    )
        return humanize(String(value));
    return <>{value}</>;
}

function datesFor(period: string, today: string) {
    const start = new Date(today + "T00:00:00Z");
    if (period === "month") start.setUTCDate(1);
    if (period === "30") start.setUTCDate(start.getUTCDate() - 29);
    return {
        from: period === "all" ? "" : start.toISOString().slice(0, 10),
        to: period === "all" ? "" : today,
    };
}

export default function Reports({
    name,
    catalogue,
    dateLabel,
    description,
    columns,
    locations,
    filters,
    records,
    canExport,
    pageInfo,
    today,
    metrics,
    facet,
    options,
}: ReportPage) {
    const isAudit = name === "audit";
    const path = isAudit ? "/desk/audit" : "/desk/reports";
    const { group, title } = catalogue[name];
    const [draft, setDraft] = useState(filters);
    const [pending, setPending] = useState(false);
    const [requested, setRequested] = useState(false);
    const groups = Array.from(
        new Set(Object.values(catalogue).map((x) => x.group)),
    );
    const location = locations.find((x) => x.value === filters.scope)?.label;
    const facetLabel = columns.find((c) => c.key === facet)?.label;
    const dirty = Object.keys(filters).some(
        (k) => draft[k as keyof Filters] !== filters[k as keyof Filters],
    );
    function href(values: Filters, page = 1, csv = false) {
        const params = new URLSearchParams({ report: name, ...values });
        if (page > 1) params.set("page", String(page));
        return path + (csv ? ".csv?" : "?") + params.toString();
    }
    function apply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (pending) return;
        setPending(true);
        router.visit(href(draft), {
            preserveScroll: true,
            onFinish: () => setPending(false),
        });
    }
    function reportLink(id: string) {
        const params = new URLSearchParams({ report: id });
        if (dateLabel) {
            params.set("from", filters.from);
            params.set("to", filters.to);
        }
        // Other sections may have a narrower scope. The server re-evaluates grants each time.
        if (filters.scope === "all") params.set("scope", "all");
        return path + "?" + params.toString();
    }
    const { page, last, total, from, to } = pageInfo;
    return (
        <div className="page stack rp-page">
            <Head title={title} />
            <header className="page-head">
                <div>
                    <div className="eyebrow">
                        {isAudit
                            ? "Access & accountability"
                            : "Business reports"}{" "}
                        / {location}
                    </div>
                    <h1>{title}</h1>
                    <p className="muted">{description}</p>
                </div>
                <div className="row">
                    <button
                        className="btn secondary"
                        type="button"
                        onClick={() => window.print()}
                    >
                        <Printer size={17} /> Print page
                    </button>
                    {canExport && (
                        <a
                            onClick={() => {
                                if (!dirty) setRequested(true);
                            }}
                            href={dirty ? undefined : href(filters, 1, true)}
                            aria-disabled={dirty}
                            className="btn rp-export"
                            title={
                                dirty
                                    ? "Apply the changed filters first"
                                    : "Download all matching rows"
                            }
                        >
                            <Download size={17} />
                            Export CSV
                        </a>
                    )}
                </div>
                {requested && (
                    <small role="status" className="muted">
                        CSV requested. Check your browser’s downloads for
                        progress.
                    </small>
                )}
            </header>
            <p className="rp-print">
                Page {page} of {last}.{" "}
                {filters.from && "From " + localDate(filters.from)}{" "}
                {filters.to && "through " + localDate(filters.to)} {filters.q}{" "}
                {filters.value}
            </p>

            {!isAudit && (
                <nav className="rp-navigation" aria-label="Reports">
                    <div className="rp-groups">
                        {groups.map((g) => {
                            const id = Object.keys(catalogue).find(
                                (k) => catalogue[k].group === g,
                            )!;
                            return (
                                <Link
                                    key={g}
                                    href={
                                        g === group
                                            ? href(filters)
                                            : reportLink(id)
                                    }
                                    aria-current={
                                        g === group ? "true" : undefined
                                    }
                                >
                                    {g}
                                </Link>
                            );
                        })}
                    </div>
                    <div className="rp-links">
                        {Object.entries(catalogue)
                            .filter(([, item]) => item.group === group)
                            .map(([id, item]) => (
                                <Link
                                    key={id}
                                    href={reportLink(id)}
                                    aria-current={
                                        id === name ? "page" : undefined
                                    }
                                >
                                    {item.title}
                                </Link>
                            ))}
                    </div>
                </nav>
            )}

            <section aria-label="Summary" className="rp-summary">
                {metrics.map(({ label, type, value, currency, precision }) => (
                    <div key={label}>
                        <span>{label}</span>
                        <strong>
                            {formatMetric(value, type, currency, precision)}
                        </strong>
                    </div>
                ))}
            </section>

            <form onSubmit={apply} className="panel stack rp-filters">
                <div className="between rp-row">
                    <div className="row rp-context">
                        {dateLabel ? (
                            <CalendarDays size={16} />
                        ) : (
                            <Filter size={16} />
                        )}
                        {dateLabel
                            ? dateLabel + " date · Branch local time"
                            : "Current balances · " + today}
                    </div>
                    {dateLabel && (
                        <div
                            className="rp-presets"
                            role="group"
                            aria-label="Date shortcuts"
                        >
                            {[
                                ["today", "Today"],
                                ["month", "This month"],
                                ["30", "Last 30 days"],
                                ["all", "All dates"],
                            ].map(([key, label]) => {
                                const range = datesFor(key, today);
                                return (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-pressed={
                                            draft.from === range.from &&
                                            draft.to === range.to
                                        }
                                        onClick={() =>
                                            setDraft({ ...draft, ...range })
                                        }
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>
                    )}
                </div>
                <div className="rp-fields">
                    {locations.length > 1 && (
                        <label>
                            Branch
                            <select
                                value={draft.scope}
                                onChange={(e) =>
                                    setDraft({
                                        ...draft,
                                        scope: e.target.value,
                                    })
                                }
                            >
                                {locations.map((x) => (
                                    <option key={x.value} value={x.value}>
                                        {x.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {dateLabel && (
                        <>
                            <label>
                                From
                                <input
                                    type="date"
                                    min="1900-01-01"
                                    max={draft.to || "9999-12-30"}
                                    value={draft.from}
                                    onChange={(e) =>
                                        setDraft({
                                            ...draft,
                                            from: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label>
                                Through
                                <input
                                    type="date"
                                    min={draft.from || "1900-01-01"}
                                    max="9999-12-30"
                                    value={draft.to}
                                    onChange={(e) =>
                                        setDraft({
                                            ...draft,
                                            to: e.target.value,
                                        })
                                    }
                                />
                            </label>
                        </>
                    )}
                    {facet && (
                        <label>
                            {facetLabel}
                            <select
                                value={draft.value}
                                onChange={(e) =>
                                    setDraft({
                                        ...draft,
                                        value: e.target.value,
                                    })
                                }
                            >
                                <option value="">All</option>
                                {Array.from(
                                    new Set([...options, filters.value]),
                                )
                                    .filter(Boolean)
                                    .map((x) => (
                                        <option key={x} value={x}>
                                            {humanize(x)}
                                        </option>
                                    ))}
                            </select>
                        </label>
                    )}
                    <label className="rp-search">
                        Search
                        <div>
                            <Search size={16} aria-hidden="true" />
                            <input
                                type="search"
                                maxLength={100}
                                placeholder="Search records"
                                value={draft.q}
                                onChange={(e) =>
                                    setDraft({ ...draft, q: e.target.value })
                                }
                            />
                        </div>
                    </label>
                    <div className="row rp-actions">
                        <button
                            type="submit"
                            className="btn"
                            disabled={pending}
                        >
                            {pending ? "Loading…" : "Apply"}
                        </button>
                        <Link
                            className="btn secondary"
                            href={path + "?report=" + name}
                            preserveScroll
                            aria-label="Reset filters"
                            title="Reset filters"
                        >
                            <RotateCcw size={16} />
                        </Link>
                    </div>
                </div>
                {dirty && (
                    <small role="status">
                        Apply your changes to refresh the summary and records
                        {canExport ? " before exporting" : ""}.
                    </small>
                )}
            </form>

            <section
                aria-busy={pending}
                className="panel rp-results"
                aria-label={title + " results"}
            >
                <div className="between rp-row rp-table-head">
                    <strong role="status">
                        {total.toLocaleString()}{" "}
                        {total === 1 ? "record" : "records"}
                    </strong>
                    <small className="muted">
                        {isAudit ? (
                            <>
                                <ShieldCheck size={15} /> Read-only history
                            </>
                        ) : (
                            "Branch local time"
                        )}
                    </small>
                </div>
                {records.length ? (
                    <div
                        className="table-wrap"
                        tabIndex={0}
                        aria-label={title}
                        role="region"
                    >
                        <table>
                            <thead>
                                <tr>
                                    {columns.map((c) => (
                                        <th
                                            key={c.key}
                                            scope="col"
                                            className={"rp-" + c.type}
                                        >
                                            {c.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {records.map((r, i) => (
                                    <tr
                                        key={
                                            name +
                                            "-" +
                                            page +
                                            "-" +
                                            String(r.id ?? i)
                                        }
                                    >
                                        {columns.map((c) => (
                                            <td
                                                key={c.key}
                                                className={"rp-" + c.type}
                                            >
                                                <Value column={c} record={r} />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="rp-empty">
                        <FileSearch size={28} strokeWidth={1.4} />
                        <h3>
                            {total
                                ? "This page is empty"
                                : "No records match these filters"}
                        </h3>
                        <p className="muted">
                            {total
                                ? "Open the latest results to continue."
                                : dateLabel
                                  ? "Try a wider date range or clear your search."
                                  : "New matching records will appear here."}
                        </p>
                        {(total > 0 ||
                            dateLabel ||
                            filters.q ||
                            filters.value) && (
                            <Link
                                href={href(
                                    total
                                        ? filters
                                        : {
                                              ...filters,
                                              from: "",
                                              to: "",
                                              value: "",
                                              q: "",
                                          },
                                )}
                                className="btn secondary sm"
                                preserveScroll
                            >
                                {total ? "First page" : "Show all records"}
                            </Link>
                        )}
                    </div>
                )}
                {last > 1 && (
                    <nav
                        className="between rp-row rp-pagination"
                        aria-label="Pagination"
                    >
                        <span>
                            {from}–{to} of {total.toLocaleString()}
                        </span>
                        <div className="row">
                            {page > 1 && (
                                <Link
                                    preserveScroll
                                    href={href(filters, page - 1)}
                                    className="btn secondary sm"
                                    aria-label="Previous page"
                                >
                                    <ArrowLeft size={16} />
                                </Link>
                            )}
                            <span>
                                Page {page} of {last}
                            </span>
                            {page < last && (
                                <Link
                                    preserveScroll
                                    href={href(filters, page + 1)}
                                    className="btn secondary sm"
                                    aria-label="Next page"
                                >
                                    <ArrowRight size={16} />
                                </Link>
                            )}
                        </div>
                    </nav>
                )}
            </section>
        </div>
    );
}
