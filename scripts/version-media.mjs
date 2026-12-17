// Give every packaged WebP the same immutable release key, including the head preload.
import { createHash } from "node:crypto";
import { readdir, readFile, writeFile } from "node:fs/promises";
const base = new URL("../public/showroom/", import.meta.url);
const hash = createHash("sha256");
for (const path of (await readdir(base, { recursive: true })).sort()) {
    if (path.endsWith(".webp"))
        hash.update(path).update(await readFile(new URL(path, base)));
}
await writeFile(
    new URL("../build/showroom.version", base),
    hash.digest("hex").slice(0, 16),
);
