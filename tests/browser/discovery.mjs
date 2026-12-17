/** Check the local demo. Writes are opt-in and leave a test sizing-page revision. */
import { launchBrowser } from "./local.mjs";
import assert from "node:assert/strict";
import { mkdir } from "node:fs/promises";

const baseURL = "http://127.0.0.1:" + (Number(process.env.BUTIK_PORT) || 8001);
const browser = await launchBrowser();
const folder = process.env.BUTIK_SCREENSHOTS;
const problems = [];

async function screens(p, path, name) {
    const response = await p.goto(path, { waitUntil: "networkidle" });
    assert.equal(response.status(), 200, path);
    if (!path.startsWith("/desk/")) {
        await p.locator(".shop-footer").waitFor();
        assert.equal(
            await p.locator('a[href="/staff/login"]').count(),
            0,
            path,
        );
        assert.equal(
            await p
                .locator(
                    'a[href="tel:+251900000000"], a[href="tel:+251900000001"]',
                )
                .count(),
            0,
            path,
        );
        const facts = p.locator('script[type="application/ld+json"]');
        assert.equal(await facts.count(), 1);
        assert(JSON.parse(await facts.textContent())["@graph"].length);
        assert.equal(await p.locator("link[rel=canonical]").count(), 1);
        assert.equal(
            await p.locator("meta[name=robots]").getAttribute("content"),
            "noindex,nofollow",
        );
        assert.equal(await p.locator("title").count(), 1);
    }
    console.log(path, await p.title(), await p.evaluate(() => window.lab));
    for (const width of [1440, 768, 390]) {
        await p.setViewportSize({ width, height: width === 390 ? 844 : 960 });
        await p.evaluate(() => document.fonts.ready);
        assert.equal(
            await p.evaluate(
                () => document.documentElement.scrollWidth - innerWidth,
            ),
            0,
            path + " at " + width,
        );
        if (folder)
            await p.screenshot({
                animations: "disabled",
                path: folder + "/" + name + "-" + width + ".png",
            });
    }
}

try {
    if (folder) await mkdir(folder, { recursive: true });
    const p = await browser.newPage({ baseURL });
    p.setDefaultTimeout(30000);
    p.on("pageerror", (error) => problems.push(error.message));
    p.on("response", (response) => {
        if (response.status() >= 400)
            problems.push(response.status() + " " + response.url());
    });
    p.on("console", (msg) => {
        if (msg.type() === "error") problems.push(msg.text());
    });
    await p.addInitScript(() => {
        window.lab = { cls: 0 };
        new PerformanceObserver((list) => {
            for (const entry of list.getEntries())
                if (!entry.hadRecentInput) window.lab.cls += entry.value;
        }).observe({ type: "layout-shift", buffered: true });
        new PerformanceObserver((list) => {
            for (const entry of list.getEntries())
                window.lab.lcp_ms = entry.startTime;
        }).observe({ type: "largest-contentful-paint", buffered: true });
    });
    const paths = new Set([
        "/",
        "/collection",
        "/collection/suits",
        "/collection/shoes",
        "/visit",
        "/guides",
        "/guides/compare",
    ]);
    for (const path of paths) {
        await screens(p, path, path.slice(1).replace("/", "-") || "home");
        if (path === "/guides/compare") {
            for (const href of await p
                .locator("main a")
                .evaluateAll((links) =>
                    links.map((a) => a.getAttribute("href")),
                )) {
                if (
                    /^\/(?:branches|guides|services|policies|piece)\//.test(
                        href,
                    )
                )
                    paths.add(href);
            }
        }
    }
    assert(
        paths.has("/services/measurements") && paths.has("/piece/suit-black"),
    );
    assert([...paths].some((path) => path.startsWith("/branches/")));
    const raw = await browser.newPage({ baseURL, javaScriptEnabled: false });
    for (const path of [
        "/",
        "/piece/suit-black",
        "/guides",
        "/services/measurements",
    ]) {
        await raw.goto(path);
        await raw.waitForSelector("h1");
        assert((await raw.locator("main").innerText()).length > 150);
        if (folder)
            await raw.screenshot({
                path:
                    folder +
                    "/nojs-" +
                    (path.slice(1).replace("/", "-") || "home") +
                    ".png",
            });
    }
    await p.goto("/staff/login");
    await p.fill("[type=email]", "owner@butik.test");
    await p.fill(
        "[type=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await p.click("form button.btn");
    await p.waitForURL("**/desk");
    await screens(p, "/desk/discovery", "discovery");
    const button = (name) => p.getByRole("button", { name, exact: true });
    for (const name of ["Health", "Sitemap", "History", "Editor"])
        await button(name).click();
    await p.getByLabel("Page or scope").selectOption("/guides/sizing");
    if (process.env.BUTIK_WRITE_DEMO === "yes") {
        const title = "Find my fit " + Date.now();
        await p.getByLabel("Search title").fill(title);
        await p
            .getByLabel("Reason for change")
            .fill("Local browser verification");
        await button("Save draft").click();
        await button("Publish revision").waitFor();
        await raw.goto("/guides/sizing");
        assert.notEqual(await raw.title(), title);
        p.once("dialog", (dialog) => dialog.accept());
        await button("Publish revision").click();
        await button("Publish revision").waitFor({ state: "detached" });
        await raw.goto("/guides/sizing");
        assert.equal(await raw.title(), title);
    }
    await p.goto("/guides/sizing", { waitUntil: "networkidle" });
    await p.getByRole("link", { name: "Shopping bag" }).first().click();
    await p.waitForURL("**/bag");
    await p.locator("link[rel=canonical]").waitFor({ state: "detached" });
    assert.equal(await p.locator('[type="application/ld+json"]').count(), 0);
    assert.deepEqual(problems, []);
} finally {
    await browser.close();
}
