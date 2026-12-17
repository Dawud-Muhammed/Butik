import { useConfirmation } from "../SharedControls";
import { Link, router } from "@inertiajs/react";
import { MailPlus, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { useShop, localDate, region } from "../shared";
import "../../css/identity.css";

type Grants = Record<string, number[]>;
type Member = {
    id: number;
    name: string;
    email: string;
    phone: string;
    active: boolean;
    editable: boolean;
    grants: Grants;
};
type Role = {
    id: number;
    name: string;
    description: string;
    keys: string[];
    assignable: boolean;
};
type TeamProps = {
    staff: Member[];
    jobs: {
        id: number;
        number: string;
        revision: number;
        measurer_id: number | null;
        staff_id: number | null;
        inspector_id: number | null;
    }[];
    measurers: { id: number; name: string }[];
    visits: { id: number; starts_at: string; staff_id: number | null }[];
    roles: Role[];
    teamBranches: { id: number; name: string }[];
    wide: boolean;
    invites: { id: number; name: string; email: string; expires_at: string }[];
};
const blank = { name: "", email: "", phone: "" };
export default function Team({
    staff,
    roles,
    teamBranches: branches,
    invites,
    jobs,
    measurers,
    visits,
    wide,
}: TeamProps) {
    const { can, user, branch } = useShop();
    const names = new Map(
        staff.map((m) => [m.id, m.name + (m.active ? "" : " (suspended)")]),
    );
    const nameFor = (id: number | null) =>
        !id
            ? "Unassigned"
            : (names.get(id) ??
              measurers.find((m) => m.id === id)?.name ??
              "Staff #" + id);
    const [query, search] = useState("");
    const [member, edit] = useState<Member | "invite" | null>(null);
    const [person, setPerson] = useState(blank);
    const [grants, setGrants] = useState<Grants>({});
    const [busy, setBusy] = useState(false);
    const [ask, confirmation] = useConfirmation();
    const filtered = staff.filter((s) =>
        [s.email, s.name, s.phone]
            .join(" ")
            .toLowerCase()
            .includes(query.trim().toLowerCase()),
    );
    function open(m: Member | "invite" | null) {
        setPerson(blank);
        setGrants(m && m !== "invite" ? { ...m.grants } : {});
        edit(m);
        window.scrollTo({ top: 0 });
    }
    function toggle(branch: number, role: number) {
        const next = { ...grants };
        const ids = next[branch] || [];
        next[branch] = ids.includes(role)
            ? ids.filter((i) => i !== role)
            : [...ids, role];
        if (!next[branch].length) delete next[branch];
        setGrants(next);
    }
    async function save() {
        if (!member || busy) return;
        if (
            member !== "invite" &&
            !Object.keys(grants).length &&
            !(await ask({
                title: "Remove access?",
                message:
                    "Remove " +
                    member.name +
                    "’s access to all branches shown here?",
                action: "Remove access",
                danger: true,
            }))
        )
            return;
        setBusy(true);
        router.post(
            member === "invite"
                ? "/desk/team/invite"
                : "/desk/team/" + member.id + "/access",
            member === "invite" ? { ...person, grants } : { grants },
            { onFinish: () => setBusy(false), onSuccess: () => open(null) },
        );
    }
    async function action(path: string, text: string, name: string) {
        const operation = path.split("/").pop()!;
        const labels: Record<string, string> = {
            suspend: "Suspend staff",
            reactivate: "Reactivate staff",
            revoke: "Sign out",
            resend: "Resend invitation",
            cancel: "Cancel invitation",
        };
        const label = labels[operation];
        if (
            busy ||
            !(await ask({
                title: label + "?",
                message: name + " · " + text,
                action: label,
                danger: !["resend", "reactivate"].includes(operation),
            }))
        )
            return;
        setBusy(true);
        router.post(
            "/desk/team/" + path,
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }
    return (
        <div className="page stack identity-form">
            {confirmation}
            <header className="page-head">
                <div>
                    <span className="eyebrow">
                        {wide ? "All branches" : "Current branch"}
                    </span>
                    <h1>Team</h1>
                </div>
                {!member && can("staff.invite") && (
                    <button className="btn" onClick={() => open("invite")}>
                        <MailPlus size={18} /> Invite staff
                    </button>
                )}
            </header>
            {member && (
                <form
                    className="panel stack"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save();
                    }}
                >
                    <div className="between">
                        <h2>
                            {member === "invite"
                                ? "New invitation"
                                : member.name}
                        </h2>
                        <button
                            type="button"
                            className="identity-action"
                            onClick={() => open(null)}
                        >
                            Cancel
                        </button>
                    </div>
                    {member === "invite" ? (
                        <>
                            <div className="grid3">
                                {(["name", "email", "phone"] as const).map(
                                    (k) => (
                                        <label key={k}>
                                            {
                                                {
                                                    name: "Full name",
                                                    email: "Work email",
                                                    phone: "Phone",
                                                }[k]
                                            }
                                            <input
                                                type={
                                                    k === "phone"
                                                        ? "tel"
                                                        : k === "email"
                                                          ? "email"
                                                          : "text"
                                                }
                                                required
                                                value={person[k]}
                                                onChange={(e) =>
                                                    setPerson({
                                                        ...person,
                                                        [k]: e.target.value,
                                                    })
                                                }
                                            />
                                        </label>
                                    ),
                                )}
                            </div>
                            <div className="identity-note">
                                We’ll email a single-use link to set a password.
                                It expires in 24 hours.
                            </div>
                        </>
                    ) : (
                        <div className="identity-note">
                            Changes end all current sessions. Remove every role
                            at a branch to revoke access there.
                        </div>
                    )}
                    {branches.map((b) => {
                        const chosen = roles.filter((r) =>
                            grants[b.id]?.includes(r.id),
                        );
                        const rights = Array.from(
                            new Set(chosen.flatMap((r) => r.keys)),
                        ).sort();
                        return (
                            <fieldset key={b.id} className="stack">
                                <legend>{b.name}</legend>
                                <div className="identity-grants">
                                    {roles
                                        .filter((r) => r.assignable)
                                        .map((r) => (
                                            <label
                                                className="identity-check"
                                                key={r.id}
                                                title={r.description}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        grants[b.id]?.includes(
                                                            r.id,
                                                        ) || false
                                                    }
                                                    onChange={() =>
                                                        toggle(b.id, r.id)
                                                    }
                                                />
                                                {r.name}
                                            </label>
                                        ))}
                                </div>
                                {rights.length > 0 && (
                                    <details className="identity-stats">
                                        <summary>
                                            {rights.length} effective
                                            permissions
                                        </summary>
                                        {rights.join(" • ")}
                                    </details>
                                )}
                            </fieldset>
                        );
                    })}
                    <div className="row">
                        <button
                            className="btn"
                            disabled={
                                busy ||
                                (member === "invite" &&
                                    !Object.keys(grants).length)
                            }
                        >
                            {member === "invite"
                                ? "Send invitation"
                                : "Save access"}
                        </button>
                    </div>
                </form>
            )}
            {invites.length > 0 && (
                <section className="panel stack">
                    <h2>Invitations</h2>
                    {invites.map((i) => {
                        const expiry = new Date(
                            i.expires_at.replace(" ", "T") + "Z",
                        );
                        return (
                            <div className="between" key={i.id}>
                                <div>
                                    <strong>{i.name}</strong> · {i.email}
                                    <div className="identity-note">
                                        {expiry.getTime() < Date.now()
                                            ? "Expired"
                                            : "Expires"}{" "}
                                        {localDate(i.expires_at)}{" "}
                                        {region().timezone}
                                    </div>
                                </div>
                                {can("staff.invite") && (
                                    <div className="row">
                                        <button
                                            className="btn sm secondary"
                                            onClick={() =>
                                                action(
                                                    "invitations/" +
                                                        i.id +
                                                        "/resend",
                                                    "Send a new link and invalidate the old one?",
                                                    i.name,
                                                )
                                            }
                                        >
                                            Resend
                                        </button>
                                        <button
                                            className="btn danger sm"
                                            disabled={busy}
                                            onClick={() =>
                                                action(
                                                    "invitations/" +
                                                        i.id +
                                                        "/cancel",
                                                    "Cancel this invitation?",
                                                    i.name,
                                                )
                                            }
                                        >
                                            Cancel
                                        </button>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </section>
            )}
            {(jobs.length > 0 || visits.length > 0) && (
                <details className="panel">
                    <summary>
                        Unfinished work · {branch?.name} · {jobs.length} jobs,{" "}
                        {visits.length} visits
                    </summary>
                    <p className="muted">
                        Reassign a measurer here. Use the job schedule to move
                        tailoring and inspection work, and the calendar to
                        reassign booked visits.
                    </p>
                    {jobs.map((j) => (
                        <details key={j.id} className="noteline">
                            <summary>
                                {j.number} · {nameFor(j.measurer_id)}
                            </summary>
                            <div className="stack">
                                <p>
                                    Tailor · {nameFor(j.staff_id)}
                                    <br />
                                    Inspector · {nameFor(j.inspector_id)}
                                </p>
                                <Link
                                    className="linky"
                                    href={"/desk/tailoring/" + j.id}
                                >
                                    Review job and schedule
                                </Link>
                                <form
                                    className="row"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        if (busy) return;
                                        const data = new FormData(
                                            e.currentTarget,
                                        );
                                        setBusy(true);
                                        router.post(
                                            "/desk/team/jobs/" +
                                                j.id +
                                                "/measurer",
                                            {
                                                measurer_id: Number(
                                                    data.get("measurer_id"),
                                                ),
                                                reason: String(
                                                    data.get("reason"),
                                                ),
                                                revision: j.revision,
                                            },
                                            {
                                                preserveScroll: true,
                                                onFinish: () => setBusy(false),
                                            },
                                        );
                                    }}
                                >
                                    <label>
                                        New measurer
                                        <select
                                            required
                                            name="measurer_id"
                                            defaultValue=""
                                        >
                                            <option disabled value="">
                                                Choose staff
                                            </option>
                                            {measurers
                                                .filter(
                                                    (m) =>
                                                        m.id !== j.measurer_id,
                                                )
                                                .map((m) => (
                                                    <option
                                                        key={m.id}
                                                        value={m.id}
                                                    >
                                                        {m.name}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                    <label>
                                        Reason
                                        <input
                                            name="reason"
                                            required
                                            maxLength={400}
                                        />
                                    </label>
                                    <button className="btn sm" disabled={busy}>
                                        Reassign measurer
                                    </button>
                                </form>
                            </div>
                        </details>
                    ))}
                    {visits.map((v) => (
                        <div className="between noteline" key={v.id}>
                            <span>
                                Visit #{v.id} · {localDate(v.starts_at)} ·{" "}
                                {nameFor(v.staff_id)}
                            </span>
                            <Link
                                className="linky"
                                href={"/desk/appointments?move=" + v.id}
                            >
                                Reschedule or reassign
                            </Link>
                        </div>
                    ))}
                </details>
            )}
            <section className="panel stack">
                <div className="between">
                    <h2 aria-live="polite">
                        {filtered.length} of {staff.length} staff
                    </h2>
                    <label>
                        Find staff
                        <input
                            aria-label="Find staff"
                            type="search"
                            placeholder="Find by name, phone or email"
                            style={{ maxWidth: 320 }}
                            value={query}
                            onChange={(e) => search(e.target.value)}
                        />
                    </label>
                </div>
                <div
                    className="table-wrap"
                    role="region"
                    tabIndex={0}
                    aria-label="Staff and assignments"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Access</th>
                                <th>Account</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map((m) => (
                                <tr key={m.id}>
                                    <td>
                                        <strong>{m.name}</strong>{" "}
                                        {m.id === user?.id && (
                                            <span className="badge">You</span>
                                        )}
                                        <div className="identity-note">
                                            {m.email}
                                            <br />
                                            {m.phone}
                                        </div>
                                    </td>
                                    <td>
                                        {Object.keys(m.grants).length === 0
                                            ? "No assignments"
                                            : branches
                                                  .filter((b) => m.grants[b.id])
                                                  .map((b) => (
                                                      <div key={b.id}>
                                                          <strong>
                                                              {b.name}
                                                          </strong>{" "}
                                                          ·{" "}
                                                          {roles
                                                              .filter((r) =>
                                                                  m.grants[
                                                                      b.id
                                                                  ].includes(
                                                                      r.id,
                                                                  ),
                                                              )
                                                              .map(
                                                                  (r) => r.name,
                                                              )
                                                              .join(", ")}
                                                      </div>
                                                  ))}
                                    </td>
                                    <td>
                                        <span className="badge">
                                            {m.active ? "Active" : "Suspended"}
                                        </span>
                                        {m.id !== user?.id && m.editable && (
                                            <div className="row">
                                                {can(
                                                    "staff.assign_local_role",
                                                ) && (
                                                    <button
                                                        className="btn secondary sm"
                                                        onClick={() => open(m)}
                                                    >
                                                        <ShieldCheck
                                                            size={15}
                                                        />{" "}
                                                        Access
                                                    </button>
                                                )}
                                                {wide &&
                                                    can(
                                                        m.active
                                                            ? "staff.suspend"
                                                            : "staff.reactivate",
                                                    ) && (
                                                        <button
                                                            className={
                                                                m.active
                                                                    ? "btn danger sm"
                                                                    : "btn secondary sm"
                                                            }
                                                            disabled={busy}
                                                            onClick={() =>
                                                                action(
                                                                    m.id +
                                                                        (m.active
                                                                            ? "/suspend"
                                                                            : "/reactivate"),
                                                                    (m.active
                                                                        ? "Suspend "
                                                                        : "Reactivate ") +
                                                                        m.name +
                                                                        " across all branches?",
                                                                    m.name,
                                                                )
                                                            }
                                                        >
                                                            {m.active
                                                                ? "Suspend"
                                                                : "Reactivate"}
                                                        </button>
                                                    )}
                                                {wide &&
                                                    m.active &&
                                                    can(
                                                        "staff.reset_access",
                                                    ) && (
                                                        <button
                                                            className={
                                                                m.active
                                                                    ? "btn danger sm"
                                                                    : "btn secondary sm"
                                                            }
                                                            disabled={busy}
                                                            onClick={() =>
                                                                action(
                                                                    m.id +
                                                                        "/revoke",
                                                                    "End all sessions for this member?",
                                                                    m.name,
                                                                )
                                                            }
                                                        >
                                                            Sign out
                                                        </button>
                                                    )}
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!filtered.length && (
                    <p className="muted">No matching employees.</p>
                )}
            </section>
        </div>
    );
}
