import { UploadProgress, useConfirmation } from "../SharedControls";
import { Head, Link, router } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import { ArrowRight, ShieldCheck } from "lucide-react";
import { useShop } from "../shared";
import {
    Controls,
    DiscoveryPreview,
    ErrorText,
    Presets,
    Preview,
    Zones,
    useProtection,
    type EditorProps,
    type Fields,
    type Values,
} from "../SettingsEditor";

const titles = [
    "Administrator",
    "Business identity",
    "Region",
    "First branch",
    "Payments & sales",
    "Appointments & tailoring",
    "Your storefront",
    "Domain & discovery",
    "Review & activate",
];
const passwordFields: Fields = {
    current_password: { label: "Bootstrap password", type: "password" },
    password: {
        label: "New administrator password",
        type: "password",
        help: "At least 12 characters. Store it securely and remove the bootstrap password from the environment.",
    },
    password_confirmation: { label: "Confirm new password", type: "password" },
};
const branchFields: Fields = {
    branch_name: { label: "Branch name", type: "text" },
    branch_code: { label: "Branch code", type: "text" },
    branch_address: { label: "Street address", type: "text" },
    branch_phone: { label: "Branch phone", type: "tel" },
    opens_at: { label: "Opens at", type: "time" },
    closes_at: { label: "Closes at", type: "time" },
    allow_pickup: { label: "Offer pickup", type: "checkbox" },
    allow_delivery: { label: "Offer local delivery", type: "checkbox" },
    delivery_fee: { label: "Delivery charge (minor units)", type: "number" },
};
const accountFields: Fields = {
    provider: { label: "Provider", type: "text" },
    holder: { label: "Account holder", type: "text" },
    account: {
        label: "Payment destination",
        type: "text",
        help: "Enter only the account customers should pay. Never enter credentials.",
    },
    instructions: { label: "Payment instructions", type: "textarea" },
};
type Props = EditorProps & {
    step: number;
    maximum: number;
    revision: number;
    initial: { values: Values; branch: Values; account: Values };
    steps: Record<number, string[]>;
    localMail: boolean;
};

export default function Setup({
    step,
    maximum,
    revision,
    initial,
    steps,
    localMail,
    sections,
    presets,
    timezones,
}: Props) {
    const { user } = useShop();
    const [ask, confirmation] = useConfirmation();
    const [progress, track] = useState<number | null>(null);
    const [busy, setBusy] = useState(false),
        [dirty, setDirty] = useState(false);
    const [values, setValues] = useState<Values>({
        ...initial.values,
        ...initial.branch,
        ...initial.account,
    });
    const update = (changes: Values) => {
        setValues({ ...values, ...changes });
        setDirty(true);
    };
    useProtection(dirty && !busy);
    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (busy) return;
        const data: Values = { ...values, step, revision };
        if (Array.isArray(data.holidays))
            data.holidays = data.holidays.join("\n");
        setBusy(true);
        router.post("/desk/setup", data, {
            preserveState: "errors",
            onProgress: (p) => track(p?.percentage ?? null),
            onFinish: () => {
                setBusy(false);
                track(null);
            },
        });
    }
    const days = values.closed_days.map(Number);
    return (
        <div className="page stack business-editor">
            <Head title="Set up your shop" />
            {confirmation}
            {progress != null && <UploadProgress progress={progress} />}
            <Zones timezones={timezones} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        Private setup · Step {step} of 9
                    </div>
                    <h1>{titles[step - 1]}</h1>
                </div>
                <div className="row">
                    <ShieldCheck size={20} /> {user?.email}
                    <button
                        type="button"
                        className="btn secondary sm"
                        onClick={async () => {
                            if (
                                !dirty ||
                                (await ask({
                                    title: "Sign out?",
                                    message:
                                        "Unsaved changes to this step will be lost.",
                                    action: "Sign out",
                                    danger: true,
                                }))
                            )
                                router.post("/logout");
                        }}
                    >
                        Sign out
                    </button>
                </div>
            </div>
            <div className="setting-nav" aria-label="Setup steps">
                {titles.map((title, i) =>
                    i + 1 <= maximum && i > 0 ? (
                        <Link
                            key={title}
                            aria-current={step === i + 1 ? "step" : undefined}
                            href={"/desk/setup?step=" + (i + 1)}
                        >
                            {i + 1} · {title}
                        </Link>
                    ) : (
                        <button
                            type="button"
                            key={title}
                            disabled
                            aria-current={step === i + 1 ? "step" : undefined}
                        >
                            {i + 1} · {title}
                        </button>
                    ),
                )}
            </div>
            <ErrorText name="revision" />
            <div className="setting-grid">
                <form onSubmit={submit} className="stack">
                    {step === 1 && (
                        <section className="panel stack">
                            <h2>Secure your account</h2>
                            <p>
                                You are signed in as the installation owner.
                                Replace the temporary password to continue. This
                                step can only be completed once.
                            </p>
                            <Controls
                                fields={passwordFields}
                                values={values}
                                update={update}
                            />
                        </section>
                    )}
                    {step === 4 && (
                        <section className="panel stack">
                            <h2>Hours & services</h2>
                            <p>
                                Hours use {values.timezone}. These settings can
                                be edited in Branches.
                            </p>
                            <Controls
                                fields={branchFields}
                                values={values}
                                update={update}
                            />
                            <fieldset>
                                <legend>Closed weekdays</legend>
                                <div className="row">
                                    {Array.from(
                                        { length: 7 },
                                        (_, offset) =>
                                            ((Number(values.week_start) -
                                                1 +
                                                offset) %
                                                7) +
                                            1,
                                    ).map((id) => (
                                        <label key={id}>
                                            <input
                                                type="checkbox"
                                                checked={days.includes(id)}
                                                onChange={(e) =>
                                                    update({
                                                        closed_days: e.target
                                                            .checked
                                                            ? [...days, id]
                                                            : days.filter(
                                                                  (n: number) =>
                                                                      n !== id,
                                                              ),
                                                    })
                                                }
                                            />
                                            {
                                                [
                                                    "Mon",
                                                    "Tue",
                                                    "Wed",
                                                    "Thu",
                                                    "Fri",
                                                    "Sat",
                                                    "Sun",
                                                ][id - 1]
                                            }
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <ErrorText name="closed_days" />
                            <Controls
                                fields={{
                                    holidays: sections.Appointments.holidays,
                                }}
                                values={values}
                                update={update}
                            />
                        </section>
                    )}
                    {step === 5 && (
                        <section className="panel stack">
                            <h2>First payment method</h2>
                            <p>
                                Transfers require manual review and proof. Add
                                more accounts and QR images in Payment methods
                                after activation.
                            </p>
                            <label>
                                Payment method
                                <select
                                    name="method"
                                    value={values.method}
                                    onChange={(e) =>
                                        update({ method: e.target.value })
                                    }
                                >
                                    <option value="cash">
                                        Counter cash only
                                    </option>
                                    <option value="bank">Bank transfer</option>
                                    <option value="wallet">
                                        Mobile wallet
                                    </option>
                                </select>
                            </label>
                            <ErrorText name="method" />
                            {values.method !== "cash" && (
                                <Controls
                                    fields={accountFields}
                                    values={values}
                                    update={update}
                                />
                            )}
                        </section>
                    )}
                    {steps[step].map((section) => (
                        <section className="panel stack" key={section}>
                            <h2>{section}</h2>
                            {section === "Region" && (
                                <Presets presets={presets} update={update} />
                            )}
                            <Controls
                                fields={sections[section]}
                                values={values}
                                update={update}
                            />
                            {section === "Region" &&
                                maximum > 4 &&
                                values.currency !== initial.values.currency && (
                                    <p role="alert">
                                        Changing currency clears the delivery
                                        fee, free delivery threshold and payment
                                        destination. Confirm the new values in
                                        the next steps.
                                    </p>
                                )}
                            {section === "Discovery" && (
                                <DiscoveryPreview values={values} />
                            )}
                        </section>
                    ))}
                    {step === 9 && (
                        <section className="panel stack">
                            <h2>Ready to open locally</h2>
                            <ul className="change-list">
                                {[
                                    [
                                        "Store",
                                        values.name +
                                            " · " +
                                            values.email +
                                            " · " +
                                            values.phone,
                                    ],
                                    [
                                        "Region",
                                        values.country +
                                            " · " +
                                            values.currency +
                                            " · " +
                                            values.timezone,
                                    ],
                                    [
                                        "Branch",
                                        values.branch_name +
                                            " · " +
                                            values.branch_address +
                                            " · " +
                                            values.opens_at +
                                            "–" +
                                            values.closes_at,
                                    ],
                                    [
                                        "Orders",
                                        [
                                            values.allow_pickup ? "Pickup" : "",
                                            values.allow_delivery
                                                ? "Delivery"
                                                : "",
                                        ]
                                            .filter(Boolean)
                                            .join(" · "),
                                    ],
                                    [
                                        "Payment",
                                        values.method === "cash"
                                            ? "Counter cash"
                                            : values.provider +
                                              " · Manual review",
                                    ],
                                    [
                                        "Tax",
                                        values.tax_label +
                                            " " +
                                            Number(values.tax_bps) / 100 +
                                            "%",
                                    ],
                                    [
                                        "Tailoring",
                                        values.measurement_minutes +
                                            " min visits · " +
                                            values.deposit_percent +
                                            "% deposit",
                                    ],
                                    ["Domain", values.website || "Local only"],
                                ].map(([name, value]) => (
                                    <li key={name}>
                                        <strong>{name}</strong>
                                        {value}
                                    </li>
                                ))}
                            </ul>
                            <p>
                                Use any saved step above to edit it. Add
                                products and verify payment destinations before
                                accepting customer orders.
                            </p>
                            <label>
                                <input
                                    type="checkbox"
                                    required
                                    name="ready"
                                    checked={!!values.ready}
                                    onChange={(e) =>
                                        update({ ready: e.target.checked })
                                    }
                                />
                                I reviewed this setup and want to activate the
                                storefront.
                            </label>
                            <ErrorText name="ready" />
                        </section>
                    )}
                    <button className="btn" disabled={busy} aria-busy={busy}>
                        {busy
                            ? "Saving…"
                            : step === 9
                              ? "Activate storefront"
                              : step < maximum
                                ? "Save and return"
                                : "Save and continue"}
                        <ArrowRight size={17} />
                    </button>
                </form>
                <aside className="stack preview-column">
                    <Preview values={values} />
                    <section className="panel stack">
                        <strong>Readiness</strong>
                        <p>
                            Only the bootstrap administrator can view these
                            steps. Progress is saved after each step.
                        </p>
                        <p>
                            {localMail
                                ? "Mail uses a local test transport."
                                : "Verify your mail transport and sender externally."}{" "}
                            DNS, HTTPS and sender ownership are unverified here.
                            No messages or payments are sent by setup.
                        </p>
                    </section>
                </aside>
            </div>
        </div>
    );
}
