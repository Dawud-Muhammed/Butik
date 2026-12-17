/** Run against a seeded, private local fixture. No order, booking or payment is submitted. */
import { launchBrowser } from "./local.mjs";
import assert from "node:assert/strict";
const port = Number(process.env.BUTIK_PORT);
assert(port, "Set BUTIK_PORT to the isolated fixture port");
const baseURL = "http://127.0.0.1:" + port;
const browser = await launchBrowser();
const issues = [];
const open = async (context) => {
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    page.on("pageerror", (e) => issues.push(e.message));
    page.on("response", (r) => {
        if (r.status() >= 400)
            issues.push(new URL(r.url()).pathname + " HTTP " + r.status());
    });
    return page;
};
const action = (page, name) => page.getByRole("button", { name, exact: true });
async function checkTheme(page, theme) {
    await page.waitForFunction(
        (t) => document.documentElement.dataset.suitTheme === t,
        theme,
    );
    const result = await page.evaluate(() => {
        const styles = getComputedStyle(document.documentElement);
        return {
            scheme: styles.colorScheme,
            extra: document.documentElement.scrollWidth - innerWidth,
            canvas: styles.getPropertyValue("--canvas").trim().toLowerCase(),
            meta: document
                .querySelector('meta[name="theme-color"]')
                .content.toLowerCase(),
        };
    });
    assert.equal(result.extra, 0, page.url());
    assert.equal(result.scheme, theme === "ivory" ? "light" : "dark");
    assert.equal(result.canvas, result.meta);
}
async function visit(page, path, selector) {
    await page.goto(path);
    await page.locator(selector).first().waitFor();
}
async function login(page, account) {
    await page.fill("input[type=email]", account + "@butik.test");
    const password = page.locator("input[name=password]");
    await password.fill(process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26");
    await page.locator("button.identity-link").click();
    assert.equal(await password.getAttribute("type"), "text");
    await page.locator("button.identity-link").click();
    await page.locator("form button.btn").click();
}
async function run(width) {
    const context = await browser.newContext({
        baseURL,
        viewport: { width, height: width === 390 ? 844 : 900 },
        hasTouch: width === 390,
        isMobile: width === 390,
    });
    const page = await open(context);
    await visit(page, "/piece/suit-blue?size=unavailable", ".style-piece");
    const detail = page.locator(".item-detail");
    assert(await action(detail, "Choose a size").isDisabled());
    assert.doesNotMatch(await detail.innerText(), /SUIT-BLUE-\d+/i);
    await action(detail, "50").click();
    await detail.getByText("SUIT-BLUE-50", { exact: true }).waitFor();
    await checkTheme(page, "midnight");
    await action(page, "Style this suit").press("Enter");
    await checkTheme(page, "royal");
    const zoom = page.locator(".item-detail .stage-link").first();
    await zoom.click();
    await page.locator("dialog.zoom[open]").waitFor();
    await page.keyboard.press("Escape");
    assert(await zoom.evaluate((el) => el === document.activeElement));
    const choose = page.locator('.item-detail a[href^="/piece/suit-white"]');
    await choose.click();
    await page.waitForURL(/piece\/suit-white/);
    await checkTheme(page, "ivory");
    await visit(page, "/piece/shoe-black", ".item-detail");
    assert.equal(await action(page, "Style this suit").count(), 0);
    await page.locator('.item-detail a[href^="/piece/shoe-white"]').click();
    await page.waitForURL(/piece\/shoe-white/);
    await checkTheme(page, "ivory");
    await visit(page, "/collection", "input[aria-label=Search]");
    await page.locator("input[aria-label=Search]").fill("Royal");
    await page.waitForURL("**/collection?q=Royal");
    await page.locator("select[aria-label=Size]").selectOption("52");
    await page.waitForURL(/size=52/);
    await page.reload();
    await page.locator("input[aria-label=Search]").waitFor();
    assert.equal(
        await page.locator("input[aria-label=Search]").inputValue(),
        "Royal",
    );
    assert.equal(await page.locator(".product-card").count(), 1);
    await checkTheme(page, "ivory");
    await page.locator(".stage-link").first().click();
    await page.waitForURL("**/piece/suit-blue");
    await page.goBack();
    await page.waitForURL(/size=52/);
    await action(page, "Clear all").click();
    await page.waitForURL("**/collection");
    await page.waitForFunction(
        () => document.querySelectorAll(".product-card").length === 6,
    );
    await page.locator('[aria-label="Color"]').selectOption("Ivory");
    await page.waitForFunction(
        () => document.querySelectorAll(".product-card").length === 2,
    );
    await checkTheme(page, "ivory");
    await visit(page, "/", "[data-slot=suit-blue]");
    await page.locator("[data-slot=suit-blue]").click();
    await page.locator("[data-slot=shoe-white]").click();
    await action(page, "Shop the look").click();
    await page.waitForURL("**/bag");
    await page.locator(".bag-item").nth(1).waitFor();
    await page.reload();
    await page.locator(".bag-item").nth(1).waitFor();
    assert.match(await page.locator(".bag-layout").innerText(), /Royal Suit/);
    assert.match(await page.locator(".bag-layout").innerText(), /Pearl Oxford/);
    const quantity = page.locator(".bag-quantity input").first();
    await quantity.fill("2");
    await checkTheme(page, "royal");
    assert.equal(await quantity.inputValue(), "2");
    await quantity.fill("1");
    await page
        .locator(".bag-size select")
        .first()
        .selectOption({ label: "52" });
    await action(page, "Remove item").first().click();
    assert.equal(await page.locator(".bag-item").count(), 1);
    await action(page, "Undo").click();
    await page.locator(".bag-item").nth(1).waitFor();
    await page.locator('a[href^="/checkout"]').click();
    await page.waitForURL("**/login*");
    await checkTheme(page, "royal");
    await login(page, "customer");
    await page.waitForURL("**/checkout*");
    await action(page, "Request order").waitFor();
    await checkTheme(page, "royal");
    const chooser = await open(context);
    await visit(chooser, "/profile", ".suit-picker");
    await checkTheme(chooser, "royal");
    const name = page.locator('input[name="name"]');
    await name.fill("Customer draft");
    await name.evaluate((el) => el.setSelectionRange(2, 8));
    const measure = () =>
        name.evaluate((el) => [
            el.value,
            el === document.activeElement,
            el.selectionStart,
            el.selectionEnd,
            window.scrollY,
        ]);
    const before = await measure();
    await action(chooser, "Ivory").click();
    await checkTheme(page, "ivory");
    assert.deepEqual(await measure(), before);
    await visit(page, "/book", ".visits-planner");
    const slot = page.locator(".visits-times button").first();
    await slot.click();
    const entry = page.locator('input[name="name"]');
    await entry.fill("Visit draft");
    await action(chooser, "Midnight").click();
    await checkTheme(page, "midnight");
    assert.equal(await slot.getAttribute("aria-pressed"), "true");
    assert.equal(await entry.inputValue(), "Visit draft");
    await visit(page, "/bag", ".bag-item");
    await quantity.focus();
    await action(chooser, "Royal").click();
    await checkTheme(page, "royal");
    assert(await quantity.evaluate((el) => el === document.activeElement));
    assert.equal(await page.locator(".bag-item").count(), 2);
    await context.close();
    console.log(
        "Detail, zoom, filters, bag, sign-in, checkout and booking state passed at " +
            width +
            " px",
    );
}
async function counter() {
    const context = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
    });
    const page = await open(context);
    await visit(page, "/staff/login", ".identity-box");
    await login(page, "owner");
    await page.waitForURL("**/desk");
    const chooser = await open(context);
    await visit(chooser, "/profile", ".suit-picker");
    await action(chooser, "Royal").click();
    await visit(page, "/desk/counter", ".commerce-list");
    const input = page.getByLabel("Search catalogue");
    await input.fill("SUIT-BLACK-50");
    await input.press("Enter");
    assert(await input.evaluate((el) => el === document.activeElement));
    assert.equal(await input.inputValue(), "");
    await checkTheme(page, "royal");
    await page.locator("aside.panel .commerce-item").waitFor();
    await page.getByText("Full cash amount received now").click();
    const tender = page.getByLabel(/Cash tendered/);
    await tender.fill("16000");
    await page.getByText("Change due · 1,000 ETB").waitFor();
    await action(chooser, "Ivory").click();
    await checkTheme(page, "ivory");
    assert.equal(await tender.inputValue(), "16000");
    await context.close();
    console.log(
        "Counter scan, keyboard focus, payment draft and change passed",
    );
}
try {
    for (const width of [1440, 390]) await run(width);
    await counter();
    assert.deepEqual(issues, []);
} finally {
    await browser.close();
}
