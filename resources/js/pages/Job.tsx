import { useConfirmation } from "../SharedControls";
import { Link, Head } from "@inertiajs/react";
import { ArrowLeft, Printer, CheckCircle2, Circle } from "lucide-react";
import { useState } from "react";
import { useShop, money, region, step, major } from "../shared";
import { Receipt } from "./Materials";
import {
    Post,
    Field,
    Check,
    Staff,
    Fold,
    Ticket,
    qty,
    stamp,
    type Row,
} from "./WorkshopForms";

function Measure({ versions = [], fields, job, active }: Row) {
    const { can } = useShop();
    const prev = versions[0];
    const [ask, confirmation] = useConfirmation();
    const data = prev?.data;
    const [unit, setUnit] = useState(data?.unit ?? region().units);
    const edit =
        active &&
        !job.released_at &&
        can("measurements.record") &&
        (!prev || can("measurements.revise"));
    if (!fields || (!prev && !edit)) return null;
    return (
        <Fold
            title="Measurements"
            sub={
                prev
                    ? "Version " +
                      prev.version +
                      (prev.verified_at ? " · Verified" : " · Draft")
                    : "To record"
            }
            open={!prev && edit}
        >
            {confirmation}
            {edit && !prev && job.user_id && can("measurements.history") && (
                <details className="wm-noprint">
                    <summary>Recheck a previous suit</summary>
                    <Post action="prefill" button="Load as unverified draft">
                        <Field name="prior" label="Completed ticket number" />
                        <Check name="present" label="The wearer is present." />
                        <Check
                            name="confirmed"
                            label="I confirmed the wearer’s identity and have permission to reuse their readings."
                        />
                    </Post>
                </details>
            )}
            {edit && (
                <details className="wm-noprint" open={!prev}>
                    <summary>
                        {prev
                            ? "Add a measurement version"
                            : "In-person measurements"}
                    </summary>
                    <div className="wm-inner">
                        <Post action="measure" button="Save measurements">
                            <p className="muted">
                                Enter measurements in {unit}. Leave unknown
                                readings blank. Fields marked * are required.
                            </p>
                            <label>
                                Unit
                                <select
                                    name="unit"
                                    value={unit}
                                    onChange={async (e) => {
                                        const next = e.target.value;
                                        if (
                                            await ask({
                                                title: "Change measurement unit?",
                                                message:
                                                    "Unsaved readings will be cleared. Saved measurements will be displayed in " +
                                                    next +
                                                    ".",
                                                action: "Reload readings",
                                                danger: true,
                                            })
                                        )
                                            setUnit(next);
                                    }}
                                >
                                    <option value="cm">Centimetres</option>
                                    <option value="in">Inches</option>
                                </select>
                            </label>
                            <div key={unit} className="stack">
                                {Object.entries(
                                    fields as Record<string, string[]>,
                                ).map(([group, labels]) => (
                                    <section key={group} className="stack">
                                        <h3>{group}</h3>
                                        <div className="wm-set">
                                            {labels.map((label) => {
                                                const cm = data?.cm?.[label];
                                                return (
                                                    <div
                                                        className="stack"
                                                        key={label}
                                                    >
                                                        <Field
                                                            name={
                                                                "dim-" + label
                                                            }
                                                            type="number"
                                                            min={0.01}
                                                            step={0.01}
                                                            label={label}
                                                            optional
                                                            value={
                                                                cm == null
                                                                    ? ""
                                                                    : unit ===
                                                                        data.unit
                                                                      ? data
                                                                            .values[
                                                                            label
                                                                        ]
                                                                      : unit ===
                                                                          "cm"
                                                                        ? cm
                                                                        : Math.round(
                                                                              (cm /
                                                                                  2.54) *
                                                                                  100,
                                                                          ) /
                                                                          100
                                                            }
                                                        />
                                                        {data?.source_version_id && (
                                                            <Check
                                                                optional
                                                                label={
                                                                    "Rechecked " +
                                                                    label
                                                                }
                                                                name="rechecked"
                                                                value={label}
                                                            />
                                                        )}
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </section>
                                ))}
                            </div>
                            <div className="grid3">
                                <Field
                                    name="ease"
                                    label="Ease allowances"
                                    value={data?.ease}
                                    optional
                                />
                                <Field
                                    name="finished"
                                    label="Finished dimensions"
                                    value={data?.finished}
                                    optional
                                />
                                <Field
                                    name="posture"
                                    label="Posture & asymmetry"
                                    value={data?.posture}
                                    optional
                                />
                            </div>
                            <Field
                                name="reason"
                                label="Reason for this entry"
                                value={prev ? "" : "First measurement"}
                            />
                            <Field
                                name="recheck"
                                label="Second reading for asymmetry or unusual changes"
                                optional
                            />
                            <Check
                                name="present"
                                label="The wearer is present and I checked these readings."
                            />
                            {can("measurements.verify") && (
                                <Check
                                    name="verify"
                                    label="Verify this complete set. Leave unchecked to save a draft."
                                    optional
                                />
                            )}
                            {job.quote_id && (
                                <p className="muted">
                                    A new version requires another accepted
                                    quote before cutting.
                                </p>
                            )}
                        </Post>
                    </div>
                </details>
            )}
            {versions.map((v: Row) => (
                <section key={v.id} className="wm-entry stack">
                    <h3>
                        v{v.version} · {v.name} ·{" "}
                        {v.id !== job.measurement_id
                            ? "Superseded"
                            : v.verified_at
                              ? "Verified"
                              : "Draft"}
                    </h3>
                    <small>
                        {stamp(v.created_at)} · Template {v.data.template} ·{" "}
                        {v.data.reason}
                    </small>
                    {Object.entries(
                        v.data.fields as Record<string, string[]>,
                    ).map(([group, list]) => (
                        <div key={group}>
                            <b>{group}</b>
                            <div>
                                {list.map((k) => (
                                    <span className="wm-dim" key={k}>
                                        {k}{" "}
                                        <b>
                                            {v.data.values[k]
                                                ? v.data.values[k] +
                                                  " " +
                                                  v.data.unit +
                                                  (v.data.unit === "in"
                                                      ? " (" +
                                                        v.data.cm[k] +
                                                        " cm)"
                                                      : "")
                                                : "—"}
                                        </b>
                                    </span>
                                ))}
                            </div>
                        </div>
                    ))}
                    {[
                        ["Ease", v.data.ease],
                        ["Finished", v.data.finished],
                        ["Posture", v.data.posture],
                        ["Recheck", v.data.recheck],
                    ].map(([label, value]) =>
                        value ? (
                            <p key={label}>
                                <b>{label}</b> · {value}
                            </p>
                        ) : null,
                    )}
                </section>
            ))}
        </Fold>
    );
}

function Plan({
    job,
    active,
    tailors,
    inspectors,
    today,
    allocations = [],
    team,
}: Row) {
    const { can } = useShop();
    return (
        <Fold
            title="Schedule & assignments"
            sub={job.due_date ? stamp(job.due_date) : "Unscheduled"}
        >
            <p>Measurer · {team[job.measurer_id]}</p>
            {job.staff_id && (
                <>
                    <p>
                        Lead · {team[job.staff_id]} &nbsp; Inspector ·{" "}
                        {team[job.inspector_id]}
                    </p>
                    <p>
                        {stamp(job.start_date)} – {stamp(job.due_date)} ·{" "}
                        {job.hours} hours{" "}
                        {job.original_due_date &&
                            " · Original promise " +
                                stamp(job.original_due_date)}
                    </p>
                    <div className="row">
                        {allocations.map((a: Row) => (
                            <span className="badge" key={a.id}>
                                {stamp(a.day)} · {a.hours} h
                            </span>
                        ))}
                    </div>
                </>
            )}
            {active && can("jobs.schedule") && tailors && (
                <Post action="plan" button="Reserve capacity">
                    <div className="grid2">
                        <Staff
                            name="staff_id"
                            label="Lead tailor"
                            list={tailors}
                            value={job.staff_id}
                        />
                        <Staff
                            name="inspector_id"
                            label="Inspector"
                            list={inspectors}
                            value={job.inspector_id}
                        />
                    </div>
                    <div className="grid3">
                        <Field
                            name="start_date"
                            type="date"
                            label="Start"
                            min={today}
                            value={
                                job.start_date >= today ? job.start_date : today
                            }
                        />
                        <Field
                            name="due_date"
                            type="date"
                            label="Promised date"
                            min={today}
                            max={job.event_date ?? undefined}
                            value={job.due_date}
                        />
                        <Field
                            name="hours"
                            type="number"
                            label="Hours remaining"
                            min={1}
                            value={job.hours ?? 8}
                        />
                    </div>
                    <Field name="note" label="Scheduling notes" />
                    {!!job.event_date && can("capacity.approve_rush") && (
                        <Check
                            name="rush"
                            label="Approve a buffer below three weekdays."
                            optional
                        />
                    )}
                    {!!job.original_due_date && (
                        <Check
                            name="consent"
                            label="The customer accepted the change of deadline."
                            optional
                        />
                    )}
                </Post>
            )}
        </Fold>
    );
}

function Materials({ job, active, materials, rolls = [] }: Row) {
    const { can } = useShop();
    if (!materials) return null;
    const free = rolls.filter((r: Row) => r.on_hand > r.reserved);
    return (
        <Fold
            title="Materials & custody"
            sub={
                materials.filter((r: Row) => r.state !== "released").length +
                " lines"
            }
        >
            {active &&
                job.status === "draft" &&
                can("customer_cloth.receive") && <Receipt job={job.id} />}
            {rolls
                .filter((r: Row) => r.job_id && r.on_hand)
                .map((r: Row) => (
                    <div key={r.id} className="wm-piece stack">
                        <p>
                            <b>Customer cloth · {r.code}</b> · {r.description} ·{" "}
                            {qty(r.on_hand, r.unit)}
                        </p>
                        <p>
                            {r.condition} · {r.location}
                        </p>
                        {active &&
                            r.reserved === 0 &&
                            can("customer_cloth.return") && (
                                <Post
                                    action="return"
                                    hidden={{ roll: r.id }}
                                    button="Confirm return"
                                    confirmText="Has the wearer collected the remaining material?"
                                >
                                    <Field
                                        label="Recipient and acknowledgement"
                                        name="note"
                                    />
                                </Post>
                            )}
                    </div>
                ))}
            {active && !job.released_at && can("materials.reserve") && (
                <Post action="reserve" button="Reserve material">
                    <div className="grid2">
                        <label>
                            Roll or trim
                            <select name="roll" required defaultValue="">
                                <option value="">Choose a material</option>
                                {free.map((r: Row) => (
                                    <option key={r.id} value={r.id}>
                                        {r.job_id ? "Customer · " : ""}
                                        {r.code} · {r.description} ·{" "}
                                        {qty(r.on_hand - r.reserved, r.unit)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <Field
                            label="Quantity"
                            type="number"
                            name="quantity"
                            min={0.001}
                            step={0.001}
                        />
                    </div>
                    {!!job.quote_id && (
                        <p className="muted">
                            Changing the reservation requires a new accepted
                            quote.
                        </p>
                    )}
                </Post>
            )}
            {materials.map((m: Row) => (
                <div className="wm-entry stack" key={m.id}>
                    <div className="between">
                        <p>
                            <b>{m.code}</b> · {m.description} ·{" "}
                            {qty(m.quantity, m.unit)}
                        </p>
                        <span className="badge">{m.state}</span>
                    </div>
                    {active &&
                        m.state === "reserved" &&
                        can("materials.reserve") && (
                            <Post
                                action="remove"
                                hidden={{ line: m.id }}
                                button="Release reservation"
                                secondary
                            />
                        )}
                    {active &&
                        m.state === "issued" &&
                        can("materials.record_usage") && (
                            <Post
                                action="balance"
                                hidden={{ line: m.id }}
                                button="Reconcile issue"
                            >
                                <div className="grid3">
                                    {["used", "waste", "remnant"].map((k) => (
                                        <Field
                                            key={k}
                                            type="number"
                                            min={0}
                                            step={0.001}
                                            name={k}
                                            label={k + " (" + m.unit + ")"}
                                            value={k === "used" ? undefined : 0}
                                        />
                                    ))}
                                </div>
                                <Field
                                    name="note"
                                    label="Reconciliation notes"
                                    optional
                                />
                            </Post>
                        )}
                    {m.state === "settled" && (
                        <p>
                            Used {qty(m.used, m.unit)} · Waste{" "}
                            {qty(m.waste, m.unit)} · Remnant{" "}
                            {qty(m.remnant, m.unit)}
                        </p>
                    )}
                </div>
            ))}
            {!materials.length && (
                <p className="muted">No material reserved yet.</p>
            )}
        </Fold>
    );
}

function Quote({ job, active, quotes = [], settings }: Row) {
    const { can } = useShop();
    const prior = quotes[0]?.details ?? {};
    const editable =
        active &&
        can("quotes.record_acceptance") &&
        (!job.quote_id || can("quotes.approve_change"));
    if (!quotes.length && !editable) return null;
    return (
        <Fold
            title="Design & quote"
            sub={quotes.length ? "Version " + quotes[0].version : "To agree"}
        >
            {quotes.map((q: Row) => (
                <div className="wm-entry stack" key={q.id}>
                    <div className="between">
                        <h3>
                            v{q.version} · {q.details.style}
                            {q.id !== job.quote_id && " · Superseded"}
                        </h3>
                        {q.total && (
                            <b>{money(q.total, q.details?.terms_at_issue)}</b>
                        )}
                    </div>
                    <small>
                        {stamp(q.created_at)} · Measurement record #
                        {q.measurement_id}
                    </small>
                    <p>Fit · {q.details.fit}</p>
                    <p>Trim · {q.details.trim}</p>
                    <p>
                        Fittings · {q.details.fitting} ·{" "}
                        {q.details.fitting_count ?? 1} per garment
                    </p>
                    {q.details.rolls.map((r: Row, i: number) => (
                        <p key={i}>
                            {r.code} · {r.description} ·{" "}
                            {qty(r.quantity, r.unit)}{" "}
                            {r.lot && " · Lot " + r.lot}
                        </p>
                    ))}
                    {q.total && (
                        <>
                            <p>
                                Due{" "}
                                {stamp(
                                    q.details.due_date,
                                    q.details.terms_at_issue,
                                )}{" "}
                                · Deposit{" "}
                                {money(q.deposit, q.details?.terms_at_issue)}
                            </p>
                            <p>{q.details.terms}</p>
                            <p className="muted">
                                Acceptance · {q.details.witness}
                            </p>
                        </>
                    )}
                </div>
            ))}
            {editable && (
                <details className="wm-noprint" open={!job.quote_id}>
                    <summary>
                        {job.quote_id
                            ? "Record an accepted change"
                            : "New quote"}
                    </summary>
                    <div className="wm-inner">
                        <Post
                            action="quote"
                            button="Record accepted quote"
                            confirmText="Save this version and issue or update the customer’s bill?"
                        >
                            <Field
                                type="area"
                                name="style"
                                label="Design by garment"
                                placeholder="Lapel, closure, vents, waist, cuffs…"
                                value={prior.style}
                            />
                            <div className="grid2">
                                <Field
                                    name="trim"
                                    label="Lining, trim & details"
                                    value={prior.trim}
                                />
                                <Field
                                    name="fit"
                                    label="Silhouette and fit"
                                    value={prior.fit}
                                />
                                <Field
                                    name="required_m"
                                    label="Cloth required (m)"
                                    type="number"
                                    value={prior.required_m}
                                    min={0.001}
                                    step={0.001}
                                />
                                <Field
                                    name="fitting"
                                    label="Fitting plan"
                                    value={prior.fitting}
                                />
                                <small>
                                    Plan for {settings.fitting_count} fitting
                                    approvals per garment. Discounts above{" "}
                                    {settings.quote_discount_limit}% require
                                    approval.
                                </small>
                            </div>
                            <h3>Price in {region().currency}</h3>
                            <div className="grid3">
                                {Object.entries({
                                    labor: "Labour",
                                    materials: "Shop fabric",
                                    extras: "Extras",
                                    delivery: "Other service fees",
                                    discount: "Discount",
                                }).map(([k, title]) =>
                                    k === "discount" &&
                                    !can("quotes.set_discount") ? (
                                        <input
                                            key={k}
                                            type="hidden"
                                            name={k}
                                            value="0"
                                        />
                                    ) : (
                                        <Field
                                            key={k}
                                            name={k}
                                            label={title}
                                            value={
                                                prior[k] ??
                                                (k === "labor" ? "" : 0)
                                            }
                                            type="number"
                                            min={0}
                                            step={Number(step())}
                                        />
                                    ),
                                )}
                                <Field
                                    name="deposit_pct"
                                    label="Deposit (%)"
                                    value={
                                        prior.deposit_pct ?? settings.deposit
                                    }
                                    type="number"
                                    min={1}
                                    max={100}
                                />
                            </div>
                            <Field
                                name="terms"
                                type="area"
                                label="Terms, alterations & cancellation policy"
                                value={prior.terms}
                            />
                            <Field
                                name="witness"
                                label="Accepted by, method & change reason"
                            />
                            <Check
                                name="accepted"
                                label="The customer agreed to the design, dates, price and terms."
                            />
                        </Post>
                    </div>
                </details>
            )}
        </Fold>
    );
}

const stage: Record<string, string[]> = {
    cutting: ["tasks.complete", "Complete cutting"],
    sewing: ["tasks.complete", "Send to fitting"],
    fitting: ["fittings.record_outcome", "Approve fit"],
    alteration: ["alterations.complete", "Send for refitting"],
    inspection: ["inspections.pass", "Pass inspection"],
};
function Step({ piece, today }: Row) {
    const { can } = useShop();
    const [correction, setCorrection] = useState(false);
    const inspect = piece.stage === "inspection",
        fit = piece.stage === "fitting";
    const choice = stage[piece.stage];
    if (!choice || !can(choice[0])) return null;
    return (
        <Post
            action="step"
            hidden={{
                piece: piece.id,
                outcome: correction ? "correct" : "advance",
            }}
            button={correction ? "Open alteration" : choice[1]}
        >
            {((fit && can("fittings.add_adjustment")) ||
                (inspect && can("inspections.fail"))) && (
                <label>
                    Outcome
                    <select
                        value={correction ? "correct" : "advance"}
                        onChange={(e) =>
                            setCorrection(e.target.value === "correct")
                        }
                    >
                        <option value="advance">{choice[1]}</option>
                        <option value="correct">Needs alteration</option>
                    </select>
                </label>
            )}
            <Field
                name="note"
                label={
                    correction ? "Changes, cause & instructions" : "Work notes"
                }
                type="area"
            />
            {correction && (
                <Field
                    name="due_date"
                    type="date"
                    label="Correction due"
                    min={today}
                />
            )}
            {fit && (
                <Check
                    name="attended"
                    label="The wearer attended this fitting."
                />
            )}
            {fit && (
                <Check
                    name="walk_in"
                    optional
                    label="If the last booking was missed, the wearer has now returned in person."
                />
            )}
            {inspect && !correction && (
                <Check
                    name="inspected"
                    label="I checked fit, measurements, stitching, details, pressing and condition."
                />
            )}
        </Post>
    );
}

function Production({ job, pieces, bill, today, active }: Row) {
    const { can } = useShop();
    const passed = pieces.every((p: Row) => p.stage === "passed");
    return (
        <section className="panel stack">
            <div className="between">
                <h2>Production</h2>
                {active &&
                    job.released_at &&
                    can("fittings.schedule") &&
                    pieces.some((p: Row) => p.stage === "fitting") && (
                        <Link
                            href={"/desk/appointments?job=" + job.id}
                            className="btn secondary"
                        >
                            Schedule fitting
                        </Link>
                    )}
            </div>
            {active && !job.released_at && can("jobs.release_cutting") && (
                <>
                    <p>
                        Cutting locks the measurements and issues the reserved
                        materials.
                    </p>
                    <div className="row">
                        {[
                            [!!job.measurement_id, "Measured"],
                            [!!job.staff_id, "Scheduled"],
                            [job.status === "quoted", "Design & cloth"],
                            [!!bill && bill.paid >= bill.deposit, "Deposit"],
                        ].map(([ready, title]) => (
                            <span key={String(title)} className="row">
                                {ready ? (
                                    <CheckCircle2 size={15} />
                                ) : (
                                    <Circle size={15} />
                                )}
                                {title}
                            </span>
                        ))}
                    </div>
                    {job.status === "quoted" &&
                        bill?.status === "confirmed" && (
                            <Post
                                action="release"
                                button="Release for cutting"
                                confirmText="Freeze the cutting ticket and issue reserved materials?"
                            />
                        )}
                </>
            )}
            <div className="grid3">
                {pieces.map((p: Row) => (
                    <article className="wm-piece stack" key={p.id}>
                        <h3>{p.kind}</h3>
                        <p>
                            {p.stage.toUpperCase()}{" "}
                            {p.stage === "fitting" &&
                                !!p.fittings_approved &&
                                " · " + p.fittings_approved + " approved"}
                            {p.due_date && " · " + stamp(p.due_date)}
                        </p>
                        {active && (
                            <Step
                                key={p.stage + "-" + p.fittings_approved}
                                piece={p}
                                today={today}
                            />
                        )}
                    </article>
                ))}
            </div>
            {active && passed && can("jobs.mark_ready") && (
                <Post
                    action="ready"
                    button="Mark ready for collection"
                    confirmText="Complete production and tell the customer?"
                >
                    <p>
                        Reconcile issued materials and return remaining customer
                        cloth first.
                    </p>
                </Post>
            )}
        </section>
    );
}

function CuttingTicket({ job, pieces, versions = [], quotes = [], team }: Row) {
    const v = versions[0],
        q = quotes[0];
    return (
        <section className="wm-print">
            <h2>
                {job.released_at ? "Cutting ticket" : "Planning draft"} ·{" "}
                {job.number}
            </h2>
            <p>
                {job.wearer} · {team[job.staff_id] ?? "Unassigned"} · Due{" "}
                {job.due_date ? stamp(job.due_date) : "unconfirmed"}
            </p>
            <p>{pieces.map((g: Row) => g.kind).join(" · ")}</p>
            {q && (
                <div className="wm-entry">
                    <h3>Design v{q.version}</h3>
                    <p>
                        {[q.details.style, q.details.fit, q.details.trim].join(
                            " · ",
                        )}
                    </p>
                    {q.details.rolls.map((r: Row, i: number) => (
                        <p key={i}>
                            {r.code} · {r.description} ·{" "}
                            {qty(r.quantity, r.unit)} · {r.lot}
                        </p>
                    ))}
                </div>
            )}
            {v && (
                <div className="wm-entry">
                    <h3>
                        Measurements v{v.version} ·{" "}
                        {v.verified_at ? "Verified" : "Draft"} · {v.name}
                    </h3>
                    {Object.entries(v.data.values).map(([name, n]) => (
                        <span className="wm-dim" key={name}>
                            {name}{" "}
                            <b>{n ? String(n) + " " + v.data.unit : "—"}</b>
                        </span>
                    ))}
                    <p>
                        {[v.data.ease, v.data.finished, v.data.posture]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                </div>
            )}
            <p>
                Revision {job.revision} · Confirm this revision in the workshop
                before cutting.
            </p>
            <small>{window.location.href}</small>
        </section>
    );
}
export default function Job(props: Row) {
    const { job, events = [], bill, today } = props;
    const { can, branch } = useShop();
    const active = !["completed", "cancelled", "ready"].includes(job.status);
    const info = { ...props, active };
    return (
        <Ticket.Provider value={job}>
            <div className="page stack wm-board wm-ticket">
                {can("jobs.print_ticket") && <CuttingTicket {...props} />}
                <Head title={"Ticket " + job.number} />
                <div className="between wm-noprint">
                    <Link className="row" href="/desk/tailoring">
                        <ArrowLeft size={15} /> All tickets
                    </Link>
                    {can("jobs.print_ticket") && (
                        <button
                            className="btn secondary"
                            onClick={() => window.print()}
                        >
                            <Printer size={16} /> Print ticket
                        </button>
                    )}
                </div>
                <div className="page-head">
                    <div>
                        <p className="eyebrow">
                            {branch?.name} ·{" "}
                            {job.wearer ? job.number : "Workshop"}
                        </p>
                        <h1>{job.wearer ?? job.number}</h1>
                        {!!job.name && (
                            <p>
                                {job.name}
                                {job.payer && " · Paid by " + job.payer} ·{" "}
                                {job.phone} · {job.contact}{" "}
                                {job.party && " · " + job.party}
                                {job.stock_order_id && (
                                    <Link
                                        className="linky"
                                        href={
                                            "/desk/orders/" + job.stock_order_id
                                        }
                                    >
                                        {" "}
                                        · Separate purchase
                                    </Link>
                                )}
                            </p>
                        )}
                    </div>
                    {bill && (
                        <Link href={"/desk/orders/" + bill.id} className="btn">
                            Payments & collection
                        </Link>
                    )}
                </div>
                <div className="wm-strip">
                    <div>
                        <p>Stage</p>
                        <strong>{job.status.toUpperCase()}</strong>
                    </div>
                    <div>
                        <p>Due date</p>
                        <strong>
                            {job.due_date ? stamp(job.due_date) : "Unscheduled"}
                        </strong>
                    </div>
                    {job.event_date && (
                        <div>
                            <p>Event</p>
                            <strong>{stamp(job.event_date)}</strong>
                        </div>
                    )}
                    {bill && (
                        <>
                            <div>
                                <p>Deposit required</p>
                                <strong>
                                    {money(bill.deposit, bill.receipt_header)}
                                </strong>
                            </div>
                            <div>
                                <p>Paid</p>
                                <strong>
                                    {money(bill.paid, bill.receipt_header)}
                                </strong>
                            </div>
                            <div>
                                <p>Balance</p>
                                <strong>
                                    {money(
                                        bill.total - bill.paid,
                                        bill.receipt_header,
                                    )}
                                </strong>
                            </div>
                        </>
                    )}
                </div>
                {job.summary && <p>{job.summary}</p>}
                {active &&
                    job.hold_until &&
                    (!bill || bill.paid < bill.deposit) && (
                        <p className="muted">
                            Provisional hold through {stamp(job.hold_until)} ·{" "}
                            {region().timezone}
                        </p>
                    )}
                {active && job.due_date && today > job.due_date && (
                    <p className="error">
                        Past deadline. Review remaining work and contact the
                        customer.
                    </p>
                )}
                {active &&
                    job.due_date &&
                    today <= job.due_date &&
                    Number(new Date(job.due_date)) - Number(new Date(today)) <=
                        2 * 86400000 && (
                        <p className="wm-warning">
                            Due {stamp(job.due_date)}. Check remaining fittings
                            and inspection before promising collection.
                        </p>
                    )}
                {bill?.cancellation && (
                    <p className="error">
                        Cancellation requested. Review with the customer before
                        continuing.
                    </p>
                )}
                {active && job.blocker && (
                    <div className="panel stack">
                        <h3>Work on hold</h3>
                        <p>{job.blocker}</p>
                        {can("jobs.unblock") && (
                            <Post action="unblock" button="Resume work">
                                <Field name="note" label="Resolution" />
                            </Post>
                        )}
                    </div>
                )}
                <Measure {...info} key={"m" + job.measurement_id} />
                <Plan {...info} />
                <Materials {...info} />
                <Quote {...info} key={"q" + job.quote_id} />
                <Production {...info} />
                {!!events.length && (
                    <Fold
                        title="Workshop history"
                        sub={events.length + " entries"}
                    >
                        {events.map((e: Row) => (
                            <div key={e.id} className="wm-entry">
                                <p>
                                    <b>{e.action}</b> · {e.name ?? "System"}
                                </p>
                                <small>{stamp(e.created_at)}</small>
                                <p>{e.note}</p>
                            </div>
                        ))}
                    </Fold>
                )}
                {active &&
                    !job.blocker &&
                    (can("jobs.block") || can("tasks.report_blocker")) && (
                        <Fold title="Report a blocker">
                            <Post action="block" button="Pause work" secondary>
                                <Field
                                    name="note"
                                    label="Reason and help needed"
                                />
                            </Post>
                        </Fold>
                    )}
                {(active || job.status === "ready") && can("jobs.cancel") && (
                    <Fold title="Cancel ticket">
                        <Post
                            action="cancel"
                            button="Cancel ticket"
                            secondary
                            confirmText="Cancel the job and release remaining reservations?"
                        >
                            <p>
                                Close any fittings, account for issued fabric
                                and return customer property first. Leave the
                                refund blank to request the full paid balance.
                            </p>
                            <Field
                                name="note"
                                label="Reason and agreed charges"
                                type="area"
                            />
                            {!!bill?.paid && can("refunds.approve") && (
                                <Field
                                    name="refund"
                                    label={
                                        "Refund request (" +
                                        region().currency +
                                        ")"
                                    }
                                    optional
                                    type="number"
                                    step={Number(step())}
                                    min={0}
                                    max={Number(major(bill.paid))}
                                />
                            )}
                        </Post>
                    </Fold>
                )}
            </div>
        </Ticket.Provider>
    );
}
