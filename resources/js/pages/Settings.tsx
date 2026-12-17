import TestEmail from "../TestEmail";
import { useConfirmation, UploadProgress } from "../SharedControls";
import { Head, Link, router } from "@inertiajs/react";
import { useEffect, useState, type FormEvent } from "react";
import { Check, History, Search, Save, ArrowUpRight } from "lucide-react";
import { localDate, money, useShop } from "../shared";
import {
    Controls,
    DiscoveryPreview,
    ErrorText,
    Presets,
    Preview,
    Zones,
    useProtection,
    type EditorProps,
    type Values,
} from "../SettingsEditor";

type Cutover = {
    blocked: string[];
    prices: Record<
        string,
        { label: string; current: number; replacement: number }
    >;
    fingerprint: string;
};
type Version = {
    id: number;
    data: Values;
    changes: Record<string, { before: any; after: any }>;
    published_at: string | null;
    created_at: string;
    author: string;
    publisher: string;
    reason: string;
    cutover: Cutover | null;
};
type Props = EditorProps & {
    scope: number | null;
    business: Values;
    current: Values;
    versions: Version[];
    revision: string;
    plan: Cutover | null;
    branchFields: string[];
    financeFields: string[];
    publishedKeys: string[];
};
const destinations: Record<string, string[][]> = {
    Products: [
        ["Products, imagery and variants", "products", "catalog.view"],
        ["Stock by branch", "stock", "stock.view"],
    ],
    Appointments: [
        ["Hours, services and pickup", "branches", "branches.view"],
        ["Closures and rescheduling", "appointments", "appointments.view"],
    ],
    Tailoring: [
        ["Measurement templates and capacity", "tailoring", "jobs.view"],
    ],
    Finance: [
        [
            "Payment methods, QR codes and accounts",
            "payments",
            "payment_accounts.manage",
        ],
        ["Cash shifts", "shifts", "shifts.open"],
    ],
    Appearance: [
        ["Model photography and pairings", "products", "catalog.view"],
    ],
    Security: [
        ["Staff access", "team", "staff.view"],
        ["Roles and grants", "roles", "roles.view"],
        ["Audit history", "audit", "audit.view_branch"],
    ],
    Discovery: [["SEO & Discoverability", "discovery", "seo.manage"]],
};
function describe(value: any) {
    if (typeof value === "boolean") return value ? "Yes" : "No";
    if (Array.isArray(value)) return value.join(", ") || "None";
    return value === null ? "Inherited" : String(value) || "Empty";
}

export default function Settings({
    scope,
    business,
    current,
    versions,
    revision,
    plan,
    branchFields,
    financeFields,
    publishedKeys,
    sections,
    presets,
    timezones,
}: Props) {
    const { can, branch, errors } = useShop();
    const [ask, confirmation] = useConfirmation();
    const [progress, track] = useState<number | null>(null);
    const [focusField, focus] = useState("");
    useEffect(() => {
        if (!focusField) return;
        document.getElementById("field-" + focusField)?.focus();
        focus("");
    }, [focusField]);
    const [busy, setBusy] = useState(false),
        [dirty, setDirty] = useState(false);
    const [draft, select] = useState<Version | null>(null);
    const [patch, setPatch] = useState<Values>(current),
        [inherit, setInherit] = useState<string[]>([]);
    const [reason, setReason] = useState(""),
        [prices, setPrices] = useState<Values>({});
    const [section, setSection] = useState("Identity"),
        [query, search] = useState("");
    const values = { ...business, ...patch };
    const all = Object.assign({}, ...Object.values(sections));
    const matches = (key: string, section: string) =>
        (!scope || branchFields.includes(key)) &&
        (!query
            ? true
            : (section + " " + all[key].label + " " + all[key].help + " " + key)
                  .toLowerCase()
                  .includes(query.toLowerCase().trim()));
    const tabs = Object.keys(sections).filter(
        (s) =>
            Object.keys(sections[s]).some((key) => matches(key, s)) ||
            (query &&
                destinations[s]?.some(([title]) =>
                    title.toLowerCase().includes(query.toLowerCase()),
                )),
    );
    const selected = tabs.includes(section) ? section : tabs[0];
    useProtection(dirty && !busy);

    async function load(version: Version | null, force = false) {
        if (
            dirty &&
            !force &&
            !(await ask({
                title: "Discard these edits?",
                message:
                    "The selected revision will replace your unsaved changes.",
                action: "Discard edits",
                danger: true,
            }))
        )
            return;
        setPatch(version?.data ?? current);
        select(version);
        setDirty(false);
        setReason(version?.published_at ? "" : (version?.reason ?? ""));
        setPrices(
            Object.fromEntries(
                Object.entries(version?.cutover?.prices ?? {}).map(([k, v]) => [
                    k,
                    v.replacement,
                ]),
            ),
        );
        setInherit([]);
        search("");
        setSection("Identity");
        document.querySelector(".business-editor")?.scrollIntoView();
    }
    function update(changes: Values) {
        setDirty(true);
        setPatch({ ...patch, ...changes });
        setInherit(inherit.filter((k) => !(k in changes)));
    }
    function reset(key: string) {
        setDirty(true);
        const copy = { ...patch };
        delete copy[key];
        setPatch(copy);
        setInherit([...inherit, key]);
    }
    function origin(key: string) {
        return scope
            ? key in patch
                ? "Branch override"
                : "Inherited from business"
            : publishedKeys.includes(key)
              ? "Business"
              : "System default";
    }
    function save(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        const data: Values = {
            ...patch,
            revision,
            reason,
            prices,
            inherit,
            branch_id: scope,
            source: draft?.id,
            fingerprint: plan?.fingerprint,
        };
        if (Array.isArray(data.holidays))
            data.holidays = data.holidays.join("\n");
        router.post("/desk/settings", data, {
            preserveScroll: true,
            onProgress: (p) => track(p?.percentage ?? null),
            onFinish: () => {
                setBusy(false);
                track(null);
            },
            onSuccess: (page) =>
                load((page.props.versions as Version[])[0] ?? null, true),
            onError: (err) => {
                const invalid = Object.keys(err)[0]
                    ?.split(".")[0]
                    ?.replace(/_upload$/, "");
                const target = Object.keys(sections).find(
                    (k) => invalid in sections[k],
                );
                if (target) {
                    search("");
                    setSection(target);
                    focus(invalid);
                }
            },
        });
    }
    async function publish(v: Version) {
        const action = v.published_at ? "Restore" : "Publish";
        if (
            busy ||
            dirty ||
            !(await ask({
                title: action + " revision #" + v.id + "?",
                action: action + " revision",
                message:
                    "This updates the live settings for " +
                    (scope ? branch?.name : "the business") +
                    ". Review the listed changes before continuing.",
            }))
        )
            return;
        setBusy(true);
        router.post(
            "/desk/settings/" + v.id + "/publish",
            { revision, branch_id: scope },
            { preserveState: false, onFinish: () => setBusy(false) },
        );
    }
    const readOnly = !can("business.edit") || !!draft?.published_at;
    const locked = (key: string) =>
        readOnly ||
        (financeFields.includes(key) && !can("business.finance")) ||
        (key === "policies" && !can("policies.edit")) ||
        (key === "require_staff_otp" && !can("business.security")) ||
        (key === "currency" && !plan);
    const changes = (v: Version) => (
        <ul className="change-list">
            {Object.entries(v.changes).map(([key, entry]) => (
                <li key={key}>
                    <strong>{all[key]?.label ?? key}</strong>
                    <del>{describe(entry.before)}</del>
                    <span>{describe(entry.after)}</span>
                </li>
            ))}
            {v.cutover &&
                Object.entries(v.cutover.prices).map(([key, v]) => (
                    <li key={key}>
                        <strong>{v.label}</strong>
                        <del>{v.current}</del>
                        {v.replacement} minor units
                    </li>
                ))}
        </ul>
    );
    const action = (v: Version) =>
        can("business.publish") &&
        (!v.published_at || can("business.restore")) && (
            <button
                type="button"
                disabled={busy || dirty}
                className="btn sm"
                onClick={() => publish(v)}
            >
                <Check size={16} />
                {v.published_at ? "Restore" : "Publish"} #{v.id}
            </button>
        );
    return (
        <div className="page stack business-editor">
            <Head title="Business settings" />
            {confirmation}
            <Zones timezones={timezones} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        {scope ? branch?.name : "All branches"}
                    </div>
                    <h1>Business settings</h1>
                </div>
                {can("business.override") && (
                    <Link
                        className="btn secondary"
                        href={
                            scope
                                ? "/desk/settings"
                                : "/desk/settings?branch_id=" + branch?.id
                        }
                    >
                        {scope
                            ? "Business defaults"
                            : branch?.name + " overrides"}
                    </Link>
                )}
            </div>
            <TestEmail />
            <div className="settings-tools">
                <label>
                    <span>
                        <Search size={15} /> Find a setting
                    </span>
                    <input
                        type="search"
                        value={query}
                        onChange={(e) => search(e.target.value)}
                        placeholder="Try logo, tax, reminder or time zone"
                    />
                </label>
                <div className="row">
                    <a href="#history" className="btn secondary sm">
                        <History size={16} />
                        History
                    </a>
                    <button
                        type="button"
                        className="btn secondary sm"
                        onClick={() => load(null)}
                    >
                        Reload published
                    </button>
                </div>
            </div>
            <div
                className="setting-nav"
                role="group"
                aria-label="Settings sections"
            >
                {tabs.map((s) => (
                    <button
                        type="button"
                        key={s}
                        aria-pressed={selected === s}
                        onClick={() => setSection(s)}
                    >
                        {s}
                    </button>
                ))}
            </div>
            <ErrorText name="revision" />
            <ErrorText name="source" />
            {errors.holidays && (
                <Link className="linky" href="/desk/appointments">
                    Review affected appointments
                </Link>
            )}
            {draft && (
                <section className="panel stack">
                    <div className="between">
                        <div>
                            <div className="eyebrow">
                                {draft.published_at
                                    ? "Published revision"
                                    : "Review draft"}{" "}
                                #{draft.id}
                            </div>
                            <h2>{draft.reason}</h2>
                        </div>
                        {action(draft)}
                    </div>
                    {draft.published_at && (
                        <p className="muted">
                            Restoring creates a new revision. Currency, payment
                            access, security, domain, promotions and sender
                            settings stay current.
                        </p>
                    )}
                    <details open>
                        <summary>Changes</summary>
                        {changes(draft)}
                    </details>
                </section>
            )}
            <div className="setting-grid">
                <form className="stack" onSubmit={save}>
                    {!selected ? (
                        <p className="panel">
                            No matching settings. Try another term.
                        </p>
                    ) : (
                        <section className="panel stack" key={selected}>
                            <div className="between">
                                <h2>{selected}</h2>
                                <small className="muted">
                                    {dirty
                                        ? "Unsaved changes"
                                        : draft
                                          ? "Revision #" + draft.id
                                          : "Published values"}
                                </small>
                            </div>
                            {selected === "Region" &&
                                !scope &&
                                !locked("currency") && (
                                    <Presets
                                        presets={presets}
                                        update={update}
                                    />
                                )}
                            <Controls
                                fields={Object.fromEntries(
                                    Object.entries(sections[selected]).filter(
                                        ([k]) => matches(k, selected),
                                    ),
                                )}
                                values={values}
                                update={update}
                                inherited={origin}
                                locked={locked}
                                reset={scope ? reset : undefined}
                            />
                            {selected === "Discovery" && (
                                <DiscoveryPreview values={values} />
                            )}
                            {destinations[selected]
                                ?.filter(([, , permission]) => can(permission))
                                .map(([name, url]) => (
                                    <Link
                                        key={url}
                                        className="linky"
                                        href={"/desk/" + url}
                                    >
                                        {name} <ArrowUpRight size={15} />
                                    </Link>
                                ))}
                        </section>
                    )}
                    {values.currency !== business.currency &&
                        plan &&
                        !draft?.published_at && (
                            <section className="panel stack">
                                <div>
                                    <div className="eyebrow">
                                        Currency review
                                    </div>
                                    <h2>
                                        {business.currency} → {values.currency}
                                    </h2>
                                </div>
                                {plan.blocked.map((reason) => (
                                    <p key={reason} className="field-error">
                                        {reason}
                                    </p>
                                ))}
                                <p>
                                    Enter each replacement in {values.currency}{" "}
                                    minor units. No conversion is applied to
                                    historical documents.
                                </p>
                                {Object.entries(plan.prices).map(
                                    ([key, item]) => (
                                        <label key={key}>
                                            {item.label} ·{" "}
                                            {money(item.current, business)}
                                            <input
                                                type="number"
                                                required
                                                min={
                                                    key.startsWith("price_")
                                                        ? 1
                                                        : 0
                                                }
                                                value={prices[key] ?? ""}
                                                onChange={(e) => {
                                                    setPrices({
                                                        ...prices,
                                                        [key]: e.target.value,
                                                    });
                                                    setDirty(true);
                                                }}
                                            />
                                        </label>
                                    ),
                                )}
                            </section>
                        )}
                    {!readOnly && (
                        <section className="panel stack save-panel">
                            <label>
                                Reason for this change
                                <input
                                    name="reason"
                                    value={reason}
                                    maxLength={240}
                                    onChange={(e) => {
                                        setReason(e.target.value);
                                        setDirty(true);
                                    }}
                                    placeholder="Describe what changed"
                                />
                            </label>
                            <ErrorText name="reason" />
                            {progress != null && (
                                <UploadProgress progress={progress} />
                            )}
                            <button
                                type="submit"
                                aria-busy={busy}
                                className="btn"
                                disabled={
                                    busy ||
                                    (!draft?.published_at &&
                                        values.currency !== business.currency &&
                                        !!plan?.blocked.length)
                                }
                            >
                                <Save size={17} />
                                {busy ? "Saving…" : "Save draft"}
                            </button>
                            <small className="muted">
                                Saving creates a private revision. Review the
                                changes before publishing.
                            </small>
                        </section>
                    )}
                </form>
                <aside className="preview-column stack">
                    {can("brand.preview") && <Preview values={values} />}
                </aside>
            </div>
            <section className="panel stack" id="history">
                <h2 className="row">
                    <History size={19} /> Revision history
                </h2>
                {!versions.length && (
                    <p>
                        {can("business.history")
                            ? "Save a draft to start the history."
                            : "History access is restricted."}
                    </p>
                )}
                {versions.map((v) => (
                    <details className="version" key={v.id}>
                        <summary>
                            #{v.id} · {v.reason} ·{" "}
                            {v.published_at ? "Published" : "Draft"}
                            <small>
                                {v.author} · {localDate(v.created_at)} ·{" "}
                                {scope ? branch?.name : "Business"}{" "}
                                {v.published_at &&
                                    "· Published by " +
                                        v.publisher +
                                        " " +
                                        localDate(v.published_at)}
                            </small>
                        </summary>
                        <div className="stack">
                            {changes(v)}
                            <div className="row">
                                <button
                                    className="btn secondary sm"
                                    onClick={() => load(v)}
                                >
                                    Review #{v.id}
                                </button>
                                {action(v)}
                            </div>
                        </div>
                    </details>
                ))}
            </section>
        </div>
    );
}
