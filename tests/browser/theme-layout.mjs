/** Full-height references and real computed palette samples on an isolated installation. */
import { launchBrowser } from "./local.mjs";
import { mkdir, writeFile } from "node:fs/promises";
import assert from "node:assert/strict";
const port = Number(process.env.BUTIK_PORT);
assert(port, "Specify the isolated demo port");
const out = process.env.BUTIK_SHOTS || "storage/app/private/review/themes";
const baseURL = "http://127.0.0.1:" + port;
await mkdir(out, { recursive: true });
const browser = await launchBrowser(),
    checks = [],
    issues = [];
async function measure(width, height, scale = 1) {
    const landscape = height === 390;
    const p = await browser.newPage({
        baseURL,
        viewport: { width, height },
        deviceScaleFactor: scale,
        hasTouch: width <= 390 || landscape,
        isMobile: width <= 390 || landscape,
    });
    p.on("pageerror", (e) => issues.push([width, e.message]));
    await p.goto("/");
    for (const [theme, slot] of [
        ["royal", "blue"],
        ["ivory", "white"],
        ["midnight", "black"],
    ]) {
        const file =
            theme +
            "-" +
            width +
            (scale === 2 ? "-200pct" : landscape ? "-landscape" : "");
        const option = p.locator("[data-slot=suit-" + slot + "]");
        if (width <= 390 || landscape) await option.tap();
        else await option.click();
        await p.locator(".showroom." + slot + " .man").waitFor();
        await p.mouse.move(0, 0);
        await p.evaluate(async () => {
            window.scrollTo(0, 0);
            document.activeElement?.blur();
            await document.fonts.ready;
            await Promise.all(
                [...document.images]
                    .filter((i) => i.getClientRects().length)
                    .map((i) => {
                        i.loading = "eager";
                        return i.decode();
                    }),
            );
        });
        const metrics = await p.evaluate(() => {
            const rect = (sel) =>
                document.querySelector(sel).getBoundingClientRect();
            const h = rect(".showroom"),
                m = rect(".man"),
                f = rect(".shop-footer");
            const sizes = Object.fromEntries(
                [
                    ".showroom",
                    ".look-copy h1",
                    ".look-copy h1 em",
                    ".home-edit",
                    ".product-frame",
                    ".workbench",
                    ".shop-footer",
                ].map((sel) => [
                    sel,
                    ["top", "height", "width"].map((prop) =>
                        Math.round(rect(sel)[prop]),
                    ),
                ]),
            );
            const el = document.createElement("div"),
                cv = document
                    .createElement("canvas")
                    .getContext("2d", { willReadFrequently: true });
            el.style.cssText =
                "position:fixed;left:0;top:0;pointer-events:none";
            document.body.append(el);
            function luminance(key) {
                el.style.color = "var(--" + key + ")";
                cv.fillStyle = getComputedStyle(el).color;
                cv.fillRect(0, 0, 1, 1);
                const [r, g, b] = Array.from(cv.getImageData(0, 0, 1, 1).data)
                    .map((v) => v / 255)
                    .map((v) =>
                        v <= 0.04045
                            ? v / 12.92
                            : Math.pow((v + 0.055) / 1.055, 2.4),
                    );
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            }
            const ratios = {};
            function contrast(a, b) {
                const [x, y] = [luminance(a), luminance(b)].sort(
                    (x, y) => x - y,
                );
                ratios[a + "/" + b] = +((y + 0.05) / (x + 0.05)).toFixed(2);
            }
            for (const fg of [
                "ink",
                "accent",
                "muted",
                "disabled",
                "edge",
                "ring",
            ])
                for (const bg of ["paper", "surface", "field", "studio"])
                    contrast(fg, bg);
            for (const stop of ["top", "mid", "base"])
                contrast("on-gold", "gold-" + stop);
            for (const status of ["success", "warning", "pending", "danger"])
                contrast(status, status + "-bg");
            el.remove();
            const italic = getComputedStyle(
                document.querySelector(".look-copy h1 em"),
            );
            return {
                sizes,
                ratios,
                theme: document.documentElement.dataset.suitTheme,
                extra: document.documentElement.scrollWidth - innerWidth,
                fullHeight: document.documentElement.scrollHeight,
                preview:
                    m.top >= h.top &&
                    m.bottom <= h.bottom &&
                    m.left >= 0 &&
                    m.right <= innerWidth,
                footer:
                    Math.abs(f.bottom - document.documentElement.scrollHeight) <
                    2,
                italic:
                    italic.fontStyle === "italic" &&
                    document.fonts.check(
                        'italic 400 48px "Bodoni Moda Variable"',
                    ),
                effects: document.documentElement.dataset.effects,
            };
        });
        const low = Object.entries(metrics.ratios).filter(
            ([pair, ratio]) => ratio < (/^(edge|ring)\//.test(pair) ? 3 : 4.5),
        );
        if (
            metrics.theme !== theme ||
            metrics.extra > 1 ||
            !metrics.preview ||
            !metrics.footer ||
            !metrics.italic ||
            low.length
        )
            issues.push([
                file,
                metrics.extra,
                metrics.preview,
                metrics.footer,
                metrics.italic,
                low,
            ]);
        if (width <= 760) {
            // Check the actual scrolling experience first. A full-height viewport
            // then lets Chromium paint all content-visibility:auto regions at once.
            const images = p.locator(
                ".home-edit .product-stage .stage-link img",
            );
            assert.equal(await images.count(), 6);
            for (const img of await images.all()) {
                await img.evaluate((el) =>
                    el.closest(".product-stage").scrollIntoView({
                        block: "center",
                        behavior: "instant",
                    }),
                );
                await p.waitForFunction(
                    (el) => el.checkVisibility({ contentVisibilityAuto: true }),
                    await img.elementHandle(),
                );
                await img.evaluate(async (n) => {
                    await n.decode();
                    await new Promise(requestAnimationFrame);
                    if (
                        !n.checkVisibility({ contentVisibilityAuto: true }) ||
                        !n.naturalWidth
                    )
                        throw new Error(n.alt);
                });
            }
            assert.equal(
                await p.evaluate(() => document.documentElement.scrollHeight),
                metrics.fullHeight,
            );
            await p.evaluate(() => scrollTo(0, 0));
            await p.setViewportSize({ width, height: metrics.fullHeight });
            await p.waitForFunction(() =>
                [
                    ...document.querySelectorAll(".home-edit .stage-link img"),
                ].every((n) =>
                    n.checkVisibility({ contentVisibilityAuto: true }),
                ),
            );
        }
        const ext = [390, 894, 1440].includes(width) ? "png" : "jpg";
        await p.screenshot({
            path: out + "/" + file + "." + ext,
            fullPage: true,
            animations: "disabled",
            ...(ext === "jpg" ? { quality: 82 } : {}),
        });
        if (width <= 760) await p.setViewportSize({ width, height });
        if (width === 894 || width === 390) {
            await p.evaluate(() =>
                scrollTo(
                    0,
                    document.querySelector(".showroom").offsetHeight -
                        innerHeight * 0.38,
                ),
            );
            await p.screenshot({
                path: out + "/" + file + "-seam.jpg",
                quality: 86,
            });
        }
        checks.push({
            file: file + "." + ext,
            width,
            height,
            scale,
            ...metrics,
        });
        console.log(file, metrics.fullHeight, issues.length);
    }
    await p.close();
}
try {
    for (const size of [
        [894, 900],
        [390, 844],
        [1440, 900],
        [320, 740],
        [360, 800],
        [768, 1024],
        [844, 390],
        [1024, 768],
        [720, 450, 2],
    ])
        await measure(...size);
    console.log(issues);
    assert.deepEqual(issues, []);
} finally {
    await writeFile(
        out + "/layouts.json",
        JSON.stringify({ checks, issues }, null, 2),
    );
    await browser.close();
}
