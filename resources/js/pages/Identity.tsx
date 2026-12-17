import { Head, Link, useForm } from "@inertiajs/react";
import { ArrowRight, ShieldCheck, Eye, EyeOff } from "lucide-react";
import { useState } from "react";
import { useSuitSlot } from "../theme";
import { mediaSource } from "../ProductCard";
import { useShop } from "../shared";
import "../../css/identity.css";

type Props = {
    mode: string;
    token?: string;
    email?: string;
    staffOtp?: boolean;
};
export default function Identity({
    mode,
    token = "",
    email = "",
    staffOtp = false,
}: Props) {
    const { brand } = useShop();
    const [reveal, show] = useState(false);
    const slot = useSuitSlot();
    const portrait =
        brand.portrait === "/showroom/looks/black-gold.png"
            ? "/showroom/looks/" + slot + "-gold.png"
            : brand.portrait;
    const studio = brand["studio_" + slot];
    const form = useForm({
        name: "",
        phone: "",
        email: email || "",
        password: "",
        password_confirmation: "",
        code: "",
        token: token || "",
    });
    const cases: Record<string, [string, string, string]> = {
        login: ["Welcome back", "/login", "Sign in"],
        "staff.login": ["Staff sign in", "/staff/login", "Continue"],
        register: ["Create an account", "/register", "Create account"],
        otp: ["Check your email", "/two-factor", "Verify code"],
        invite: ["Join the team", "/invite/" + token, "Activate account"],
        invalid: ["Invitation unavailable", "", ""],
        "password.request": [
            "Reset your password",
            "/forgot-password",
            "Send reset link",
        ],
        "password.reset": [
            "Choose a new password",
            "/reset-password",
            "Reset password",
        ],
    };
    const [title, action, cta] = cases[mode];
    const isNew = ["register", "password.reset", "invite"].includes(mode);
    const staff =
        mode === "staff.login" ||
        staffOtp ||
        mode === "invite" ||
        mode === "invalid";
    return (
        <main className="page identity-form">
            <Head title={title} />
            <section className="identity-shell">
                <aside aria-hidden="true" className="identity-portrait">
                    {studio && (
                        <img
                            key={studio}
                            alt=""
                            className="identity-studio"
                            loading="lazy"
                            src={studio}
                            {...mediaSource(studio, "450px")}
                            onError={(e) =>
                                (e.currentTarget.style.display = "none")
                            }
                        />
                    )}
                    {portrait && (
                        <img
                            key={portrait}
                            alt=""
                            className="identity-model"
                            loading="lazy"
                            src={portrait}
                            {...mediaSource(portrait, "450px")}
                            onError={(e) =>
                                (e.currentTarget.style.display = "none")
                            }
                        />
                    )}
                </aside>
                <div className="identity-box">
                    <div className="eyebrow row">
                        {staff && <ShieldCheck size={16} />} {brand.name}{" "}
                        {staff ? " / Staff" : ""}
                    </div>
                    <h1>{title}</h1>
                    {mode === "otp" && (
                        <p className="identity-note">
                            Enter the six-digit code sent to your email within
                            five minutes. To request a new code, sign in again.
                        </p>
                    )}
                    {mode === "invite" && (
                        <p className="identity-note">
                            Set a password for <strong>{email}</strong>. Sign in
                            through the staff page after activation.
                        </p>
                    )}
                    {mode === "invalid" && (
                        <p className="identity-note">
                            This one-time link has expired, was cancelled or was
                            already used. Ask your manager for a new invitation
                            if you still need access.
                        </p>
                    )}
                    {mode === "staff.login" && (
                        <p className="identity-note">
                            Use the email address on your shop invitation.
                        </p>
                    )}
                    {action && (
                        <form
                            className="stack"
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (form.processing) return;
                                show(false);
                                form.post(action, {
                                    onFinish: () =>
                                        form.reset(
                                            "password",
                                            "password_confirmation",
                                            "code",
                                        ),
                                });
                            }}
                        >
                            {mode === "register" && (
                                <>
                                    <label>
                                        {"Full name"}
                                        <input
                                            required
                                            name="name"
                                            maxLength={120}
                                            autoComplete="name"
                                            value={form.data.name}
                                            onChange={(e) =>
                                                form.setData(
                                                    "name",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label>
                                        {"Phone"}
                                        <input
                                            type="tel"
                                            name="phone"
                                            maxLength={32}
                                            placeholder={brand.phone_code}
                                            required
                                            autoComplete="tel"
                                            minLength={7}
                                            value={form.data.phone}
                                            onChange={(e) =>
                                                form.setData(
                                                    "phone",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </>
                            )}
                            {mode === "otp" ? (
                                <label>
                                    {"Sign-in code"}
                                    <input
                                        autoFocus
                                        required
                                        pattern="[0-9]{6}"
                                        inputMode="numeric"
                                        name="code"
                                        maxLength={6}
                                        autoComplete="one-time-code"
                                        value={form.data.code}
                                        onChange={(e) =>
                                            form.setData("code", e.target.value)
                                        }
                                    />
                                </label>
                            ) : (
                                mode !== "invite" && (
                                    <label>
                                        {"Email address"}
                                        <input
                                            name="email"
                                            maxLength={255}
                                            autoComplete="username"
                                            type="email"
                                            required
                                            value={form.data.email}
                                            onChange={(e) =>
                                                form.setData(
                                                    "email",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                )
                            )}
                            {!["otp", "password.request"].includes(mode) && (
                                <label>
                                    {"Password"}
                                    <input
                                        autoComplete={
                                            isNew
                                                ? "new-password"
                                                : "current-password"
                                        }
                                        type={reveal ? "text" : "password"}
                                        required
                                        minLength={isNew ? 10 : undefined}
                                        placeholder={
                                            isNew
                                                ? "At least 10 characters"
                                                : ""
                                        }
                                        name="password"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                "password",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                            {isNew && (
                                <label>
                                    {"Repeat password"}
                                    <input
                                        autoComplete="new-password"
                                        type={reveal ? "text" : "password"}
                                        required
                                        name="password_confirmation"
                                        value={form.data.password_confirmation}
                                        onChange={(e) =>
                                            form.setData(
                                                "password_confirmation",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                            {!["otp", "password.request"].includes(mode) && (
                                <button
                                    type="button"
                                    className="identity-link row"
                                    onClick={() => show(!reveal)}
                                    aria-pressed={reveal}
                                >
                                    {reveal ? (
                                        <EyeOff size={16} />
                                    ) : (
                                        <Eye size={16} />
                                    )}{" "}
                                    {reveal ? "Hide" : "Show"}{" "}
                                    {isNew ? "passwords" : "password"}
                                </button>
                            )}
                            {["login", "staff.login"].includes(mode) && (
                                <Link href="/forgot-password">
                                    {"Forgot your password?"}
                                </Link>
                            )}
                            <button className="btn" disabled={form.processing}>
                                {form.processing ? "Please wait…" : cta}{" "}
                                <ArrowRight size={17} />
                            </button>
                        </form>
                    )}
                    {mode === "login" ? (
                        <p className="identity-note">
                            {"New here?"}{" "}
                            <Link href="/register">{"Create an account"}</Link>
                        </p>
                    ) : (
                        <Link
                            href={
                                staff && mode !== "staff.login"
                                    ? "/staff/login"
                                    : "/login"
                            }
                        >
                            {mode === "staff.login"
                                ? "Customer sign in"
                                : "Back to sign in"}
                        </Link>
                    )}
                </div>
            </section>
        </main>
    );
}
