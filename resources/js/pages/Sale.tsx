import { FilePicker, useConfirmation, UploadProgress } from "../SharedControls";
import { mediaSource } from "../ProductCard";
import { useEffect, useState, type ReactNode, type FormEvent } from "react";
import { Head, Link, router, useRemember } from "@inertiajs/react";
import {
    ArrowLeft,
    Clock,
    FileText,
    MapPin,
    Printer,
    ShieldCheck,
} from "lucide-react";
import {
    hasBranchPhone,
    money as formatMoney,
    major,
    step,
    localDate,
    useShop,
    saveBag,
} from "../shared";
import "../../css/commerce.css";

function Amount({
    value,
    label = "Amount",
    max,
}: {
    value: number;
    label?: string;
    max?: number;
}) {
    const { order } = useShop();
    const terms = (order as any).receipt_header;
    return (
        <label>
            {label} ({terms.currency})
            <input
                type="number"
                name="amount"
                required
                min={step(terms)}
                step={step(terms)}
                max={max ? major(max, terms) : undefined}
                defaultValue={major(value, terms)}
            />
        </label>
    );
}
function Reason({ name = "reason" }: { name?: string }) {
    return (
        <label>
            Reason
            <input name={name} required maxLength={500} />
        </label>
    );
}
function Verified({ children }: { children: ReactNode }) {
    return (
        <label className="commerce-check">
            <input name="verified" type="checkbox" value="1" required />
            {children}
        </label>
    );
}
function Proof() {
    return (
        <FilePicker
            label="Screenshot"
            hint="PNG, JPG or WebP up to 5 MB"
            required
            name="proof"
            accept="image/jpeg,image/png,image/webp"
        />
    );
}
export default function Sale({
    order: o,
    exchanges,
    documents,
    staff,
    events,
    lines,
    payments,
    refunds,
    token,
    clearBasket,
    canPay,
}: any) {
    const { user, can, brand } = useShop();
    const [busy, setBusy] = useState(false);
    const [accountId, setAccount] = useState(o.accounts[0]?.id);
    const account = o.accounts.find((a: any) => a.id === accountId);
    const index = staff ? "/desk/orders" : "/orders";
    const base = index + "/" + o.id;
    const shop = o.receipt_header;
    const money = (n: number) => formatMoney(n, shop);
    const date = (v: string) => localDate(v, shop);
    const balance = o.total - o.paid;
    const due = o.deposit > o.paid ? o.deposit - o.paid : balance;
    const pending =
        !!o.payment_help ||
        payments.some((p: any) => ["submitted", "review"].includes(p.status));
    const available =
        o.paid -
        o.refunded -
        refunds
            .filter((p: any) => ["requested", "approved"].includes(p.status))
            .reduce((a: number, p: any) => a + p.amount, 0);
    const delivery = o.method === "delivery";
    const tailor = o.kind === "tailoring";
    const open = !["cancelled", "expired", "rejected", "completed"].includes(
        o.status,
    );
    const canRead = !staff || can("proofs.view");
    const today = new Date().toLocaleDateString("sv-SE", {
        timeZone: shop.timezone,
    });
    // History can replay the order confirmation props. Never empty a new bag on Back.
    const [cleared, setCleared] = useRemember(false, "basket-cleared");
    useEffect(() => {
        if (clearBasket && !cleared && saveBag([])) setCleared(true);
    }, [clearBasket, cleared, setCleared]);
    const [ask, confirmation] = useConfirmation();
    const [sending, setSending] = useState<string>();
    const [progress, track] = useState<number | null>(null);
    async function submit(
        event: FormEvent<HTMLFormElement>,
        action: string,
        label: string,
        sensitive: boolean,
    ) {
        event.preventDefault();
        if (busy) return;
        const target = event.currentTarget;
        const payload = Object.fromEntries(new FormData(target));
        if (sensitive) {
            const related = payload.refund_id
                ? refunds.find(
                      (p: { id: number }) => p.id === Number(payload.refund_id),
                  )
                : payments.find(
                      (p: { id: number }) =>
                          p.id === Number(payload.payment_id),
                  );
            const amount = related
                ? money(related.amount)
                : payload.amount
                  ? payload.amount + " " + shop.currency
                  : "order total " + money(o.total);
            const reason = payload.reason || payload.review;
            const note = reason ? " Reason: " + reason : "";
            if (
                !(await ask({
                    title: label + "?",
                    message:
                        o.number +
                        " · " +
                        amount +
                        ". This updates the order record." +
                        note,
                    action: label,
                    danger: true,
                }))
            )
                return;
        }
        setBusy(true);
        setSending(target.dataset.action);
        router.post(
            base + "/" + action,
            { ...payload, token },
            {
                preserveState: "errors",
                onProgress: (p) => track(p?.percentage ?? null),
                onFinish: () => {
                    setBusy(false);
                    setSending(undefined);
                    track(null);
                },
            },
        );
    }
    const occurrences: Record<string, number> = {};
    function form(
        action: string,
        label: string,
        fields?: ReactNode,
        danger = false,
    ) {
        const sensitive =
            danger ||
            [
                "approveRefund",
                "payRefund",
                "requestRefund",
                "denyCancel",
                "return",
                "reconcile",
            ].includes(action);
        const key =
            action +
            "-" +
            (occurrences[action] = (occurrences[action] || 0) + 1);
        const working = sending === key;
        return (
            <form
                className="stack commerce-form"
                data-action={key}
                onSubmit={(e) => submit(e, action, label, sensitive)}
            >
                {fields}
                {working && progress != null && (
                    <UploadProgress progress={progress} />
                )}
                <button
                    className={"btn " + (sensitive ? "danger" : "")}
                    disabled={busy}
                    aria-busy={working}
                >
                    {working ? "Processing…" : label}
                </button>
            </form>
        );
    }
    const print = (
        <button
            className="btn secondary sm commerce-noprint"
            onClick={() => window.print()}
        >
            <Printer size={15} /> Print {o.paid ? "receipt" : "summary"}
        </button>
    );
    const workflow = staff && !o.cancellation && !tailor && (
        <>
            {o.status === "requested" && (
                <>
                    {can("orders.accept") && form("accept", "Accept order")}
                    {can("orders.revise_quote") && (
                        <details>
                            <summary>Propose a new total</summary>
                            {form(
                                "quote",
                                "Send quote",
                                <>
                                    <Amount
                                        label="New total, including delivery"
                                        value={o.total}
                                    />
                                    <Reason />
                                </>,
                            )}
                        </details>
                    )}
                    {can("orders.reject") && (
                        <details>
                            <summary>Reject order</summary>
                            {form(
                                "reject",
                                "Reject and release stock",
                                <Reason />,
                                true,
                            )}
                        </details>
                    )}
                </>
            )}
            {o.status === "confirmed" &&
                can("orders.prepare") &&
                form("prepare", "Start preparing")}
            {o.status === "preparing" &&
                can("orders.mark_ready") &&
                form(
                    "ready",
                    delivery ? "Ready for dispatch" : "Ready for collection",
                    <label>
                        Shelf or package location
                        <input name="shelf" maxLength={100} />
                    </label>,
                )}
        </>
    );
    return (
        <div className="page stack commerce">
            <Head title={o.number} />
            {confirmation}
            <Link href={index} className="row commerce-noprint">
                <ArrowLeft size={16} /> {"Orders"}
            </Link>
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        {shop.logo && (
                            <img
                                src={shop.logo}
                                alt=""
                                style={{
                                    height: 38,
                                    maxWidth: 130,
                                    objectFit: "contain",
                                    marginBottom: 8,
                                }}
                            />
                        )}
                        {shop.name} / {shop.branch}{" "}
                        {shop.business_id && " · " + shop.business_id} ·{" "}
                        {date(o.created_at)}
                    </div>
                    {shop.receipt_heading && (
                        <strong>{shop.receipt_heading}</strong>
                    )}
                    <h1>{o.number}</h1>
                    <div className="row">
                        <span className="badge" data-state={o.status}>
                            {o.status}
                        </span>
                        <span>{o.tailor_ref || o.kind}</span>
                        {o.cancellation && (
                            <span className="badge">
                                Cancellation requested
                            </span>
                        )}
                    </div>
                </div>
                {(!staff || (can("receipts.view") && can("receipts.print"))) &&
                    print}
            </div>
            <div className="grid2 commerce-grid">
                <div className="stack">
                    <section className="panel stack">
                        <div className="between">
                            <h2>{"Order summary"}</h2>
                            <span className="muted">
                                {delivery ? "Delivery" : "Pick up"}
                            </span>
                        </div>
                        <div>
                            {o.name} · {o.phone}
                            <small className="muted">{o.address}</small>
                        </div>
                        {tailor && (
                            <div className="between">
                                <b>Made to measure · {o.tailor_ref}</b>
                                {o.job && (
                                    <Link
                                        href={
                                            staff
                                                ? "/desk/tailoring/" + o.job
                                                : "/tailoring"
                                        }
                                    >
                                        Workshop →
                                    </Link>
                                )}
                            </div>
                        )}
                        {lines.map((l: any) => (
                            <div className="commerce-item" key={l.id}>
                                <img
                                    src={l.image || undefined}
                                    {...mediaSource(l.image, "88px")}
                                    decoding="async"
                                    alt=""
                                />
                                <span>
                                    {l.name} · {l.size}
                                    <small>
                                        {l.sku} · {l.quantity} ×{" "}
                                        {money(l.price)}{" "}
                                        {l.returned > 0 &&
                                            " · Returned " + l.returned}
                                    </small>
                                </span>
                                <b>{money(l.price * l.quantity)}</b>
                            </div>
                        ))}
                        {delivery && (
                            <div className="between">
                                <span>
                                    Delivery
                                    {shop.delivery_area &&
                                        " · " + shop.delivery_area}
                                </span>
                                <b>{money(o.delivery_fee)}</b>
                            </div>
                        )}
                        {o.discount > 0 && (
                            <div className="between">
                                <span>Discount</span>
                                <b>−{money(o.discount)}</b>
                            </div>
                        )}
                        {o.tax > 0 && (
                            <div className="between">
                                <span>
                                    {shop.tax_label}{" "}
                                    {shop.tax_inclusive ? "(included)" : ""}
                                </span>
                                <b>{money(o.tax)}</b>
                            </div>
                        )}
                        {o.quote_note && (
                            <div className="between">
                                <span>{o.quote_note}</span>
                                <b>{money(o.adjustment)}</b>
                            </div>
                        )}
                        <div className="between commerce-total">
                            <span>{"Total"}</span>
                            <strong>{money(o.total)}</strong>
                        </div>
                        {o.deposit > 0 && (
                            <div className="between">
                                <span>Required deposit</span>
                                <b>{money(o.deposit)}</b>
                            </div>
                        )}
                        <div className="between">
                            <span>{"Received"}</span>
                            <b>{money(o.paid)}</b>
                        </div>
                        {open && (
                            <div className="between">
                                <span>{"Balance"}</span>
                                <b>{money(balance)}</b>
                            </div>
                        )}
                        {o.refunded > 0 && (
                            <div className="between">
                                <span>Refunded</span>
                                <b>{money(o.refunded)}</b>
                            </div>
                        )}
                        <div className="row">
                            <MapPin size={17} />
                            {shop.address}
                            {hasBranchPhone(shop.phone) && (
                                <a href={"tel:" + shop.phone}>{shop.phone}</a>
                            )}
                        </div>
                        {o.handover && (
                            <p>
                                Released to {o.handover.name} ({o.handover.type}
                                ) · {date(o.completed_at)} {o.handover.notes}
                            </p>
                        )}
                        {o.track && (
                            <small>
                                Private tracking link · 90 days
                                <br />
                                <a href={o.track}>{o.track}</a>
                            </small>
                        )}
                        {o.handover?.packages && (
                            <small>
                                {o.handover.packages} package(s) released to the
                                runner
                            </small>
                        )}
                        <small>{shop.policies}</small>
                        {shop.exchanges_enabled === false && (
                            <small>
                                Exchanges are unavailable for this order.
                            </small>
                        )}
                        <small style={{ whiteSpace: "pre-line" }}>
                            {shop.footer}
                        </small>
                    </section>
                    {payments.length > 0 && (
                        <section className="panel stack">
                            <h2>{"Payments"}</h2>
                            {payments.map((p: any) => (
                                <article
                                    key={p.id}
                                    className={
                                        "stack commerce-entry " +
                                        (p.status !== "verified"
                                            ? "commerce-noprint"
                                            : "")
                                    }
                                >
                                    <div className="between">
                                        <b>
                                            {money(
                                                p.verified_amount || p.amount,
                                            )}{" "}
                                            · {p.provider}
                                        </b>
                                        <span
                                            className="badge"
                                            data-state={p.status}
                                        >
                                            {p.status}
                                        </span>
                                    </div>
                                    {p.receipt && (
                                        <div className="row">
                                            <FileText size={17} />
                                            {p.receipt} · {date(p.verified_at)}
                                        </div>
                                    )}
                                    {p.provider !== "Cash" && (
                                        <>
                                            <small>
                                                {date(p.paid_on)} · submitted{" "}
                                                {date(p.created_at)} ·{" "}
                                                {p.account}{" "}
                                                {p.reference &&
                                                    " / " + p.reference}{" "}
                                                {p.note}
                                            </small>
                                            {canRead && p.has_proof && (
                                                <a
                                                    className="commerce-noprint"
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    href={
                                                        base +
                                                        "/payment/" +
                                                        p.id
                                                    }
                                                >
                                                    Open private screenshot ↗
                                                </a>
                                            )}
                                            {p.duplicate_image && (
                                                <b className="error">
                                                    This image also appears on
                                                    another submission. Check
                                                    the statement.
                                                </b>
                                            )}
                                            {p.reconciliation && (
                                                <span>
                                                    Excess returned.{" "}
                                                    {canRead && (
                                                        <a
                                                            href={
                                                                base +
                                                                "/reconciliation/" +
                                                                p.reconciliation
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="linky"
                                                        >
                                                            View payout
                                                        </a>
                                                    )}
                                                </span>
                                            )}
                                            {p.excess > 0 &&
                                                !p.reconciliation &&
                                                staff &&
                                                can("payments.reconcile") &&
                                                can(
                                                    "refunds.record_payout",
                                                ) && (
                                                    <details className="commerce-noprint">
                                                        <summary>
                                                            Record excess return
                                                        </summary>
                                                        {form(
                                                            "reconcile",
                                                            "Record payout",
                                                            <>
                                                                <input
                                                                    type="hidden"
                                                                    name="payment_id"
                                                                    value={p.id}
                                                                />
                                                                <label>
                                                                    Payout
                                                                    reference
                                                                    <input
                                                                        required
                                                                        name="reference"
                                                                    />
                                                                </label>
                                                                <Proof />
                                                                <Verified>
                                                                    I verified
                                                                    the return
                                                                    of{" "}
                                                                    {money(
                                                                        p.excess,
                                                                    )}{" "}
                                                                    to the
                                                                    payer.
                                                                </Verified>
                                                            </>,
                                                        )}
                                                    </details>
                                                )}
                                            {p.excess > 0 &&
                                                !p.reconciliation && (
                                                    <b>
                                                        Extra transfer of{" "}
                                                        {money(p.excess)}{" "}
                                                        requires branch
                                                        reconciliation.
                                                    </b>
                                                )}
                                            {p.review && <p>{p.review}</p>}
                                            {staff &&
                                                canRead &&
                                                [
                                                    "review",
                                                    "submitted",
                                                ].includes(p.status) &&
                                                (p.submitted_by === user?.id ? (
                                                    <p>
                                                        Another staff member
                                                        must check this
                                                        submission.
                                                    </p>
                                                ) : (
                                                    <>
                                                        {p.status ===
                                                            "submitted" &&
                                                            can(
                                                                "payments.match",
                                                            ) &&
                                                            form(
                                                                "review",
                                                                "Start review",
                                                                <input
                                                                    type="hidden"
                                                                    name="payment_id"
                                                                    value={p.id}
                                                                />,
                                                            )}
                                                        {can(
                                                            "payments.approve",
                                                        ) &&
                                                            form(
                                                                "approve",
                                                                "Verify transfer",
                                                                <>
                                                                    <input
                                                                        type="hidden"
                                                                        name="payment_id"
                                                                        value={
                                                                            p.id
                                                                        }
                                                                    />
                                                                    <Amount
                                                                        value={
                                                                            p.amount
                                                                        }
                                                                        label="Actual transfer"
                                                                    />
                                                                    <label>
                                                                        Review
                                                                        note ·
                                                                        required
                                                                        for
                                                                        differences
                                                                        <input
                                                                            name="review"
                                                                            maxLength={
                                                                                500
                                                                            }
                                                                        />
                                                                    </label>
                                                                    <Verified>
                                                                        I
                                                                        checked
                                                                        the
                                                                        reference,
                                                                        account
                                                                        and
                                                                        amount
                                                                        against
                                                                        the
                                                                        provider
                                                                        statement.
                                                                    </Verified>
                                                                </>,
                                                            )}
                                                        {can(
                                                            "proofs.request_correction",
                                                        ) && (
                                                            <details>
                                                                <summary>
                                                                    Request
                                                                    clearer
                                                                    evidence
                                                                </summary>
                                                                {form(
                                                                    "correctProof",
                                                                    "Request correction",
                                                                    <>
                                                                        <input
                                                                            type="hidden"
                                                                            name="payment_id"
                                                                            value={
                                                                                p.id
                                                                            }
                                                                        />
                                                                        <Reason name="review" />
                                                                    </>,
                                                                )}
                                                            </details>
                                                        )}
                                                        {can(
                                                            "proofs.reject",
                                                        ) && (
                                                            <details>
                                                                <summary>
                                                                    Reject
                                                                    evidence
                                                                </summary>
                                                                {form(
                                                                    "rejectProof",
                                                                    "Reject transfer",
                                                                    <>
                                                                        <input
                                                                            type="hidden"
                                                                            name="payment_id"
                                                                            value={
                                                                                p.id
                                                                            }
                                                                        />
                                                                        <Reason name="review" />
                                                                    </>,
                                                                    true,
                                                                )}
                                                            </details>
                                                        )}
                                                    </>
                                                ))}
                                        </>
                                    )}
                                </article>
                            ))}
                        </section>
                    )}
                    {refunds.length > 0 && (
                        <section className="panel stack">
                            <h2>Refunds</h2>
                            {refunds.map((p: any) => (
                                <article
                                    className="commerce-entry stack"
                                    key={p.id}
                                >
                                    <div className="between">
                                        <b>{money(p.amount)}</b>
                                        <span
                                            className="badge"
                                            data-state={p.status}
                                        >
                                            {p.status}
                                        </span>
                                    </div>
                                    <p>
                                        {p.reason} {p.decision}
                                    </p>
                                    {p.status === "refunded" && canRead && (
                                        <a
                                            target="_blank"
                                            rel="noreferrer"
                                            href={base + "/refund/" + p.id}
                                        >
                                            View payout · {date(p.refunded_at)}{" "}
                                            ↗
                                        </a>
                                    )}
                                    {staff && p.status === "requested" && (
                                        <>
                                            {can("refunds.approve") &&
                                                form(
                                                    "approveRefund",
                                                    "Approve refund",
                                                    <>
                                                        <input
                                                            type="hidden"
                                                            name="refund_id"
                                                            value={p.id}
                                                        />
                                                        <Reason />
                                                    </>,
                                                )}
                                            {can("refunds.decline") && (
                                                <details>
                                                    <summary>
                                                        Decline request
                                                    </summary>
                                                    {form(
                                                        "declineRefund",
                                                        "Decline refund",
                                                        <>
                                                            <input
                                                                type="hidden"
                                                                name="refund_id"
                                                                value={p.id}
                                                            />
                                                            <Reason />
                                                        </>,
                                                        true,
                                                    )}
                                                </details>
                                            )}
                                        </>
                                    )}
                                    {staff &&
                                        p.status === "approved" &&
                                        can("refunds.record_payout") &&
                                        form(
                                            "payRefund",
                                            "Record payout",
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="refund_id"
                                                    value={p.id}
                                                />
                                                <label>
                                                    Payout reference
                                                    <input
                                                        name="reference"
                                                        required
                                                        maxLength={120}
                                                    />
                                                </label>
                                                <Proof />
                                                <Verified>
                                                    I confirmed this payout was
                                                    completed.
                                                </Verified>
                                            </>,
                                        )}
                                </article>
                            ))}
                        </section>
                    )}
                </div>
                <div className="stack commerce-noprint">
                    {o.payment_help ? (
                        <section className="panel stack">
                            <h2>Transfer investigation</h2>
                            <p>{o.payment_help}</p>
                            <p>
                                Wait for the branch before sending another
                                payment.
                                {hasBranchPhone(shop.phone) &&
                                    ` Call ${shop.phone} if you have more details.`}
                            </p>
                            {staff &&
                                can("payments.reconcile") &&
                                form(
                                    "resolveTransfer",
                                    "Resolve report",
                                    <>
                                        <Reason />
                                        <Verified>
                                            I checked the account and arranged
                                            any next steps with the customer.
                                            This action does not credit a
                                            payment.
                                        </Verified>
                                    </>,
                                )}
                        </section>
                    ) : (
                        !pending &&
                        !o.cancellation &&
                        balance > 0 &&
                        ["accepted", "confirmed", "ready", "expired"].includes(
                            o.status,
                        ) &&
                        (!staff || can("proofs.submit_for_customer")) && (
                            <details className="panel">
                                <summary>
                                    Already sent money but cannot upload proof?
                                </summary>
                                {form(
                                    "reportTransfer",
                                    "Ask branch to investigate",
                                    <label>
                                        Describe the transfer and the problem.
                                        Never include a PIN or password.
                                        <textarea
                                            name="reason"
                                            required
                                            maxLength={500}
                                        />
                                    </label>,
                                )}
                            </details>
                        )
                    )}
                    {!staff &&
                        o.status === "expired" &&
                        !o.payment_help &&
                        lines.length > 0 && (
                            <Link
                                className="btn"
                                href={
                                    "/checkout?branch=" +
                                    o.branch_id +
                                    "&items=" +
                                    lines
                                        .map(
                                            (i: any) =>
                                                i.variant_id + ":" + i.quantity,
                                        )
                                        .join(",")
                                }
                            >
                                Check stock again
                            </Link>
                        )}
                    {open && (
                        <section className="panel stack">
                            <div className="eyebrow">{"Next step"}</div>
                            <h2>
                                {o.cancellation
                                    ? "Cancellation requested"
                                    : pending
                                      ? "Verifying payment"
                                      : o.status === "requested"
                                        ? "Branch review"
                                        : o.status === "quoted"
                                          ? "Revised quote"
                                          : canPay
                                            ? "Payment due" + " · " + money(due)
                                            : o.status === "ready"
                                              ? delivery
                                                  ? "Ready for dispatch"
                                                  : "Ready for pickup"
                                              : tailor
                                                ? "At the workshop"
                                                : o.status === "accepted"
                                                  ? "Payment window closed"
                                                  : "Preparation"}
                            </h2>
                            {o.cancellation && <p>{o.cancellation}</p>}
                            {pending && (
                                <p>
                                    {
                                        "Wait for verification before sending another payment."
                                    }
                                </p>
                            )}
                            {!staff && o.status === "requested" && (
                                <p>
                                    {
                                        "Wait for branch confirmation before paying."
                                    }
                                </p>
                            )}
                            {o.expires_at && (
                                <p className="row">
                                    <Clock size={17} />
                                    Payment deadline · {date(o.expires_at)}{" "}
                                    {shop.timezone}
                                </p>
                            )}
                            {o.shelf && <b>Location · {o.shelf}</b>}
                            {workflow}
                            {!o.cancellation &&
                                o.status === "quoted" &&
                                (staff ? (
                                    <p>Awaiting customer acceptance.</p>
                                ) : (
                                    <>
                                        <p>{o.quote_note}</p>
                                        {form(
                                            "acceptQuote",
                                            "Accept " + money(o.total),
                                            <input
                                                type="hidden"
                                                name="total"
                                                value={o.total}
                                            />,
                                        )}
                                        <details>
                                            <summary>Decline quote</summary>
                                            {form(
                                                "declineQuote",
                                                "Decline and close",
                                                <Reason />,
                                                true,
                                            )}
                                        </details>
                                    </>
                                ))}
                            {o.pickup_code && (
                                <div className="commerce-code">
                                    <ShieldCheck size={24} />
                                    <strong>{o.pickup_code}</strong>
                                    <small>
                                        Give this one-time code at collection
                                        only. A trusted person can collect on
                                        your behalf with this code.
                                    </small>
                                </div>
                            )}
                            {staff &&
                                !o.cancellation &&
                                o.status === "ready" &&
                                !balance &&
                                can("orders.handover") &&
                                (!delivery || can("delivery.dispatch")) &&
                                form(
                                    "handover",
                                    "Complete handover",
                                    <>
                                        <label>
                                            Collected by
                                            <select name="type">
                                                {delivery ? (
                                                    <option value="runner">
                                                        Delivery representative
                                                    </option>
                                                ) : (
                                                    <>
                                                        <option value="customer">
                                                            Customer
                                                        </option>
                                                        <option value="proxy">
                                                            Authorized
                                                            representative
                                                        </option>
                                                    </>
                                                )}
                                            </select>
                                        </label>
                                        <label>
                                            Collector name
                                            <input
                                                required
                                                name="collector"
                                                maxLength={120}
                                            />
                                        </label>
                                        {delivery && (
                                            <label>
                                                Package count
                                                <input
                                                    name="packages"
                                                    type="number"
                                                    min={1}
                                                    max={500}
                                                    required
                                                    defaultValue={1}
                                                />
                                            </label>
                                        )}
                                        {!delivery && o.user_id && (
                                            <label>
                                                Single-use pickup code
                                                <input
                                                    required
                                                    name="code"
                                                    autoComplete="off"
                                                />
                                            </label>
                                        )}
                                        <label>
                                            Identity check or handover details
                                            <input
                                                name="notes"
                                                required={
                                                    delivery || !o.user_id
                                                }
                                                maxLength={500}
                                            />
                                        </label>
                                        <Verified>
                                            I confirmed the collector’s identity
                                            and handed over all items.
                                        </Verified>
                                    </>,
                                )}
                            {canPay && (
                                <>
                                    {staff &&
                                        brand.cash_enabled &&
                                        can("payments.record_cash") && (
                                            <details>
                                                <summary>
                                                    Record cash payment
                                                </summary>
                                                {form(
                                                    "cash",
                                                    "Record cash",
                                                    <>
                                                        <Amount
                                                            value={due}
                                                            max={balance}
                                                        />
                                                        <Verified>
                                                            I received and
                                                            counted this cash.
                                                        </Verified>
                                                    </>,
                                                )}
                                            </details>
                                        )}
                                    {(!staff ||
                                        can("proofs.submit_for_customer")) &&
                                        (account ? (
                                            <>
                                                <label>
                                                    {"Payment destination"}
                                                    <select
                                                        value={accountId}
                                                        onChange={(e) =>
                                                            setAccount(
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        {o.accounts.map(
                                                            (a: any) => (
                                                                <option
                                                                    value={a.id}
                                                                    key={a.id}
                                                                >
                                                                    {a.provider}{" "}
                                                                    ·{" "}
                                                                    {a.account}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                                <div className="commerce-instructions stack">
                                                    <b>
                                                        {account.holder} ·{" "}
                                                        {account.account}
                                                    </b>
                                                    <span>
                                                        {account.instructions}
                                                    </span>
                                                    {account.qr && (
                                                        <img
                                                            src={account.qr}
                                                            alt="Scan to pay"
                                                        />
                                                    )}
                                                </div>
                                                {form(
                                                    "proof",
                                                    "Submit payment proof",
                                                    <>
                                                        <input
                                                            type="hidden"
                                                            name="account_id"
                                                            value={account.id}
                                                        />
                                                        <div className="grid2">
                                                            <Amount
                                                                value={due}
                                                            />
                                                            <label>
                                                                Transfer date
                                                                <input
                                                                    type="date"
                                                                    required
                                                                    name="paid_on"
                                                                    defaultValue={
                                                                        today
                                                                    }
                                                                    max={today}
                                                                />
                                                            </label>
                                                        </div>
                                                        <label>
                                                            Transaction
                                                            reference
                                                            <input
                                                                name="reference"
                                                                minLength={3}
                                                                maxLength={120}
                                                                required
                                                            />
                                                        </label>
                                                        {account.requires_proof && (
                                                            <Proof />
                                                        )}
                                                        <label>
                                                            Note (optional)
                                                            <input
                                                                name="note"
                                                                maxLength={500}
                                                            />
                                                        </label>
                                                    </>,
                                                )}
                                            </>
                                        ) : (
                                            <p>
                                                Contact the branch for payment
                                                options.
                                            </p>
                                        ))}
                                    {staff &&
                                        can("payment_accounts.manage") &&
                                        form(
                                            "refreshAccounts",
                                            "Refresh payment destinations",
                                        )}
                                </>
                            )}
                        </section>
                    )}
                    {!!documents.length && (
                        <section className="panel stack">
                            <h2>Issued documents</h2>
                            {documents.map((d: any) => (
                                <a
                                    key={d.id}
                                    href={"/documents/" + d.id}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="linky"
                                >
                                    <FileText size={16} /> {d.kind} · {d.number}
                                </a>
                            ))}
                        </section>
                    )}
                    <section className="panel stack">
                        <h2>{"Order history"}</h2>
                        {events.map((e: any, i: number) => (
                            <div
                                key={e.created_at + "-" + e.status + "-" + i}
                                className="commerce-event"
                            >
                                <small>
                                    {date(e.created_at)} · {e.status} ·{" "}
                                    {money(e.total)}
                                </small>
                                {e.message}
                            </div>
                        ))}
                    </section>
                    {open &&
                        (!staff ||
                            can("orders.cancel") ||
                            can("orders.request_cancel")) && (
                            <section className="panel stack">
                                {!o.cancellation &&
                                    (!staff ||
                                        can("orders.request_cancel")) && (
                                        <details>
                                            <summary>
                                                Request cancellation
                                            </summary>
                                            {form(
                                                "requestCancel",
                                                "Ask branch to cancel",
                                                <Reason />,
                                                true,
                                            )}
                                        </details>
                                    )}
                                {staff && can("orders.cancel") && (
                                    <>
                                        {o.cancellation && (
                                            <details>
                                                <summary>
                                                    Decline cancellation
                                                </summary>
                                                {form(
                                                    "denyCancel",
                                                    "Keep order open",
                                                    <Reason />,
                                                )}
                                            </details>
                                        )}
                                        {tailor
                                            ? o.job && (
                                                  <Link
                                                      href={
                                                          "/desk/tailoring/" +
                                                          o.job
                                                      }
                                                  >
                                                      Manage cancellation in
                                                      workshop →
                                                  </Link>
                                              )
                                            : !pending && (
                                                  <details>
                                                      <summary>
                                                          Cancel order
                                                      </summary>
                                                      {form(
                                                          "cancel",
                                                          "Cancel and release stock",
                                                          <>
                                                              <Reason />
                                                              {o.paid > 0 && (
                                                                  <small>
                                                                      A refund
                                                                      request
                                                                      will be
                                                                      opened for
                                                                      the amount
                                                                      paid.
                                                                  </small>
                                                              )}
                                                          </>,
                                                          true,
                                                      )}
                                                  </details>
                                              )}
                                    </>
                                )}
                            </section>
                        )}
                    {staff &&
                        o.status === "completed" &&
                        can("returns.inspect") &&
                        can("returns.open") &&
                        lines
                            .filter((l: any) => l.quantity > l.returned)
                            .map((l: any) => (
                                <details className="panel" key={l.id}>
                                    <summary>Return · {l.sku}</summary>
                                    {form(
                                        "return",
                                        "Record return",
                                        <>
                                            <input
                                                type="hidden"
                                                name="line_id"
                                                value={l.id}
                                            />
                                            <label>
                                                Quantity
                                                <input
                                                    type="number"
                                                    name="quantity"
                                                    required
                                                    min={1}
                                                    max={
                                                        l.quantity - l.returned
                                                    }
                                                    defaultValue={1}
                                                />
                                            </label>
                                            <label>
                                                Condition
                                                <select name="condition">
                                                    <option value="resellable">
                                                        Resellable
                                                    </option>
                                                    <option value="quarantine">
                                                        Quarantine
                                                    </option>
                                                </select>
                                            </label>
                                            {exchanges?.length > 0 && (
                                                <label>
                                                    Exchange for an equal-price
                                                    item
                                                    <select name="exchange">
                                                        <option value="">
                                                            Return only
                                                        </option>
                                                        {exchanges
                                                            .filter(
                                                                (v: any) =>
                                                                    v.price ===
                                                                        l.price &&
                                                                    v.id !==
                                                                        l.variant_id,
                                                            )
                                                            .map((v: any) => (
                                                                <option
                                                                    key={v.id}
                                                                    value={v.id}
                                                                >
                                                                    {v.sku}
                                                                </option>
                                                            ))}
                                                    </select>
                                                </label>
                                            )}
                                            <Reason />
                                            <label className="commerce-check">
                                                <input
                                                    type="checkbox"
                                                    required
                                                    name="received"
                                                    value="1"
                                                />
                                                I inspected the returned item.
                                                Refund is separate.
                                            </label>
                                        </>,
                                    )}
                                </details>
                            ))}
                    {!open &&
                        available > 0 &&
                        (!staff || can("refunds.request")) && (
                            <details className="panel">
                                <summary>Request refund</summary>
                                {form(
                                    "requestRefund",
                                    "Request refund",
                                    <>
                                        <Amount
                                            value={available}
                                            max={available}
                                        />
                                        <Reason />
                                    </>,
                                )}
                            </details>
                        )}
                </div>
            </div>
        </div>
    );
}
