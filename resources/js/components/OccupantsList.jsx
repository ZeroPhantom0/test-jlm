// resources/js/components/OccupantsList.jsx
// Barkada group on a room change request: lead guest + companions.
// `occupants` = RoomChangeRequest::occupantsSummary() ({ total, lead, companions }) or null.
import React from "react";

export default function OccupantsList({ occupants, title = "Occupants" }) {
    if (!occupants) return null;
    const companions = occupants.companions || [];

    return (
        <div>
            <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-2">
                {title} · {occupants.total} pax
            </div>
            <ul className="bg-blue-50/60 border border-blue-100 rounded-xl divide-y divide-blue-100 text-[13px]">
                <li className="flex items-center gap-2.5 px-4 py-2.5">
                    <i className="fa-solid fa-user text-blue-500 w-4 text-center" aria-hidden="true" />
                    <span className="font-semibold text-slate-800">{occupants.lead}</span>
                    <span className="ml-auto text-[11px] font-semibold text-blue-600">Lead guest</span>
                </li>
                {companions.map((name, i) => (
                    <li key={i} className="flex items-center gap-2.5 px-4 py-2.5">
                        <i className="fa-solid fa-user-group text-slate-400 w-4 text-center" aria-hidden="true" />
                        <span className="text-slate-700">{name}</span>
                        <span className="ml-auto text-[11px] text-slate-400">Companion {i + 1}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
