/**
 * Explicitly write-enabled scenario for a disposable, seeded, localhost copy.
 * Creates stock holds and synthetic proof records. No payment is approved.
 */
import assert from "node:assert/strict";
import { mkdir, writeFile } from "node:fs/promises";
import { launchBrowser } from "./local.mjs";
const port = Number(process.env.BUTIK_PORT);
assert(
    port && process.env.BUTIK_DISPOSABLE === "yes",
    "Supply BUTIK_PORT and BUTIK_DISPOSABLE=yes for a disposable seeded copy only.",
);
const baseURL = "http://127.0.0.1:" + port;
const dir = process.env.BUTIK_SHOTS || "storage/app/private/review/payments";
await mkdir(dir, { recursive: true });
const browser = await launchBrowser();
const issues = [],
    checks = [];
function record(check) {
    checks.push(check);
    console.log(check);
}
const action = (page, name) => page.getByRole("button", { name, exact: true });
const size = (width) => ({ width, height: width === 390 ? 844 : 900 });
async function pageFor(context) {
    const page = await context.newPage();
    page.setDefaultTimeout(16000);
    page.on("pageerror", (e) => issues.push(e.message));
    page.on("response", (r) => {
        if (r.status() >= 400)
            issues.push(new URL(r.url()).pathname + " HTTP " + r.status());
    });
    return page;
}
async function login(role, width) {
    const context = await browser.newContext({
        baseURL,
        viewport: size(width),
        reducedMotion: "reduce",
    });
    const page = await pageFor(context);
    const customer = role === "customer";
    await page.goto(customer ? "/login" : "/staff/login");
    await page.fill("[name=email]", role + "@butik.test");
    await page.fill(
        "[name=password]",
        process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
    );
    await page.locator("form button.btn").click();
    await page.waitForURL(customer ? "**/account" : "**/desk");
    const picker = await pageFor(context);
    await picker.goto("/profile");
    await picker.locator(".suit-picker").waitFor();
    const theme = async (name) => {
        await action(picker, name).click();
        await page.waitForFunction(
            (t) => document.documentElement.dataset.suitTheme === t,
            name.toLowerCase(),
        );
    };
    return { page, theme };
}
async function capture(page, key) {
    await page.evaluate(async () => {
        window.scrollTo(0, 0);
        await document.fonts.ready;
    });
    assert.equal(
        await page.evaluate(
            () => document.documentElement.scrollWidth - innerWidth,
        ),
        0,
        key,
    );
    await page.screenshot({
        path: dir + "/" + key + ".png",
        animations: "disabled",
        fullPage: true,
    });
}
async function submit(page, label, ready) {
    await action(page, label).click();
    await ready.waitFor();
    assert.equal(await page.locator(".toast.problem").count(), 0);
}
try {
    const { page: customer, theme: shopTheme } = await login("customer", 390);
    const { page: staff, theme: deskTheme } = await login("owner", 1440);
    const dialog = staff.locator("dialog[open]");
    const proof = customer.locator('form[data-action^="proof-"]');
    const submitted = customer.locator('[data-state="submitted"]');
    const review = staff.locator('[data-state="review"]');
    const basket = () =>
        customer.evaluate(() => {
            const key = Object.keys(localStorage).find((k) =>
                k.endsWith(".bag"),
            );
            return key && JSON.parse(localStorage.getItem(key));
        });
    await customer.goto("/piece/shoe-gold?branch=1&size=41");
    await action(customer.locator(".item-detail"), "Add to bag").click();
    await action(customer.locator(".item-detail"), "Added to bag").waitFor();
    assert.deepEqual(await basket(), [{ id: 16, qty: 1 }]);
    await customer.locator('header a[href="/bag"]').click();
    await customer.locator('a[href^="/checkout"]').click();
    await customer.waitForURL("**/checkout*");
    await shopTheme("Royal");
    await customer.fill("[name=phone]", "+251911000012");
    await action(customer, "Request order").click();
    await customer.waitForURL(/\/orders\/\d+$/);
    const path = new URL(customer.url()).pathname;
    await customer.getByText("Branch review", { exact: true }).waitFor();
    await customer
        .locator('header a[href="/bag"] sup')
        .waitFor({ state: "detached" });
    assert.deepEqual(await basket(), []);
    await shopTheme("Ivory");
    await action(customer, "Search").click();
    const search = customer.getByLabel("Search collection");
    await search.fill("Midnight Suit");
    await search.press("Enter");
    await customer.waitForURL("**/collection*");
    await action(customer, "Add to bag").click();
    await action(customer, "Added to bag").waitFor();
    const fresh = await basket();
    assert.equal(fresh.length, 1);
    assert.notEqual(fresh[0].id, 16);
    await customer.goBack();
    await customer.waitForURL("**" + path);
    await customer.getByText("Branch review", { exact: true }).waitFor();
    await shopTheme("Midnight");
    assert.deepEqual(await basket(), fresh);
    await customer.locator('header a[href="/bag"] sup').waitFor();
    record(
        "Successful checkout cleared the purchased line once. Fresh bag survived Back to confirmation and remote theme changes.",
    );
    await staff.goto("/desk" + path);
    await submit(staff, "Accept order", action(staff, "Submit payment proof"));
    await customer.reload();
    await proof.waitFor();
    record(
        "Customer pickup request accepted by the owner in a separate session",
    );
    const image = await browser.newPage({
        viewport: { width: 420, height: 240 },
    });
    const upload = async (iteration) => {
        const first = iteration === 1;
        const reference = "SAMPLE-" + path.split("/").at(-1) + "-" + iteration;
        await image.setContent(
            "<body style='margin:42px;font:18px system-ui'><h2>Butik · Test upload</h2><p>" +
                reference +
                "</p><p>Local fixture · No payment made</p></body>",
        );
        const bytes = await image.screenshot();
        const name = "demo-proof-" + iteration + ".png";
        await proof.locator("[name=reference]").fill(reference);
        await proof
            .locator("[name=proof]")
            .setInputFiles({ name, mimeType: "image/png", buffer: bytes });
        await proof.locator(".file-picker img").waitFor();
        const note = proof.locator("[name=note]");
        await note.fill("Local fixture " + iteration);
        await note.evaluate((el) => el.setSelectionRange(3, 10));
        const state = () =>
            proof.evaluate((form) => {
                const f = form.querySelector("[name=proof]").files[0],
                    n = form.querySelector("[name=note]");
                return {
                    name: f?.name,
                    size: f?.size,
                    stamp: f?.lastModified,
                    preview: form.querySelector(".file-picker img")?.src,
                    reference: form.querySelector("[name=reference]").value,
                    amount: form.querySelector("[name=amount]").value,
                    date: form.querySelector("[name=paid_on]").value,
                    note: n.value,
                    selection: [n.selectionStart, n.selectionEnd],
                    scroll: window.scrollY,
                    focus: document.activeElement === n,
                };
            });
        const before = await state();
        assert.equal(before.size, bytes.length);
        assert.equal(before.focus, true);
        assert.match(before.preview, /^blob:/);
        await shopTheme(first ? "Ivory" : "Midnight");
        assert.deepEqual(await state(), before);
        await capture(
            customer,
            "proof-" + (first ? "draft" : "replacement") + "-390",
        );
        let release;
        const pending = new Promise((resolve) => {
            release = resolve;
        });
        let sends = 0;
        const url = "**" + path + "/proof";
        const gate = async (route) => {
            sends++;
            await pending;
            await route.continue();
        };
        await customer.route(url, gate);
        const posted = customer.waitForRequest(url);
        await action(customer, "Submit payment proof").click();
        const request = await posted;
        assert.equal(request.method(), "POST");
        try {
            const busy = proof.locator("button[aria-busy=true]");
            await busy.waitFor();
            const draft = await state();
            await shopTheme(first ? "Royal" : "Ivory");
            assert.deepEqual(await state(), draft);
            assert(await busy.isDisabled());
            assert.equal(sends, 1);
            await capture(customer, "proof-pending-" + iteration + "-390");
        } finally {
            release();
        }
        await submitted.waitFor();
        await customer.unroute(url, gate);
        assert.equal(sends, 1);
        await customer
            .getByText("Verifying payment", { exact: true })
            .waitFor();
        assert.equal(await proof.count(), 0);
        await customer.reload();
        await submitted.waitFor();
        await staff.reload();
        await action(staff, "Start review").waitFor();
        const article = staff
            .locator("article")
            .filter({ has: staff.locator('[data-state="submitted"]') });
        assert.match(await article.innerText(), new RegExp(reference));
        const href = await article
            .getByRole("link", { name: /Open private screenshot/ })
            .getAttribute("href");
        const evidence = await staff.request.get(href);
        assert.equal(evidence.status(), 200);
        assert.match(evidence.headers()["cache-control"], /no-store/);
        assert.equal(evidence.headers()["content-type"], "image/png");
        assert.deepEqual(await evidence.body(), bytes);
        const anonymous = await browser.newContext({ baseURL });
        const inaccessible = await anonymous.request.get(href, {
            maxRedirects: 0,
        });
        assert.equal(inaccessible.status(), 302);
        await anonymous.close();
        await submit(staff, "Start review", review);
        record(
            "Proof " +
                iteration +
                " retained file, preview, focus, caret and fields on remote switch. Pending submit survived switch once. Private review matched original bytes and excluded anonymous access.",
        );
    };
    await upload(1);
    const rejection = "The reference is cropped. Please attach a clear copy.";
    await staff
        .locator("summary")
        .filter({ hasText: "Reject evidence" })
        .click();
    await staff
        .locator('form[data-action^="rejectProof-"] [name=review]')
        .fill(rejection);
    await action(staff, "Reject transfer").click();
    await dialog.waitFor();
    await deskTheme("Royal");
    assert.match(await dialog.innerText(), /reference is cropped/);
    await staff.keyboard.press("Escape");
    await dialog.waitFor({ state: "detached" });
    assert(
        await action(staff, "Reject transfer").evaluate(
            (el) => el === document.activeElement,
        ),
    );
    await action(staff, "Reject transfer").click();
    await action(dialog, "Reject transfer").click();
    await staff.locator('[data-state="rejected"]').waitFor();
    await customer.reload();
    await proof.waitFor();
    await customer.getByText(rejection, { exact: true }).waitFor();
    record(
        "Reject confirmation survived a theme switch. Escape restored focus, confirmed rejection reopened customer proof entry with the reason.",
    );
    await upload(2);
    await staff.reload();
    await review.waitFor();
    for (const width of [1440, 390]) {
        await staff.setViewportSize(size(width));
        for (const theme of ["Midnight", "Ivory", "Royal"]) {
            await deskTheme(theme);
            await review.waitFor();
            assert.equal(
                await staff.locator('[data-state="rejected"]').count(),
                1,
            );
            await capture(
                staff,
                "pending-review-" + theme.toLowerCase() + "-" + width,
            );
        }
    }
    await customer.reload();
    await customer.locator('[data-state="review"]').waitFor();
    await capture(customer, "payment-customer-review-390");
    record(
        "Replacement under review with prior rejected evidence retained at desktop and phone widths in all three themes",
    );
    await staff.goto("/desk/counter");
    const scan = staff.getByLabel("Search catalogue");
    await scan.fill("SHOE-GOLD-42");
    await scan.press("Enter");
    await staff.fill("[name=name]", "Guest fixture");
    await staff.fill("[name=phone]", "+251911000013");
    const signed = staff.locator('a[href*="/track/"]');
    await submit(staff, "Record sale", signed);
    const link = await signed.getAttribute("href");
    assert.equal(new URL(link).origin, baseURL);
    const guest = await browser.newContext({
        baseURL,
        viewport: size(390),
        reducedMotion: "reduce",
    });
    const tracking = await pageFor(guest);
    const chooser = await pageFor(guest);
    await chooser.goto("/");
    await chooser.locator("[data-slot=suit-blue]").click();
    const response = await tracking.goto(link);
    assert.equal(response.status(), 200);
    await tracking.getByText("Order progress").waitFor();
    const payload = await tracking.evaluate(
        () =>
            JSON.parse(
                document.querySelector("script[data-page]")?.textContent ||
                    document.getElementById("app").dataset.page,
            ).props.order,
    );
    for (const field of [
        "name",
        "phone",
        "address",
        "accounts",
        "pickup_code",
        "payments",
        "handover",
        "track",
    ])
        assert(!(field in payload));
    assert.doesNotMatch(
        await tracking.locator("main").innerText(),
        /Guest fixture|251911000013/,
    );
    for (const [slot, theme] of [
        ["blue", "royal"],
        ["white", "ivory"],
        ["black", "midnight"],
    ]) {
        await chooser.locator("[data-slot=suit-" + slot + "]").click();
        await tracking.waitForFunction(
            (t) => document.documentElement.dataset.suitTheme === t,
            theme,
        );
        await capture(tracking, "tracking-" + theme + "-390");
    }
    const expired = new URL(link);
    expired.searchParams.set("expires", "1");
    assert.equal((await guest.request.get(expired.href)).status(), 403);
    record(
        "Read-only signed guest tracking in all themes with recipient details omitted. Invalid expired signature returned 403.",
    );
    assert.deepEqual(issues, []);
} finally {
    await writeFile(
        dir + "/payment-themes.json",
        JSON.stringify({ checks, issues }, null, 2),
    );
    await browser.close();
}
