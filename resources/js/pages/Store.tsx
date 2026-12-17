import { Cards, Wishlist, Bag, Collection, Detail } from "../Shopping";
import { Link } from "@inertiajs/react";
import { ArrowUpRight, MapPin } from "lucide-react";
import { hasBranchPhone, money, useShop } from "../shared";
import { useSuitSlot } from "../theme";
import Showroom from "../Showroom";
import "../../css/shop.css";

type Shop = {
    timezone: string;
    id: number;
    name: string;
    phone: string;
    address: string;
    opens_at: string;
    closes_at: string;
    closed_days: string;
    pickup: boolean;
    delivery: boolean;
    delivery_fee: number;
};
export type Variant = {
    id: number;
    sku: string;
    price: number;
    stock: Record<number, number>;
    size: string;
};
export type Product = {
    id: number;
    slug: string;
    name: string;
    collection: string;
    description: string;
    brand: string;
    material: string;
    fit: string;
    image: string;
    category: string;
    price: number;
    showroom: string;
    color: string;
    care: string;
    size_system: string;
    included: string;
    variants: Variant[];
    attributes: Record<string, any>;
    gallery: { url: string; alt: string }[];
};
export type Props = {
    products: Product[];
    locations: Shop[];
    looks: { suit: string; shoe: string; image: string }[];
    view: string;
    slug: string;
    category: string;
    query: string;
};
function Workbench({ visit = false }: { visit?: boolean }) {
    const slot = useSuitSlot();
    const { brand } = useShop();
    const custom =
        visit &&
        brand.tailoring_image &&
        brand.tailoring_image !== "/showroom/products/suit-blue.webp"
            ? brand.tailoring_image
            : brand["workshop_" + slot];
    const path = "/showroom/workshop/" + slot,
        version = window.butikSuit.media;
    const Heading = visit ? "h1" : "h2";
    return (
        <section
            className={"workbench " + (visit ? "visit-banner" : "tailor-link")}
        >
            <img
                loading={visit ? "eager" : "lazy"}
                src={custom || path + ".webp"}
                srcSet={
                    custom
                        ? undefined
                        : path +
                          "-sm.webp" +
                          version +
                          " 828w, " +
                          path +
                          ".webp" +
                          version +
                          " 1620w"
                }
                sizes="100vw"
                key={custom || slot}
                alt=""
                onError={(e) => (e.currentTarget.style.visibility = "hidden")}
            />
            <div>
                <div className="collection-title">
                    {visit ? brand.name + " · Tailoring" : brand.workshop_label}
                </div>
                <Heading>{brand.workshop_title}</Heading>
                {visit && <p>{brand.intro}</p>}
                <Link className="book-link" href="/book">
                    Book a measurement <ArrowUpRight />
                </Link>
            </div>
        </section>
    );
}
function Visit({ locations, products }: Props) {
    const { brand } = useShop();
    const examples = products.filter((p) => p.category === "tailoring");
    const day = ["", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    return (
        <div className="page stack">
            <Workbench visit />
            <div className="grid3">
                {[
                    [
                        "01",
                        "Meet your tailor",
                        "Choose a branch and time or walk in. We take your measurements at the shop.",
                    ],
                    [
                        "02",
                        "Choose the details",
                        "Agree on fabric, price, fittings and a collection date before you pay a deposit.",
                    ],
                    [
                        "03",
                        "Try it on",
                        "Return for fittings and adjustments. We’ll let you know when your suit is ready.",
                    ],
                ].map(([number, title, text]) => (
                    <div className="stack panel" key={number}>
                        <div className="eyebrow">{number}</div>
                        <h2>{title}</h2>
                        <p>{text}</p>
                    </div>
                ))}
            </div>
            {!!examples.length && <Cards products={examples} />}
            <h2>{"Our branches"}</h2>
            <p>{brand.about}</p>
            <div className="grid2">
                {locations.map((b) => (
                    <section className="stack panel" key={b.id}>
                        <div className="between">
                            <h2>{b.name}</h2>
                            <MapPin />
                        </div>
                        <p>{b.address}</p>
                        <div>
                            <b>
                                {b.opens_at.slice(0, 5)} –{" "}
                                {b.closes_at.slice(0, 5)}
                            </b>{" "}
                            · {b.timezone}
                            <br />
                            {JSON.parse(b.closed_days).length
                                ? "Closed " +
                                  JSON.parse(b.closed_days)
                                      .map((n: number) => day[n])
                                      .join(", ")
                                : "Open daily"}
                        </div>
                        <div className="row">
                            {hasBranchPhone(b.phone) && (
                                <a className="linky" href={"tel:" + b.phone}>
                                    {b.phone}
                                </a>
                            )}
                            {b.pickup && <span className="badge">Pickup</span>}
                            {b.delivery && (
                                <span className="badge">
                                    Delivery · {money(b.delivery_fee)}
                                </span>
                            )}
                        </div>
                    </section>
                ))}
            </div>
            <section id="policies" className="panel stack">
                <h2>Shop policies</h2>
                {[brand.policies, brand.pickup, brand.delivery].map(
                    (text, i) => (
                        <p key={i} style={{ whiteSpace: "pre-wrap" }}>
                            {text}
                        </p>
                    ),
                )}
            </section>
        </div>
    );
}
export default function Store(props: Props) {
    const { brand } = useShop();
    switch (props.view) {
        case "wishlist":
            return <Wishlist {...props} />;
        case "piece":
            return <Detail {...props} />;
        case "bag":
            return <Bag {...props} />;
        case "collection":
            return <Collection {...props} />;
        case "visit":
            return <Visit {...props} />;
        default:
            const featured = props.products
                .filter(
                    (p) =>
                        p.category !== "tailoring" &&
                        (!brand.featured_collection ||
                            p.collection === brand.featured_collection),
                )
                .slice(0, 6);
            return (
                <>
                    <Showroom {...props} />
                    {brand.show_collection && featured.length > 0 && (
                        <section className="home-edit">
                            <div className="page-head">
                                <h2>Shop the pieces</h2>
                                <Link className="row" href="/collection">
                                    All pieces <ArrowUpRight size={20} />
                                </Link>
                            </div>{" "}
                            <Cards products={featured} />
                        </section>
                    )}
                    {brand.show_tailoring && <Workbench />}
                </>
            );
    }
}
