// Uses only synthetic demo records, does not submit orders.
import assert from "node:assert/strict";
import { launchBrowser } from "./local.mjs";
const port = Number(process.env.BUTIK_PORT);
assert(port, "Set BUTIK_PORT to an isolated demo.");
const baseURL = "http://127.0.0.1:" + port;
const browser = await launchBrowser(),
    errors = [];
const themes = { blue: "royal", white: "ivory", black: "midnight" };
const button = (p, name) =>
    p.getByRole("button", { name, exact: true }).first();
const suit = (p, x) => p.locator("[data-slot=suit-" + x + "]");
const theme = (p, x) =>
    p.locator("html[data-suit-theme=" + themes[x] + "]").waitFor();
async function page(ctx) {
    const p = await ctx.newPage();
    p.setDefaultTimeout(15000);
    p.on("pageerror", (e) => errors.push(e.message));
    await p.addInitScript(() =>
        document.addEventListener("readystatechange", () => {
            if (document.readyState === "interactive")
                window.parserTheme = document.documentElement.dataset.suitTheme;
        }),
    );
    return p;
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
    await p.locator("form button.btn").first().click();
    await p.waitForURL(staff ? "**/desk" : "**/account");
}
async function signOut(p, staff = false) {
    await button(p, "Sign out").click();
    await p.waitForURL(staff ? "**/staff/login" : "**/");
    await theme(p, "black");
}
try {
    const ctx = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
        reducedMotion: "reduce",
    });
    const p = await page(ctx);
    await p.goto("/");
    await p.locator(".man").waitFor();
    assert.equal(await p.getAttribute("html", "data-effects"), "light");
    await button(p, "Menu").press("Enter");
    await p.locator("nav.open a:focus").waitFor();
    await p.keyboard.press("Escape");
    await p.locator("button[aria-label=Menu]:focus").waitFor();
    const key = await p.evaluate(() =>
        window.butikSuit.key(window.butikSuit.context),
    );
    for (const [slot, name] of Object.entries(themes)) {
        await suit(p, slot).press("Enter");
        await theme(p, slot);
        for (const shoe of ["white", "black", "gold"]) {
            await p.locator("[data-slot=shoe-" + shoe + "]").press("Enter");
            await p
                .locator('.man[src$="/' + slot + "-" + shoe + '.png"]')
                .waitFor();
            const pair = await p.evaluate(
                ({ slot, shoe }) => {
                    const { products, locations, brand } = JSON.parse(
                        document.querySelector("#app").dataset.page,
                    ).props;
                    const [a, b] = [slot, shoe].map((value, i) => {
                        const category = i ? "shoe" : "suit";
                        const product = products.find(
                            (v) =>
                                v.category === category && v.showroom === value,
                        );
                        const pressed = document.querySelector(
                            '[data-slot="' +
                                category +
                                "-" +
                                value +
                                '"][aria-pressed=true]',
                        );
                        if (pressed?.title !== product.name)
                            throw Error("Inactive product");
                        const size = document.querySelectorAll(
                            ".look-sizes .fit-picker button[aria-pressed=true]",
                        )[i].textContent;
                        return product.variants.find((v) => v.size === size);
                    });
                    const ok = locations.some(
                        (loc) =>
                            (loc.pickup || loc.delivery) &&
                            a.stock[loc.id] > 0 &&
                            b.stock[loc.id] > 0,
                    );
                    const price = Number(
                        document
                            .querySelector(".look-price")
                            .textContent.replace(/[^.0-9]/g, ""),
                    );
                    return {
                        ok,
                        enabled: !document.querySelector(".look-buy .gold-btn")
                            .disabled,
                        price,
                        total: (a.price + b.price) / 10 ** brand.precision,
                        theme: document.documentElement.dataset.suitTheme,
                        workshop: document
                            .querySelector(".workbench img")
                            .getAttribute("src"),
                        cards: document.querySelectorAll(".product-card")
                            .length,
                        footer: getComputedStyle(
                            document.querySelector(".shop-footer"),
                        ).color,
                    };
                },
                { slot, shoe },
            );
            assert.equal(pair.theme, name);
            assert(pair.ok && pair.enabled);
            assert.equal(pair.price, pair.total);
            assert.equal(pair.cards, 6);
            assert(pair.workshop.endsWith(slot + ".webp"));
            console.log(slot, shoe, pair.price, pair.footer);
        }
        await p.reload();
        await p.locator(".man").waitFor();
        assert.equal(await p.evaluate(() => window.parserTheme), name);
    }
    // Intercept a delayed or broken response without changing the application.
    for (const keyboard of [false, true]) {
        let release;
        const delay = new Promise((done) => (release = done));
        const pattern = "**/looks/white-gold*.webp*";
        await p.route(pattern, async (r) => {
            await delay;
            await r.continue().catch(() => {});
        });
        const choose = (slot) =>
            keyboard ? suit(p, slot).press("Enter") : suit(p, slot).click();
        await choose("blue");
        const request = p.waitForRequest(pattern);
        await choose("white");
        await request;
        await choose("black");
        await choose("blue");
        release();
        await p.waitForLoadState("networkidle");
        await p.locator('.man[src$="/blue-gold.png"]').waitFor();
        await theme(p, "blue");
        const rev = await p.evaluate((k) => localStorage.getItem(k), key);
        await choose("blue");
        assert.equal(
            await p.evaluate((k) => localStorage.getItem(k), key),
            rev,
        );
        await p.unroute(pattern);
        await p.route(pattern, (r) => r.abort());
        await choose("white");
        await p.locator(".pair").filter({ hasText: "unavailable" }).waitFor();
        await theme(p, "white");
        assert.equal(await p.locator(".pair img").count(), 2);
        await choose("black");
        await choose("blue");
        await p.locator('.man[src$="/blue-gold.png"]').waitFor();
        await p.unroute(pattern);
        console.log(
            "Late response, fallback, repeat",
            keyboard ? "keyboard" : "pointer",
        );
    }
    await p.evaluate((k) => {
        const saved = localStorage.getItem(k);
        const value = JSON.parse(saved);
        localStorage.setItem(
            k,
            JSON.stringify({ ...value, rev: value.rev - 1, slot: "white" }),
        );
        window.dispatchEvent(
            new StorageEvent("storage", { key: k, storageArea: localStorage }),
        );
        window.dispatchEvent(new Event("storage"));
        localStorage.setItem(k, saved);
    }, key);
    await theme(p, "blue");
    const second = await page(ctx);
    await second.goto("/");
    await suit(second, "white").click();
    await theme(p, "white");
    await p.locator(".look-buy button.linky").waitFor();
    assert(await button(p, "Shop the look").isDisabled());
    assert(await button(p, "Suit only").isDisabled());
    await p.locator(".look-buy button.linky").click();
    assert(await button(p, "Shop the look").isEnabled());
    await second.close();
    await button(p, "Shoes only").click();
    await p.waitForURL("**/bag");
    await p.locator(".bag-item").waitFor();
    assert.equal(await p.locator(".bag-item").count(), 1);
    await theme(p, "white");
    await p.goBack();
    await p.locator(".man").waitFor();
    await theme(p, "white");
    await p.goForward();
    await p.locator(".bag-item").waitFor();
    await theme(p, "white");
    await login(p, false);
    await theme(p, "white");
    assert.equal(await p.evaluate((k) => localStorage.getItem(k), key), null);
    await button(p, "Royal").click();
    await theme(p, "blue");
    await p.reload();
    await theme(p, "blue");
    await signOut(p);
    await login(p, true);
    await theme(p, "black");
    await p.goto("/profile");
    await button(p, "Ivory").click();
    await theme(p, "white");
    await signOut(p, true);
    await login(p, false);
    await theme(p, "blue");
    await button(p, "Restore default").click();
    await theme(p, "black");
    await signOut(p);
    console.log(
        "Bag, history, confirmation, guest transfer, logout, staff isolation, direct login and reset passed",
    );
    await p.evaluate(() =>
        localStorage.setItem(
            window.butikSuit.key(window.butikSuit.context),
            "{bad-data",
        ),
    );
    await p.reload();
    await theme(p, "black");
    await ctx.setOffline(true);
    await p.locator(".toast.problem").waitFor();
    await ctx.setOffline(false);
    await p.locator(".toast.problem").waitFor({ state: "hidden" });
    await ctx.close();
    const disabled = await browser.newContext({
        baseURL,
        forcedColors: "active",
    });
    const d = await page(disabled);
    await d.addInitScript(() =>
        Object.defineProperty(window, "localStorage", {
            get() {
                throw new DOMException("blocked", "SecurityError");
            },
        }),
    );
    await d.addInitScript(() =>
        Object.defineProperty(window, "sessionStorage", {
            configurable: true,
            get() {
                throw new DOMException("blocked", "SecurityError");
            },
        }),
    );
    await d.goto("/");
    await suit(d, "white").click();
    await theme(d, "white");
    await d.locator('.shop-nav a[href="/collection"]').click();
    await d.waitForURL("**/collection");
    await theme(d, "white");
    await d.locator('.shop-nav a[href="/login"]').click();
    await d.waitForURL("**/login");
    await theme(d, "white");
    assert.equal(await d.getAttribute("html", "data-effects"), "light");
    await d.fill("[type=email]", "customer@butik.test");
    await d.fill(
        "[type=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await d.locator("form button.btn").first().click();
    await d.waitForURL("**/account");
    await theme(d, "white");
    await signOut(d);
    await disabled.close();
    console.log(
        "Malformed preference, network loss, forced colors and storage denial passed",
    );
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
