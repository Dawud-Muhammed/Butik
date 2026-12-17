import { Head, Link, useForm } from "@inertiajs/react";
import { useShop } from "../shared";
import ThemePicker from "../ThemePicker";
import "../../css/identity.css";

export default function Profile({
    emailOtp,
    canUseEmailOtp,
}: {
    emailOtp: boolean;
    canUseEmailOtp: boolean;
}) {
    const { user } = useShop();
    const f = useForm({
        name: user?.name ?? "",
        phone: user?.phone ?? "",
        email_otp: emailOtp,
        current_password: "",
        password: "",
        password_confirmation: "",
    });
    return (
        <main className="page identity-form">
            <Head title="Profile" />
            <div className="identity-fields">
                <ThemePicker />
            </div>
            <form
                className="panel stack identity-fields"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (f.processing) return;
                    f.post("/profile", {
                        onFinish: () =>
                            f.reset(
                                "current_password",
                                "password",
                                "password_confirmation",
                            ),
                    });
                }}
            >
                <Link
                    href={user?.kind === "customer" ? "/account" : "/desk"}
                    className="identity-link"
                >
                    Back to overview
                </Link>
                <h1>Profile & security</h1>
                <p className="muted">{user?.email}</p>
                <div className="grid2">
                    <label>
                        Full name
                        <input
                            required
                            name="name"
                            autoComplete="name"
                            maxLength={120}
                            value={f.data.name}
                            onChange={(e) => f.setData("name", e.target.value)}
                        />
                    </label>
                    <label>
                        Phone
                        <input
                            name="phone"
                            autoComplete="tel"
                            minLength={7}
                            maxLength={32}
                            type="tel"
                            required
                            value={f.data.phone}
                            onChange={(e) => f.setData("phone", e.target.value)}
                        />
                    </label>
                </div>
                <fieldset className="stack">
                    <legend>Sign-in security</legend>
                    {canUseEmailOtp && (
                        <label className="identity-check">
                            <input
                                name="email_otp"
                                type="checkbox"
                                checked={f.data.email_otp}
                                onChange={(e) =>
                                    f.setData("email_otp", e.target.checked)
                                }
                            />
                            Always request an email code at sign-in
                        </label>
                    )}
                    <p className="identity-note">
                        {canUseEmailOtp
                            ? "Owner and payment approvals require a sign-in code regardless of this preference."
                            : "This demo account has no inbox for sign-in codes."}{" "}
                        Changing security settings signs you out on all devices.
                    </p>
                    <div className="grid2">
                        <label>
                            New password (optional)
                            <input
                                type="password"
                                minLength={10}
                                autoComplete="new-password"
                                name="password"
                                value={f.data.password}
                                onChange={(e) =>
                                    f.setData("password", e.target.value)
                                }
                            />
                        </label>
                        <label>
                            Repeat new password
                            <input
                                type="password"
                                autoComplete="new-password"
                                name="password_confirmation"
                                value={f.data.password_confirmation}
                                onChange={(e) =>
                                    f.setData(
                                        "password_confirmation",
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                </fieldset>
                <label>
                    Confirm your current password
                    <input
                        type="password"
                        required
                        autoComplete="current-password"
                        name="current_password"
                        value={f.data.current_password}
                        onChange={(e) =>
                            f.setData("current_password", e.target.value)
                        }
                    />
                </label>
                <button className="btn" disabled={f.processing}>
                    {f.processing ? "Saving…" : "Save changes"}
                </button>
            </form>
        </main>
    );
}
