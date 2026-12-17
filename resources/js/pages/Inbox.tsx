import { useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import { ArrowLeft, ArrowUpRight, CheckCheck, MailOpen } from "lucide-react";
import { useShop, localDate, region } from "../shared";

type Message = {
    id: number;
    title: string;
    body: string;
    url: string;
    created_at: string;
    read_at: string | null;
};
type Messages = {
    data: Message[];
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};

export default function Inbox({ messages }: { messages: Messages }) {
    const { user, unread } = useShop();
    const customer = user?.kind === "customer";
    const title = "Inbox";
    const [pending, setPending] = useState(false);
    function read(id?: number, url?: string) {
        if (pending) return;
        setPending(true);
        router.post("/inbox/read", id ? { id } : {}, {
            preserveScroll: true,
            onFinish: () => setPending(false),
            onSuccess: () => {
                if (url) router.visit(url);
            },
        });
    }
    return (
        <main className="page stack">
            <Head title={title} />
            <div className="row">
                <Link className="row" href={customer ? "/account" : "/desk"}>
                    <ArrowLeft size={16} />
                    {customer ? "My account" : "Overview"}
                </Link>
            </div>
            <header className="page-head">
                <div>
                    <span className="eyebrow">
                        {unread} {"unread"}
                    </span>
                    <h1>{title}</h1>
                </div>
                {!!unread && (
                    <button
                        disabled={pending}
                        className="btn secondary sm"
                        onClick={() => read()}
                    >
                        <CheckCheck size={17} /> {"Mark all as read"}
                    </button>
                )}
            </header>
            <section aria-busy={pending} className="panel">
                {messages.data.map((m) => (
                    <article className="noteline stack" key={m.id}>
                        <div className="between">
                            <div className="row">
                                <h3>{m.title}</h3>
                                {!m.read_at && (
                                    <span className="badge">{"New"}</span>
                                )}
                            </div>
                            <small className="muted">
                                {localDate(m.created_at)} {region().timezone}
                            </small>
                        </div>
                        <p
                            style={{
                                whiteSpace: "pre-line",
                                overflowWrap: "anywhere",
                            }}
                        >
                            {m.body}
                        </p>
                        <div className="row">
                            {m.url && /^\/(?![\\/])/.test(m.url) && (
                                <button
                                    disabled={pending}
                                    className="btn sm secondary"
                                    onClick={() =>
                                        m.read_at
                                            ? router.visit(m.url)
                                            : read(m.id, m.url)
                                    }
                                >
                                    {"View details"} <ArrowUpRight size={15} />
                                </button>
                            )}
                            {!m.read_at && (
                                <button
                                    disabled={pending}
                                    className="linky"
                                    onClick={() => read(m.id)}
                                >
                                    {"Mark as read"}
                                </button>
                            )}
                        </div>
                    </article>
                ))}
                {!messages.total && (
                    <div className="noteline stack">
                        <MailOpen size={30} />
                        <h2>{"No messages yet"}</h2>
                        <p className="muted">
                            {"Important updates will appear here."}
                        </p>
                    </div>
                )}
            </section>
            <div className="between">
                {messages.prev_page_url && (
                    <Link
                        className="btn secondary sm"
                        href={messages.prev_page_url}
                    >
                        {"Previous"}
                    </Link>
                )}
                {messages.next_page_url && (
                    <Link
                        className="btn secondary sm"
                        href={messages.next_page_url}
                    >
                        {"Next"}
                    </Link>
                )}
            </div>
        </main>
    );
}
