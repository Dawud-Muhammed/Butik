/** Local seeded copy only. Set BUTIK_WRITE_DEMO=yes to create a real test order and consume one demo suit and shoe. */
import { launchBrowser } from "./local.mjs";
import assert from "node:assert/strict";
const base = "http://127.0.0.1:" + (Number(process.env.BUTIK_PORT) || 8001);
const browser = await launchBrowser();
const issues = [];
async function open() {
    const p = await browser.newPage({
        baseURL: base,
        viewport: { width: 1366, height: 768 },
    });
    p.setDefaultTimeout(30000);
    p.on("pageerror", (e) => issues.push(p.url() + " " + e));
    p.on("response", (r) => {
        if (r.status() >= 400) issues.push(r.status() + " " + r.url());
    });
    return p;
}
const button = (p, name) => p.getByRole("button", { name, exact: true });
async function visit(p, url) {
    const response = await p.goto(url, { waitUntil: "domcontentloaded" });
    assert(response?.ok(), url + " " + response?.status());
    await p.waitForSelector("#app > *");
    assert((await p.locator("body").innerText()).length > 20, url);
}
async function login(p, owner = false) {
    await p
        .locator("input[type=email]")
        .fill((owner ? "owner" : "customer") + "@butik.test");
    await p
        .locator("input[type=password]")
        .fill(process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26");
    await p.locator("form button.btn").click();
    await p.waitForURL(owner ? "**/desk" : "**/checkout*");
}
async function transition(p, label, action) {
    const wait = p.waitForResponse(
        (r) =>
            r.url().endsWith("/" + action) && r.request().method() === "POST",
    );
    await button(p, label).click();
    assert([302, 303].includes((await wait).status()), "Failed " + action);
    await p.waitForLoadState("networkidle");
    await p
        .locator(".toast")
        .first()
        .waitFor({ state: "visible", timeout: 2500 })
        .catch(() => {});
    assert(
        !(await p.locator(".toast.problem").count()),
        action + " " + (await p.locator("body").innerText()),
    );
    console.log("  " + label);
}
const customer = await open(),
    staff = await open();
try {
    await visit(customer, "/");
    for (const suit of ["white", "blue", "black"])
        for (const shoe of ["white", "black", "gold"]) {
            await customer.locator("[data-slot=suit-" + suit + "]").click();
            await customer.locator("[data-slot=shoe-" + shoe + "]").click();
            const picture = customer.locator(".man");
            assert(
                (await picture.getAttribute("src")).endsWith(
                    "/" + suit + "-" + shoe + ".png",
                ),
            );
            await picture.evaluate((img) => img.decode());
        }
    console.log("Nine matching full-body outfits");
    await customer.setViewportSize({ width: 390, height: 844 });
    await button(customer, "Shop the Look").click();
    await customer.waitForURL("**/bag");
    assert.equal(await customer.locator(".bag-item").count(), 2);
    await customer.locator('a[href^="/checkout"]').click();
    await customer.waitForURL("**/login*");
    await login(customer);
    await button(customer, "Request order").waitFor();
    await visit(staff, "/staff/login");
    await login(staff, true);
    if (process.env.BUTIK_WRITE_DEMO === "yes") {
        await button(customer, "Request order").click();
        await customer.waitForURL(/\/orders\/\d+$/);
        const url = new URL(customer.url()).pathname;
        assert.equal(await customer.locator("input[name=proof]").count(), 0);
        await visit(staff, "/desk" + url);
        await transition(staff, "Accept order", "accept");
        await visit(customer, url);
        await customer
            .locator("input[name=reference]")
            .fill("LOCAL-TEST-" + Date.now());
        const proof = await customer.screenshot({ type: "png" });
        await customer.locator("input[name=proof]").setInputFiles({
            name: "sample-test.png",
            mimeType: "image/png",
            buffer: proof,
        });
        await transition(customer, "Submit payment proof", "proof");
        await visit(staff, "/desk" + url);
        await staff
            .locator("form")
            .filter({ hasText: "Verify transfer" })
            .locator("[name=verified]")
            .check();
        await transition(staff, "Verify transfer", "approve");
        await transition(staff, "Start preparing", "prepare");
        await transition(staff, "Ready for collection", "ready");
        await visit(customer, url);
        const code = await customer
            .locator(".commerce-code strong")
            .innerText();
        await staff.locator("[name=code]").fill(code);
        await staff.locator("[name=collector]").fill("Local demonstration");
        await staff
            .locator("form")
            .filter({ hasText: "Complete handover" })
            .locator("[name=verified]")
            .check();
        await transition(staff, "Complete handover", "handover");
        await visit(customer, url);
        assert.equal(await customer.locator(".commerce-code").count(), 0);
        assert.match(
            await customer.locator("body").innerText(),
            /completed|collected/i,
        );
    }
    for (const url of [
        "/account",
        "/inbox",
        "/profile",
        "/orders",
        "/book",
        "/tailoring",
        "/visit",
        "/collection",
        "/piece/suit-black",
    ]) {
        await visit(customer, url);
        const extra = await customer.evaluate(
            () => document.documentElement.scrollWidth - innerWidth,
        );
        if (extra > 1)
            issues.push("mobile overflow " + url + " " + extra + "px");
    }
    console.log(
        "Customer account, shopping and booking screens at mobile width",
    );
    for (const page of [
        "",
        "orders",
        "counter",
        "shifts",
        "payments",
        "appointments",
        "products",
        "stock",
        "materials",
        "tailoring",
        "team",
        "settings",
        "customers",
        "roles",
        "branches",
        "reports",
        "audit",
    ]) {
        const url = "/desk" + (page ? "/" + page : "");
        await visit(staff, url);
        await staff.locator(".desk-main .page").first().waitFor();
        const extra = await staff.evaluate(
            () => document.documentElement.scrollWidth - innerWidth,
        );
        if (extra > 1)
            issues.push("desktop overflow " + url + " " + extra + "px");
    }
    const select = staff.locator('select[aria-label="Active branch"]');
    const value = await select.inputValue();
    await select.selectOption({ index: 1 });
    await staff.waitForURL("**/desk");
    assert.notEqual(await select.inputValue(), value);
    console.log("Staff screens and branch switch");
    assert.deepEqual(issues, []);
} catch (e) {
    console.error(issues);
    for (const p of [customer, staff])
        console.error(
            p.url(),
            (await p.locator("body").innerText()).slice(-950),
        );
    throw e;
} finally {
    await browser.close();
}
