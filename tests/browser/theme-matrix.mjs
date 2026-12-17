/** Local synthetic demo only. No order submissions or settings writes. */
import assert from "node:assert/strict";
import { mkdir, writeFile } from "node:fs/promises";
import { launchBrowser } from "./local.mjs";

const port = Number(process.env.BUTIK_PORT);
assert(port, "Set BUTIK_PORT to a disposable local demo.");
const baseURL = "http://127.0.0.1:" + port;
const out = process.env.BUTIK_SHOTS || "storage/app/private/review/themes";
await mkdir(out, { recursive: true });
const browser = await launchBrowser();
const themes = { royal: "blue", ivory: "white", midnight: "black" };
const results = [],
    problems = [];
const frames = [
    "html",
    ".shop-nav",
    ".shop-footer",
    ".product-card",
    ".workbench",
    ".side",
    ".desk-nav",
    ".panel",
    ".quickcards .panel",
    "input:not([type=hidden])",
    "select",
    ".btn:not(.secondary)",
    ".btn.secondary",
    ".satin",
    ".gold-btn",
    "[aria-pressed=true]",
    "dialog[open]",
    ".toast",
];
const button = (p, name) =>
    p.getByRole("button", { name, exact: true }).first();
const enabled = process.env.BUTIK_GROUP || "";
const dump = () =>
    writeFile(
        out + "/checks" + enabled + ".json",
        JSON.stringify({ results, problems }, null, 2),
    );
async function review(role) {
    const ctx = await browser.newContext({
        baseURL,
        viewport: { width: 1440, height: 900 },
    });
    const p = await ctx.newPage();
    p.setDefaultTimeout(20000);
    p.on("pageerror", (e) =>
        problems.push([role, new URL(p.url()).pathname, e.message]),
    );
    p.on("console", (m) => {
        if (
            m.type() === "warning" ||
            (m.type() === "error" &&
                !m.text().startsWith("Failed to load resource"))
        )
            problems.push([
                role,
                new URL(p.url()).pathname,
                m.text().slice(0, 130),
            ]);
    });
    await p.addInitScript(() => {
        document.addEventListener("readystatechange", () => {
            if (document.readyState === "interactive")
                window.earlyTheme = document.documentElement.dataset.suitTheme;
        });
    });
    const owner = role === "owner",
        guest = role === "guest";
    if (!guest) {
        await p.goto(owner ? "/staff/login" : "/login");
        await p.fill("input[type=email]", role + "@butik.test");
        await p.fill(
            "input[type=password]",
            process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
        );
        await p.locator("form button.btn").first().click();
        await p.waitForURL(owner ? "**/desk" : "**/account");
    }
    const control = await ctx.newPage();
    await control.goto(guest ? "/" : "/profile");
    async function choose(t) {
        const option = guest
            ? control.locator("[data-slot=suit-" + themes[t] + "]")
            : button(control, t[0].toUpperCase() + t.slice(1));
        await option.press("Enter");
        await control.waitForSelector("html[data-suit-theme=" + t + "]");
    }
    async function visit(url, status = 200) {
        const r = await p.goto(url, { waitUntil: "domcontentloaded" });
        assert.equal(r.status(), status, url.split("?")[0]);
        await p
            .locator("#app :is(.workspace,.public),body>main")
            .first()
            .waitFor();
        if (status === 200)
            assert.equal(new URL(p.url()).pathname, url.split("?")[0]);
        await p.evaluate(() => document.fonts.ready);
    }
    async function inspect(name, capture = false, standalone = false) {
        const path = new URL(p.url()).pathname;
        const colors = new Set();
        for (const [theme, slot] of Object.entries(themes)) {
            await choose(theme);
            if (standalone || path === "/") {
                await p.reload({ waitUntil: "domcontentloaded" });
                await p
                    .locator("#app :is(.workspace,.public),body>main")
                    .first()
                    .waitFor();
            }
            if (path === "/")
                await p.locator(".showroom." + slot + " .man").waitFor();
            await p.waitForSelector("html[data-suit-theme=" + theme + "]");
            for (const width of [1440, 390]) {
                const file = [role, name, theme, width].join("-");
                await p.setViewportSize({
                    width,
                    height: width === 390 ? 844 : 900,
                });
                if (capture)
                    await p.evaluate(async () => {
                        await Promise.all(
                            [...document.images]
                                .filter((i) => i.getClientRects().length)
                                .map((i) => {
                                    i.loading = "eager";
                                    return i.decode().catch(() => {});
                                }),
                        );
                    });
                await p.evaluate(() => document.fonts.ready);
                const info = await p.evaluate((frames) => {
                    const styles = {};
                    for (const sel of frames) {
                        const n = document.querySelector(sel);
                        if (!n) continue;
                        const x = getComputedStyle(n);
                        styles[sel] = {
                            bg: x.backgroundColor,
                            fg: x.color,
                            edge: x.borderColor,
                            scheme: x.colorScheme,
                            fill: x.backgroundImage.slice(0, 140),
                        };
                    }
                    const displayed = (n) =>
                        n.checkVisibility({ visibilityProperty: true });
                    const fields = [
                        ...document.querySelectorAll(
                            "input:not([type=hidden]),select,textarea",
                        ),
                    ];
                    const unlabeled = fields
                        .filter(
                            (n) =>
                                displayed(n) &&
                                !n.labels?.length &&
                                !n.getAttribute("aria-label") &&
                                !n.getAttribute("aria-labelledby"),
                        )
                        .map((n) => n.name || n.type);
                    const unnamed = [
                        ...document.querySelectorAll("button,a[href]"),
                    ]
                        .filter(
                            (n) =>
                                displayed(n) &&
                                !n.textContent.trim() &&
                                !n.getAttribute("aria-label") &&
                                !n.getAttribute("aria-labelledby") &&
                                !n.querySelector("img[alt]:not([alt=''])"),
                        )
                        .map((n) => n.className);
                    const images = [...document.images].filter(
                        (n) => displayed(n) && n.complete && !n.naturalWidth,
                    ).length;
                    const data = document.querySelector("#app")?.dataset.page;
                    const component = data
                        ? JSON.parse(data).component
                        : document.querySelector("#print")
                          ? "document.blade"
                          : "problem.blade";
                    return {
                        styles,
                        unlabeled,
                        unnamed,
                        images,
                        extra:
                            document.documentElement.scrollWidth - innerWidth,
                        meta: document.querySelector("meta[name=theme-color]")
                            .content,
                        early: window.earlyTheme,
                        component,
                        empty: document.body.innerText.trim().length < 12,
                    };
                }, frames);
                // Inertia retains the original data-page attribute after navigation.
                if (name === "checkout") info.component = "Checkout";
                const firstFrame = standalone || path === "/";
                const faults = [];
                if (
                    info.extra > 1 ||
                    info.unlabeled.length ||
                    info.unnamed.length ||
                    info.images ||
                    info.empty
                )
                    faults.push("layout, names or media");
                if (firstFrame && info.early !== theme)
                    faults.push("initial theme");
                if (
                    info.styles.html.scheme !==
                    (theme === "ivory" ? "light" : "dark")
                )
                    faults.push("scheme");
                if (faults.length)
                    problems.push([
                        file,
                        ...faults,
                        info.extra,
                        info.unlabeled,
                        info.unnamed,
                        info.images,
                    ]);
                colors.add(info.styles.html.bg);
                if (capture) {
                    await p.evaluate(() => {
                        document.activeElement?.blur();
                        window.scrollTo(0, 0);
                    });
                    if (path === "/" && width === 390)
                        await p.setViewportSize({
                            width,
                            height: await p.evaluate(
                                () => document.documentElement.scrollHeight,
                            ),
                        });
                    await p.screenshot({
                        path: out + "/" + file + ".png",
                        fullPage: true,
                        animations: "disabled",
                        timeout: 60000,
                    });
                    if (path === "/" && width === 390)
                        await p.setViewportSize({ width, height: 844 });
                }
                await p.evaluate(() => {
                    const n = document.body;
                    n.tabIndex = -1;
                    n.focus({ preventScroll: true });
                    n.removeAttribute("tabindex");
                });
                await p.keyboard.press("Tab");
                const keyboard = await p.evaluate(
                    () =>
                        document.activeElement !== document.body &&
                        document.activeElement.matches(":focus-visible"),
                );
                results.push({
                    role,
                    path,
                    name,
                    theme,
                    width,
                    keyboard,
                    firstFrame,
                    ...info,
                    faults,
                    capture: capture ? file + ".png" : null,
                });
            }
        }
        if (colors.size !== 3) problems.push([name, "canvas", ...colors]);
        await dump();
        console.log(role, name, problems.length);
    }
    async function screen(
        url,
        name,
        photo = false,
        mode = false,
        status = 200,
    ) {
        try {
            await visit(url, status);
            await inspect(
                name,
                photo,
                mode || process.env.BUTIK_DEEP_LINKS === "yes",
            );
        } catch (e) {
            problems.push([role, name, e.message.slice(0, 160)]);
            console.error(name, e.message.slice(0, 160));
            await dump();
        }
    }
    try {
        if (guest) {
            await screen("/", "home", true);
            for (const [path, name] of [
                ["/collection", "collection"],
                ["/collection/suits", "suits"],
                ["/collection/shoes", "shoes"],
                ["/collection?q=no-match-here", "empty-results"],
                ["/piece/suit-blue", "detail"],
                ["/piece/shoe-gold", "shoe"],
                ["/visit", "visit"],
                ["/guides", "guides"],
                ["/guides/compare", "compare"],
                ["/guides/sizing", "sizing"],
                ["/piece/suit-white", "suit-white"],
                ["/piece/suit-black", "suit-black"],
                ["/piece/shoe-white", "shoe-white"],
                ["/piece/shoe-black", "shoe-black"],
                ["/branches/2-addis-ababa", "2-addis-ababa"],
                ["/guides/fabrics", "fabrics"],
                ["/guides/care", "care"],
                ["/guides/ordering", "ordering"],
                ["/guides/questions", "questions"],
                ["/services/tailoring", "tailoring"],
                ["/services/alterations", "alterations"],
                ["/policies/returns", "returns"],
                ["/policies/pickup", "pickup"],
                ["/policies/delivery", "delivery"],
                ["/services/measurements", "measurements"],
                ["/policies/deposits", "deposits"],
                ["/branches/1-bahir-dar", "branch"],
                ["/wishlist", "saved"],
                ["/bag", "empty-bag"],
                ["/staff/login", "staff-login"],
                ["/register", "register"],
                ["/forgot-password", "forgot"],
                ["/reset-password/local-sample", "reset"],
                ["/invite/invalid-sample", "invite"],
                ["/login", "login"],
            ])
                await screen(path, name, name === "detail");
            await p.locator("[type=email]").fill("invalid@butik.test");
            await p.locator("[type=password]").fill("invalid-local-only");
            await p.locator("form .btn").click();
            await p.locator(".toast.problem").waitFor();
            await inspect("validation");
            await screen(
                "/piece/not-in-this-catalogue",
                "missing",
                false,
                false,
                404,
            );
            await screen("/track/1", "expired", false, true, 403);
        }
        if (role === "customer") {
            await visit("/");
            await p.locator("[data-slot=suit-blue]").click();
            await p.locator("[data-slot=shoe-white]").click();
            await button(p, "Shop the look").click();
            await p.locator(".bag-item").nth(1).waitFor();
            await inspect("bag", true);
            await p.locator('a[href^="/checkout"]').click();
            await button(p, "Request order").waitFor();
            await inspect("checkout", true);
            for (const path of [
                "orders",
                "orders/1",
                "orders/2",
                "book",
                "tailoring",
                "account",
                "inbox",
                "profile",
            ])
                await screen(
                    "/" + path,
                    path.replace("/", "-"),
                    ["book", "account"].includes(path),
                );
            await visit("/orders/1");
            const link = await p
                .locator('[href*="/track/"]')
                .first()
                .getAttribute("href", { timeout: 2500 })
                .catch(() => null);
            if (link)
                await screen(
                    new URL(link, baseURL).pathname +
                        new URL(link, baseURL).search,
                    "track",
                );
            await screen("/documents/1", "document", false, true);
            await screen("/desk", "denied", false, true, 403);
        }
        if (owner) {
            const urls = await p
                .locator(".side nav a")
                .evaluateAll((links) =>
                    links.map((l) => l.getAttribute("href")),
                );
            for (const path of new Set([
                ...urls,
                "/desk/orders/1",
                "/desk/orders/2",
                "/desk/tailoring/1",
                "/desk/tailoring/2",
                "/desk/settings?branch_id=1",
                "/profile",
                "/inbox",
            ])) {
                await screen(
                    path,
                    path.slice(1).replaceAll("/", "-").split("?")[0] +
                        (path.includes("?") ? "-branch" : ""),
                    [
                        "/desk",
                        "/desk/orders/2",
                        "/desk/payments",
                        "/desk/stock",
                        "/desk/settings",
                    ].includes(path),
                );
            }
            await visit("/desk/tailoring/2");
            await p
                .locator("summary")
                .filter({ hasText: /^Measurements/ })
                .first()
                .click();
            await p
                .locator("summary")
                .filter({ hasText: "Add a measurement version" })
                .first()
                .click();
            await inspect("measurement-form", true);
            for (const [section, action] of [
                ["team", "Invite staff"],
                ["branches", "Add branch"],
                ["roles", "Create role"],
                ["products", "New product"],
                ["tailoring", "New ticket"],
            ]) {
                await visit("/desk/" + section);
                await p
                    .getByRole(section === "products" ? "link" : "button", {
                        name: action,
                        exact: true,
                    })
                    .click();
                if (section === "products")
                    await p
                        .getByText("Create draft", { exact: true })
                        .waitFor();
                await inspect(section + "-editor");
            }
        }
    } catch (e) {
        problems.push([role, e.message.slice(0, 200)]);
        console.error(role, e.message.slice(0, 200));
    } finally {
        await ctx.close();
        await dump();
    }
}
try {
    for (const role of ["guest", "customer", "owner"])
        if (!enabled || enabled === role) await review(role);
    console.log(results.length, "checks", JSON.stringify(problems));
    assert.deepEqual(problems, []);
} finally {
    await browser.close();
}
