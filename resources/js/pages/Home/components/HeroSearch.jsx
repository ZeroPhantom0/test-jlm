// resources/js/pages/Home/components/HeroSearch.jsx
// "Find your perfect space to stay." — photo hero with a search bar that
// applies its choices to the room browser below (Explore).
import React, { useEffect, useState } from "react";
import { LIMITS } from "../../../utils/inputLimits";
import Dropdown from "./Dropdown";

export const PRICE_OPTIONS = [
    { value: "recommended", label: "Any Price" },
    { value: "price_asc", label: "Lower Price" },
    { value: "price_desc", label: "Higher Price" },
];

export const TYPE_OPTIONS = [
    { value: "", label: "All Types" },
    { value: "Solo Room", label: "Solo Room" },
    { value: "Barkada Room", label: "Barkada Room" },
    { value: "Bedspace", label: "Bedspace" },
];

export const AVAILABILITY_OPTIONS = [
    { value: "", label: "Any Status" },
    { value: "available", label: "Available" },
    { value: "reserved", label: "Reserved" },
    { value: "occupied", label: "Partly occupied" },
];

const fromFilters = (f) => ({
    search: f.search || "",
    sort: ["price_asc", "price_desc"].includes(f.sort) ? f.sort : "recommended",
    type: f.type?.length === 1 ? f.type[0] : "",
    availability: f.availability || "",
});

export default function HeroSearch({ firstName, filters, onExplore }) {
    const [form, setForm] = useState(() => fromFilters(filters));
    // Keep in step when the browser's own filters change
    useEffect(() => setForm(fromFilters(filters)), [filters.search, filters.sort, filters.type, filters.availability]); // eslint-disable-line react-hooks/exhaustive-deps

    const set = (k) => (v) => setForm((f) => ({ ...f, [k]: v }));
    const submit = (e) => {
        e.preventDefault();
        onExplore({
            search: form.search.trim(),
            sort: form.sort,
            type: form.type ? [form.type] : [],
            availability: form.availability || null,
        });
    };

    return (
        <section className="relative overflow-hidden bg-[#001d4c] text-white" aria-labelledby="dash-hero-title">
            <img src="/images/hero-bg.jpg" alt="" aria-hidden="true"
                className="absolute inset-0 w-full h-full object-cover" />
            <div className="absolute inset-0 bg-gradient-to-r from-[#001d4c]/90 via-[#001d4c]/70 to-[#001d4c]/35" aria-hidden="true" />

            {/* Fills the first screen under the sticky navbar (72px); search bar sits at the bottom */}
            <div className="relative max-w-[1440px] mx-auto px-4 md:px-6 xl:px-8 pt-12 pb-8 sm:pb-12 min-h-[max(560px,calc(100dvh-72px))] flex flex-col">
                <div className="flex-1 flex flex-col justify-center">
                    <p className="text-[14px] sm:text-[15px] text-white/85 mb-3 rb-fade-up">Welcome back, {firstName}!</p>
                    <h1 id="dash-hero-title" className="font-extrabold tracking-tight leading-[1.1] text-[32px] sm:text-[42px] lg:text-[50px] rb-fade-up">
                        Find your perfect
                        <span className="block text-[#FF8A1F]">space to stay.</span>
                    </h1>
                    <p className="mt-4 max-w-[540px] text-[14px] sm:text-[16px] leading-relaxed text-white/80">
                        Discover spaces designed for every way of living, whether you need a quiet solo retreat or a lively group stay.
                    </p>
                </div>

                {/* ── Search bar — spans end-to-end with outer margin ── */}
                <form onSubmit={submit} role="search" aria-label="Search rooms"
                    className="mt-10 w-full bg-white text-slate-900 rounded-2xl shadow-xl p-2 flex flex-col lg:flex-row lg:items-stretch gap-1 lg:gap-0">
                    <label className="relative flex items-center lg:flex-[2.4] min-w-0">
                        <span className="sr-only">Search rooms</span>
                        <i className="fa-solid fa-magnifying-glass absolute left-4 text-slate-400 text-[17px]" aria-hidden="true" />
                        <input type="search" value={form.search} onChange={(e) => set("search")(e.target.value)}
                            maxLength={LIMITS.SEARCH} placeholder="Search by room number, type, or floor…" autoComplete="off"
                            className="w-full h-14 pl-12 pr-4 rounded-xl bg-transparent text-[15px] sm:text-[16px] placeholder-slate-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#FF8A1F]" />
                    </label>

                    {/* Phone: stacked rows · Tablet: 3 across · Desktop: inline with the search box */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 lg:flex-[3] min-w-0 border-t lg:border-t-0 lg:border-l border-slate-200
                        divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                        <div className="py-1 sm:px-1 flex items-center"><Dropdown id="hero-price" variant="hero" label="Price" value={form.sort} onChange={set("sort")} options={PRICE_OPTIONS} /></div>
                        <div className="py-1 sm:px-1 flex items-center"><Dropdown id="hero-type" variant="hero" label="Room Type" value={form.type} onChange={set("type")} options={TYPE_OPTIONS} /></div>
                        <div className="py-1 sm:px-1 flex items-center"><Dropdown id="hero-availability" variant="hero" label="Availability" value={form.availability} onChange={set("availability")} options={AVAILABILITY_OPTIONS} /></div>
                    </div>

                    <button type="submit"
                        className="rb-btn shrink-0 h-14 px-7 rounded-xl bg-[#FF8A1F] hover:bg-[#F07C00] active:bg-[#E06800] text-white text-[15px] font-bold inline-flex items-center justify-center gap-2 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#FF8A1F] mt-1 lg:mt-0 lg:ml-1 lg:self-center">
                        Explore <i className="fa-solid fa-arrow-right text-[13px]" aria-hidden="true" />
                    </button>
                </form>
            </div>
        </section>
    );
}