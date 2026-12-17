// Requires a synthetic guest counter sale on the disposable local server.
import { launchBrowser } from "./local.mjs";
import { mkdir, writeFile } from "node:fs/promises";
import assert from "node:assert/strict";
const port = Number(process.env.BUTIK_PORT),
    order = Number(process.env.BUTIK_COUNTER_ORDER);
assert(
    port && order,
    "Provide a local demo port and a synthetic guest counter order id.",
);
const baseURL = "http://127.0.0.1:" + port;
const out = process.env.BUTIK_SHOTS || "storage/app/private/review/overlays";
await mkdir(out, { recursive: true });
const browser = await launchBrowser(),
    seen = [],
    issues = [];
try {
    const owner = await browser.newPage({ baseURL });
    await owner.goto("/staff/login");
    await owner.fill("[type=email]", "owner@butik.test");
    await owner.fill(
        "[type=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await owner.locator("form button.btn").click();
    await owner.waitForURL("**/desk");
    await owner.goto("/desk/orders/" + order);
    const link = await owner.locator('a[href*="/track/"]').getAttribute("href");
    assert.equal(new URL(link).origin, baseURL);
    await owner.close();
    const ctx = await browser.newContext({ baseURL, reducedMotion: "reduce" });
    const p = await ctx.newPage();
    p.on("pageerror", (e) => issues.push(e.message));
    p.setDefaultTimeout(10000);
    for (const width of [390, 1440]) {
        await p.setViewportSize({ width, height: width === 390 ? 844 : 900 });
        for (const [slot, theme] of [
            ["blue", "royal"],
            ["white", "ivory"],
            ["black", "midnight"],
        ]) {
            await p.goto("/");
            await p.locator("[data-slot=suit-" + slot + "]").press("Enter");
            const capture = async (name, selector) => {
                const loc = p.locator(selector).first();
                await loc.waitFor();
                const styles = await loc.evaluate((n) => {
                    const c = getComputedStyle(n);
                    return {
                        fg: c.color,
                        bg: c.backgroundColor,
                        scheme: c.colorScheme,
                        theme: document.documentElement.dataset.suitTheme,
                        extra:
                            document.documentElement.scrollWidth - innerWidth,
                    };
                });
                assert.equal(styles.theme, theme);
                assert.equal(styles.extra, 0);
                const file = name + "-" + theme + "-" + width + ".png";
                await p.screenshot({
                    path: out + "/" + file,
                    animations: "disabled",
                    fullPage: name === "tracking",
                });
                seen.push({ name, theme, width, styles, file });
            };
            if (width === 390) {
                const menu = p.locator("button[aria-label=Menu]");
                await menu.press("Enter");
                await capture("drawer", "nav.open");
                await p.keyboard.press("Escape");
                assert(
                    await menu.evaluate((n) => n === document.activeElement),
                );
            }
            const search = p.locator("button[aria-label=Search]");
            await search.press("Enter");
            await capture("search", ".quick-find");
            await p.keyboard.press("Escape");
            assert(await search.evaluate((n) => n === document.activeElement));
            const guide = p.locator(".look-sizes .size-link").first();
            await guide.press("Enter");
            await capture("guide", "dialog[open]");
            await p.keyboard.press("Escape");
            assert(await guide.evaluate((n) => n === document.activeElement));
            await ctx.setOffline(true);
            await capture("offline", ".toast.problem");
            await ctx.setOffline(false);
            await p.locator(".toast.problem").waitFor({ state: "hidden" });
            const res = await p.goto(link);
            assert.equal(res.status(), 200);
            await p.getByText("Order progress").waitFor();
            assert(
                await p.evaluate(
                    () =>
                        ![
                            "name",
                            "phone",
                            "address",
                            "accounts",
                            "pickup_code",
                            "payments",
                            "handover",
                            "track",
                        ].some(
                            (k) =>
                                k in
                                JSON.parse(
                                    document.getElementById("app").dataset.page,
                                ).props.order,
                        ),
                ),
            );
            await capture("tracking", "main");
        }
    }
    assert.deepEqual(issues, []);
    console.log(seen.length, "overlay and tracking checks passed");
} finally {
    await writeFile(
        out + "/checks.json",
        JSON.stringify({ seen, issues }, null, 2),
    );
    await browser.close();
}
