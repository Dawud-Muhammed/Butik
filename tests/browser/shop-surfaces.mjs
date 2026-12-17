/** Synthetic fixture check for customer controls, private documents and standalone errors. */
import assert from "node:assert/strict";
import { mkdir, writeFile } from "node:fs/promises";
import { launchBrowser } from "./local.mjs";
const port = Number(process.env.BUTIK_PORT);
assert(port, "Set BUTIK_PORT to the isolated fixture port");
const dir = process.env.BUTIK_SHOTS || "storage/app/private/review/shop";
await mkdir(dir, { recursive: true });
const browser = await launchBrowser();
const issues = [];
const evidence = [];
const baseURL = "http://127.0.0.1:" + port;
const p = await browser.newPage({
    baseURL,
    viewport: { width: 390, height: 844 },
});
p.setDefaultTimeout(30000);
p.on("pageerror", (e) => issues.push(e.message));
async function inspect(path, status = 200) {
    const r = await p.goto(path);
    assert.equal(r.status(), status, path);
    if (status === 200 && !path.startsWith("/documents/"))
        await p.locator("#app :is(.workspace,.public)").waitFor();
    await p.evaluate(() => document.fonts.ready);
    const info = await p.evaluate(() => {
        const fields = [
            ...document.querySelectorAll(
                'input:not([type="hidden"]),select,textarea',
            ),
        ];
        const missing = fields
            .filter(
                (el) =>
                    !el.labels?.length &&
                    !el.getAttribute("aria-labelledby") &&
                    !el.getAttribute("aria-label"),
            )
            .map((el) => el.name || el.placeholder || el.tagName);
        const focusable = [
            ...document.querySelectorAll("button,a[href]"),
        ].filter((el) => el.offsetWidth !== 0);
        const unnamed = focusable
            .filter(
                (el) =>
                    !el.textContent.trim() &&
                    !el.querySelector("img[alt]:not([alt=''])") &&
                    !el.getAttribute("aria-label") &&
                    !el.getAttribute("aria-labelledby"),
            )
            .map((el) => el.className);
        return {
            fields: fields.length,
            missing,
            unnamed,
            overflow: document.documentElement.scrollWidth - innerWidth,
            theme: document.documentElement.dataset.suitTheme,
        };
    });
    const record = { path, status, ...info };
    evidence.push(record);
    if (info.overflow > 0 || info.missing.length || info.unnamed.length)
        issues.push(record);
    return info.theme;
}
try {
    for (const path of [
        "/",
        "/collection",
        "/piece/suit-black",
        "/visit",
        "/register",
        "/invite/local-invalid",
        "/forgot-password",
        "/reset-password/local-invalid",
        "/staff/login",
        "/login",
    ])
        await inspect(path);
    await p.fill("[name=email]", "customer@butik.test");
    await p.fill("[name=password]", "invalid-local-fixture");
    await p.locator("form button.btn").click();
    await p.locator(".toast.problem").waitFor();
    await p.waitForFunction(
        () => document.activeElement === document.querySelector("[name=email]"),
    );
    assert.equal(
        await p.locator("[name=email]").getAttribute("aria-invalid"),
        "true",
    );
    assert.equal(await p.locator("[name=password]").inputValue(), "");
    await p.fill(
        "[name=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await p.locator("form button.btn").click();
    await p.waitForURL("**/account");
    for (const path of [
        "/account",
        "/inbox",
        "/profile",
        "/orders",
        "/orders/1",
        "/orders/2",
        "/tailoring",
        "/book",
        "/wishlist",
    ])
        await inspect(path);
    let frozen;
    for (const theme of ["Royal", "Ivory", "Midnight"]) {
        await inspect("/profile");
        await p.getByRole("button", { name: theme, exact: true }).click();
        const current = theme.toLowerCase();
        for (const [url, status] of [
            ["/desk/orders", 403],
            ["/track/1?expires=1&signature=invalid", 403],
            ["/missing-local-document", 404],
            ["/documents/2", 200],
        ]) {
            assert.equal(await inspect(url, status), current, url);
            if (status !== 200)
                assert.doesNotMatch(
                    await p.locator("body").innerText(),
                    /Exception|stack trace|\.php\b/,
                );
        }
        const screen = await p.locator("main").innerText();
        if (frozen) assert.equal(screen, frozen);
        frozen = screen;
        await p.screenshot({
            path: dir + "/receipt-" + current + ".png",
            fullPage: true,
        });
        await p.emulateMedia({ media: "print" });
        assert.equal(
            await p
                .locator("main")
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            "rgb(255, 255, 255)",
        );
        assert.equal(await p.locator("button#print").isVisible(), false);
        await p.pdf({
            path: dir + "/receipt-print-" + current + ".pdf",
            format: "A4",
            printBackground: true,
        });
        await p.emulateMedia({ media: "screen" });
    }
    assert.deepEqual(issues, []);
    console.log(
        evidence.length +
            " route and control checks passed. Invalid login keeps the email and focuses its linked error. Receipt content identical in three themes. Light print and error statuses verified.",
    );
} finally {
    await writeFile(
        dir + "/shop-surfaces.json",
        JSON.stringify({ issues, evidence }, null, 2),
    );
    await browser.close();
}
