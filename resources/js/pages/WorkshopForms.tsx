import { useConfirmation } from "../SharedControls";
import { createContext, useContext, useState, type ReactNode } from "react";
import { router } from "@inertiajs/react";
import "./workshop.css";

export type Row = Record<string, any>;
export const Ticket = createContext<Row>({});
export function Post({
    url,
    action,
    children,
    button,
    confirmText,
    hidden = {},
    secondary = false,
}: {
    url?: string;
    action?: string;
    children?: ReactNode;
    button: string;
    confirmText?: string;
    hidden?: Row;
    secondary?: boolean;
}) {
    const j = useContext(Ticket);
    const [ask, confirmation] = useConfirmation();
    const danger = action === "cancel" || action === "remove";
    const messageText =
        confirmText ??
        (action === "remove"
            ? "Return the reserved units to available stock?"
            : undefined);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState("");
    return (
        <form
            className="stack wm-form"
            onSubmit={async (e) => {
                e.preventDefault();
                if (busy) return;
                const form = e.currentTarget;
                if (
                    messageText &&
                    !(await ask({
                        title: button + "?",
                        action: button,
                        message:
                            (j.number ? j.number + " · " : "") + messageText,
                        danger,
                    }))
                )
                    return;
                const data = new FormData(form);
                const body: Row = { ...hidden };
                if (action) body.revision = j.revision;
                for (const [k, v] of data.entries()) {
                    if (k === "pieces" || k === "rechecked")
                        body[k] = data.getAll(k);
                    else if (k.startsWith("dim-"))
                        (body.values ??= {})[k.slice(4)] = v;
                    else body[k] = v;
                }
                setBusy(true);
                setMessage("");
                router.post(
                    url ?? "/desk/tailoring/" + j.id + "/" + action,
                    body,
                    {
                        preserveScroll: !!action || url != "/desk/tailoring",
                        onError: (errors) => {
                            setMessage(Object.values(errors).join(" "));
                            const key = Object.keys(errors)[0]?.replace(
                                /^values\./,
                                "dim-",
                            );
                            const field = form.elements.namedItem(key);
                            if (field instanceof HTMLElement) field.focus();
                        },
                        onFinish: () => setBusy(false),
                        onSuccess: () => {
                            form.reset();
                        },
                    },
                );
            }}
        >
            {confirmation}
            {children}
            {message && (
                <div role="alert" className="error">
                    {message}
                </div>
            )}
            <div>
                <button
                    className={
                        "btn " +
                        (danger ? "danger" : secondary ? "secondary" : "")
                    }
                    aria-busy={busy}
                    disabled={busy}
                >
                    {busy ? "Saving…" : button}
                </button>
            </div>
        </form>
    );
}

export function Field({
    name,
    label,
    value,
    type = "text",
    optional = false,
    step,
    min,
    max,
    placeholder,
}: {
    name: string;
    label: string;
    value?: string | number;
    type?: string;
    optional?: boolean;
    step?: number;
    min?: string | number;
    max?: string | number;
    placeholder?: string;
}) {
    return (
        <label>
            <span>
                {label} {!optional && <span aria-hidden="true">*</span>}
            </span>
            {type === "area" ? (
                <textarea
                    name={name}
                    defaultValue={value ?? ""}
                    required={!optional}
                    placeholder={placeholder}
                    rows={2}
                />
            ) : (
                <input
                    type={type}
                    inputMode={
                        type === "number"
                            ? step && step < 1
                                ? "decimal"
                                : "numeric"
                            : undefined
                    }
                    placeholder={placeholder}
                    required={!optional}
                    name={name}
                    min={min}
                    max={max}
                    step={step}
                    defaultValue={value ?? ""}
                />
            )}
        </label>
    );
}

export function Check({
    name,
    label,
    optional = false,
    value = "1",
}: {
    name: string;
    label: string;
    optional?: boolean;
    value?: string;
}) {
    return (
        <label className="wm-check">
            <input
                name={name}
                type="checkbox"
                value={value}
                required={!optional}
            />
            {label}
        </label>
    );
}
export function Staff({
    label,
    name,
    list,
    value,
}: {
    label: string;
    name: string;
    list: Row[];
    value?: number;
}) {
    return (
        <label>
            {label}
            <select name={name} defaultValue={value ?? ""} required>
                <option value="">Select staff</option>
                {list.map((u) => (
                    <option key={u.id} value={u.id}>
                        {u.name}
                    </option>
                ))}
            </select>
        </label>
    );
}
export function Fold({
    title,
    children,
    open = false,
    sub,
}: {
    title: string;
    children: ReactNode;
    open?: boolean;
    sub?: string;
}) {
    return (
        <details className="panel wm-fold" open={open}>
            <summary>
                {title}
                {sub && <span className="muted">{sub}</span>}
            </summary>
            <div className="stack wm-inner">{children}</div>
        </details>
    );
}

export { localDate as stamp } from "../shared";
export const qty = (n: number, unit: string) => n / 1000 + " " + unit;
