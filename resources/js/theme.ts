import { useSyncExternalStore, type CSSProperties } from "react";

export type SuitSlot = "black" | "white" | "blue";
type Scope = {
    shop: string;
    viewer: string;
    guest: string | null;
    start: SuitSlot;
    issued: number;
    published?: SuitSlot[];
};
type Preference = {
    scope: string;
    rev: number;
    defaultFor?: SuitSlot;
    slot: SuitSlot | null;
};
declare global {
    interface Window {
        butikSuit: {
            themes: { black: "midnight"; white: "ivory"; blue: "royal" };
            valid: (value: unknown) => value is SuitSlot;
            read: (key: string) => Preference | undefined;
            key: (context: Scope, viewer?: string) => string;
            context: Scope;
            slot: SuitSlot;
            media: string;
            choice: (
                context: Scope,
                pref?: Preference,
            ) => SuitSlot | null | undefined;
            resolve: (context: Scope, slot?: SuitSlot | null) => SuitSlot;
            paint: (slot: SuitSlot) => void;
        };
    }
}
const boot = window.butikSuit;
export const suitThemes = boot.themes;
export type ThemeKey = (typeof suitThemes)[SuitSlot];
export function asSuitSlot(value: unknown) {
    return boot.valid(value) ? value : undefined;
}
let context = boot.context;
let preference: Preference | undefined;
let slot = boot.slot;
let remote = false;
const listeners = new Set<() => void>();
function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}
export function useSuitSlot() {
    return useSyncExternalStore(subscribe, () => slot);
}
export function useOutfitConfirmation() {
    return useSyncExternalStore(subscribe, () => remote);
}
function apply(next: SuitSlot, confirm = false) {
    if (next === slot && remote === confirm) return;
    if (next !== slot) boot.paint(next);
    slot = next;
    remote = confirm;
    listeners.forEach((fn) => fn());
}
function commit(choice: SuitSlot | null, defaultFor?: SuitSlot) {
    const scope = boot.key(context);
    const rev = Math.max(
        Date.now() * 1000,
        (preference?.rev ?? 0) + 1,
        (boot.read(scope)?.rev ?? 0) + 1,
    );
    preference = { scope, slot: choice, rev, defaultFor };
    apply(boot.resolve(context, choice));
    try {
        localStorage.setItem(scope, JSON.stringify(preference));
    } catch {}
}
export function selectSuit(choice: SuitSlot) {
    if (
        boot.valid(choice) &&
        (preference?.slot !== choice || preference.defaultFor || remote)
    )
        commit(choice);
}
export function restoreSuit() {
    commit(null);
}

// Apply fresh server scopes only. Inertia history entries contain old snapshots.
export function reconcileAppearance(
    next: Scope,
    products?: { category: string; showroom: string }[],
) {
    if (!next || next.issued < context.issued) return;
    const scope = boot.key(next);
    const same = scope === boot.key(context);
    const transfer = next.guest && boot.key(next, next.guest);
    const guest = transfer
        ? preference?.scope === transfer
            ? preference
            : boot.read(transfer)
        : undefined;
    const published =
        products
            ?.filter((p) => p.category === "suit")
            .map((p) => p.showroom)
            .filter(boot.valid) ?? next.published;
    context = { ...next, published };
    if (!same || !preference) preference = boot.read(scope);
    if (transfer && guest?.slot && !guest.defaultFor) {
        commit(guest.slot);
        try {
            localStorage.removeItem(transfer);
        } catch {}
    }
    const desired = boot.choice(context, preference);
    const choice = boot.resolve(context, desired);
    if (preference?.defaultFor && !desired && choice === context.start)
        commit(null);
    else if (choice !== (desired ?? context.start))
        commit(
            choice,
            !desired || preference?.defaultFor ? context.start : undefined,
        );
    else apply(choice, same && remote && !!products);
}
reconcileAppearance(boot.context);
function restore() {
    const value = boot.read(boot.key(context));
    if (!value || value.rev <= (preference?.rev ?? 0)) return;
    preference = value;
    const next = boot.resolve(context, boot.choice(context, value));
    apply(
        next,
        remote || (slot !== next && !!document.querySelector(".showroom")),
    );
}
window.addEventListener("storage", (event) => {
    if (
        event.key === boot.key(context) &&
        event.storageArea === window.localStorage
    )
        restore();
});
window.addEventListener("pageshow", restore);

export function brandStyle(brand: Record<string, any>): CSSProperties {
    const custom = (name: string, standard: string) => {
        const color = brand[name];
        return typeof color === "string" &&
            /^#[0-9a-f]{6}$/i.test(color) &&
            color.toLowerCase() !== standard
            ? color
            : "initial";
    };
    return {
        "--brand-gold": custom("accent", "#e4ba77"),
        "--brand-dark": custom("ink", "#100f0e"),
        "--brand-light": custom("paper", "#fff9ee"),
        "--card-radius":
            Math.max(0, Math.min(36, Number(brand.card_radius ?? 14))) + "px",
    } as CSSProperties;
}

// Cap the observer lifetime and cost. A slow session stays on static surfaces.
function effects() {
    const root = document.documentElement;
    let forced: string | null = null;
    try {
        forced = sessionStorage.getItem("butik.effects");
    } catch {}
    const connection = (
        navigator as Navigator & {
            connection?: { saveData?: boolean; effectiveType?: string };
        }
    ).connection;
    const constrained =
        connection?.saveData || /2g/.test(connection?.effectiveType || "");
    const quiet = matchMedia(
        "(prefers-reduced-motion: reduce), (forced-colors: active), (pointer:coarse)",
    ).matches;
    root.dataset.effects =
        forced === "light" || (forced !== "normal" && (constrained || quiet))
            ? "light"
            : "normal";
    if (
        forced ||
        root.dataset.effects === "light" ||
        !window.PerformanceObserver?.supportedEntryTypes.includes("event")
    )
        return;
    const seen = new Set<number>();
    let slow = 0;
    const observer = new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
            const id = (entry as PerformanceEntry & { interactionId?: number })
                .interactionId;
            if (!id || seen.has(id)) continue;
            seen.add(id);
            if (entry.duration > 100 && ++slow >= 3) {
                root.dataset.effects = "light";
                try {
                    sessionStorage.setItem("butik.effects", "light");
                } catch {}
                observer.disconnect();
                return;
            }
            if (seen.size >= 30) {
                observer.disconnect();
                return;
            }
        }
    });
    observer.observe({
        type: "event",
        durationThreshold: 16,
    } as PerformanceObserverInit);
    window.addEventListener("pagehide", () => observer.disconnect(), {
        once: true,
    });
}
effects();
