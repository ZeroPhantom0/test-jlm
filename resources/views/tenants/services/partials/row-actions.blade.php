{{--
    View / Cancel buttons for a service request row or card.
    The page's React modals listen for clicks on these classes (delegated, via closest()).
    @param int         $id
    @param string      $viewClass    e.g. view-details-btn
    @param string|null $cancelClass  null → request is view-only
    @param bool        $labels       show text labels (mobile cards)
--}}
@php $labels = $labels ?? false; @endphp
<div class="flex items-center {{ $labels ? 'justify-start gap-2' : 'justify-end gap-1' }}">
    <button type="button" data-request-id="{{ $id }}" title="View details" aria-label="View details"
        class="{{ $viewClass }} inline-flex items-center gap-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-orange-400 {{ $labels ? 'px-3 py-2 text-[12.5px] font-semibold border border-slate-200' : 'w-9 h-9 justify-center' }}">
        <i class="fa-regular fa-eye"></i>@if ($labels) View details @endif
    </button>
    @if ($cancelClass)
        <button type="button" data-request-id="{{ $id }}" title="Cancel request" aria-label="Cancel request"
            class="{{ $cancelClass }} inline-flex items-center gap-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 {{ $labels ? 'px-3 py-2 text-[12.5px] font-semibold border border-slate-200' : 'w-9 h-9 justify-center' }}">
            <i class="fa-regular fa-circle-xmark"></i>@if ($labels) Cancel @endif
        </button>
    @endif
</div>
