/** The server renders this partial with Blade's HTML escaping for both versions. */
export default function Guide({ article }: { article: string }) {
    return <div dangerouslySetInnerHTML={{ __html: article }} />;
}
