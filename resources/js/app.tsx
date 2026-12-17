import {
    createInertiaApp,
    Head,
    Link,
    router,
    usePage,
} from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import { ReactNode, useEffect, useLayoutEffect, useRef, useState } from "react";
import {
    Menu,
    Heart,
    X,
    Search,
    UserRound,
    ShoppingBag,
    LogOut,
    Bell,
    LayoutDashboard,
    Store,
    Users,
    ShoppingBasket,
    Shirt,
    ChartNoAxesCombined,
    CalendarDays,
    Package,
    Scissors,
    Settings,
    ShieldCheck,
    Building2,
    ContactRound,
    History,
    WalletCards,
    Coins,
    Receipt,
    ArrowUpRight,
    Layers,
    type LucideIcon,
} from "lucide-react";
import { bag, useShop, configure, storeKey } from "./shared";
import "@fontsource-variable/dm-sans/index.css";
import "@fontsource-variable/bodoni-moda/index.css";
import "@fontsource-variable/bodoni-moda/wght-italic.css";
import "../css/theme.css";
import { brandStyle, reconcileAppearance } from "./theme";
import { Mark } from "./BrandMark";
import { ensureHistoryStorage } from "./session";
import DiscoveryHead from "./DiscoveryHead";
import "../css/app.css";

function Wordmark({ desk = false }) {
    const { brand } = useShop();
    return (
        <Link href={desk ? "/desk" : "/"} className="wordmark">
            <Mark brand={brand} />
            <span>{brand.name}</span>
        </Link>
    );
}
function Logout() {
    return (
        <button
            className="icn"
            title="Sign out"
            aria-label="Sign out"
            onClick={() => router.post("/logout")}
        >
            <LogOut />
        </button>
    );
}
function Inbox() {
    const { unread } = useShop();
    return (
        <Link href="/inbox" className="icn" aria-label="Inbox">
            <Bell />
            {!!unread && <sup>{unread}</sup>}
        </Link>
    );
}
function useDrawer(open: boolean, close: () => void) {
    const panel = useRef<HTMLElement>(null);
    useEffect(() => {
        if (!open || !panel.current) return;
        const box = panel.current;
        const origin = document.activeElement;
        const actions = () =>
            Array.from(
                box.querySelectorAll<HTMLElement>(
                    "a[href],button:not(:disabled),input",
                ),
            ).filter((el) => el.getClientRects().length);
        actions()[0]?.focus();
        function key(e: KeyboardEvent) {
            if (e.key === "Escape") {
                e.preventDefault();
                close();
            }
            if (e.key !== "Tab") return;
            const items = actions(),
                first = items[0],
                last = items.at(-1);
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last?.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first?.focus();
            }
        }
        const viewport = matchMedia(
            box.tagName === "ASIDE"
                ? "(max-width:1024px)"
                : "(max-width:800px)",
        );
        function resize() {
            if (!viewport.matches) close();
        }
        viewport.addEventListener("change", resize);
        box.addEventListener("keydown", key);
        return () => {
            viewport.removeEventListener("change", resize);
            box.removeEventListener("keydown", key);
            if (origin instanceof HTMLElement)
                origin.focus({ preventScroll: true });
        };
    }, [open]);
    return panel;
}
function StoreHeader({ home }: { home: boolean }) {
    const { url } = usePage();
    const { user, brand } = useShop();
    const [menu, setMenu] = useState(false),
        [search, setSearch] = useState(false);
    const drawer = useDrawer(menu, () => setMenu(false));
    const searchButton = useRef<HTMLButtonElement>(null);
    const [count, update] = useState(() =>
        bag().reduce((a, b) => a + b.qty, 0),
    );
    useEffect(() => {
        const fn = (event?: StorageEvent) => {
            if (!event?.key || event.key === storeKey("bag"))
                update(bag().reduce((a, b) => a + b.qty, 0));
        };
        fn();
        window.addEventListener("storage", fn);
        setMenu(false);
        setSearch(false);
        return () => window.removeEventListener("storage", fn);
    }, [url]);
    const links = [
        ["/collection", "Collection"],
        ["/collection/suits", "Suits"],
        ["/collection/shoes", "Shoes"],
        ["/visit", "Tailoring"],
    ];
    return (
        <>
            {brand.notice && <div className="announce">{brand.notice}</div>}
            <header
                className={"shop-nav " + (home ? "over" : "")}
                onKeyDown={(e) => {
                    if (e.key === "Escape") {
                        if (search) searchButton.current?.focus();
                        setMenu(false);
                        setSearch(false);
                    }
                }}
            >
                <button
                    className="icn mobile"
                    aria-label="Menu"
                    aria-expanded={menu}
                    onClick={() => {
                        setMenu(!menu);
                        setSearch(false);
                    }}
                >
                    {menu ? <X /> : <Menu />}
                </button>
                <Wordmark />
                <nav
                    ref={drawer}
                    aria-label="Shop"
                    className={menu ? "open" : ""}
                >
                    {links.map(([href, label]) => (
                        <Link
                            key={href}
                            onClick={() => setMenu(false)}
                            href={href}
                            aria-current={
                                url.split("?")[0] === href ? "page" : undefined
                            }
                            className={
                                url.split("?")[0] === href ||
                                (home && href === "/collection")
                                    ? "chosen"
                                    : ""
                            }
                        >
                            {label}
                        </Link>
                    ))}
                    <Link className="mobile" href="/orders">
                        My orders
                    </Link>
                    <Link className="mobile" href="/book">
                        Measurements
                    </Link>
                </nav>
                <div className="shop-icons">
                    <button
                        className="icn"
                        ref={searchButton}
                        aria-label="Search"
                        aria-expanded={search}
                        onClick={() => {
                            setSearch(!search);
                            setMenu(false);
                        }}
                    >
                        {search ? <X /> : <Search />}
                    </button>
                    <Link
                        href={user ? "/account" : "/login"}
                        className="icn"
                        aria-label={user ? "Account" : "Sign in"}
                    >
                        <UserRound />
                    </Link>
                    <Link
                        href="/wishlist"
                        className="icn"
                        aria-label="Wishlist"
                    >
                        <Heart />
                    </Link>
                    <Link href="/bag" className="icn" aria-label="Shopping bag">
                        <ShoppingBag />
                        {count > 0 && (
                            <sup aria-label={count + " items"}>{count}</sup>
                        )}
                    </Link>
                </div>
                {search && (
                    <form
                        className="quick-find"
                        onSubmit={(e) => {
                            e.preventDefault();
                            setSearch(false);
                            router.get("/collection", {
                                q: String(
                                    new FormData(e.currentTarget).get("q") ||
                                        "",
                                ),
                            });
                        }}
                    >
                        <label>
                            Search collection
                            <input
                                name="q"
                                type="search"
                                autoFocus
                                placeholder="Search suits, shoes, colors…"
                                aria-label="Search collection"
                            />
                        </label>
                        <button className="btn">{"Search"}</button>
                    </form>
                )}
            </header>
        </>
    );
}
function Footer() {
    const { brand, user } = useShop();
    return (
        <footer className="shop-footer">
            <div className="between">
                <Wordmark />
                <div className="row">
                    <Link href="/visit">{"Our branches"}</Link>
                    <Link href="/book">{"Book a measurement"}</Link>
                    <Link href="/orders">{"My orders"}</Link>
                    {user ? (
                        <>
                            <Inbox />
                            <Logout />
                        </>
                    ) : (
                        <Link href="/staff/login">Staff access</Link>
                    )}
                    <Link href="/guides">Guides</Link>
                </div>
            </div>
            <div className="between">
                <small>
                    © {new Date().getFullYear()} {brand.name}
                </small>
                <div className="row">
                    {brand.email && (
                        <a href={"mailto:" + brand.email}>{brand.email}</a>
                    )}
                    {brand.phone && (
                        <a href={"tel:" + brand.phone}>{brand.phone}</a>
                    )}
                    {brand.social && (
                        <a href={brand.social}>
                            Social <ArrowUpRight size={14} />
                        </a>
                    )}
                    <Link href="/visit#policies">Shop policies</Link>
                </div>
            </div>
            {brand.web_footer && <small>{brand.web_footer}</small>}
        </footer>
    );
}
const entries: [string, string, LucideIcon, string?][] = [
    ["", "Overview", LayoutDashboard],
    ["orders", "Orders", ShoppingBasket, "orders.view"],
    ["counter", "Counter sale", Receipt, "orders.counter_sale"],
    ["appointments", "Appointments", CalendarDays, "appointments.view"],
    [
        "tailoring",
        "Tailoring",
        Scissors,
        "jobs.view jobs.view_assigned materials.reserve",
    ],
    ["customers", "Customers", ContactRound, "customers.view"],
    ["products", "Catalogue", Shirt, "catalog.view"],
    ["stock", "Inventory", Package, "stock.view"],
    [
        "materials",
        "Materials",
        Layers,
        "materials.view_available stock.receive",
    ],
    ["shifts", "Cash shifts", Coins, "shifts.open"],
    ["payments", "Payment accounts", WalletCards, "payment_accounts.manage"],
    [
        "reports",
        "Reports",
        ChartNoAxesCombined,
        "reports.branch_sales reports.workshop reports.cash reports.inventory",
    ],
    ["audit", "Audit log", History, "audit.view_all audit.view_branch"],
    ["team", "Team", Users, "staff.view"],
    ["roles", "Permissions", ShieldCheck, "roles.view"],
    ["branches", "Branches", Building2, "branches.view"],
    ["settings", "Business settings", Settings, "brand.manage"],
    ["discovery", "SEO & discovery", Search, "seo.manage"],
];
function DeskLayout({ children }: { children: ReactNode }) {
    const { user, can, branch, branches } = useShop(),
        { url } = usePage();
    const [menu, open] = useState(false);
    const drawer = useDrawer(menu, () => open(false));
    const [query, search] = useState("");
    const section = entries.find(
        ([path]) => path && url.split(/[/?]/)[2] === path,
    )?.[1];
    const allowed = entries.filter(
        ([, title, , perm]) =>
            (!perm || perm.split(" ").some(can)) &&
            title.toLowerCase().includes(query.toLowerCase().trim()),
    );
    useEffect(() => {
        open(false);
        search("");
    }, [url]);
    return (
        <div className="workspace">
            {menu && (
                <button
                    className="curtain"
                    aria-label="Close menu"
                    onClick={() => open(false)}
                />
            )}
            <aside ref={drawer} className={"side " + (menu ? "show" : "")}>
                <Wordmark desk />
                <button
                    className="icn mobile close-side"
                    aria-label="Close navigation"
                    onClick={() => open(false)}
                >
                    <X />
                </button>
                <label className="menu-search">
                    Find a workspace
                    <input
                        type="search"
                        value={query}
                        onChange={(e) => search(e.target.value)}
                    />
                </label>
                <nav aria-label="Staff">
                    {!allowed.length && (
                        <span role="status">No matching pages.</span>
                    )}
                    {allowed.map(([path, title, Icon]) => {
                        const href = path ? "/desk/" + path : "/desk";
                        return (
                            <Link
                                href={href}
                                key={path}
                                aria-current={
                                    url.split("?")[0] === href
                                        ? "page"
                                        : undefined
                                }
                                className={
                                    url.split("?")[0] === href ||
                                    (path && url.startsWith(href + "/"))
                                        ? "active"
                                        : ""
                                }
                                onClick={() => open(false)}
                            >
                                <Icon size={17} />
                                {title}
                            </Link>
                        );
                    })}
                </nav>
                <Link href="/">
                    <Store size={17} />
                    View storefront
                    <ArrowUpRight size={14} />
                </Link>
            </aside>
            <div className="desk-main">
                <header className="desk-nav">
                    <button
                        className="icn mobile"
                        aria-expanded={menu}
                        onClick={() => open(true)}
                        aria-label="Menu"
                    >
                        <Menu />
                    </button>
                    {branches.length > 1 && can("branches.switch") ? (
                        <select
                            aria-label="Active branch"
                            value={branch?.id}
                            onChange={(e) =>
                                router.post(
                                    "/desk/switch",
                                    { branch_id: e.target.value },
                                    { preserveState: false },
                                )
                            }
                        >
                            {branches.map((b) => (
                                <option value={b.id} key={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    ) : (
                        <b>{branch?.name}</b>
                    )}
                    <div className="row">
                        <Inbox />
                        <Link
                            href="/profile"
                            className="icn"
                            aria-label="Your profile"
                        >
                            <UserRound />
                            <span>{user?.name}</span>
                        </Link>
                        <Logout />
                    </div>
                </header>
                {section && (
                    <nav aria-label="Breadcrumb" className="breadcrumb">
                        <Link href="/desk">Overview</Link> /{" "}
                        <span>{section}</span>
                    </nav>
                )}
                {children}
            </div>
        </div>
    );
}
function Flash() {
    const { flash, errors } = useShop();
    const [offline, setOffline] = useState(!navigator.onLine);
    useEffect(() => {
        const update = () => setOffline(!navigator.onLine);
        window.addEventListener("offline", update);
        window.addEventListener("online", update);
        const remove = router.on("exception", (e) => {
            if (e.detail.exception.message.match(/network|fetch|offline/i)) {
                e.preventDefault();
                setOffline(true);
            }
        });
        return () => {
            remove();
            window.removeEventListener("offline", update);
            window.removeEventListener("online", update);
        };
    }, []);
    useEffect(() => {
        const cleanup: (() => void)[] = [];
        let first: HTMLElement | undefined;
        for (const [field, error] of Object.entries(errors)) {
            const input =
                document.querySelector<HTMLElement>(
                    `[name="${CSS.escape(field)}"]`,
                ) ?? document.getElementById("field-" + field);
            if (!input || !error || !input.closest("form")) continue;
            first ??= input;
            if (
                document.getElementById("error-" + field) ||
                input
                    .getAttribute("aria-describedby")
                    ?.split(/\s+/)
                    .some((id) =>
                        document
                            .getElementById(id)
                            ?.classList.contains("field-error"),
                    ) ||
                input.closest("label")?.querySelector(".error")
            )
                continue;
            const note = document.createElement("small");
            note.className = "error field-error";
            note.textContent = String(error);
            note.id = "error-" + field;
            input.setAttribute("aria-invalid", "true");
            input.setAttribute("aria-errormessage", note.id);
            input.after(note);
            cleanup.push(() => {
                note.remove();
                input.removeAttribute("aria-invalid");
                input.removeAttribute("aria-errormessage");
            });
        }
        first?.focus();
        return () => cleanup.forEach((remove) => remove());
    }, [errors]);
    const message =
        Object.values(errors).filter(Boolean).join(" ") ||
        flash?.error ||
        flash?.success;
    const [hide, setHide] = useState(false);
    useEffect(() => {
        setHide(false);
        if (!message || flash?.error || Object.keys(errors).length) return;
        const timer = setTimeout(() => setHide(true), 5200);
        return () => clearTimeout(timer);
    }, [flash, errors, message]);
    if (offline)
        return (
            <div role="alert" className="toast problem">
                Connection interrupted. Check the current status before
                submitting again.
                <button
                    onClick={() => setOffline(false)}
                    className="icn"
                    aria-label="Dismiss"
                >
                    <X />
                </button>
            </div>
        );
    if (!message || hide) return null;
    return (
        <div
            role="alert"
            className={
                "toast " +
                (flash?.error || Object.keys(errors).length ? "problem" : "")
            }
        >
            <span>{message}</span>
            <button
                className="icn"
                aria-label="Dismiss"
                onClick={() => setHide(true)}
            >
                <X size={18} />
            </button>
        </div>
    );
}
function Shell({ children }: { children: ReactNode }) {
    const { user, brand, branch, appearance, products, view } = useShop(),
        { url, component } = usePage();
    configure(brand);
    const path = url.split("?")[0];
    const desk =
        path.startsWith("/desk") ||
        (user &&
            user.kind !== "customer" &&
            ["/profile", "/inbox"].includes(path));
    useLayoutEffect(() => {
        reconcileAppearance(
            appearance,
            view === "home" && Array.isArray(products) ? products : undefined,
        );
    }, [appearance, products, view]);
    useLayoutEffect(() => {
        const root = document.documentElement;
        for (const [name, value] of Object.entries(brandStyle(brand)))
            root.style.setProperty(name, String(value));
        root.dataset.type = brand.typography;
        const icon =
            document.querySelector<HTMLLinkElement>('link[rel="icon"]');
        if (icon) icon.href = brand.icon || "/mark.svg";
        return router.on("before", ({ detail: { visit } }) => {
            if (visit.url.origin !== location.origin) return;
            if (visit.method === "get" && visit.url.pathname === "/bag") {
                const lines = bag();
                if (lines.length <= 200)
                    visit.headers["X-Butik-Bag"] ??= lines
                        .map((l) => l.id)
                        .join(",");
            }
            if (visit.method !== "get")
                visit.headers["X-Butik-Currency"] =
                    `${brand.currency}.${brand.precision}`;
            if (branch && visit.url.pathname.startsWith("/desk"))
                visit.headers["X-Butik-Branch"] = String(branch.id);
        });
    }, [branch?.id, brand]);
    return (
        <>
            <Head title={brand.name} />
            <DiscoveryHead />
            <Flash />
            {path === "/desk/setup" ? (
                <main className="workspace setup-only">
                    <div className="desk-main">{children}</div>
                </main>
            ) : desk ? (
                <DeskLayout>{children}</DeskLayout>
            ) : (
                <div className="public">
                    <StoreHeader home={path === "/" && component === "Store"} />
                    <main id="content">{children}</main>
                    <Footer />
                </div>
            )}
        </>
    );
}
const pages = import.meta.glob<any>("./pages/**/*.tsx");
ensureHistoryStorage();
createInertiaApp({
    resolve: async (name) => {
        const mod = await pages["./pages/" + name + ".tsx"]();
        mod.default.layout = (page: ReactNode) => <Shell>{page}</Shell>;
        return mod.default;
    },
    setup: ({ el, App, props }) => createRoot(el).render(<App {...props} />),
    progress: { color: "var(--accent)", delay: 0, showSpinner: false },
});
