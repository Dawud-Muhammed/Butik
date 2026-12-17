// Synthetic local installations only. Each scenario writes anonymous JSON lines and compressed Chromium traces.
import assert from "node:assert/strict";
import os from "node:os";
import {
    mkdirSync,
    writeFileSync,
    appendFileSync,
    readFileSync,
} from "node:fs";
import { join } from "node:path";
import { gzipSync } from "node:zlib";
import { launchBrowser } from "./local.mjs";

const [run, mode, device, folder] = process.argv.slice(2);
assert(
    ["baseline", "normal", "light", "auto"].includes(mode) &&
        ["desktop", "phone"].includes(device) &&
        folder,
    "Use node tests/browser/performance.mjs <scenario> <mode> <device> <evidence-directory>",
);
const baseline = mode === "baseline",
    touch = device === "phone";
const port = Number(process.env.BUTIK_PORT || (baseline ? 8111 : 8112));
const host = "http://127.0.0.1:" + port;
const root = process.env.BUTIK_PERF_ROOT;
assert(root, "Set BUTIK_PERF_ROOT to the isolated Laravel installation root.");
const env = readFileSync(join(root, ".env"), "utf8").split(/\r?\n/);
for (const line of [
    "APP_DEBUG=false",
    "MAIL_MAILER=array",
    "BUTIK_DEMO=true",
    "APP_URL=" + host,
])
    assert(env.includes(line), line + " required on the local fixture");
assert(
    env.some((s) => /^DB_DATABASE=butik_test[_0-9]*$/.test(s)),
    "Requires a dedicated synthetic database",
);
const count = Number(process.env.BUTIK_PASSES || 3);
const themes = { black: "midnight", blue: "royal", white: "ivory" };
const suits = Object.keys(themes);
const settings = {
    viewport: touch
        ? { width: 390, height: 844 }
        : { width: 1440, height: 900 },
    isMobile: touch,
    hasTouch: touch,
    deviceScaleFactor: 1,
    baseURL: host,
};
const net = touch
    ? {
          offline: false,
          latency: 150,
          downloadThroughput: 500000,
          uploadThroughput: 125000,
      }
    : null;
mkdirSync(folder, { recursive: true, mode: 0o700 });
const name = [mode, device, run].join("-");
const file = join(folder, name + ".jsonl");
const emit = (row) =>
    appendFileSync(file, JSON.stringify({ mode, device, run, ...row }) + "\n");
const browser = await launchBrowser();
const browserCDP = await browser.newBrowserCDPSession();
const { gpu } = await browserCDP.send("SystemInfo.getInfo");
await browserCDP.detach();
emit({
    type: "host",
    time: new Date(),
    os: [os.type(), os.release(), os.arch()],
    cpu: os.cpus()[0]?.model,
    cpuFactor: touch ? 4 : 1,
    load: os.loadavg(),
    browser: browser.version(),
    renderer: gpu.auxAttributes?.glRenderer,
    gpuStatus: gpu.featureStatus?.gpu_compositing,
    settings,
    net,
    passes: count,
});
const profile = async () => {
    const page = await browser.newPage(settings);
    page.setDefaultTimeout(30000);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send("Performance.enable");
    if (touch) {
        await cdp.send("Emulation.setCPUThrottlingRate", { rate: 4 });
        await cdp.send("Network.enable");
        await cdp.send("Network.emulateNetworkConditions", net);
    }
    await page.addInitScript((mode) => {
        if (mode === "normal" || mode === "light")
            sessionStorage.setItem("butik.effects", mode);
        const perf = (window.perf = { lcp: null, cls: 0, tasks: [] });
        for (const type of [
            "largest-contentful-paint",
            "layout-shift",
            "longtask",
        ]) {
            new PerformanceObserver((entries) => {
                for (const e of entries.getEntries()) {
                    if (type === "largest-contentful-paint")
                        perf.lcp = e.startTime;
                    if (type === "layout-shift" && !e.hadRecentInput)
                        perf.cls += e.value;
                    if (type === "longtask")
                        perf.tasks.push([e.startTime, e.duration]);
                }
            }).observe({ type, buffered: true });
        }
    }, mode);
    page.on("pageerror", (e) =>
        emit({
            type: "error",
            message: e.message.slice(0, 120),
            path: new URL(page.url()).pathname,
        }),
    );
    page.on("response", (r) => {
        if (r.status() >= 400)
            emit({
                type: "responseError",
                status: r.status(),
                path: new URL(r.url()).pathname,
            });
    });
    return { page, cdp };
};
async function visit(page, path) {
    const response = await page.goto(path, { waitUntil: "domcontentloaded" });
    assert(response.ok(), path + " " + response.status());
    await page.waitForSelector(
        path === "/" ? ".showroom [data-slot=suit-black]" : "#app > *",
    );
    assert.equal(new URL(page.url()).pathname, path);
}
async function login(page, owner = true) {
    await visit(page, owner ? "/staff/login" : "/login");
    await page
        .locator("input[type=email]")
        .fill((owner ? "owner" : "customer") + "@butik.test");
    await page
        .locator("input[type=password]")
        .fill(process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26");
    await page.locator("form button.btn").first().click();
    await page.waitForURL(owner ? "**/desk" : "**/account");
}
async function stable(page) {
    await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all(
            [...document.images]
                .filter((i) => i.loading !== "lazy")
                .map((i) => i.decode().catch(() => {})),
        );
        await new Promise((resolve) =>
            requestAnimationFrame(() => requestAnimationFrame(resolve)),
        );
    });
}
async function startTrace(cdp, { film = false, scroll = false } = {}) {
    const types = [
        "devtools.timeline",
        "blink.user_timing",
        "disabled-by-default-devtools.timeline.frame",
    ];
    if (scroll) types.push("input", "latencyInfo", "benchmark");
    if (film) types.push("disabled-by-default-devtools.screenshot");
    await cdp.send("Tracing.start", {
        categories: "-*," + types.join(","),
        transferMode: "ReturnAsStream",
    });
}
async function endTrace(cdp, key) {
    const completed = new Promise((r) =>
        cdp.once("Tracing.tracingComplete", r),
    );
    await cdp.send("Tracing.end");
    const { stream, dataLossOccurred } = await completed;
    let raw = "";
    for (;;) {
        const { data, eof } = await cdp.send("IO.read", {
            handle: stream,
            size: 2 ** 22,
        });
        raw += data;
        if (eof) break;
    }
    await cdp.send("IO.close", { handle: stream });
    // Keep only rendering, anonymous timing and input records. No HTTP messages, cookies or data snapshot.
    const { traceEvents } = JSON.parse(raw);
    const events = traceEvents.filter((e) =>
        /^((thread|process)_name|EventTiming|EventDispatch|EventLatency|FrameSequenceTrackerV3|Frame|FramePresented|Display::FrameDisplayed|Paint|PrePaint|DrawFrame|BeginFrame|DroppedFrame|AnimationFrame.*|RasterTask|RunTask|Layout|UpdateLayoutTree|Screenshot|Perf:.*)$/.test(
            e.name,
        ),
    );
    const trace = name + "-" + key + ".json.gz";
    writeFileSync(
        join(folder, trace),
        gzipSync(JSON.stringify({ traceEvents: events }), { level: 2 }),
    );
    assert(!dataLossOccurred, "Chrome trace buffer dropped data");
    return { events, trace };
}
async function choose(page, suit) {
    await visit(page, "/");
    const selected = page.locator("[data-slot=suit-" + suit + "]");
    if ((await selected.getAttribute("aria-pressed")) !== "true") {
        if (touch) await selected.tap();
        else await selected.click();
    }
    await page.locator(".showroom .man").waitFor();
    await stable(page);
    if (!baseline)
        assert.equal(
            await page.locator("html").getAttribute("data-suit-theme"),
            themes[suit],
        );
}
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function scrollPage(page, cdp, route, pass, suit) {
    await visit(page, route);
    if (route.includes("/tailoring/")) {
        const tab = page
            .locator("summary")
            .filter({ hasText: "Measurements" })
            .first();
        if (!(await tab.evaluate((e) => e.parentElement.open)))
            await tab.click();
        const version = page
            .locator("summary")
            .filter({ hasText: "Add a measurement version" })
            .first();
        if (!(await version.evaluate((e) => e.parentElement.open)))
            await version.click();
        await page.locator('input[name^="dim-"]').first().waitFor();
    }
    await page.evaluate(() => scrollTo(0, 0));
    await stable(page);
    const distance = await page.evaluate(
        () => document.documentElement.scrollHeight - innerHeight,
    );
    const actual = await page.evaluate(() => ({
        ...document.documentElement.dataset,
    }));
    console.log("Scroll", pass, route, suit, distance);
    if (distance < 100) {
        emit({
            type: "skipped",
            route,
            pass,
            suit,
            distance,
            reason: "No scrollable page",
        });
        return;
    }
    await page.waitForTimeout(350);
    const x = Math.round(settings.viewport.width * 0.67),
        y = Math.round(settings.viewport.height * 0.63);
    for (const phase of process.env.BUTIK_SCROLL === "first"
        ? ["first"]
        : ["first", "repeat"]) {
        await startTrace(cdp, {
            film: pass === 1 && route === "/collection",
            scroll: true,
        });
        await page.evaluate(() => {
            window.steps = [];
            window.yChange = (event) =>
                window.steps.push([
                    performance.now(),
                    scrollY,
                    event.target instanceof Element
                        ? event.target.scrollTop
                        : 0,
                ]);
            addEventListener("scroll", window.yChange, true);
            performance.mark("Perf:start");
        });
        const start = performance.now();
        let sent = 0;
        const step = Math.max(
            3,
            Math.ceil(Math.min(distance * 0.95, 2200) / 100),
        );
        if (!touch) {
            const inFlight = new Set();
            while (performance.now() - start < 10000) {
                const phase = (performance.now() - start) % 5000;
                const deltaY = (phase < 2500 ? 1 : -1) * step;
                if (inFlight.size < 3) {
                    const request = cdp.send("Input.dispatchMouseEvent", {
                        type: "mouseWheel",
                        x,
                        y,
                        deltaY,
                        deltaX: 0,
                    });
                    inFlight.add(request);
                    request.then(() => inFlight.delete(request));
                    sent++;
                }
                await sleep(16);
            }
            await Promise.all(inFlight);
        } else {
            while (performance.now() - start < 10000) {
                const reverse = (performance.now() - start) % 5000 > 2500;
                const y0 = reverse ? 200 : 650;
                const send = (type, dy = 0) =>
                    cdp.send("Input.dispatchTouchEvent", {
                        type,
                        touchPoints:
                            type === "touchEnd"
                                ? []
                                : [{ x, y: y0 + (reverse ? dy : -dy) }],
                    });
                await send("touchStart");
                for (
                    let j = 1;
                    j <= 35 && performance.now() - start < 10000;
                    j++
                ) {
                    await send("touchMove", j * 12);
                    await sleep(10);
                    sent++;
                }
                await send("touchEnd");
            }
        }
        const steps = await page.evaluate(() => {
            performance.mark("Perf:stop");
            removeEventListener("scroll", window.yChange, true);
            return window.steps;
        });
        await page.waitForTimeout(350);
        const { trace, events } = await endTrace(
            cdp,
            pass + "-" + route.replaceAll("/", "_") + "-" + phase,
        );
        const mark = (key) => events.find((e) => e.name === "Perf:" + key);
        const a = mark("start"),
            b = mark("stop");
        const during = events.filter((e) => e.ts >= a.ts && e.ts <= b.ts);
        const n = (name) =>
            during.filter(
                (e) =>
                    e.name === name &&
                    (name === "Screenshot" || e.pid === a.pid),
            ).length;
        const tracks = events
            .filter((e) => e.name === "FrameSequenceTrackerV3" && e.ph === "b")
            .map((e) => ({ name: e.args.name, ...e.args.args?.data }));
        const inputs = events
            .filter((e) => e.name === "EventLatency" && e.ph === "b")
            .map((e) => e.args.event_latency);
        emit({
            type: "scroll",
            route,
            pass,
            suit,
            actual,
            phase,
            trace,
            distance,
            sent,
            duration: (b.ts - a.ts) / 1000,
            begin: n("BeginFrame"),
            draw: n("DrawFrame"),
            dropped: n("DroppedFrame"),
            frames: steps.length,
            maxY: Math.max(0, ...steps.map((e) => e[1])),
            nestedMax: Math.max(0, ...steps.map((e) => e[2])),
            vsync: inputs[0]?.vsync_interval_ms,
            tracks,
            screenshots: n("Screenshot"),
            steps,
        });
        await page.evaluate(() => scrollTo(0, 0));
        await page.waitForTimeout(400);
    }
}
async function scroll() {
    const { page, cdp } = await profile();
    try {
        await login(page);
        for (let pass = 1; pass <= count; pass++) {
            const suit = suits[(pass - 1) % 3];
            await choose(page, suit);
            for (const route of [
                "/collection",
                "/desk/stock",
                "/desk/tailoring/2",
            ]) {
                await scrollPage(page, cdp, route, pass, suit);
            }
        }
    } finally {
        await page.context().close();
    }
}
const samples = Number(process.env.BUTIK_SAMPLES || 10);
async function arm(page) {
    await page.evaluate(() => {
        if (window.perf.active) return;
        window.perf.active = true;
        window.perf.events = [];
        for (const type of [
            "pointerover",
            "pointerout",
            "pointerdown",
            "pointerup",
            "click",
            "keydown",
        ]) {
            addEventListener(
                type,
                (event) => {
                    if (!event.isTrusted) return;
                    const stamp = event.timeStamp;
                    const index = window.perf.events.push({ type, stamp }) - 1;
                    if (!["click", "keydown"].includes(type)) return;
                    const entry = window.perf.events[index];
                    const b = event.target.closest("button");
                    const image = b?.dataset.slot;
                    entry.action = image;
                    requestAnimationFrame(() => {
                        entry.press = b?.getAttribute("aria-pressed");
                        entry.theme =
                            document.documentElement.dataset.suitTheme;
                        entry.applied =
                            document.documentElement.dataset.effects;
                        entry.busy = !!(
                            b?.disabled ||
                            document.querySelector('[aria-busy="true"]')
                        );
                        entry.open = !!document.querySelector("dialog[open]");
                        entry.text =
                            event.target.type === "search"
                                ? event.target.value
                                : undefined;
                        entry.beforePaint = performance.now();
                        if (image) {
                            const suit = document
                                .querySelector(
                                    '[data-slot^="suit-"][aria-pressed="true"]',
                                )
                                .dataset.slot.slice(5);
                            const shoe = document
                                .querySelector(
                                    '[data-slot^="shoe-"][aria-pressed="true"]',
                                )
                                .dataset.slot.slice(5);
                            const expected = suit + "-" + shoe;
                            const capture = () => {
                                const el =
                                    document.querySelector(".showroom .man");
                                if (
                                    el?.complete &&
                                    el.style.visibility !== "hidden" &&
                                    el.naturalWidth &&
                                    (el.currentSrc || el.src).includes(expected)
                                ) {
                                    entry.ready = performance.now();
                                    el.decode()
                                        .then(() => {
                                            entry.decoded = performance.now();
                                            requestAnimationFrame(() => {
                                                entry.frame = performance.now();
                                            });
                                        })
                                        .catch(() => {});
                                } else if (performance.now() - stamp < 5000)
                                    requestAnimationFrame(capture);
                            };
                            capture();
                        }
                        requestAnimationFrame(() => {
                            entry.frameEstimate = performance.now();
                        });
                    });
                },
                true,
            );
        }
    });
}
async function point(page, selector, index = 0) {
    return page.evaluate(
        ({ selector, index }) => {
            const targets = [...document.querySelectorAll(selector)].filter(
                (e) => e.offsetWidth && e.offsetHeight,
            );
            const target = targets[index];
            if (!target) throw Error("Missing " + selector + " #" + index);
            let box = target.getBoundingClientRect();
            if (box.top < 0 || box.bottom > innerHeight) {
                target.scrollIntoView({ block: "center", behavior: "instant" });
                box = target.getBoundingClientRect();
            }
            const x = box.x + box.width / 2,
                y = box.y + box.height / 2;
            if (!target.contains(document.elementFromPoint(x, y)))
                throw Error("Target covered " + selector);
            return { x, y, pressed: target.getAttribute("aria-pressed") };
        },
        { selector, index },
    );
}
async function activate(page, where) {
    if (touch) await page.touchscreen.tap(where.x, where.y);
    else await page.mouse.click(where.x, where.y);
}
async function last(page, check = "") {
    return page.evaluate(async (check) => {
        const list = window.perf.events;
        const event = list.findLast((e) =>
            ["click", "keydown"].includes(e.type),
        );
        if (!event) throw Error("No trusted activation");
        const limit = performance.now() + 8000;
        await new Promise((resolve, reject) => {
            const poll = () => {
                if (check === "image" ? event.frame : event.frameEstimate)
                    return resolve();
                if (performance.now() > limit)
                    return reject(
                        Error("No feedback for " + JSON.stringify(event)),
                    );
                requestAnimationFrame(poll);
            };
            poll();
        });
        return {
            ...event,
            pointer: list.findLast((e) => e.type === "pointerdown")?.stamp,
            release: list.findLast((e) => e.type === "pointerup")?.stamp,
        };
    }, check);
}
async function measured(page, cdp, pass, route, key, callback) {
    const actions = [];
    await arm(page);
    await page.evaluate(() => {
        window.perf.tasks = [];
        window.perf.events = [];
        performance.clearResourceTimings();
    });
    await startTrace(cdp);
    const record = async (suit, action, check = "") => {
        const input = await last(page, check);
        if (!baseline && input.theme !== themes[suit])
            throw Error("Theme did not commit " + JSON.stringify(input));
        if (action === "size" || check === "image")
            assert.equal(input.press, "true");
        if (action === "guide open" || action === "guide close")
            assert.equal(input.open, action === "guide open");
        if (action === "type" || action === "delete")
            assert.equal(input.text, action === "type" ? "z" : "");
        assert(
            !actions.find((a) => a.input.stamp === input.stamp),
            "Duplicate event",
        );
        actions.push({ suit, action, input });
    };
    await callback(record);
    await page.waitForTimeout(400);
    const tasks = await page.evaluate(() => window.perf.tasks);
    const resources = await resourcesFor(page);
    const { events, trace } = await endTrace(cdp, pass + "-" + key);
    const eventData = events
        .filter((e) => e.name === "EventTiming" && e.ph === "b")
        .map((e) => e.args.data);
    const byStamp = (type, stamp) =>
        eventData.find(
            (e) => e.type === type && Math.abs(e.timeStamp - stamp) < 0.55,
        );
    emit({ type: "window", pass, route, trace, tasks, resources });
    for (const { suit, action, input } of actions) {
        const timing = byStamp(input.type, input.stamp);
        const down =
            input.type === "click"
                ? byStamp("pointerdown", input.pointer)
                : undefined;
        const latency = timing?.duration;
        const first = down?.duration;
        const next =
            actions.find((a) => a.input.stamp > input.stamp)?.input.stamp ||
            Infinity;
        emit({
            type: "action",
            pass,
            route,
            suit,
            action,
            trace,
            input,
            latency,
            first,
            work: timing ? timing.processingEnd - timing.processingStart : null,
            ready: input.frame ? input.frame - input.stamp : undefined,
            long: tasks
                .filter(([t]) => t >= input.stamp && t < next)
                .map((e) => e[1]),
        });
    }
    console.log(
        mode,
        device,
        pass,
        key,
        actions.length,
        "events",
        eventData.length,
    );
}
async function local() {
    const { page, cdp } = await profile();
    try {
        await visit(page, "/");
        await stable(page);
        await arm(page);
        const shoes = ["gold", "white", "black"];
        const change = async (key, v) => {
            const target = await point(
                page,
                '[data-slot="' + key + "-" + v + '"]',
            );
            if (target.pressed === "true") return false;
            await activate(page, target);
            return true;
        };
        // Visit all nine outfits before timing the warm repeats.
        for (const suit of suits) {
            if (await change("suit", suit)) await last(page, "image");
            for (const shoe of shoes)
                if (await change("shoe", shoe)) await last(page, "image");
        }
        if (await change("suit", "black")) await last(page, "image");
        let current = 2;

        await page.waitForTimeout(600);
        for (let pass = 1; pass <= count; pass++) {
            await measured(page, cdp, pass, "/", "outfit", async (record) => {
                for (let n = 0; n < samples; n++) {
                    for (const suit of ["blue", "white", "black"]) {
                        assert(await change("suit", suit));
                        await record(suit, "suit", "image");
                        current = touch
                            ? (n + suits.indexOf(suit)) % 3
                            : (current + (n % 2 ? 1 : 2)) % 3;
                        assert(await change("shoe", shoes[current]));
                        await record(suit, "shoe", "image");
                    }
                }
            });
        }
    } finally {
        await page.context().close();
    }
}
async function controls() {
    const { page, cdp } = await profile();
    try {
        for (const suit of suits) {
            await choose(page, suit);
            const prior = await metrics(cdp);
            for (let pass = 1; pass <= count; pass++) {
                await measured(
                    page,
                    cdp,
                    pass,
                    "/",
                    suit + "-controls",
                    async (record) => {
                        const size =
                            ".showroom .fit-picker button:not(:disabled)";
                        for (let n = 0; n < samples; n++) {
                            let target = await point(page, size);
                            if (target.pressed === "true")
                                target = await point(page, size, 1);
                            await activate(page, target);
                            await record(suit, "size");
                        }
                        const guide = await point(page, ".showroom .size-link");
                        for (let n = 0; n < samples; n++) {
                            await activate(page, guide);
                            await record(suit, "guide open");
                            await page.keyboard.press("Escape");
                            await record(suit, "guide close");
                        }
                    },
                );
            }
            await cdp.send("HeapProfiler.collectGarbage");
            emit({
                type: "memory",
                route: "/",
                suit,
                cycles: count * samples,
                before: prior,
                after: await metrics(cdp),
                animations: await page.evaluate(
                    () =>
                        document
                            .getAnimations()
                            .filter((a) => a.playState === "running").length,
                ),
            });
            await page
                .locator('a[href="/collection"]')
                .filter({ hasText: /all pieces/i })
                .first()
                .click();
            await page.waitForURL("**/collection");
            await page.locator(".browse-filters [type=search]").focus();
            for (let pass = 1; pass <= count; pass++) {
                await measured(
                    page,
                    cdp,
                    pass,
                    "/collection",
                    suit + "-search",
                    async (record) => {
                        for (let n = 0; n < samples; n++) {
                            await page.keyboard.press("z");
                            await record(suit, "type");
                            await page.keyboard.press("Backspace");
                            await record(suit, "delete");
                        }
                    },
                );
            }
        }
    } finally {
        await page.context().close();
    }
}
async function metrics(cdp) {
    const { metrics } = await cdp.send("Performance.getMetrics");
    return Object.fromEntries(
        metrics
            .filter((e) =>
                [
                    "Nodes",
                    "JSHeapUsedSize",
                    "JSEventListeners",
                    "TaskDuration",
                    "LayoutDuration",
                    "RecalcStyleDuration",
                    "ScriptDuration",
                ].includes(e.name),
            )
            .map((e) => [e.name, e.value]),
    );
}
async function resourcesFor(page) {
    return page.evaluate(() =>
        [
            ...performance.getEntriesByType("navigation"),
            ...performance.getEntriesByType("resource"),
        ].map((r) => ({
            url: new URL(r.name).pathname,
            type: r.initiatorType,
            start: r.startTime,
            end: r.responseEnd,
            status: r.responseStatus,
            wait: r.responseStart - r.requestStart,
            transfer: r.responseEnd - r.responseStart,
            bytes: r.transferSize,
            body: r.decodedBodySize,
            server: Object.fromEntries(
                (r.serverTiming || []).map((t) => [
                    t.name,
                    t.name === "queries" ? Number(t.description) : t.duration,
                ]),
            ),
        })),
    );
}

async function landing() {
    for (let pass = 1; pass <= count; pass++) {
        const { page, cdp } = await profile();
        try {
            await startTrace(cdp, { film: pass === 1 });
            await visit(page, "/");
            await stable(page);
            await page.waitForTimeout(700);
            const snapshot = async () =>
                page.evaluate(() => ({
                    ...window.perf,
                    theme: document.documentElement.dataset.suitTheme,
                    effects: document.documentElement.dataset.effects,
                    products:
                        document.querySelectorAll(".product-frame").length,
                    model: document
                        .querySelector(".man")
                        ?.currentSrc?.split("/")
                        .pop(),
                    time: performance.now(),
                }));
            const initial = await snapshot(),
                resources = await resourcesFor(page);
            const host = await metrics(cdp);
            const { trace } = await endTrace(cdp, pass + "-cold");
            emit({
                type: "load",
                route: "/",
                pass,
                suit: "black",
                trace,
                initial,
                resources,
                host,
            });
            await arm(page);
            await measured(page, cdp, pass, "/", "fresh", async (record) => {
                for (const suit of ["blue", "white"]) {
                    await activate(
                        page,
                        await point(page, "[data-slot=suit-" + suit + "]"),
                    );
                    await record(suit, "first suit change", "image");
                }
            });
            const warm = await snapshot();
            emit({
                type: "warm",
                route: "/",
                pass,
                initial: warm,
                resources: await resourcesFor(page),
            });
            console.log(
                device,
                pass,
                "cold LCP",
                initial.lcp,
                "CLS",
                initial.cls,
            );
        } finally {
            await page.context().close();
        }
    }
}
async function take(page, cdp, pass, suit, action, button, check) {
    const route = new URL(page.url()).pathname;
    await arm(page);
    await page.evaluate(() => {
        window.perf.events = [];
        window.perf.tasks = [];
        performance.clearResourceTimings();
    });
    const requests = [];
    const observe = (r) => {
        if (["xhr", "fetch", "document"].includes(r.resourceType()))
            requests.push(r);
    };
    page.on("request", observe);
    await startTrace(cdp);
    await button.scrollIntoViewIfNeeded();
    if (touch) await button.tap();
    else await button.click();
    await check();
    const finish = await page.evaluate(async () => {
        await new Promise((r) =>
            requestAnimationFrame(() => requestAnimationFrame(r)),
        );
        const evt = window.perf.events?.find((e) => e.type === "click");
        return {
            time: performance.now(),
            origin: performance.timeOrigin,
            evt,
            theme: document.documentElement.dataset.suitTheme,
            effects: document.documentElement.dataset.effects,
        };
    });
    page.off("request", observe);
    const calls = await Promise.all(
        requests.map(async (r) => {
            const response = await r.response();
            if (response) await response.finished();
            const timing = r.timing();
            const size = await r.sizes().catch(() => null);
            return {
                path: new URL(r.url()).pathname,
                method: r.method(),
                status: response?.status(),
                timing,
                server: response?.headers()["server-timing"],
                bytes: size?.responseBodySize,
            };
        }),
    );
    await page.waitForTimeout(220);
    const { events, trace } = await endTrace(
        cdp,
        pass + "-" + action.replaceAll(" ", "-"),
    );
    const e = events.find(
        (e) =>
            e.name === "EventTiming" &&
            e.ph === "b" &&
            e.args.data?.type === "click",
    )?.args?.data;
    const stamp = finish.evt?.stamp;
    const start = stamp && finish.origin + stamp;
    const completion = start ? finish.time - stamp : null;
    const lastEnd = Math.max(
        ...calls.map((c) => c.timing.startTime + c.timing.responseEnd),
    );
    const after =
        start && calls.length ? finish.origin + finish.time - lastEnd : null;
    const dispatch =
        start && calls.length ? calls[0].timing.startTime - start : null;
    const pending = finish.evt?.busy;
    emit({
        type: "journey",
        pass,
        suit,
        route,
        action,
        trace,
        pending,
        finish,
        latency: e?.duration,
        completion,
        calls,
        dispatch,
        after,
    });
    if (!baseline) assert.equal(finish.theme, themes[suit]);
    console.log(
        pass,
        suit,
        action,
        completion?.toFixed(1),
        "ms",
        calls.map((c) => c.status),
    );
}
const button = (page, text) =>
    page.getByRole("button", { name: text, exact: true }).first();
async function customer(page, cdp, pass, suit) {
    const tap = (...args) => take(page, cdp, pass, suit, ...args);
    await choose(page, suit);
    const shoe = { black: "gold", blue: "white", white: "black" }[suit];
    if (shoe !== "gold") {
        await activate(
            page,
            await point(page, "[data-slot=shoe-" + shoe + "]"),
        );
        await page.locator(".showroom .man").waitFor();
    }
    await tap("add pair", page.locator(".showroom .gold-btn").first(), () =>
        page.locator(".bag-item").nth(1).waitFor(),
    );
    await tap(
        "checkout to login",
        page.locator('a[href^="/checkout"]').first(),
        () => page.locator("input[type=email]").waitFor(),
    );
    await page.locator("input[type=email]").fill("customer@butik.test");
    await page
        .locator("input[type=password]")
        .fill(process.env.BUTIK_DEMO_PASSWORD || "ButikDemo!26");
    await tap("sign in", page.locator("form button.btn").first(), () =>
        button(page, "Request order").waitFor(),
    );
}
async function business() {
    assert.equal(
        process.env.BUTIK_WRITE_DEMO,
        "yes",
        "Business timing consumes synthetic inventory. Set BUTIK_WRITE_DEMO=yes only on the dedicated test copy.",
    );
    const { page: staff, cdp: staffSession } = await profile();
    try {
        await login(staff);
        for (let pass = 1; pass <= count; pass++) {
            const suit = suits[(pass - 1 + (touch ? 1 : 0)) % 3];
            const { page, cdp } = await profile();
            try {
                await choose(staff, suit);
                await customer(page, cdp, pass, suit);
                await take(
                    page,
                    cdp,
                    pass,
                    suit,
                    "request order",
                    button(page, "Request order"),
                    () => page.locator(".commerce-event").first().waitFor(),
                );
                const path = new URL(page.url()).pathname;
                assert.match(path, /^\/orders\/\d+$/);
                const view = () => visit(staff, "/desk" + path);
                const submit = (label, next) =>
                    take(
                        staff,
                        staffSession,
                        pass,
                        suit,
                        label,
                        button(staff, label),
                        next,
                    );
                await view();
                // A busy label can change before the server confirms the action.
                await submit("Accept order", () =>
                    staff
                        .locator('form[data-action^="accept-"]')
                        .or(button(staff, "Accept order"))
                        .first()
                        .waitFor({ state: "hidden" }),
                );
                await visit(page, path);
                await page
                    .locator("input[name=reference]")
                    .fill("TEST-" + Date.now());
                // One local fixture. No screenshots of forms, real receipts or personal data.
                const proof = await page
                    .locator(".shop-nav")
                    .screenshot({ type: "png" });
                await page.locator("input[name=proof]").setInputFiles({
                    name: "sample.png",
                    mimeType: "image/png",
                    buffer: proof,
                });
                await take(
                    page,
                    cdp,
                    pass,
                    suit,
                    "Submit payment proof",
                    button(page, "Submit payment proof"),
                    () =>
                        page
                            .locator("input[name=proof]")
                            .waitFor({ state: "hidden" }),
                );
                await view();
                await staff
                    .locator("form")
                    .filter({ hasText: "Verify transfer" })
                    .locator("[name=verified]")
                    .check();
                await submit("Verify transfer", () =>
                    button(staff, "Start preparing").waitFor(),
                );
                await submit("Start preparing", () =>
                    button(staff, "Ready for collection").waitFor(),
                );
                await submit("Ready for collection", () =>
                    button(staff, "Complete handover").waitFor(),
                );
                await visit(page, path);
                await staff
                    .locator("[name=code]")
                    .fill(
                        await page.locator(".commerce-code strong").innerText(),
                    );
                await staff
                    .locator("[name=collector]")
                    .fill("Local timing test");
                await staff
                    .locator("form")
                    .filter({ hasText: "Complete handover" })
                    .locator("[name=verified]")
                    .check();
                await submit("Complete handover", () =>
                    staff
                        .locator('[name="collector"]')
                        .waitFor({ state: "hidden" }),
                );
                await visit(page, path);
                assert.equal(await page.locator(".commerce-code").count(), 0);
                assert.match(
                    await page.locator("body").innerText(),
                    /completed|collected/i,
                );
                emit({ type: "completed", suit, pass });
            } finally {
                await page.context().close();
            }
        }
    } finally {
        await staff.context().close();
    }
}

async function automatic() {
    assert.equal(mode, "auto");
    for (let pass = 1; pass <= count; pass++) {
        const { page, cdp } = await profile();
        const inspect = () =>
            page.evaluate(() => ({
                effect: document.documentElement.dataset.effects,
                saved: sessionStorage.getItem("butik.effects"),
                theme: document.documentElement.dataset.suitTheme,
                coarse: matchMedia("(pointer: coarse)").matches,
                reduced: matchMedia("(prefers-reduced-motion: reduce)").matches,
            }));
        try {
            await visit(page, "/");
            await stable(page);
            const start = await inspect();
            if (touch) assert.equal(start.effect, "light");
            const states = [];
            await startTrace(cdp);
            // A reproducible, opt-in overload in the test context only. Do not count it as app latency.
            if (!touch)
                await page.evaluate(() =>
                    addEventListener(
                        "click",
                        () => {
                            const until = performance.now() + 125;
                            while (performance.now() < until) {}
                        },
                        true,
                    ),
                );
            for (const suit of ["blue", "white", "black", "blue"]) {
                await activate(
                    page,
                    await point(page, "[data-slot=suit-" + suit + "]"),
                );
                await page.waitForTimeout(250);
                states.push(await inspect());
            }
            await page.waitForTimeout(400);
            const { trace } = await endTrace(cdp, pass + "-auto");
            await visit(page, "/");
            const reload = await inspect();
            emit({
                type: "automatic",
                pass,
                start,
                states,
                reload,
                trace,
                induced: !touch,
            });
            assert.equal(reload.effect, "light");
            assert.equal(reload.theme, "royal");
        } finally {
            await page.context().close();
        }
    }
}

try {
    if (run === "scroll") await scroll();
    else if (run === "automatic") await automatic();
    else if (run === "landing") await landing();
    else if (run === "business") await business();
    else if (run === "local") await local();
    else if (run === "controls") await controls();
    else throw Error("Unknown scenario " + run);
} finally {
    await browser.close();
}
