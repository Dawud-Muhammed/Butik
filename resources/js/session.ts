// Inertia needs a per-tab key to encrypt authenticated history. A blocked or
// full session store must not strand the user partway through sign-in. Keep
// the key in this document only. A hard refresh then requires fresh page data.
export function ensureHistoryStorage() {
    try {
        const key = "butik.history.check";
        sessionStorage.setItem(key, "1".repeat(128));
        sessionStorage.removeItem(key);
    } catch {
        const memory = new Map<string, string>();
        const store: Storage = {
            get length() {
                return memory.size;
            },
            getItem: (key) => memory.get(String(key)) ?? null,
            setItem: (key, value) => memory.set(String(key), String(value)),
            key: (index) => Array.from(memory.keys())[index] ?? null,
            removeItem: (key) => memory.delete(String(key)),
            clear: () => memory.clear(),
        };
        if (
            Object.getOwnPropertyDescriptor(window, "sessionStorage")
                ?.configurable !== false
        )
            Object.defineProperty(window, "sessionStorage", {
                value: store,
                configurable: true,
            });
    }
}
