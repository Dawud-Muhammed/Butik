/** Use an isolated demo with an array mailer and BUTIK_DEMO_SKIP_OTP=false. */
import assert from "node:assert/strict";
import { mkdir, writeFile } from "node:fs/promises";
import { launchBrowser } from "./local.mjs";
const port = Number(process.env.BUTIK_PORT);
assert(
    port && process.env.BUTIK_DISPOSABLE === "yes",
    "Supply BUTIK_PORT and BUTIK_DISPOSABLE=yes for a disposable seeded copy only.",
);
const baseURL = "http://127.0.0.1:" + port;
const dir = process.env.BUTIK_SHOTS || "storage/app/private/review/otp";
await mkdir(dir, { recursive: true });
const browser = await launchBrowser();
const checks = [],
    issues = [];
try {
    const context = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
        reducedMotion: "reduce",
    });
    const page = await context.newPage();
    page.setDefaultTimeout(25000);
    page.on("pageerror", (e) => issues.push(e.message));
    await page.goto("/staff/login");
    await page.fill("[name=email]", "owner@butik.test");
    const password = process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26";
    await page.fill("[name=password]", password);
    await page.locator("form button.btn").click();
    await page.waitForURL("**/two-factor");
    const code = page.locator("[name=code]");
    await code.waitFor();
    assert.equal(await code.getAttribute("autocomplete"), "one-time-code");
    assert.equal(await page.locator("input[type=password]").count(), 0);
    const chooser = await context.newPage();
    await chooser.goto("/");
    for (const width of [390, 1440]) {
        await page.setViewportSize({
            width,
            height: width === 390 ? 844 : 900,
        });
        for (const [slot, theme] of [
            ["blue", "royal"],
            ["white", "ivory"],
            ["black", "midnight"],
        ]) {
            await chooser.locator("[data-slot=suit-" + slot + "]").click();
            await page.waitForFunction(
                (t) => document.documentElement.dataset.suitTheme === t,
                theme,
            );
            await page.evaluate(async () => {
                await document.fonts.ready;
                await Promise.all(
                    [...document.images]
                        .filter((image) => image.offsetWidth > 0)
                        .map((img) => img.decode().catch(() => {})),
                );
            });
            assert.equal(
                await page.evaluate(
                    () => document.documentElement.scrollWidth - innerWidth,
                ),
                0,
            );
            const key = "two-factor-" + theme + "-" + width;
            await page.screenshot({
                path: dir + "/" + key + ".png",
                fullPage: true,
                animations: "disabled",
            });
            checks.push(key);
        }
    }
    // A six-digit code never starts with zero. Verify one validation response using a fixed invalid example.
    await code.fill("000000");
    await code.press("Enter");
    await page
        .getByText(/The code is incorrect/)
        .first()
        .waitFor();
    await page.waitForFunction(
        () =>
            document.activeElement === document.querySelector("[name=code]") &&
            document.activeElement.value === "",
    );
    assert.equal(await code.getAttribute("aria-invalid"), "true");
    const persisted = await page.evaluate(() =>
        JSON.stringify([history.state, localStorage, sessionStorage]),
    );
    assert(!persisted.includes(password));
    assert(!persisted.includes('"code":"000000"'));
    checks.push(
        "Invalid fixture code clears the field and restores focus. Password and submitted code absent from history and preference storage.",
    );
    const next = await context.newPage();
    await next.goto("/staff/login");
    await next.locator("[name=email]").waitFor();
    assert.deepEqual(issues, []);
    console.log(checks.join("\n"));
} finally {
    await writeFile(
        dir + "/otp-themes.json",
        JSON.stringify({ checks, issues }, null, 2),
    );
    await browser.close();
}
