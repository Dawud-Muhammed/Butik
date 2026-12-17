// Parser-time portion of the suit store. No catalogue, user data or CSS from storage.
(() => {
    const script = document.currentScript;
    const version = script.dataset.media;
    const media = /^[0-9a-f]{16}$/.test(version) ? "?v=" + version : "";
    const context = JSON.parse(script.dataset.appearance);
    const themes = { black: "midnight", white: "ivory", blue: "royal" };
    const canvas = { black: "#070707", white: "#f4ece6", blue: "#020f2c" };
    const valid = (value) =>
        typeof value === "string" && Object.hasOwn(themes, value);
    const key = (c, viewer = c.viewer) =>
        "butik.suit.v1." + c.shop + "." + viewer;
    function read(name) {
        try {
            const item = JSON.parse(localStorage.getItem(name));
            if (
                item?.scope === name &&
                (item.slot === null || valid(item.slot)) &&
                (item.defaultFor === undefined || valid(item.defaultFor)) &&
                Number.isSafeInteger(item.rev) &&
                item.rev > 0 &&
                item.rev <= Date.now() * 1000 + 60000000
            )
                return item;
        } catch {}
    }
    function paint(slot) {
        const root = document.documentElement;
        root.dataset.suitTheme = themes[slot];
        root.style.colorScheme = slot === "white" ? "light" : "dark";
        root.style.backgroundColor = "var(--paper," + canvas[slot] + ")";
        document.querySelector('meta[name="theme-color"]').content =
            canvas[slot];
    }
    function resolve(c, slot) {
        const options = c?.published?.filter(valid);
        const fallback = valid(c?.start) ? c.start : "black";
        const desired = valid(slot) ? slot : fallback;
        if (!options?.length || options.includes(desired)) return desired;
        return [fallback, "black", "white", "blue"].find((x) =>
            options.includes(x),
        );
    }
    // Carry a missing shop default across pages without turning it into an explicit choice.
    function choice(c, pref) {
        if (
            pref?.defaultFor &&
            (pref.defaultFor !== c.start || c.published?.includes(c.start))
        )
            return null;
        return pref?.slot;
    }
    const guest = context?.guest && read(key(context, context.guest));
    const pref =
        guest?.slot && !guest.defaultFor
            ? guest
            : context && read(key(context));
    const slot = resolve(context, choice(context, pref));
    paint(slot);
    window.butikSuit = {
        themes,
        valid,
        key,
        read,
        paint,
        resolve,
        choice,
        context,
        slot,
        media,
    };
    const src = JSON.parse(script.dataset.looks)[slot];
    if (typeof src === "string" && /^\/(showroom|storage)\//.test(src)) {
        const link = document.createElement("link");
        link.rel = "preload";
        link.as = "image";
        link.fetchPriority = "high";
        if (/^\/showroom\/looks\/[a-z]+-[a-z]+\.png$/.test(src)) {
            const base = src.slice(0, -4);
            link.imageSrcset =
                base +
                "-sm.webp" +
                media +
                " 480w, " +
                base +
                ".webp" +
                media +
                " 960w";
            link.imageSizes = "(max-width: 760px) 56vw, 32vw";
            link.href = base + ".webp" + media;
        } else link.href = src;
        document.head.append(link);
    }
})();
