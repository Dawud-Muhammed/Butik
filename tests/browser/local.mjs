import { chromium } from "playwright-core";
import { existsSync, readdirSync } from "node:fs";
import { homedir } from "node:os";

export function launchBrowser() {
    const cache = homedir() + "/.cache/ms-playwright";
    const cached = existsSync(cache)
        ? readdirSync(cache)
              .filter((s) => /^chromium-\d+$/.test(s))
              .sort()
              .reverse()
              .map((d) => cache + "/" + d + "/chrome-linux64/chrome")
        : [];
    const binary =
        process.env.CHROME_BIN ||
        [
            chromium.executablePath(),
            "/usr/bin/chromium",
            "/usr/bin/google-chrome",
            ...cached,
        ].find((p) => existsSync(p));
    return chromium.launch({
        executablePath: binary,
        args:
            process.env.CHROME_UNSANDBOXED === "yes"
                ? ["--no-sandbox", "--disable-dev-shm-usage", "--no-zygote"]
                : [],
    });
}
