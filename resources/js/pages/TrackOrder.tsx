import { Head } from "@inertiajs/react";
import { hasBranchPhone, money } from "../shared";
import { MapPin, Phone } from "lucide-react";
export default function TrackOrder({ order, branch }: any) {
    return (
        <div className="page stack">
            <Head title={order.number}>
                <meta name="robots" content="noindex,nofollow" />
            </Head>
            <div className="eyebrow">
                {branch.name} /{" "}
                {order.kind === "tailoring"
                    ? "Made to measure"
                    : "In-store order"}
            </div>
            <h1>{order.number}</h1>
            <section className="panel stack">
                <div className="between">
                    <h2>Order progress</h2>
                    <span className="badge">{order.status}</span>
                </div>
                <p>
                    {order.status === "completed" && order.method === "delivery"
                        ? "Handed to the delivery representative. Contact the branch for details."
                        : order.status === "ready"
                          ? "Contact the branch to arrange collection."
                          : "For information about this order, contact the branch and quote your order number."}
                </p>
                <div className="between">
                    <span>Total</span>
                    <b>{money(order.total, order.receipt_header)}</b>
                </div>
                <div className="between">
                    <span>Received</span>
                    <b>{money(order.paid, order.receipt_header)}</b>
                </div>
                {order.refunded > 0 && (
                    <div className="between">
                        <span>Refunded</span>
                        <b>{money(order.refunded, order.receipt_header)}</b>
                    </div>
                )}
                <div className="row">
                    <MapPin size={17} />
                    {branch.address}
                    {hasBranchPhone(branch.phone) && (
                        <>
                            <Phone size={17} />
                            <a href={"tel:" + branch.phone}>{branch.phone}</a>
                        </>
                    )}
                </div>
                <small>Keep this read-only link private.</small>
            </section>
        </div>
    );
}
