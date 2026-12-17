import { usePage } from "@inertiajs/react";
type Branch = { id: number; name: string; [key: string]: any };
type Shop = {
    products?: unknown;
    view?: string;
    appearance: Parameters<typeof import("./theme").reconcileAppearance>[0];
    [key: string]: unknown;
    user: {
        id: number;
        name: string;
        email: string;
        kind: "owner" | "staff" | "customer";
        phone: string;
    } | null;
    branch: Branch | null;
    branches: Branch[];
    permissions: string[];
    saved: number[];
    skuPrefix?: string;
    order?: Record<string, any>;
    brand: Record<string, any>;
    unread: number;
    flash: { success?: string; error?: string };
};
export function useShop() {
    const props = usePage<Shop>().props;
    return {
        ...props,
        can: (key: string) => props.permissions.includes(key),
    };
}
type Settings = Record<string, any>;
let active: Settings;
export function configure(brand: Settings) {
    active = brand;
}
export function region() {
    return active;
}
export function hasBranchPhone(phone: string) {
    // The two BranchSeeder numbers are placeholders only in demo shops.
    return (
        !!phone &&
        !(
            document.body.hasAttribute("data-demo") &&
            ["+251900000000", "+251900000001"].includes(phone)
        )
    );
}
export function step(s = region()) {
    return s.precision ? "0." + "0".repeat(s.precision - 1) + "1" : "1";
}
export function minor(input: string | number, s = region()) {
    const [whole, frac = ""] = String(input).split(".");
    if (
        !/^\d+(\.\d+)?$/.test(String(input)) ||
        frac.slice(s.precision).replaceAll("0", "")
    )
        return NaN;
    const n = Number(
        whole + frac.slice(0, s.precision).padEnd(s.precision, "0"),
    );
    return Number.isSafeInteger(n) ? n : NaN;
}
export function major(value: number | string, s = region()) {
    const digits = String(value)
        .replace(/^-/, "")
        .padStart(s.precision + 1, "0");
    return (
        (Number(value) < 0 ? "-" : "") +
        (s.precision
            ? digits.slice(0, -s.precision) + "." + digits.slice(-s.precision)
            : digits)
    );
}
export function money(value: number | string, s = region()) {
    const [whole, fraction] = major(value, s).replace(/^-/, "").split(".");
    const group =
        s.group === "space" ? " " : s.group === "none" ? "" : (s.group ?? ",");
    const number =
        whole.replace(/\B(?=(\d{3})+(?!\d))/g, group) +
        (Number(fraction) ? (s.decimal ?? ".") + fraction : "");
    const label = s.symbol || s.currency;
    return (
        (Number(value) < 0 ? "-" : "") +
        (s.placement === "before" ? label + number : number + " " + label)
    );
}
export function localDate(value: string, s = region(), time = true) {
    if (!value) return "—";
    const calendar = /^\d{4}-\d{2}-\d{2}$/.test(value);
    const date = new Date(
        calendar
            ? value + "T12:00:00Z"
            : value.replace(" ", "T") +
                  (/Z$|[+-]\d\d:?\d\d$/.test(value) ? "" : "Z"),
    );
    if (isNaN(+date)) return "—";
    const zone = calendar ? "UTC" : s.timezone;
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat("en", {
            timeZone: zone,
            day: "2-digit",
            month: "short",
            year: "numeric",
        })
            .formatToParts(date)
            .map((x) => [x.type, x.value]),
    );
    const label =
        s.date_order === "YMD"
            ? [parts.year, parts.month, parts.day]
            : s.date_order === "MDY"
              ? [parts.month, parts.day, parts.year]
              : [parts.day, parts.month, parts.year];
    return (
        label.join(" ") +
        (calendar || !time
            ? ""
            : " · " +
              date.toLocaleTimeString("en-GB", {
                  timeZone: zone,
                  hour: "2-digit",
                  minute: "2-digit",
                  hour12: String(s.clock) === "12",
              }))
    );
}
export function storeKey(name: string) {
    return region().installation_id + "." + name;
}
export type Line = { id: number; qty: number };
export function bag(): Line[] {
    try {
        const key = storeKey("bag");
        const legacy = localStorage.getItem("butik.bag");
        if (legacy && !localStorage.getItem(key)) {
            localStorage.setItem(key, legacy);
            localStorage.removeItem("butik.bag");
        }
        const data = JSON.parse(localStorage.getItem(key) || "[]");
        if (Array.isArray(data))
            return data.filter(
                (item) =>
                    Number.isSafeInteger(item?.id) &&
                    Number.isSafeInteger(item?.qty) &&
                    item.qty > 0,
            );
    } catch {}
    return [];
}
export function saveBag(items: Line[]) {
    try {
        localStorage.setItem(storeKey("bag"), JSON.stringify(items));
        window.dispatchEvent(new Event("storage"));
        return true;
    } catch {
        alert(
            "Your browser is blocking the shopping bag. Allow site storage to continue.",
        );
        return false;
    }
}
export function addBag(...ids: number[]) {
    const items = bag();
    for (const id of ids) {
        const line = items.find((x) => x.id === id);
        if (line) line.qty++;
        else items.push({ id, qty: 1 });
    }
    return saveBag(items);
}
