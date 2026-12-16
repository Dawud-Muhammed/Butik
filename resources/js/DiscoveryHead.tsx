import "../css/discovery.css";
import { Head, usePage } from "@inertiajs/react";

type Metadata = {
    title: string;
    url: string;
    meta: Record<string, string>;
    json: object;
};

export default function DiscoveryHead() {
    const { seo } = usePage<{ seo: Metadata | null }>().props;
    if (!seo) {
        return (
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex,nofollow"
                />
            </Head>
        );
    }
    return (
        <Head title={seo.title}>
            <link head-key="canonical" rel="canonical" href={seo.url} />
            {Object.entries(seo.meta).map(([key, content]) => (
                <meta
                    key={key}
                    head-key={key}
                    {...(key.startsWith("og:")
                        ? { property: key }
                        : { name: key })}
                    content={content}
                />
            ))}
            <script head-key="facts" type="application/ld+json">
                {JSON.stringify(seo.json).replaceAll("<", "\\u003c")}
            </script>
        </Head>
    );
}
