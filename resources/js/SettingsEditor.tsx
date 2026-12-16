import { router } from "@inertiajs/react";
import { Mail, Monitor, Printer, Smartphone } from "lucide-react";
import { useEffect, useState, type ChangeEvent } from "react";
import { useShop } from "./shared";
import "../css/settings.css";

export type Values = Record<string, any>;
type Spec = { label: string; type: string | string[]; help?: string };
export type Fields = Record<string, Spec>;
export type EditorProps = {
    sections: Record<string, Fields>;
    presets: Record<string, Values>;
    timezones: string[];
};
export type Update = (values: Values) => void;

export function useProtection(dirty: boolean) {
    useEffect(() => {
        if (!dirty) return;
        const leaving = (e: BeforeUnloadEvent) => {
            e.preventDefault();
            e.returnValue = true;
        };
        window.addEventListener("beforeunload", leaving);
        const remove = router.on("before", ({ detail: { visit } }) => {
            if (
                (visit.method === "get" ||
                    visit.url.pathname === "/desk/switch" ||
                    (visit.url.pathname === "/logout" &&
                        window.location.pathname !== "/desk/setup")) &&
                !window.confirm("Discard your unsaved changes?")
            )
                return false;
        });
        return () => {
            remove();
            window.removeEventListener("beforeunload", leaving);
        };
    }, [dirty]);
}

export function Presets({
    presets,
    update,
}: {
    presets: EditorProps["presets"];
    update: Update;
}) {
    return (
        <div>
            <strong>Start from a preset</strong>
            <p className="muted">
                Use a preset to fill regional fields, then adjust them
                individually.
            </p>
            <div className="row preset-list">
                {Object.entries(presets).map(([code, values]) => (
                    <button
                        type="button"
                        key={code}
                        className="btn secondary sm"
                        onClick={() => update(values)}
                    >
                        {
                            (
                                {
                                    ET: "Ethiopia",
                                    GB: "United Kingdom",
                                    AE: "United Arab Emirates",
                                } as Record<string, string>
                            )[code]
                        }{" "}
                        · {values.currency}
                    </button>
                ))}
            </div>
        </div>
    );
}

export function ErrorText({ name }: { name: string }) {
    const { errors } = useShop();
    const message =
        errors[name] ||
        errors[name + "_upload"] ||
        Object.entries(errors).find(([key]) => key.startsWith(name + "."))?.[1];
    return message ? (
        <small className="field-error" role="alert" id={"error-" + name}>
            {String(message)}
        </small>
    ) : null;
}

export function Controls({
    fields,
    values,
    update,
    inherited,
    reset,
    locked,
}: {
    fields: Fields;
    values: Values;
    update: Update;
    inherited?: (name: string) => string;
    reset?: (name: string) => void;
    locked?: (name: string) => boolean;
}) {
    const { errors } = useShop();
    return (
        <div className="setting-fields">
            {Object.entries(fields).map(([key, { label, type, help }]) => {
                const v = values[key],
                    source = inherited?.(key);
                const id = "field-" + key;
                const disabled = locked?.(key) ?? false;
                const edit = (
                    e: ChangeEvent<
                        | HTMLInputElement
                        | HTMLSelectElement
                        | HTMLTextAreaElement
                    >,
                ) => {
                    const el = e.currentTarget;
                    if (el instanceof HTMLInputElement && el.type === "file") {
                        update({
                            [key + "_upload"]: el.files?.[0] ?? null,
                            ["remove_" + key]: false,
                        });
                    } else
                        update({
                            [key]:
                                el instanceof HTMLInputElement &&
                                el.type === "checkbox"
                                    ? el.checked
                                    : el.value,
                        });
                };
                const attr = {
                    id,
                    name: key,
                    disabled,
                    onChange: edit,
                    "aria-invalid": !!errors[key],
                    "aria-describedby": errors[key]
                        ? "error-" + key
                        : undefined,
                };
                const image = type === "image";
                const text = type === "textarea" || type === "dates";
                return (
                    <div
                        className={
                            "setting-control" + (image || text ? " full" : "")
                        }
                        key={key}
                    >
                        {type === "checkbox" ? (
                            <label className="check">
                                <input
                                    type="checkbox"
                                    {...attr}
                                    checked={!!v}
                                />
                                {label}
                            </label>
                        ) : (
                            <>
                                <label htmlFor={id}>{label}</label>
                                {Array.isArray(type) ? (
                                    <select {...attr} value={v ?? ""}>
                                        {type.map((choice) => (
                                            <option key={choice} value={choice}>
                                                {choice}
                                            </option>
                                        ))}
                                    </select>
                                ) : text ? (
                                    <textarea
                                        {...attr}
                                        value={
                                            Array.isArray(v)
                                                ? v.join("\n")
                                                : (v ?? "")
                                        }
                                    />
                                ) : image ? (
                                    <div className="row">
                                        <ImagePreview
                                            label={label}
                                            file={values[key + "_upload"]}
                                            url={
                                                values["remove_" + key] ? "" : v
                                            }
                                        />
                                        <input
                                            type="file"
                                            id={id}
                                            name={key + "_upload"}
                                            disabled={disabled}
                                            onChange={edit}
                                            accept="image/png,image/jpeg,image/webp"
                                        />
                                        {v && (
                                            <label>
                                                <input
                                                    type="checkbox"
                                                    disabled={disabled}
                                                    checked={
                                                        !!values[
                                                            "remove_" + key
                                                        ]
                                                    }
                                                    onChange={(e) =>
                                                        update({
                                                            ["remove_" + key]:
                                                                e.target
                                                                    .checked,
                                                            [key + "_upload"]:
                                                                null,
                                                        })
                                                    }
                                                />
                                                Reset image
                                            </label>
                                        )}
                                    </div>
                                ) : (
                                    <input
                                        {...attr}
                                        type={
                                            type === "timezone" ? "text" : type
                                        }
                                        list={
                                            type === "timezone"
                                                ? "shop-zones"
                                                : undefined
                                        }
                                        value={v ?? ""}
                                        autoComplete={
                                            type === "password"
                                                ? key === "current_password"
                                                    ? "current-password"
                                                    : "new-password"
                                                : undefined
                                        }
                                    />
                                )}
                            </>
                        )}
                        {source && (
                            <div className="between setting-origin">
                                <small>{source}</small>
                                {reset && source === "Branch override" && (
                                    <button
                                        type="button"
                                        disabled={disabled}
                                        className="linky"
                                        onClick={() => reset(key)}
                                    >
                                        Inherit
                                    </button>
                                )}
                            </div>
                        )}
                        {help && <small className="muted">{help}</small>}
                        <ErrorText name={key} />
                    </div>
                );
            })}
        </div>
    );
}

export function Zones({ timezones }: { timezones: string[] }) {
    return (
        <datalist id="shop-zones">
            {timezones.map((v) => (
                <option key={v} value={v} />
            ))}
        </datalist>
    );
}

function useFile(file?: File) {
    const [url, set] = useState("");
    useEffect(() => {
        if (!file) {
            set("");
            return;
        }
        const src = URL.createObjectURL(file);
        set(src);
        return () => URL.revokeObjectURL(src);
    }, [file]);
    return url;
}

function ImagePreview({
    file,
    url,
    label,
}: {
    file?: File;
    url?: string;
    label: string;
}) {
    const image = useFile(file) || url;
    return image ? (
        <img src={image} alt={label} width={65} height={55} />
    ) : null;
}

export function Preview({ values: v }: { values: Values }) {
    const [mode, set] = useState("desktop");
    const logo = useFile(v.logo_upload) || v.logo;
    const [scene, setScene] = useState("black");
    const photo =
        useFile(v["studio_" + scene + "_upload"]) || v["studio_" + scene];
    const portrait = useFile(v.portrait_upload) || v.portrait;
    const tailoring = useFile(v.tailoring_image_upload) || v.tailoring_image;
    const shopping = ["desktop", "mobile"].includes(mode);
    const serif =
        v.typography === "classic"
            ? "Georgia,serif"
            : v.typography === "modern"
              ? "var(--sans)"
              : '"Bodoni Moda Variable",serif';
    return (
        <section className="panel stack setting-preview">
            <div className="between">
                <h2>Preview</h2>
                <div className="row">
                    {(
                        [
                            ["desktop", Monitor],
                            ["mobile", Smartphone],
                            ["email", Mail],
                            ["print", Printer],
                        ] as const
                    ).map(([name, Icon]) => (
                        <button
                            className="icn"
                            type="button"
                            key={name}
                            aria-label={name + " preview"}
                            title={name + " preview"}
                            aria-pressed={mode === name}
                            onClick={() => set(name)}
                        >
                            <Icon size={18} />
                        </button>
                    ))}
                </div>
            </div>
            <div
                className={"preview-surface " + mode}
                style={{
                    fontFamily: "var(--sans)",
                    color: shopping ? v.paper : v.ink,
                    backgroundColor: shopping ? v.ink : v.paper,
                    backgroundImage:
                        shopping && photo && !v["remove_studio_" + scene]
                            ? 'linear-gradient(100deg,rgba(12,9,6,.82),rgba(0,0,0,.25)),url("' +
                              photo +
                              '")'
                            : undefined,
                    borderRadius: Number(v.card_radius),
                }}
            >
                <div className="row">
                    <span
                        style={{
                            fontFamily: serif,
                            color: shopping ? v.accent : v.ink,
                        }}
                    >
                        {logo && !v.remove_logo ? (
                            <img src={logo} alt="Logo" height={28} />
                        ) : (
                            v.monogram
                        )}
                    </span>
                    <strong style={{ fontFamily: serif }}>{v.name}</strong>
                </div>
                {shopping ? (
                    <>
                        <small>{v.notice}</small>
                        <small className="eyebrow" style={{ color: v.accent }}>
                            {v.collection}
                        </small>
                        <div
                            className="preview-title"
                            style={{ fontFamily: serif }}
                        >
                            {v[scene]}
                        </div>
                        <p>{v.intro}</p>
                        <b style={{ color: v.ink, backgroundColor: v.accent }}>
                            Shop the look
                        </b>
                    </>
                ) : mode === "email" ? (
                    <>
                        <span>From {v.sender_name || v.name}</span>
                        <span>Reply to {v.reply_to || v.email}</span>
                        <p>{v.email_intro}</p>
                        <strong>Your appointment</strong>
                        <span>Check your inbox for visit details.</span>
                        <p>{v.reminder}</p>
                        <p>{v.email_footer}</p>
                    </>
                ) : (
                    <>
                        <strong>{v.legal_name || v.name}</strong>
                        {v.business_id}
                        <p>
                            {v.phone} · {v.email}
                        </p>
                        <strong>{v.receipt_heading}</strong>
                        <span>{v.invoice_prefix} · Sample receipt</span>
                        <span>
                            {v.tax_label} {Number(v.tax_bps) / 100}%{" "}
                            {v.tax_inclusive ? "included" : "added"}
                        </span>
                        <span>Currency · {v.currency}</span>
                        {v.exchanges_enabled === false && (
                            <span>Exchanges unavailable</span>
                        )}
                        <p style={{ whiteSpace: "pre-line" }}>{v.footer}</p>
                    </>
                )}
            </div>
            {shopping && (
                <div className="setting-nav">
                    {["black", "blue", "white"].map((slot) => (
                        <button
                            type="button"
                            key={slot}
                            aria-pressed={scene === slot}
                            onClick={() => setScene(slot)}
                        >
                            {slot === "white"
                                ? "Ivory"
                                : slot === "black"
                                  ? "Black"
                                  : "Blue"}{" "}
                            studio
                        </button>
                    ))}
                </div>
            )}
            {shopping && (
                <details>
                    <summary>Storefront images</summary>
                    <div className="grid2 preview-products">
                        {portrait && !v.remove_portrait && (
                            <figure>
                                <img src={portrait} alt="Sign-in portrait" />
                                <figcaption>Sign in</figcaption>
                            </figure>
                        )}
                        {tailoring &&
                            v.show_tailoring &&
                            !v.remove_tailoring_image && (
                                <figure>
                                    <img
                                        src={tailoring}
                                        alt="Tailoring example"
                                    />
                                    <figcaption>Tailoring</figcaption>
                                </figure>
                            )}
                    </div>
                </details>
            )}
            <small className="muted">
                Sample {mode} view · unpublished changes appear only here.
            </small>
        </section>
    );
}

export function DiscoveryPreview({ values: v }: { values: Values }) {
    return (
        <div className="stack">
            <h3>Search preview</h3>
            <div className="setting-search-result">
                <small>{v.website || "No public domain"}</small>
                <h3>
                    {v.name} · {v.collection}
                </h3>
                <p>{v.about}</p>
            </div>
            <small className="muted">
                After activation, review canonical URLs, crawler preferences and
                public pages in SEO &amp; Discoverability. Domain ownership,
                DNS, TLS and sender verification require separate checks. No
                gateway is connected by setup.
            </small>
        </div>
    );
}
