import { Head, Link, useForm } from "@inertiajs/react";
import { useShop } from "../shared";
import "../../css/identity.css";

export default function Profile({ emailOtp }: { emailOtp: boolean }) {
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
            <form
                className="panel stack identity-fields"
                onSubmit={(e) => {
                    e.preventDefault();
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
                            value={f.data.name}
                            onChange={(e) => f.setData("name", e.target.value)}
                        />
                    </label>
                    <label>
                        Phone
                        <input
                            type="tel"
                            required
                            value={f.data.phone}
                            onChange={(e) => f.setData("phone", e.target.value)}
                        />
                    </label>
                </div>
                <fieldset className="stack">
                    <legend>Sign-in security</legend>
                    <label className="identity-check">
                        <input
                            type="checkbox"
                            checked={f.data.email_otp}
                            onChange={(e) =>
                                f.setData("email_otp", e.target.checked)
                            }
                        />
                        Always request an email code at sign-in
                    </label>
                    <p className="identity-note">
                        Owner and payment approvals require a sign-in code
                        regardless of this preference. Changing security
                        settings signs you out on all devices.
                    </p>
                    <div className="grid2">
                        <label>
                            New password (optional)
                            <input
                                type="password"
                                minLength={10}
                                autoComplete="new-password"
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
                        value={f.data.current_password}
                        onChange={(e) =>
                            f.setData("current_password", e.target.value)
                        }
                    />
                </label>
                <button className="btn" disabled={f.processing}>
                    Save changes
                </button>
            </form>
        </main>
    );
}
