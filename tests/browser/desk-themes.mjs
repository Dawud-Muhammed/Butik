/**
 * Only use a disposable, seeded copy. BUTIK_WRITE_DEMO=yes publishes and restores
 * two synthetic brand revisions and receives two units of demo stock.
 * For a fresh installer run use BUTIK_ROLES=setup with an isolated local .env,
 * BUTIK_SETUP_SANDBOX=yes, BUTIK_SETUP_ROOT and BUTIK_SETUP_NEW_PASSWORD.
 */
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { mkdir, writeFile } from "node:fs/promises";
import { launchBrowser } from "./local.mjs";
const baseURL = "http://127.0.0.1:" + (Number(process.env.BUTIK_PORT) || 8001);
const out = process.env.BUTIK_SHOTS || "storage/app/private/review/desk";
await mkdir(out, { recursive: true });
const browser = await launchBrowser();
const roles = (
    process.env.BUTIK_ROLES ||
    "manager,measurer,tailor,cashier,reviewer,stock,inspector,sales,owner"
).split(",");
const cases = [],
    issues = [];
const themes = ["royal", "ivory", "midnight"];
const button = (page, name) => page.getByRole("button", { name, exact: true });
async function login(role) {
    const context = await browser.newContext({
        baseURL,
        viewport: { width: 1440, height: 900 },
        reducedMotion: "reduce",
    });
    const p = await context.newPage();
    p.setDefaultTimeout(45000);
    p.on("pageerror", (e) => issues.push([role, p.url(), e.message]));
    p.on("console", (msg) => {
        if (["error", "warning"].includes(msg.type()))
            issues.push([role, p.url(), msg.text().slice(0, 160)]);
    });
    if (role === "empty") {
        await p.goto("/");
        await p.locator(".empty-studio").waitFor();
        const chooser = await context.newPage();
        await chooser.goto("/");
        return { role, p, chooser, context };
    }
    const setup = role === "setup";
    if (setup) {
        assert(
            process.env.BUTIK_SETUP_SANDBOX === "yes" &&
                process.env.APP_ENV === "local" &&
                process.env.MAIL_MAILER === "array" &&
                process.env.DB_DATABASE?.startsWith("butik_test_") &&
                process.env.BUTIK_SETUP_NEW_PASSWORD,
        );
    }
    await p.goto("/staff/login");
    await p
        .locator('[type="email"]')
        .fill(setup ? process.env.BUTIK_OWNER_EMAIL : role + "@butik.test");
    await p
        .locator('[type="password"]')
        .fill(
            setup
                ? process.env.BUTIK_SETUP_RESUME === "yes"
                    ? process.env.BUTIK_SETUP_NEW_PASSWORD
                    : process.env.BUTIK_OWNER_PASSWORD
                : process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26",
        );
    await p.locator("form button.btn").first().click();
    if (setup) {
        await p.waitForURL("**/two-factor");
        const mail = execFileSync(
            "php",
            ["artisan", "butik:mail", process.env.BUTIK_OWNER_EMAIL],
            {
                cwd: process.env.BUTIK_SETUP_ROOT,
                encoding: "utf8",
            },
        );
        const code = mail.match(/personal sign-in code is (\d{6})/)?.[1];
        assert(code, "Expected the synthetic installer's local mail preview");
        await p.locator('input[name="code"]').fill(code);
        await button(p, "Verify code").click();
    }
    await p.waitForURL(setup ? "**/desk/setup" : "**/desk");
    const chooser = await context.newPage();
    await chooser.goto(setup ? "/desk/setup" : "/profile");
    await chooser.locator(setup ? ".setup-only" : ".suit-picker").waitFor();
    return { p, chooser, context, role };
}
const style = (p, sel) =>
    p
        .locator(sel)
        .first()
        .evaluate((node) => {
            const s = getComputedStyle(node);
            return [
                s.backgroundColor,
                s.color,
                s.borderColor,
                s.colorScheme,
                s.backgroundImage.slice(0, 100),
            ];
        });
async function theme({ p, chooser, role }, t) {
    if (role === "setup" || role === "empty") {
        // No profile navigation in these states. Exercise the real storage listener from a second tab.
        await chooser.evaluate((theme) => {
            const store = window.butikSuit;
            const scope = store.key(store.context);
            const slot = Object.keys(store.themes).find(
                (key) => store.themes[key] === theme,
            );
            localStorage.setItem(
                scope,
                JSON.stringify({ scope, slot, rev: Date.now() * 1000 }),
            );
        }, t);
    } else {
        const option = button(chooser, t[0].toUpperCase() + t.slice(1));
        await option.press("Enter");
    }
    await p.waitForSelector('html[data-suit-theme="' + t + '"]');
}
async function emptyStore(person) {
    const { p } = person;
    assert.equal(
        await p.locator("html").getAttribute("data-suit-theme"),
        "royal",
    );
    assert.equal(
        await p.locator(".empty-studio h1").textContent(),
        "Local Studio",
    );
    assert.equal(await p.locator(".product-card, [data-slot]").count(), 0);
    assert.equal(await p.locator(".home-edit").count(), 0);
    await check(person, "storefront", [
        ".shop-nav",
        ".empty-studio",
        ".btn",
        ".shop-footer",
    ]);
    await theme(person, "royal");
    const booking = p.waitForResponse(
        (response) => new URL(response.url()).pathname === "/book",
    );
    await p.locator('.empty-studio a[href="/book"]').press("Enter");
    assert.equal((await booking).status(), 302);
    await p.waitForURL("**/login*");
    await p.locator('form input[type="email"]').waitFor();
    assert.equal(
        await p.locator("html").getAttribute("data-suit-theme"),
        "royal",
    );
    console.log(
        "Fresh guest received Royal from setup, no products and working booking link",
    );
}
async function goto(p, url) {
    const r = await p.goto(url, { waitUntil: "domcontentloaded" });
    assert.equal(r.status(), 200, url);
    await p.locator(".workspace .page").first().waitFor();
}
async function check(
    person,
    state,
    selectors = [
        ".side",
        ".desk-nav",
        ".panel",
        "input:not([type=hidden])",
        "select",
        ".btn:not(.secondary)",
        ".btn.secondary",
        ".badge",
        "th",
    ],
) {
    const { p, role } = person;
    const colors = new Set();
    for (const t of themes) {
        await theme(person, t);
        const base = await style(p, "html");
        assert.equal(base[3], t === "ivory" ? "light" : "dark");
        colors.add(base[0]);
        const styles = await p.evaluate(
            (selectors) => {
                const sampled = {};
                for (const sel of selectors) {
                    const node = document.querySelector(sel);
                    if (!node) continue;
                    const s = getComputedStyle(node);
                    sampled[sel] = [
                        s.backgroundColor,
                        s.color,
                        s.borderColor,
                        s.colorScheme,
                        s.backgroundImage.slice(0, 100),
                    ];
                }
                return sampled;
            },
            ["html", ...selectors],
        );
        for (const width of [390, 1440]) {
            await p.setViewportSize({
                width,
                height: width === 390 ? 844 : 900,
            });
            await p.evaluate(() => document.fonts.ready);
            const stats = await p.evaluate(() => ({
                overflow: document.documentElement.scrollWidth - innerWidth,
                unlabeled: [
                    ...document.querySelectorAll(
                        "input:not([type=hidden]),select,textarea",
                    ),
                ]
                    .filter(
                        (n) =>
                            n.checkVisibility({ visibilityProperty: true }) &&
                            !n.labels?.length &&
                            !n.getAttribute("aria-label") &&
                            !n.getAttribute("aria-labelledby"),
                    )
                    .map((n) => [n.name, n.type, n.placeholder]),
                unnamed: [...document.querySelectorAll("button")]
                    .filter(
                        (n) =>
                            n.checkVisibility({ visibilityProperty: true }) &&
                            !n.getAttribute("aria-label") &&
                            !n.textContent.trim() &&
                            !n.title,
                    )
                    .map((n) => n.className),
            }));
            const name = [role, state, t, width].join("-");
            if (role === "empty") {
                const overlap = await p.evaluate(
                    () =>
                        document
                            .querySelector(".shop-nav")
                            .getBoundingClientRect().bottom -
                        document
                            .querySelector(".empty-studio .eyebrow")
                            .getBoundingClientRect().top,
                );
                if (overlap > 0) issues.push([name, { overlap }]);
            }
            if (
                stats.overflow > 1 ||
                stats.unlabeled.length ||
                stats.unnamed.length
            )
                issues.push([name, stats]);
            const file = name + ".jpg";
            if (process.env.BUTIK_CAPTURE === "yes")
                await p.screenshot({
                    path: out + "/" + file,
                    type: "jpeg",
                    quality: 74,
                    mask:
                        role === "setup" ? [p.locator(".page-head .row")] : [],
                    maskColor: "#666666",
                    animations: "disabled",
                    fullPage: true,
                });
            cases.push({
                role,
                state,
                path: new URL(p.url()).pathname,
                theme: t,
                width,
                styles,
                ...stats,
                ...(process.env.BUTIK_CAPTURE === "yes" ? { file } : {}),
            });
        }
    }
    assert.equal(colors.size, 3);
    console.log("Checked", role, state);
}
async function rolesCheck(person) {
    const { p, role } = person;
    const links = await p
        .locator(".side nav a")
        .evaluateAll((nodes) => nodes.map((n) => n.getAttribute("href")));
    assert(links.includes("/desk"));
    const routes = role === "owner" ? ["/desk"] : links;
    for (const url of routes) {
        if (url !== "/desk") await goto(p, url);
        await check(
            person,
            url === "/desk" ? "overview" : url.split("/").at(-1),
        );
        if (url === "/desk/tailoring") {
            const target = await p
                .locator("a[href^='/desk/tailoring/']")
                .first()
                .getAttribute("href");
            await goto(p, target);
            await check(person, "job");
        }
    }
    await p.setViewportSize({ width: 390, height: 844 });
    await button(p, "Menu").press("Enter");
    await p.locator(".side.show").waitFor();
    await p.keyboard.press("Escape");
    await p.locator(".side.show").waitFor({ state: "hidden" });
    assert(
        await button(p, "Menu").evaluate((n) => n === document.activeElement),
    );
    if (role !== "owner" && !links.includes("/desk/settings")) {
        const r = await p.request.get("/desk/settings");
        assert.equal(r.status(), 403);
    }
}
async function preserve(person, locator, value, t) {
    const { p } = person;
    await locator.fill(value);
    const el = await locator.elementHandle();
    const snapshot = () =>
        el.evaluate((n) => [
            n.isConnected,
            n.value,
            n === document.activeElement,
            n.selectionStart,
            n.selectionEnd,
            scrollY,
            n.form?.querySelector("select[name=unit]")?.value,
            n.validity.valid,
            n.getAttribute("aria-invalid"),
        ]);
    const before = await snapshot();
    assert(before[2]);
    await theme(person, t);
    assert.deepEqual(await snapshot(), before);
}
async function forms(person) {
    const { p } = person;
    await goto(p, "/desk/tailoring");
    const url = await p
        .locator('a[href^="/desk/tailoring/"]')
        .first()
        .getAttribute("href");
    await goto(p, url);
    await p
        .locator("summary")
        .filter({ hasText: /^Measurements/ })
        .first()
        .click();
    await p
        .locator("summary")
        .filter({ hasText: "Add a measurement version" })
        .click();
    const measure = p.locator('form:has([name="ease"])');
    await measure.locator('input[name^="dim-"]').first().fill("93.12");
    await preserve(
        person,
        measure.locator('input[name="ease"]'),
        "Left seam · sample",
        "royal",
    );
    await check(person, "measurement");
    const unit = measure.locator("select[name=unit]");
    const previous = await unit.inputValue();
    await unit.selectOption(previous === "cm" ? "in" : "cm");
    await p.locator("dialog.decision[open]").waitFor();
    await check(person, "measurement-dialog", [
        "dialog.decision",
        ".decision .btn.danger",
        ".decision .btn.secondary",
    ]);
    await p.keyboard.press("Escape");
    assert.equal(await unit.inputValue(), previous);
    assert.equal(
        await measure.locator('input[name^="dim-"]').first().inputValue(),
        "93.12",
    );
    await p
        .locator("summary")
        .filter({ hasText: "Design & quote" })
        .first()
        .click();
    await p
        .locator("summary")
        .filter({ hasText: "Record an accepted change" })
        .click();
    await preserve(
        person,
        p.locator("textarea[name=style]"),
        "Two-piece sample",
        "ivory",
    );
    await check(person, "quote");
    await p.emulateMedia({ media: "print" });
    assert(await p.locator(".wm-print").isVisible());
    assert(!(await p.locator(".wm-board form").first().isVisible()));
    await p.emulateMedia({ media: "screen" });
    await goto(p, "/desk/stock");
    await button(p, "Manage").first().click();
    await preserve(
        person,
        p.locator("#stock-action textarea"),
        "Verify quantity",
        "royal",
    );
    await check(person, "inventory-action");
    await goto(p, "/desk/products");
    await button(p, "Showroom").or(button(p, "showroom")).first().click();
    await p.getByLabel("Suit slot").selectOption("white");
    assert.equal(
        await p.locator(".merch-studio").getAttribute("data-suit-theme"),
        "ivory",
    );
    assert.equal(
        await p.locator("html").getAttribute("data-suit-theme"),
        "midnight",
    );
    await check(person, "product-studio");
    await goto(p, "/desk/reports");
    await p.locator(".rp-presets button").first().click();
    await preserve(
        person,
        p.locator(".rp-fields input[type=search]"),
        "Synthetic search",
        "ivory",
    );
    await check(person, "report-filters");
    await goto(p, "/desk/settings");
    const field = p.locator("#field-name");
    const original = await field.inputValue();
    await preserve(person, field, "Local Atelier", "royal");
    for (const mode of ["desktop", "mobile"]) {
        await button(p, mode + " preview").click();
        for (const t of themes) {
            await button(
                p,
                t[0].toUpperCase() + t.slice(1) + " studio",
            ).click();
            assert.equal(
                await p
                    .locator(".preview-surface")
                    .getAttribute("data-suit-theme"),
                t,
            );
            assert.equal(
                await p.locator("html").getAttribute("data-suit-theme"),
                "royal",
            );
        }
        await check(person, "settings-" + mode, [
            ".preview-surface",
            ".setting-preview",
            ".setting-nav button[aria-pressed=true]",
            "#field-name",
        ]);
        await theme(person, "royal");
    }
    await button(p, "Reload published").click();
    await p.keyboard.press("Escape");
    assert.equal(await field.inputValue(), "Local Atelier");
    await button(p, "Reload published").click();
    await button(p, "Discard edits").click();
    assert.equal(await field.inputValue(), original);
    console.log(
        "Measurement, quote, inventory, product studio, filters, print, preview and keyboard checks passed.",
    );
}
async function branding(person) {
    const { p, context } = person;
    const first = p.locator("#history .version").first();
    const name = p.locator("#field-name");
    const original = await name.inputValue();
    const reason = p.locator("input[name=reason]");
    const draft = p.getByRole("button", { name: /^Publish #/ }).first();
    const save = button(p, "Save draft");
    const currentName = () => p.locator(".side .wordmark span").textContent();
    const publish = async () => {
        const text = await draft.innerText();
        const number = text.match(/#\d+/)[0];
        await draft.click();
        await button(p, "Publish revision").click();
        await first.getByText(/Published by/).waitFor();
        assert(
            (await first.locator("summary").innerText()).startsWith(
                number + " ",
            ),
        );
        return number;
    };
    await reason.fill("Original local fixture");
    await save.click();
    const originalRevision = await publish();
    console.log("Local baseline published", originalRevision);
    const stale = await context.newPage();
    await goto(stale, "/desk/settings");
    await stale.locator("#field-name").fill("Concurrent test edit");
    const synthetic = "Test Atelier";
    await name.fill(synthetic);
    const upload = p.locator("#field-logo");
    const fixture = "public/showroom/products/suit-blue-thumb.webp";
    await upload.setInputFiles(fixture);
    await p.locator('.preview-mark img[src^="blob:"]').waitFor();
    await reason.fill("Local upload verification");
    const el = await upload.elementHandle();
    const file = () =>
        el.evaluate((n) => [n.isConnected, n.files[0]?.name, n.files[0]?.size]);
    const before = await file();
    assert(before[1] && before[2] > 0);
    let release;
    let count = 0;
    const hold = new Promise((resolve) => (release = resolve));
    const pattern = "**/desk/settings";
    await p.route(pattern, async (route) => {
        if (route.request().method() === "POST") {
            count++;
            await hold;
        }
        await route.continue();
    });
    try {
        const posted = p.waitForRequest(
            (r) => r.method() === "POST" && r.url().endsWith("/desk/settings"),
        );
        await save.click();
        await posted;
        await theme(person, "ivory");
        assert(await button(p, "Saving…").isDisabled());
        assert.deepEqual(await file(), before);
        await theme(person, "midnight");
        assert.deepEqual(await file(), before);
        assert.equal(count, 1);
    } finally {
        release();
    }
    await draft.waitFor();
    await p.unroute(pattern);
    assert.equal(count, 1);
    assert.equal(await currentName(), original);
    console.log("Single upload and scoped review passed");
    await check(person, "brand-draft");
    await button(stale, "Save draft").click();
    await stale
        .locator("#error-revision")
        .filter({ hasText: "Another editor saved changes" })
        .waitFor();
    assert.equal(
        await stale.locator("#field-name").inputValue(),
        "Concurrent test edit",
    );
    await stale.close();
    console.log("Stale editor rejected without losing unsaved data");
    await publish();
    try {
        assert.equal(await currentName(), synthetic);
        assert.equal(
            await p.locator("html").getAttribute("data-suit-theme"),
            "midnight",
        );
        const image = p.locator('.side .wordmark img[src^="/storage/brand/"]');
        await image.evaluate((n) => n.decode());
        await goto(p, "/desk/settings");
        assert.equal(await currentName(), synthetic);
        assert.equal(
            await p.locator("html").getAttribute("data-suit-theme"),
            "midnight",
        );
        console.log("Published name, logo and suit retained after reload");
    } finally {
        const originalRow = p.locator("#history .version").filter({
            hasText: originalRevision + " · Original local fixture · Published",
        });
        await originalRow.locator("summary").click();
        await button(p, "Restore " + originalRevision).click();
        await button(p, "Restore revision").click();
        await first
            .filter({ hasText: "Restored revision " + originalRevision })
            .waitFor();
        assert.equal(await currentName(), original);
        assert.equal(await name.inputValue(), original);
        assert.equal(
            await p.locator("html").getAttribute("data-suit-theme"),
            "midnight",
        );
        console.log("Restored original local brand and preserved appearance");
    }
    await check(person, "brand-restored");
}
async function stock(person) {
    const { p } = person;
    const panel = p.locator("#stock-action");
    const qty = panel.locator('[name="quantity"]');
    const note = panel.locator("textarea");
    const invoice = panel.locator('[name="reference"]');
    const submit = panel.locator("form button");
    const code = "Demo-" + Date.now();
    const row = p.locator(".merch-size").filter({ hasText: code });
    const open = async (action) => {
        await button(p, "Manage").first().click();
        await panel.getByLabel("Stock action").selectOption(action);
    };
    const physical = async () =>
        Number((await panel.getByText(/on hand ·/).innerText()).split(" ")[0]);
    const attempts = [];
    p.on("request", (r) => {
        if (r.method() === "POST" && r.url().endsWith("/desk/stock")) {
            const { action, token } = r.postDataJSON();
            assert(token);
            attempts.push({ action, token });
        }
    });
    await goto(p, "/desk/stock");
    await open("count");
    const base = await physical();
    assert(base > 0);
    await qty.fill(String(base - 1));
    await note.fill(code);
    await submit.click();
    await row.waitFor();
    await button(p, "Inventory").click();
    for (let i = 0; i < 2; i++) {
        await open("receive");
        assert.equal(await physical(), base + i * 2);
        await invoice.fill(code);
        await qty.fill("2");
        await note.fill("Local receipt verification");
        if (i === 0) await theme(person, "royal");
        assert.equal(await invoice.inputValue(), code);
        await submit.click();
        if (i === 0) await panel.waitFor({ state: "hidden" });
    }
    const warning = p.locator(".toast.problem");
    await warning.filter({ hasText: "already received" }).waitFor();
    await theme(person, "ivory");
    assert.equal(await invoice.inputValue(), code);
    assert.equal(await qty.inputValue(), "2");
    await button(p, "Close").click();
    await p.getByRole("button", { name: /^Counts/ }).click();
    await button(row, "Approve count").click();
    await note.fill("Stale count verification");
    await submit.click();
    await warning.filter({ hasText: "Stock changed" }).waitFor();
    await check(person, "stale-count");
    assert.equal(await note.inputValue(), "Stale count verification");
    await button(p, "Close").click();
    await button(row, "Reject count").click();
    await note.fill("Recount after purchase");
    await submit.click();
    await p.locator("dialog[open]").waitFor();
    await p.keyboard.press("Escape");
    assert.equal(await note.inputValue(), "Recount after purchase");
    await submit.click();
    await button(p.locator("dialog[open]"), "Reject count").click();
    await row.filter({ hasText: "declined" }).waitFor();
    await button(p, "Inventory").click();
    await open("receive");
    assert.equal(await physical(), base + 2);
    await button(p, "Close").click();
    await button(p, "History").click();
    const entries = p.locator("tbody tr").filter({ hasText: code });
    await entries.first().waitFor();
    assert.equal(await entries.count(), 1);
    assert.equal(
        (await entries.locator("td").nth(4).innerText()).split(" / ")[0],
        String(base + 2),
    );
    assert.deepEqual(
        attempts.map((x) => x.action),
        ["count", "receive", "receive", "approve", "decline"],
    );
    assert.notEqual(attempts[1].token, attempts[2].token);
    console.log(
        "Inventory verified",
        base,
        "to",
        base + 2,
        "with one receipt, blocked duplicate and rejected stale count",
    );
    await check(person, "stock-history");
}
// Run only on a fresh, temporary installation with test mail and private storage.
async function activate(person) {
    const { p } = person;
    const field = (key) => p.locator("#field-" + key);
    const heading = (i) =>
        p
            .locator(".page-head .eyebrow")
            .filter({ hasText: "Step " + i + " of 9" });
    const save = button(p, "Save and continue");
    const current = Number(
        (await p.locator(".page-head .eyebrow").textContent()).match(
            /Step (\d+)/,
        )[1],
    );
    const name = "Local Studio";
    for (let i = current; i <= 9; i++) {
        await heading(i).waitFor();
        await check(person, "step-" + i);
        if (i === 1) {
            await field("current_password").fill(
                process.env.BUTIK_OWNER_PASSWORD,
            );
            await field("password").fill(process.env.BUTIK_SETUP_NEW_PASSWORD);
            await field("password_confirmation").fill(
                process.env.BUTIK_SETUP_NEW_PASSWORD,
            );
        }
        if (i === 2) {
            await field("name").fill(name);
            await save.click();
            await p.locator("#error-phone").waitFor();
            await theme(person, "royal");
            assert.equal(await field("name").inputValue(), name);
            assert(await p.locator("#error-phone").isVisible());
            assert.equal(
                await field("phone").getAttribute("aria-invalid"),
                "true",
            );
            assert.equal(
                await field("phone").getAttribute("aria-describedby"),
                "error-phone",
            );
            assert.equal(
                await p
                    .locator(".business-editor input:focus[aria-invalid=true]")
                    .count(),
                1,
            );
            await field("phone").fill("+442079460000");
            await field("email").fill("info@studio.test");
        }
        if (i === 3) {
            for (const [country, code, zone, unit] of [
                ["Ethiopia", "ETB", "Africa/Addis_Ababa", "cm"],
                ["United Arab Emirates", "AED", "Asia/Dubai", "cm"],
                ["United Kingdom", "GBP", "Europe/London", "in"],
            ]) {
                await button(p, country + " · " + code).click();
                assert.equal(await field("currency").inputValue(), code);
                assert.equal(await field("timezone").inputValue(), zone);
                assert.equal(await field("units").inputValue(), unit);
            }
            console.log("Verified Ethiopia, UAE and UK presets");
        }
        if (i === 4) {
            await field("branch_name").fill("London");
            await field("branch_address").fill("12 Sample Street");
            await field("branch_phone").fill("+442079460000");
        }
        if (i === 5) {
            await p.locator('select[name="method"]').selectOption("bank");
            await field("holder").fill(name);
            await field("provider").fill("Test provider");
            await field("account").fill("DEMO");
        }
        if (i === 6) await field("deposit_percent").fill("30");
        if (i === 7) {
            await field("default_suit").selectOption("blue");
            await button(p, "Ivory studio").click();
            assert.equal(
                await p
                    .locator(".preview-surface")
                    .getAttribute("data-suit-theme"),
                "ivory",
            );
            assert.equal(
                await p.locator("html").getAttribute("data-suit-theme"),
                "midnight",
            );
        }
        if (i === 9) {
            await p
                .locator(".change-list")
                .filter({ hasText: "GB · GBP · Europe/London" })
                .waitFor();
            await p.locator('input[name="ready"]').check();
            await button(p, "Activate storefront").click();
            await p.waitForURL("**/desk/settings");
            assert.equal(await field("name").inputValue(), name);
            const response = await p.request.get("/desk/setup");
            assert.equal(response.status(), 404);
            console.log(
                "Activated local fixture and confirmed setup is closed",
            );
        } else await save.click();
    }
}
try {
    for (const role of roles) {
        let person;
        try {
            person = await login(role);
            if (role === "setup") await activate(person);
            else if (role === "empty") await emptyStore(person);
            else await rolesCheck(person);
            if (role === "owner") {
                const demo = process.env.BUTIK_WRITE_DEMO;
                if (!["stock", "brand"].includes(demo)) await forms(person);
                if (["yes", "brand"].includes(demo)) {
                    await goto(person.p, "/desk/settings");
                    await branding(person);
                }
                if (["yes", "stock"].includes(demo)) await stock(person);
            }
        } catch (e) {
            issues.push([role, person?.p.url() ?? "/staff/login", e.message]);
            console.error(role, e);
        } finally {
            await person?.context.close();
        }
    }
    assert.deepEqual(issues, []);
} finally {
    await writeFile(
        out + "/desk-results.json",
        JSON.stringify(
            {
                browser: browser.version(),
                reducedMotion: "reduce",
                cases,
                issues,
            },
            null,
            2,
        ),
    );
    await browser.close();
}
