import { Head, Link } from "@inertiajs/react";

export default function Missing({
    heading,
    message,
    status = 404,
    target,
    label,
}: {
    heading: string;
    message: string;
    status?: number;
    target?: string;
    label?: string;
}) {
    return (
        <section className="page stack reading">
            <Head title={heading} />
            <span className="eyebrow">{status}</span>
            <h1>{heading}</h1>
            <p>{message}</p>
            {target ? (
                <div>
                    <Link href={target} className="btn">
                        {label}
                    </Link>
                </div>
            ) : (
                <div className="row">
                    <Link className="btn" href="/collection">
                        Browse the collection
                    </Link>
                    <Link className="btn secondary" href="/guides">
                        Shopping guides
                    </Link>
                </div>
            )}
        </section>
    );
}
