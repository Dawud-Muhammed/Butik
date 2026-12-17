import { Check, RotateCcw } from "lucide-react";
import { restoreSuit, selectSuit, suitThemes, useSuitSlot } from "./theme";

export default function ThemePicker() {
    const current = useSuitSlot();
    return (
        <section className="panel stack suit-picker">
            <h2>Suit theme</h2>
            <p className="muted">
                Appearance only, on this browser. Your bag and records stay the
                same.
            </p>
            <div className="row" role="group" aria-label="Suit theme">
                {(["black", "white", "blue"] as const).map((key) => (
                    <button
                        type="button"
                        className="btn secondary"
                        key={key}
                        aria-pressed={key === current}
                        onClick={() => selectSuit(key)}
                    >
                        {key === current && <Check size={16} aria-hidden />}
                        {suitThemes[key][0].toUpperCase() +
                            suitThemes[key].slice(1)}
                    </button>
                ))}
                <button
                    type="button"
                    className="btn secondary"
                    onClick={restoreSuit}
                >
                    <RotateCcw size={16} />
                    Restore default
                </button>
            </div>
        </section>
    );
}
