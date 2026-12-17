export function Mark({ brand }: { brand: Record<string, any> }) {
    if (brand.logo) return <img src={brand.logo} alt="" />;
    const mark = brand.monogram || brand.name.slice(0, 1);
    return mark === "B" ? (
        <svg
            viewBox="0 0 54 46"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.85"
            aria-hidden="true"
        >
            <path d="M3 3h30c18 0 16 19 1 19H18C-3 22-4 43 14 43h23c20 0 19-21-4-21H17M12 3v40m6 0V3" />
        </svg>
    ) : (
        <b aria-hidden="true">{mark}</b>
    );
}
