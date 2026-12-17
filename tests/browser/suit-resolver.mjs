// Exercise the actual parser-time resolver without a DOM or a server.
import { readFile } from "node:fs/promises";
import { runInNewContext } from "node:vm";
import assert from "node:assert/strict";

const source = await readFile(
    new URL("../../resources/js/appearance.js", import.meta.url),
    "utf8",
);
const base = { shop: "a", viewer: "v", start: "blue" };
const scope = "butik.suit.v1.a.v";
const saved = JSON.stringify({ scope, slot: "white", rev: 100 });
function start(c = base, value = saved) {
    const window = {},
        documentElement = { dataset: {}, style: {} },
        meta = {};
    const document = {
        documentElement,
        querySelector: () => meta,
        currentScript: {
            dataset: { appearance: JSON.stringify(c), looks: "{}" },
        },
    };
    runInNewContext(source, {
        document,
        window,
        localStorage: {
            getItem(name) {
                if (value === false) throw Error("disabled");
                return name === scope ? value : null;
            },
        },
    });
    return {
        ...window.butikSuit,
        meta: meta.content,
        scheme: documentElement.style.colorScheme,
    };
}
const resolver = start();
assert.equal(resolver.slot, "white");
assert.equal(resolver.scheme, "light");
assert.equal(resolver.meta, "#f4ece6");
assert.equal(start({ ...base, shop: "b" }).slot, "blue");
assert.equal(start({ ...base, viewer: "w" }).slot, "blue");
assert.equal(start(null).slot, "black");
assert.equal(start({ ...base, published: ["black", "blue"] }).slot, "blue");
assert.equal(start({ ...base, published: ["black"] }).slot, "black");
assert.equal(start({ ...base, published: [] }).slot, "white");
assert.equal(start({ ...base, start: "oops" }, false).slot, "black");
for (const slot of [
    "constructor",
    "toString",
    "__proto__",
    null,
    "White",
    "shoe-black",
    ["blue"],
    1,
    {},
    false,
]) {
    assert.equal(resolver.valid(slot), false);
    assert.equal(resolver.resolve(base, slot), "blue");
}
for (const value of [
    "bad-json",
    false,
    "null",
    "{}",
    JSON.stringify({ slot: "white", scope: "b", rev: 12 }),
    ...[-1, 0, 0.1, Number.MAX_SAFE_INTEGER].map((rev) =>
        JSON.stringify({ slot: "white", scope, rev }),
    ),
]) {
    assert.equal(start(base, value).slot, "blue");
}
console.log(
    "Resolver passed publication, configured default, scope isolation, safe slots, corrupt data, invalid revisions and blocked reads.",
);

const replacement = JSON.stringify({
    scope,
    slot: "white",
    rev: 101,
    defaultFor: "blue",
});
assert.equal(start(base, replacement).slot, "white");
assert.equal(start({ ...base, start: "black" }, replacement).slot, "black");
assert.equal(
    start({ ...base, published: ["blue", "white"] }, replacement).slot,
    "blue",
);
