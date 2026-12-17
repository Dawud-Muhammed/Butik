import {
    useCallback,
    useEffect,
    useId,
    useRef,
    useState,
    type ComponentPropsWithoutRef,
} from "react";
import { ShieldAlert, TriangleAlert, Upload, X } from "lucide-react";

type Decision = {
    title: string;
    message: string;
    action: string;
    danger?: boolean;
};

// Keep the dialog in its caller's theme boundary. Native modal focus management
// handles Tab, Escape, inert siblings, and restoring the original focused control.
export function useConfirmation() {
    const [decision, setDecision] = useState<Decision>();
    const ref = useRef<HTMLDialogElement>(null);
    const resolve = useRef<(value: boolean) => void>(undefined);
    const id = useId();
    const ask = useCallback((next: Decision) => {
        if (resolve.current) return Promise.resolve(false);
        return new Promise<boolean>((done) => {
            resolve.current = done;
            setDecision(next);
        });
    }, []);
    function finish(ok: boolean) {
        if (!resolve.current) return;
        ref.current?.close();
        resolve.current(ok);
        resolve.current = undefined;
        setDecision(undefined);
    }
    useEffect(() => {
        if (!decision) return;
        ref.current?.showModal();
        return () => {
            resolve.current?.(false);
            resolve.current = undefined;
        };
    }, [decision]);
    const Icon = decision?.danger ? TriangleAlert : ShieldAlert;
    const dialog = decision && (
        <dialog
            className="panel decision"
            ref={ref}
            aria-labelledby={id}
            aria-describedby={id + "-message"}
            onCancel={(event) => {
                event.preventDefault();
                finish(false);
            }}
        >
            <div className="stack">
                <h2 className="row" id={id}>
                    <Icon size={22} aria-hidden />
                    {decision.title}
                </h2>
                <p id={id + "-message"}>{decision.message}</p>
                <div className="row">
                    <button
                        type="button"
                        className="btn secondary"
                        onClick={() => finish(false)}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className={decision.danger ? "btn danger" : "btn"}
                        onClick={() => finish(true)}
                    >
                        {decision.action}
                    </button>
                </div>
            </div>
        </dialog>
    );
    return [ask, dialog] as const;
}

export function useFilePreview(file?: File | null) {
    const [source, setSource] = useState<{ file: File; url: string }>();
    useEffect(() => {
        if (!file) {
            setSource(undefined);
            return;
        }
        const url = URL.createObjectURL(file);
        setSource({ file, url });
        return () => URL.revokeObjectURL(url);
    }, [file]);
    return source && source.file === file ? source.url : "";
}

type PickerProps = Omit<ComponentPropsWithoutRef<"input">, "type" | "value"> & {
    label: string;
    hint?: string;
    file?: File | null;
    preview?: boolean;
    onClear?: () => void;
    progress?: number | null;
};
export function FilePicker({
    label,
    hint,
    file,
    preview = true,
    onChange,
    onClear,
    progress,
    id,
    disabled,
    ...props
}: PickerProps) {
    const field = useRef<HTMLInputElement>(null);
    const [picked, setPicked] = useState<File | null>(null);
    const current = file === undefined ? picked : file;
    const generated = useId();
    const name = id || generated;
    const url = useFilePreview(
        preview && current && /^image\/(jpeg|png|webp)$/.test(current.type)
            ? current
            : null,
    );
    useEffect(() => {
        const form = field.current?.form;
        const reset = () => setPicked(null);
        form?.addEventListener("reset", reset);
        return () => form?.removeEventListener("reset", reset);
    }, []);
    useEffect(() => {
        if (file === null && field.current) field.current.value = "";
    }, [file]);
    return (
        <div className="file-picker stack">
            <label htmlFor={name}>
                <span>
                    <Upload size={16} /> {label}
                </span>
            </label>
            <input
                {...props}
                id={name}
                type="file"
                disabled={disabled}
                ref={field}
                aria-describedby={
                    [hint && name + "-hint", props["aria-describedby"]]
                        .filter(Boolean)
                        .join(" ") || undefined
                }
                onChange={(e) => {
                    if (file === undefined)
                        setPicked(e.currentTarget.files?.[0] ?? null);
                    onChange?.(e);
                }}
            />
            {hint && (
                <small id={name + "-hint"} className="muted">
                    {hint}
                </small>
            )}
            {current && (
                <div className="row">
                    {url && (
                        <img
                            width={88}
                            height={72}
                            src={url}
                            alt={"Preview of " + current.name}
                        />
                    )}
                    <small role="status">
                        {current.name} · {Math.ceil(current.size / 1024)} KB
                    </small>
                    <button
                        type="button"
                        className="btn secondary sm"
                        disabled={disabled}
                        onClick={() => {
                            if (!field.current) return;
                            field.current.value = "";
                            setPicked(null);
                            if (onClear) onClear();
                            else
                                field.current.dispatchEvent(
                                    new Event("change", { bubbles: true }),
                                );
                            field.current.focus();
                        }}
                    >
                        <X size={16} /> Remove
                    </button>
                </div>
            )}
            {progress != null && <UploadProgress progress={progress} />}
        </div>
    );
}

export function UploadProgress({ progress }: { progress: number }) {
    return (
        <div role="status" className="row upload-progress">
            <progress aria-label="Upload" max={100} value={progress} />
            {progress < 100
                ? "Uploading " + progress + "%"
                : "Processing upload…"}
        </div>
    );
}
