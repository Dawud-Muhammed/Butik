import { router } from "@inertiajs/react";
import { Mail, Monitor, Printer, Smartphone } from "lucide-react";
import { useEffect, useState, type ChangeEvent } from "react";
import { useShop } from "./shared";
import { FilePicker, useFilePreview as useFile } from "./SharedControls";
import { suitThemes, brandStyle } from "./theme";
import { mediaSource } from "./ProductCard";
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
                                {!image && <label htmlFor={id}>{label}</label>}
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
                                        {v &&
                                            !values["remove_" + key] &&
                                            !values[key + "_upload"] && (
                                                <img
                                                    src={v}
                                                    {...mediaSource(v, "65px")}
                                                    alt={label}
                                                    width={65}
                                                    height={55}
                                                    loading="lazy"
                                                />
                                            )}
                                        <FilePicker
                                            id={id}
                                            name={key + "_upload"}
                                            disabled={disabled}
                                            file={
                                                values[key + "_upload"] ?? null
                                            }
                                            label={label}
                                            hint={
                                                "PNG, JPG or WebP" +
                                                (help ? " · " + help : "")
                                            }
                                            onChange={edit}
                                            onClear={() =>
                                                update({
                                                    [key + "_upload"]: null,
                                                })
                                            }
                                            aria-describedby={
                                                errors[key + "_upload"]
                                                    ? "error-" + key
                                                    : undefined
                                            }
                                            aria-invalid={
                                                !!errors[key + "_upload"]
                                            }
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
                        {!image && help && (
                            <small className="muted">{help}</small>
                        )}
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

export function Preview({ values: v }: { values: Values }) {
    const [mode, set] = useState("desktop");
    const logo = useFile(v.logo_upload) || v.logo;
    const [scene, setScene] = useState<keyof typeof suitThemes>("black");
    const [first, ...rest] = String(v[scene] || "")
        .trim()
        .split(/\s+/);
    const previewTheme = suitThemes[scene];
    const photo =
        useFile(v["studio_" + scene + "_upload"]) || v["studio_" + scene];
    const workshop =
        useFile(v["workshop_" + scene + "_upload"]) ||
        (!v["remove_workshop_" + scene] && v["workshop_" + scene]) ||
        "/showroom/workshop/" + scene + "-sm.webp";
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
                data-suit-theme={shopping ? previewTheme : "ivory"}
                data-preview={mode}
                style={
                    {
                        ...brandStyle(v),
                        "--serif": serif,
                    } as React.CSSProperties
                }
            >
                {shopping && photo && !v["remove_studio_" + scene] && (
                    <img
                        key={photo}
                        className="preview-scene"
                        src={photo}
                        {...mediaSource(photo, "420px")}
                        alt=""
                        loading="lazy"
                    />
                )}
                <div className="row">
                    <span className="preview-mark">
                        {logo && !v.remove_logo ? (
                            <img src={logo} alt="Logo" height={28} />
                        ) : (
                            v.monogram
                        )}
                    </span>
                    <strong>{v.name}</strong>
                </div>
                {shopping ? (
                    <>
                        <small>{v.notice}</small>
                        <small className="eyebrow">{v.collection}</small>
                        <div className="preview-title">
                            {first}
                            {rest.length > 0 && <em>{" " + rest.join(" ")}</em>}
                        </div>
                        <p>{v.intro}</p>
                        <b>Shop the look</b>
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
                <div
                    className="setting-nav"
                    role="group"
                    aria-label="Preview suit theme"
                >
                    {(["black", "white", "blue"] as const).map((slot) => (
                        <button
                            type="button"
                            key={slot}
                            aria-pressed={scene === slot}
                            onClick={() => setScene(slot)}
                        >
                            {slot === "white"
                                ? "Ivory"
                                : slot === "black"
                                  ? "Midnight"
                                  : "Royal"}{" "}
                            studio
                        </button>
                    ))}
                </div>
            )}
            {shopping && (
                <details>
                    <summary>Storefront images</summary>
                    <div
                        className="grid2 preview-products"
                        data-suit-theme={previewTheme}
                    >
                        <figure>
                            <img
                                src={workshop}
                                alt={previewTheme + " workshop"}
                                loading="lazy"
                            />
                            <figcaption>{v.workshop_title}</figcaption>
                        </figure>
                        {portrait && !v.remove_portrait && (
                            <figure>
                                <img
                                    src={portrait}
                                    {...mediaSource(portrait, "175px")}
                                    loading="lazy"
                                    alt="Sign-in portrait"
                                />
                                <figcaption>Sign in</figcaption>
                            </figure>
                        )}
                        {tailoring &&
                            v.show_tailoring &&
                            !v.remove_tailoring_image && (
                                <figure>
                                    <img
                                        src={tailoring}
                                        {...mediaSource(tailoring, "175px")}
                                        loading="lazy"
                                        alt="Tailoring example"
                                    />
                                    <figcaption>Tailoring</figcaption>
                                </figure>
                            )}
                    </div>
                </details>
            )}
            <small className="muted">
                Sample {mode} view · unpublished changes appear only here.{" "}
                {shopping &&
                    "Text and controls use contrast-safe shades of the selected colors."}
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
