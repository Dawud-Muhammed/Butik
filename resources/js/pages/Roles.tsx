import { useConfirmation } from "../SharedControls";
import { router } from "@inertiajs/react";
import { useState } from "react";
import { LockKeyhole, ShieldPlus } from "lucide-react";
import { useShop } from "../shared";
import "../../css/identity.css";

type Role = {
    id: number;
    name: string;
    description: string | null;
    protected: boolean;
    members: string[];
    keys: string[];
    editable: boolean;
};
type Permission = { key: string; label: string; scope: string };
type Draft = {
    id: number | null;
    name: string;
    description: string;
    keys: string[];
};
export default function Roles({
    roles,
    catalog,
    owner,
}: {
    roles: Role[];
    catalog: Permission[];
    owner: boolean;
}) {
    const { can } = useShop();
    const [form, edit] = useState<Draft | null>(null);
    const [query, search] = useState("");
    const [busy, setBusy] = useState(false);
    const [ask, confirmation] = useConfirmation();
    const create = can("roles.create") && can("roles.grant_permissions");
    const groups: Record<string, Permission[]> = {};
    for (const item of catalog) {
        if (
            !can(item.key) ||
            ![item.label, item.key]
                .join(" ")
                .toLowerCase()
                .includes(query.toLowerCase().trim())
        )
            continue;
        const name = item.label.split(" / ")[0];
        (groups[name] ??= []).push(item);
    }
    function open(role?: Role, copy = false) {
        search("");
        edit({
            id: copy ? null : (role?.id ?? null),
            name: role ? (copy ? role.name + " copy" : role.name) : "",
            description: role?.description || "",
            keys: role?.keys.filter(can) || [],
        });
        window.scrollTo({ top: 0 });
    }
    function select(keys: string[], checked: boolean) {
        if (!form) return;
        edit({
            ...form,
            keys: checked
                ? [...new Set([...form.keys, ...keys])]
                : form.keys.filter((k) => !keys.includes(k)),
        });
    }
    return (
        <div className="page stack identity-form">
            {confirmation}
            <header className="page-head">
                <div>
                    <span className="eyebrow">
                        {catalog.length} permissions
                    </span>
                    <h1>Roles &amp; access</h1>
                </div>
                {!form && create && (
                    <button className="btn" onClick={() => open()}>
                        <ShieldPlus size={17} /> Create role
                    </button>
                )}
            </header>
            {form && (
                <form
                    className="panel stack"
                    onSubmit={async (e) => {
                        e.preventDefault();
                        if (busy) return;
                        if (
                            form.id &&
                            roles.some(
                                (r) => r.id === form.id && r.members.length,
                            ) &&
                            !(await ask({
                                title: "Apply changes to " + form.name + "?",
                                message:
                                    "Employees with this role will be signed out at every branch.",
                                action: "Apply changes",
                                danger: true,
                            }))
                        )
                            return;
                        setBusy(true);
                        router.post("/desk/roles", form, {
                            onSuccess: () => edit(null),
                            onFinish: () => setBusy(false),
                        });
                    }}
                >
                    <div className="between">
                        <h2>{form.id ? "Edit role" : "New role"}</h2>
                        <button
                            className="identity-action"
                            type="button"
                            onClick={() => edit(null)}
                        >
                            Cancel
                        </button>
                    </div>
                    <div className="grid2">
                        <label>
                            Role name
                            <input
                                required
                                maxLength={100}
                                value={form.name}
                                onChange={(e) =>
                                    edit({ ...form, name: e.target.value })
                                }
                            />
                        </label>
                        <label>
                            Description
                            <input
                                maxLength={400}
                                value={form.description}
                                onChange={(e) =>
                                    edit({
                                        ...form,
                                        description: e.target.value,
                                    })
                                }
                            />
                        </label>
                    </div>
                    <div className="identity-stats">
                        Branch permissions apply to assigned locations. Business
                        permissions can affect the entire shop. Review the scope
                        of each grant.
                    </div>
                    <input
                        aria-label="Filter permissions"
                        type="search"
                        placeholder="Filter permissions"
                        value={query}
                        onChange={(e) => search(e.target.value)}
                    />
                    <div className="identity-groups stack">
                        {Object.entries(groups).map(([name, rights]) => {
                            const checked = rights.every((p) =>
                                form.keys.includes(p.key),
                            );
                            return (
                                <fieldset key={name} className="stack">
                                    <legend>{name}</legend>
                                    <div className="between">
                                        <span className="muted">
                                            {
                                                rights.filter((r) =>
                                                    form.keys.includes(r.key),
                                                ).length
                                            }{" "}
                                            / {rights.length}
                                        </span>
                                        <button
                                            type="button"
                                            className="identity-action"
                                            onClick={() =>
                                                select(
                                                    rights.map((r) => r.key),
                                                    !checked,
                                                )
                                            }
                                        >
                                            {checked
                                                ? "Clear shown"
                                                : "Select shown"}
                                        </button>
                                    </div>
                                    <div className="identity-grants">
                                        {rights.map((p) => (
                                            <label
                                                key={p.key}
                                                className="identity-check"
                                                title={p.key}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={form.keys.includes(
                                                        p.key,
                                                    )}
                                                    onChange={(e) =>
                                                        select(
                                                            [p.key],
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {p.label
                                                        .split(" / ")
                                                        .at(-1)}
                                                    <br />
                                                    <small className="muted">
                                                        {p.scope.replaceAll(
                                                            "_",
                                                            " ",
                                                        )}
                                                    </small>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            );
                        })}
                        {!Object.keys(groups).length && (
                            <p>No matching permissions.</p>
                        )}
                    </div>
                    <div className="between">
                        <span>{form.keys.length} selected</span>
                        <button
                            className="btn"
                            disabled={!form.keys.length || busy}
                        >
                            Save role
                        </button>
                    </div>
                </form>
            )}
            <div className="grid2">
                {roles.map((role) => (
                    <section key={role.id} className="panel stack">
                        <div className="between">
                            <h2>{role.name}</h2>
                            {role.protected && (
                                <LockKeyhole size={18} aria-label="Protected" />
                            )}
                        </div>
                        {role.description && <div>{role.description}</div>}
                        <div className="identity-note">
                            {role.protected
                                ? "Protected owner access to the entire shop"
                                : role.members.length
                                  ? role.members.join(" · ")
                                  : owner
                                    ? "Unassigned"
                                    : "Unassigned here"}
                        </div>
                        <details className="identity-stats">
                            <summary>{role.keys.length} permissions</summary>
                            <div className="identity-groups">
                                {catalog
                                    .filter((p) => role.keys.includes(p.key))
                                    .map((p) => (
                                        <div key={p.key}>{p.label}</div>
                                    ))}
                            </div>
                        </details>
                        {!role.protected && (
                            <div className="row">
                                {role.editable &&
                                    can("roles.edit") &&
                                    can("roles.grant_permissions") && (
                                        <button
                                            className="btn secondary sm"
                                            onClick={() => open(role)}
                                        >
                                            Edit
                                        </button>
                                    )}
                                {create && role.keys.every(can) && (
                                    <button
                                        className="identity-action"
                                        onClick={() => open(role, true)}
                                    >
                                        Duplicate
                                    </button>
                                )}
                                {can("roles.archive") &&
                                    role.editable &&
                                    !role.members.length && (
                                        <button
                                            className="btn danger sm"
                                            disabled={busy}
                                            onClick={async () => {
                                                if (
                                                    !(await ask({
                                                        title:
                                                            "Archive " +
                                                            role.name +
                                                            "?",
                                                        message:
                                                            "This role will no longer be available for new assignments.",
                                                        action: "Archive role",
                                                        danger: true,
                                                    }))
                                                )
                                                    return;
                                                setBusy(true);
                                                router.post(
                                                    "/desk/roles/" +
                                                        role.id +
                                                        "/archive",
                                                    {},
                                                    {
                                                        onFinish: () =>
                                                            setBusy(false),
                                                    },
                                                );
                                            }}
                                        >
                                            Archive
                                        </button>
                                    )}
                            </div>
                        )}
                    </section>
                ))}
            </div>
        </div>
    );
}
