import { Link, Head } from "@inertiajs/react";
import { useState } from "react";
import { useShop, money, region, step } from "../shared";
import { Post, Field, Fold, qty, stamp, type Row } from "./WorkshopForms";

export function Receipt({ job }: { job?: number }) {
    const { can } = useShop();
    return (
        <Fold title={job ? "Receive customer cloth" : "Receive materials"}>
            <Post
                url="/desk/materials"
                hidden={{ job_id: job ?? "" }}
                button="Save receipt"
            >
                <div className="grid3">
                    <Field name="code" label="Unique roll or lot code" />
                    <Field
                        name="description"
                        label="Fabric or trim"
                        placeholder="Colour, weave & composition"
                    />
                    <Field name="lot" label="Dye lot" optional />
                    <Field
                        name="quantity"
                        label="Quantity"
                        type="number"
                        step={0.001}
                        min={0.001}
                    />
                    <label>
                        Unit
                        <select name="unit">
                            <option value="m">Metres</option>
                            <option value="pc">Pieces</option>
                        </select>
                    </label>
                    <Field
                        name="width"
                        label="Width (cm)"
                        type="number"
                        min={1}
                        optional
                    />
                    <Field name="location" label="Storage location" />
                    <Field
                        name="condition"
                        label="Condition"
                        placeholder="Note visible defects"
                    />
                    <Field
                        name="reference"
                        label={
                            job ? "Owner acknowledgement" : "Delivery reference"
                        }
                        optional={!job}
                    />
                    {!job && (
                        <>
                            <Field name="supplier" label="Supplier" optional />
                            {can("stock.see_cost") && (
                                <Field
                                    name="cost"
                                    label={
                                        "Unit cost (" + region().currency + ")"
                                    }
                                    type="number"
                                    step={Number(step())}
                                    min={0}
                                    optional
                                />
                            )}
                        </>
                    )}
                </div>
            </Post>
        </Fold>
    );
}
export default function Materials({
    rolls,
    moves,
}: {
    rolls: Row[];
    moves: Row[];
}) {
    const { can, branch } = useShop();
    const [filter, setFilter] = useState("");
    const list = rolls.filter((r) =>
        [r.code, r.description, r.lot, r.location, r.number]
            .join(" ")
            .toLowerCase()
            .includes(filter.toLowerCase()),
    );
    const visibleCodes = new Set(list.map((r) => r.code));
    return (
        <div className="page stack wm-board">
            <Head title="Materials" />
            <div className="page-head">
                <div>
                    <p className="eyebrow">{branch?.name} · Workshop</p>
                    <h1>Materials</h1>
                </div>
                {can("materials.reserve") && (
                    <Link className="btn secondary" href="/desk/tailoring">
                        Reserve for a ticket
                    </Link>
                )}
            </div>
            {can("stock.receive") && <Receipt />}
            <div className="panel stack">
                <label>
                    Find a material
                    <input
                        type="search"
                        value={filter}
                        placeholder="Roll code, lot, location or ticket"
                        onChange={(e) => setFilter(e.target.value)}
                    />
                </label>
                <div
                    className="table-wrap material-list"
                    role="region"
                    tabIndex={0}
                    aria-label="Material inventory"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Material</th>
                                <th>Location</th>
                                <th>Owner</th>
                                <th>On hand</th>
                                <th>Held</th>
                                <th>Available</th>
                                {can("stock.see_cost") && <th>Unit cost</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {list.map((r) => (
                                <tr key={r.id}>
                                    <td>
                                        <strong>{r.code}</strong> ·{" "}
                                        {r.description}
                                        <br />
                                        <small>
                                            {[
                                                r.lot,
                                                r.width ? r.width + " cm" : "",
                                                r.condition,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </small>
                                    </td>
                                    <td>{r.location}</td>
                                    <td>
                                        {r.number ?? "Shop"}
                                        {r.receipt && (
                                            <div>
                                                <a
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="linky"
                                                    href={
                                                        "/documents/" +
                                                        r.receipt
                                                    }
                                                >
                                                    Fabric receipt
                                                </a>
                                            </div>
                                        )}
                                    </td>
                                    <td>{qty(r.on_hand, r.unit)}</td>
                                    <td>{qty(r.reserved, r.unit)}</td>
                                    <td>
                                        {qty(r.on_hand - r.reserved, r.unit)}
                                    </td>
                                    {can("stock.see_cost") && (
                                        <td>
                                            {r.cost == null
                                                ? "—"
                                                : money(r.cost)}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!list.length && <p role="status">No materials found.</p>}
            </div>
            <Fold
                title="Movement ledger"
                sub="Receipts, issues, usage and returns"
            >
                {moves
                    .filter((m) => visibleCodes.has(m.code))
                    .map((m) => (
                        <div className="wm-entry" key={m.id}>
                            <p>
                                <b>
                                    {m.code} · {m.action}
                                </b>{" "}
                                · {qty(m.quantity, m.unit)} ·{" "}
                                {m.number ?? "Shop"}
                            </p>
                            <small>
                                {stamp(m.created_at)} · {m.name} · {m.note}
                            </small>
                        </div>
                    ))}
            </Fold>
        </div>
    );
}
