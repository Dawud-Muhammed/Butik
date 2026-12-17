/** Run against an isolated, seeded installation. Writes screenshots outside the public directory. */
import { launchBrowser } from "./local.mjs";
import { mkdir, writeFile } from "node:fs/promises";
import assert from "node:assert/strict";

const baseURL = "http://127.0.0.1:" + (Number(process.env.BUTIK_PORT) || 8001);
const output = process.env.BUTIK_SHOTS || "storage/app/private/review";
await mkdir(output, { recursive: true });
const browser = await launchBrowser();
const issues = [],
    checked = [];
async function inspect(p, name, selector = "body") {
    for (const [width, height] of [
        [1440, 945],
        [768, 1024],
        [390, 844],
    ]) {
        await p.setViewportSize({ width, height });
        await p.evaluate(async () => {
            await document.fonts.ready;
            await Promise.all(
                [...document.images]
                    .filter(
                        (i) =>
                            i.getClientRects().length &&
                            i.getBoundingClientRect().top < innerHeight,
                    )
                    .map((i) => {
                        i.loading = "eager";
                        return i.decode().catch(() => {});
                    }),
            );
        });
        await p.waitForTimeout(70);
        const info = await p.evaluate(() => ({
            extra: document.documentElement.scrollWidth - innerWidth,
            clipping: [
                ...document.querySelectorAll("h1,h2,h3,button,a.btn,label"),
            ]
                .filter(
                    (x) =>
                        x.clientWidth &&
                        x.scrollWidth > x.clientWidth + 4 &&
                        getComputedStyle(x).overflowX === "hidden",
                )
                .map((x) => x.textContent.trim().slice(0, 50)),
            text: document.body.innerText.length,
        }));
        if (info.extra > 1 || info.text < 15 || info.clipping.length)
            issues.push({ name, width, ...info });
        checked.push(name + "-" + width);
        await p.screenshot({
            path: output + "/" + name + "-" + width + ".png",
            animations: "disabled",
        });
        if (selector !== "body")
            await p
                .locator(selector)
                .first()
                .screenshot({
                    path: output + "/" + name + "-detail-" + width + ".png",
                });
    }
}
async function open() {
    const p = await browser.newPage({ baseURL, reducedMotion: "reduce" });
    p.setDefaultTimeout(30000);
    p.on("pageerror", (e) => issues.push([p.url(), String(e)]));
    p.on("console", (m) => {
        if (m.type() === "error")
            issues.push([p.url(), m.text().slice(0, 250)]);
    });
    p.on("response", (r) => {
        if (r.status() >= 400) issues.push([p.url(), r.status(), r.url()]);
    });
    return p;
}
async function visit(p, url) {
    const r = await p.goto(url, { waitUntil: "domcontentloaded" });
    assert(r.ok(), url + " " + r.status());
    await p.waitForSelector("#app :is(.public,.workspace)");
    assert.equal(new URL(p.url()).pathname, url.split("?")[0]);
    await inspect(
        p,
        url
            .slice(1)
            .replaceAll("/", "-")
            .replace(/[^a-z0-9_-]/gi, "-") || "home",
        url === "/collection" ? ".product-card" : "body",
    );
}
async function login(p, staff) {
    await p.goto(staff ? "/staff/login" : "/login");
    await p.fill(
        "[type=email]",
        (staff ? "owner" : "customer") + "@butik.test",
    );
    await p.fill(
        "[type=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await p.click("form button.btn");
    await p.waitForURL(staff ? "**/desk" : "**/account");
}
try {
    const p = await open();
    for (const path of [
        "/",
        "/collection",
        "/piece/suit-black",
        "/piece/shoe-gold",
        "/visit",
        "/staff/login",
        "/login",
        "/forgot-password",
        "/reset-password/local-sample",
        "/invite/invalid-sample",
        "/register",
        "/wishlist",
        "/bag",
        "/guides",
        "/services/measurements",
        "/guides/compare",
        "/policies/deposits",
        "/branches/1-bahir-dar",
    ])
        await visit(p, path);
    await p.goto("/collection");
    const card = p.locator(".product-card").first();
    await card.locator(".size-link").click();
    await inspect(p, "guide");
    await p.keyboard.press("Escape");
    await card.locator(".save-piece").click();
    await p.waitForSelector(".save-piece[aria-pressed=true]");
    await card.locator(".satin").click();
    await card.getByText("Added to bag").waitFor();
    await p.goto("/bag");
    await p.waitForSelector(".bag-item");
    await inspect(p, "filled-bag");
    const checkout = await p
        .locator('a[href^="/checkout"]')
        .getAttribute("href");
    await login(p, false);
    for (const path of [
        "/account",
        "/inbox",
        "/profile",
        "/orders",
        "/orders/1",
        "/book",
        "/tailoring",
        "/wishlist",
        checkout,
    ])
        await visit(p, path);
    assert((await p.locator(".commerce-item").count()) > 0);
    const admin = await open();
    await login(admin, true);
    for (const path of [
        "",
        "orders",
        "orders/2",
        "counter",
        "shifts",
        "payments",
        "appointments",
        "products",
        "stock",
        "materials",
        "tailoring",
        "tailoring/2",
        "team",
        "settings",
        "settings?branch_id=1",
        "discovery",
        "customers",
        "roles",
        "branches",
        "reports",
        "audit",
    ])
        await visit(admin, "/desk" + (path ? "/" + path : ""));
    for (const [area, name] of [
        ["team", "Invite staff"],
        ["branches", "Add branch"],
        ["roles", "Create role"],
        ["products", "New product"],
        ["tailoring", "New ticket"],
    ]) {
        await admin.goto("/desk/" + area);
        await admin
            .getByRole(area === "products" ? "link" : "button", {
                name,
                exact: true,
            })
            .click();
        if (area === "products")
            await admin.getByText("Create draft", { exact: true }).waitFor();
        await admin.waitForTimeout(170);
        await inspect(admin, area + "-form");
    }
    await admin.goto("/desk/orders/1");
    await admin.waitForSelector(".desk-main");
    // Locate issued originals, including the seeded receipts, without depending on document IDs.
    await admin.goto("/desk/orders");
    await admin.waitForSelector('a[href^="/desk/orders/"]');
    const orders = await admin
        .locator('a[href^="/desk/orders/"]')
        .evaluateAll((links) => [
            ...new Set(links.map((l) => l.getAttribute("href"))),
        ]);
    const seen = new Set();
    for (const link of orders.slice(0, 4)) {
        await admin.goto(link);
        await admin.waitForSelector(".desk-main");
        const docs = await admin
            .locator('a[href^="/documents/"]')
            .evaluateAll((links) => links.map((l) => l.getAttribute("href")));
        for (const doc of docs) {
            const r = await admin.goto(doc);
            assert.equal(r.status(), 200);
            assert.match(r.headers()["cache-control"], /private/);
            const kind = await admin.locator("main h1").innerText();
            if (seen.has(kind)) continue;
            seen.add(kind);
            await admin.emulateMedia({ media: "print" });
            await inspect(
                admin,
                "print-" + kind.toLowerCase().replaceAll(" ", "-"),
            );
            assert.equal(await admin.locator("button").isVisible(), false);
            await admin.emulateMedia({ media: "screen" });
        }
    }
    assert(seen.has("Payment receipt"));
    console.log(checked.length, "screens verified");
} finally {
    await writeFile(
        output + "/responsive.json",
        JSON.stringify({ checked, issues }, null, 2),
    );
    console.log(issues);
    await browser.close();
}
assert.deepEqual(issues, []);
