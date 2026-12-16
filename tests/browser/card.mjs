import { launchBrowser } from "./local.mjs";
import assert from "node:assert/strict";
import { mkdir } from "node:fs/promises";
const output = process.env.BUTIK_SHOTS || "storage/app/private/review";
await mkdir(output, { recursive: true });
const baseURL = "http://127.0.0.1:" + (Number(process.env.BUTIK_PORT) || 8001);
const browser = await launchBrowser();
const issues = [];
async function open(width) {
    const p = await browser.newPage({
        baseURL,
        hasTouch: true,
        reducedMotion: "reduce",
        viewport: { width, height: 890 },
    });
    p.setDefaultTimeout(30000);
    p.on("pageerror", (e) => issues.push(String(e)));
    p.on("response", (r) => {
        if (r.status() >= 400) issues.push(r.status() + " " + r.url());
    });
    return p;
}
const card = (p) => p.locator(".product-card").first();
async function shot(p, name) {
    await p.evaluate(() => document.fonts.ready);
    assert.equal(
        await p.evaluate(
            () => document.documentElement.scrollWidth - innerWidth,
        ),
        0,
        name,
    );
    await card(p).screenshot({
        path: output + "/" + name + ".png",
        animations: "disabled",
    });
}
try {
    const p = await open(390);
    await p.goto("/collection");
    const c = card(p);
    await c.getByText("Midnight Suit", { exact: true }).waitFor();
    assert.match(await c.innerText(), /15,000 ETB/);
    const sizes = c.locator(".product-sizes > div > button");
    assert.equal(
        await c.locator(".product-sizes [aria-pressed=true]").innerText(),
        "50",
    );
    const gallery = c.locator(".gallery-dots button");
    const first = await c.locator(".stage-link img").getAttribute("src");
    assert((await gallery.count()) > 1);
    await gallery.first().focus();
    await p.keyboard.press("ArrowRight");
    await c.locator(".stage-link img").evaluate((img) => img.decode());
    assert.notEqual(
        await c.locator(".stage-link img").getAttribute("src"),
        first,
    );
    const stage = c.locator(".product-stage");
    await stage.evaluate((el) => {
        const event = (type, x) =>
            new TouchEvent(type, {
                touches: [new Touch({ identifier: 1, target: el, clientX: x })],
                changedTouches: [
                    new Touch({ identifier: 1, target: el, clientX: x }),
                ],
                bubbles: true,
            });
        el.dispatchEvent(event("touchstart", 60));
        el.dispatchEvent(event("touchend", 180));
    });
    await p.waitForFunction(
        (src) =>
            document.querySelector(".stage-link img").getAttribute("src") ===
            src,
        first,
    );
    await gallery.last().click();
    await gallery.first().click();
    await c.locator(".size-link").click();
    await p
        .getByRole("dialog")
        .getByText(/Suit sizes · EU/)
        .waitFor();
    await p.keyboard.press("Escape");
    await c.locator(".save-piece").click();
    await c.locator(".save-piece[aria-pressed=true]").waitFor();
    await p.locator("input[aria-label=Search]").fill("nonmatchingquery");
    await p
        .getByText("Midnight Suit", { exact: true })
        .first()
        .waitFor({ state: "hidden" });
    await p.locator("input[aria-label=Search]").fill("");
    await c.locator(".save-piece[aria-pressed=true]").waitFor();
    await sizes.last().click();
    assert.equal(
        await c.locator(".product-sizes [aria-pressed=true]").innerText(),
        "52",
    );
    let release;
    const paused = new Promise((resolve) => {
        release = resolve;
    });
    let hits = 0;
    await p.route("**/bag/check", async (route) => {
        hits++;
        await paused;
        await route.continue();
    });
    const add = c.locator(".satin");
    await add.click();
    await c.getByText("Checking stock…").waitFor();
    assert(await add.isDisabled());
    await shot(p, "pending");
    release();
    await c.getByText("Added to bag").waitFor();
    assert.equal(hits, 1);
    await p.goto("/bag");
    await p.locator(".bag-item").waitFor();
    assert.match(await p.locator(".bag-item").innerText(), /52/);
    await p.goto("/wishlist");
    await p.locator('a[href*="next=/wishlist"]').click();
    await p.fill("input[type=email]", "customer@butik.test");
    await p.fill(
        "input[type=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await p.click("form button.btn");
    await p.waitForURL("**/wishlist");
    await c.locator(".save-piece[aria-pressed=true]").click();
    await p.getByText("Your wishlist is empty").waitFor();
    await p.reload();
    await p.getByText("Your wishlist is empty").waitFor();
    console.log(
        "Gallery, guide, guest wishlist, account removal, stock check, loading, bag and selected SKU passed",
    );
    const home = await open(390);
    await home.goto("/");
    const selected = home.locator(".fit-picker [aria-pressed=true]");
    await home
        .locator(".fit-picker")
        .first()
        .getByText("52", { exact: true })
        .click();
    await home
        .locator(".fit-picker")
        .last()
        .getByText("43", { exact: true })
        .click();
    const bg = home.locator(".studio-bg");
    const studio = await bg.getAttribute("src");
    await home.locator("[data-slot=shoe-white]").press("Enter");
    assert.equal(await bg.getAttribute("src"), studio);
    await home.locator("[data-slot=suit-white]").press("Enter");
    assert.notEqual(await bg.getAttribute("src"), studio);
    assert.deepEqual(await selected.allTextContents(), ["52", "43"]);
    assert.match(await home.locator(".look-price").innerText(), /18,500 ETB/);
    await home.getByRole("button", { name: "Shoes only" }).click();
    await home.waitForURL("**/bag");
    await home.locator(".bag-item").waitFor();
    assert.equal(await home.locator(".bag-item").count(), 1);
    assert.match(await home.locator(".bag-item").innerText(), /43/);
    console.log(
        "Daylight, independent sizes, shoes-only purchase, live total and keyboard navigation passed",
    );
    // Visual stress cases use local page fixtures. All mutations above use the real application.
    const fixture = await open(320);
    await fixture.addInitScript(() => {
        const observer = new MutationObserver(() => {
            const app = document.querySelector("#app[data-page]");
            if (!app) return;
            observer.disconnect();
            const page = JSON.parse(app.getAttribute("data-page"));
            const product = page.props.products[0];
            page.props.looks = [];
            if (location.pathname === "/collection") {
                product.name =
                    "The Evening Collection · Superlonguninterruptedluxuryproducttitlewithoutsplitting";
                product.image = "";
                product.gallery = [];
                product.price = 99999999999999;
                for (const v of product.variants) {
                    v.stock = {};
                    v.price = product.price;
                }
            }
            app.setAttribute("data-page", JSON.stringify(page));
        });
        observer.observe(document, { childList: true, subtree: true });
    });
    await fixture.goto("/collection");
    await card(fixture).getByText("Sold out").waitFor();
    assert(await card(fixture).locator(".satin").isDisabled());
    assert.equal(await card(fixture).locator(".gallery-dots").count(), 0);
    await card(fixture).getByText("Photo unavailable").waitFor();
    for (const width of [320, 390, 768, 1440]) {
        await fixture.setViewportSize({ width, height: 910 });
        await shot(fixture, "sold-out-" + width);
        assert(
            await card(fixture).evaluate((c) =>
                [c, ...c.querySelectorAll(".product-title, h2, strong")].every(
                    (el) => el.scrollWidth <= el.clientWidth + 2,
                ),
            ),
        );
    }
    await fixture.goto("/");
    await fixture.locator(".pair img").first().waitFor();
    assert.equal(await fixture.locator(".man").count(), 0);
    for (const [i, slug] of ["suit-black", "shoe-gold"].entries())
        assert(
            (
                await fixture.locator(".pair img").nth(i).getAttribute("src")
            ).endsWith(slug + ".png"),
        );
    assert.deepEqual(issues, []);
    console.log(
        "Long title, large amount, disabled sizes, sold out, no image, no gallery and missing look fallback passed",
    );
} finally {
    await browser.close();
}
