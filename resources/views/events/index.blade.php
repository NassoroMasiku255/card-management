@extends('layouts.app')

@section('title', 'Events')

@section('content')
@php
    $today = now()->startOfDay();
    $activeUpcomingCount = $events->filter(fn ($e) => $e->isActiveUpcoming())->count();
    $closedCount = $events->where('status', 'completed')->count();
    $recentlyPassedCount = $events->filter(fn ($e) => $e->isRecentlyPassed())->count();
    $draftCount = $events->where('status', 'draft')->count();
    $cancelledCount = $events->where('status', 'cancelled')->count();

    $totalGuestsAll = $events->sum('guests_count');
    $totalInvitationsAll = $events->sum('invitations_count');
    $totalSent = $events->sum('invitations_sent_count');
    $totalAttending = $events->sum('rsvp_attending_count');
    $totalCheckedIn = $events->sum('checked_in_count');
    $totalPledged = (float) $events->sum('total_pledged');
    $deliveryRate = $totalInvitationsAll > 0 ? (int) round(($totalSent / $totalInvitationsAll) * 100) : 0;
    $collectionRate = $totalPledged > 0
        ? (int) min(100, round(((float) $events->sum('total_paid') / $totalPledged) * 100))
        : 0;

    $initialSearch = trim((string) request('q', ''));
    $initialDateFilter = (string) request('timeframe', 'all');
    $initialOwnerFilter = (string) request('owner', 'all');
    $initialSort = (string) request('sort', 'date_asc');

    $matchesInitialFilter = function ($event) use ($initialFilter) {
        return match ($initialFilter) {
            'active' => $event->isActiveUpcoming(),
            'closed' => $event->status === 'completed',
            'past' => $event->isRecentlyPassed(),
            'draft' => $event->status === 'draft',
            'cancelled' => $event->status === 'cancelled',
            default => true,
        };
    };

    $initialVisibleCount = $events->filter($matchesInitialFilter)->count();

    $money = function ($amount) {
        $amount = (float) $amount;
        if ($amount >= 1000000) return number_format($amount / 1000000, 1).'M';
        if ($amount >= 1000) return number_format($amount / 1000, 0).'K';
        return number_format($amount);
    };
@endphp

<!-- Header -->
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-display text-2xl font-bold leading-tight text-surface-900 sm:text-3xl">Events</h1>
        <p class="mt-1.5 max-w-xl text-sm text-surface-500">
            Create and manage invitations, guests, contributions and check-in for every celebration.
        </p>
    </div>
    <a href="{{ route('events.create') }}" class="btn btn-primary">
        <i class="fas fa-plus"></i> New Event
    </a>
</div>

<!-- Key numbers -->
<div class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-surface-200 bg-surface-200 shadow-soft lg:grid-cols-4">
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Events</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ $events->count() }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $activeUpcomingCount }} active · {{ $closedCount }} closed</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Guests</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($totalGuestsAll) }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ number_format($totalAttending) }} attending</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Invitations</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($totalSent) }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $deliveryRate }}% delivered</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Pledged</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">TZS {{ $money($totalPledged) }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $collectionRate }}% collected · {{ number_format($totalCheckedIn) }} checked in</p>
    </div>
</div>

<!-- Search + filters -->
<div class="card-surface mb-5 space-y-3 p-3 sm:p-4">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
        <div class="relative flex-1">
            <i class="fas fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-surface-400"></i>
            <input type="text" id="event-search" value="{{ $initialSearch }}"
                placeholder="Search by event name, location, hall, date{{ auth()->user()->isAdmin() ? ', or owner' : '' }}..."
                class="input-field pl-10 pr-9" autocomplete="off">
            <button type="button" id="clear-search"
                class="{{ $initialSearch === '' ? 'hidden ' : '' }}absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md p-1 text-surface-400 transition hover:bg-surface-100 hover:text-surface-700"
                title="Clear search" aria-label="Clear search">
                <i class="fas fa-xmark text-xs"></i>
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select id="date-filter" class="input-field w-auto py-2 text-xs font-medium" aria-label="Filter by date">
                <option value="all" {{ $initialDateFilter === 'all' ? 'selected' : '' }}>All dates</option>
                <option value="today" {{ $initialDateFilter === 'today' ? 'selected' : '' }}>Today</option>
                <option value="week" {{ $initialDateFilter === 'week' ? 'selected' : '' }}>Next 7 days</option>
                <option value="month" {{ $initialDateFilter === 'month' ? 'selected' : '' }}>Next 30 days</option>
                <option value="quarter" {{ $initialDateFilter === 'quarter' ? 'selected' : '' }}>Next 3 months</option>
                <option value="past" {{ $initialDateFilter === 'past' ? 'selected' : '' }}>Past dates</option>
            </select>

            @if(auth()->user()->isAdmin() && $owners->isNotEmpty())
            <select id="owner-filter" class="input-field w-auto py-2 text-xs font-medium" aria-label="Filter by event owner">
                <option value="all" {{ $initialOwnerFilter === 'all' ? 'selected' : '' }}>All owners</option>
                @foreach($owners as $owner)
                <option value="{{ $owner->id }}" {{ $initialOwnerFilter === (string) $owner->id ? 'selected' : '' }}>
                    {{ $owner->name }}
                </option>
                @endforeach
            </select>
            @endif

            <select id="sort-filter" class="input-field w-auto py-2 text-xs font-medium" aria-label="Sort events">
                <option value="date_asc" {{ $initialSort === 'date_asc' ? 'selected' : '' }}>Soonest date first</option>
                <option value="date_desc" {{ $initialSort === 'date_desc' ? 'selected' : '' }}>Latest date first</option>
                <option value="guests_desc" {{ $initialSort === 'guests_desc' ? 'selected' : '' }}>Most guests</option>
                <option value="paid_desc" {{ $initialSort === 'paid_desc' ? 'selected' : '' }}>Highest collected</option>
                <option value="name_asc" {{ $initialSort === 'name_asc' ? 'selected' : '' }}>Name (A–Z)</option>
            </select>

            <button type="button" id="reset-filters"
                class="hidden inline-flex items-center gap-1.5 rounded-lg border border-surface-200 px-2.5 py-2 text-xs font-medium text-surface-600 transition hover:bg-surface-50 hover:text-surface-900">
                <i class="fas fa-rotate-left text-[10px]"></i> Reset
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-surface-100 pt-3">
        <div class="flex flex-wrap items-center gap-1.5" id="status-filters">
            <button type="button" data-filter="active" class="filter-pill {{ $initialFilter === 'active' ? 'filter-pill-active' : '' }}">
                Active <span class="opacity-60">({{ $activeUpcomingCount }})</span>
            </button>
            <button type="button" data-filter="closed" class="filter-pill {{ $initialFilter === 'closed' ? 'filter-pill-active' : '' }}">
                Closed <span class="opacity-60">({{ $closedCount }})</span>
            </button>
            @if($recentlyPassedCount > 0 || $initialFilter === 'past')
            <button type="button" data-filter="past" class="filter-pill {{ $initialFilter === 'past' ? 'filter-pill-active' : '' }}">
                Recently Passed <span class="opacity-60">({{ $recentlyPassedCount }})</span>
            </button>
            @endif
            @if($draftCount > 0 || $initialFilter === 'draft')
            <button type="button" data-filter="draft" class="filter-pill {{ $initialFilter === 'draft' ? 'filter-pill-active' : '' }}">
                Draft <span class="opacity-60">({{ $draftCount }})</span>
            </button>
            @endif
            @if($cancelledCount > 0 || $initialFilter === 'cancelled')
            <button type="button" data-filter="cancelled" class="filter-pill {{ $initialFilter === 'cancelled' ? 'filter-pill-active' : '' }}">
                Cancelled <span class="opacity-60">({{ $cancelledCount }})</span>
            </button>
            @endif
            <button type="button" data-filter="all" class="filter-pill {{ $initialFilter === 'all' ? 'filter-pill-active' : '' }}">
                All <span class="opacity-60">({{ $events->count() }})</span>
            </button>
        </div>
        <p class="text-[11px] text-surface-400">
            <i class="fas fa-clock mr-1"></i>Events auto-close {{ \App\Models\Event::AUTO_CLOSE_AFTER_DAYS }} days after their date
        </p>
    </div>
</div>

@if($events->isEmpty())
<div class="card-surface px-6 py-16 text-center">
    <p class="text-sm font-medium text-surface-700">No events created yet</p>
    <p class="mt-1 text-xs text-surface-400">Start by creating your first event — it only takes a minute.</p>
    <a href="{{ route('events.create') }}" class="btn btn-primary btn-sm mt-4"><i class="fas fa-plus"></i> Create Event</a>
</div>
@else

<!-- Empty filter / search result state -->
<div id="no-results" class="{{ $initialVisibleCount > 0 ? 'hidden ' : '' }}card-surface mb-4 px-6 py-12 text-center">
    <p id="no-results-title" class="text-sm font-medium text-surface-700">
        {{ $initialFilter === 'active' ? 'No active upcoming events' : 'No events match your filters' }}
    </p>
    <p id="no-results-subtitle" class="mt-1 text-xs text-surface-400">
        {{ $initialFilter === 'active' ? 'Only events whose date has not yet passed are shown by default.' : 'Try a different search term, date range, or status filter.' }}
    </p>
    <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
        @if($closedCount > 0)
        <button type="button" id="empty-view-closed" class="btn btn-secondary btn-sm">
            <i class="fas fa-box-archive text-xs"></i> View Closed ({{ $closedCount }})
        </button>
        @endif
        <button type="button" id="empty-view-all" class="btn btn-secondary btn-sm">
            Show All Events ({{ $events->count() }})
        </button>
    </div>
</div>

<div class="mb-3 flex items-center justify-between">
    <p id="result-count" class="text-xs font-medium text-surface-400">Showing {{ $initialVisibleCount }} {{ Str::plural('event', $initialVisibleCount) }}</p>
    <p class="text-xs text-surface-400">Select an event to manage it</p>
</div>

<div class="space-y-3" id="events-grid">
    @foreach($events as $event)
    @php
        $accent = $event->card_accent_color ?: '#e11d48';
        $eventDay = $event->event_date->copy()->startOfDay();
        $daysDiff = (int) $today->diffInDays($eventDay, false);
        $isActiveUpcoming = $event->isActiveUpcoming();
        $isRecentlyPassed = $event->isRecentlyPassed();
        $isClosed = $event->status === 'completed';
        $daysUntilAutoClose = $event->daysUntilAutoClose();
        $searchBlob = strtolower(trim(
            $event->name.' '.
            $event->location.' '.
            $event->hall.' '.
            ($event->user?->name ?? '').' '.
            $event->event_date->format('Y-m-d d M Y F')
        ));
        $cover = $event->cover_image_url;
        $delivery = $event->invitations_count > 0 ? (int) round(($event->invitations_sent_count / $event->invitations_count) * 100) : 0;
        $checkin = $event->guests_count > 0 ? (int) round(($event->checked_in_count / $event->guests_count) * 100) : 0;
        $pledged = (float) $event->total_pledged;
        $paid = (float) $event->total_paid;
        $collection = $pledged > 0 ? (int) min(100, round(($paid / $pledged) * 100)) : 0;
        $quickLink = 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-surface-600 transition hover:bg-surface-100 hover:text-surface-900';
        $initiallyVisible = $matchesInitialFilter($event);
    @endphp
    <div class="event-card card-surface overflow-hidden transition hover:border-surface-300"
        style="{{ $initiallyVisible ? '' : 'display: none;' }}"
        data-status="{{ $event->status }}"
        data-active-upcoming="{{ $isActiveUpcoming ? '1' : '0' }}"
        data-recently-passed="{{ $isRecentlyPassed ? '1' : '0' }}"
        data-days-diff="{{ $daysDiff }}"
        data-date-ts="{{ $eventDay->timestamp }}"
        data-owner-id="{{ $event->user_id ?? '' }}"
        data-guests="{{ (int) $event->guests_count }}"
        data-paid="{{ $paid }}"
        data-name="{{ strtolower($event->name) }}"
        data-search="{{ $searchBlob }}">

        <div class="flex flex-col gap-5 p-5 lg:flex-row lg:items-center">
            <!-- Date + details -->
            <div class="flex min-w-0 flex-1 items-start gap-4">
                <div class="flex h-16 w-16 shrink-0 flex-col items-center justify-center overflow-hidden rounded-xl border border-surface-200 bg-surface-50 text-center">
                    <span class="text-xl font-semibold leading-none text-surface-900">{{ $event->event_date->format('d') }}</span>
                    <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider" style="color: {{ $accent }};">{{ $event->event_date->format('M Y') }}</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge {{ $event->status === 'active' ? 'bg-green-100 text-green-700' : ($isClosed ? 'bg-blue-100 text-blue-700' : ($event->status === 'cancelled' ? 'bg-red-100 text-red-700' : 'bg-surface-100 text-surface-600')) }}">
                            {{ $isClosed ? 'Closed' : ucfirst($event->status) }}
                        </span>
                        <span class="badge bg-surface-100 text-surface-600">
                            @if($daysDiff > 0)
                            {{ $event->event_date->diffForHumans(null, true) }} left
                            @elseif($daysDiff === 0)
                            Today
                            @else
                            Past event
                            @endif
                        </span>
                        @if($isRecentlyPassed && $daysUntilAutoClose !== null)
                        <span class="badge bg-amber-100 text-amber-800">
                            Auto-closes in {{ $daysUntilAutoClose }} {{ Str::plural('day', $daysUntilAutoClose) }}
                        </span>
                        @endif
                        @if(auth()->user()->isAdmin() && $event->user)
                        <span class="inline-flex items-center gap-1.5 text-xs text-surface-400">
                            <i class="fas fa-user text-[10px]"></i>{{ $event->user->name }}
                        </span>
                        @endif
                    </div>
                    <div class="mt-2 flex min-w-0 items-center gap-2.5">
                        @if($cover)
                        <img src="{{ $cover }}" alt="" class="h-7 w-7 shrink-0 rounded-lg object-cover">
                        @endif
                        <a href="{{ route('events.show', $event) }}" class="block min-w-0 truncate font-display text-xl font-bold text-surface-900 transition hover:text-primary-600">{{ $event->name }}</a>
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-surface-500">
                        <span><i class="fas fa-calendar mr-1.5 text-surface-400"></i>{{ $event->event_date->format('l, d M Y') }}@if($event->event_time) · {{ $event->event_time }}@endif</span>
                        <span class="truncate"><i class="fas fa-location-dot mr-1.5 text-surface-400"></i>{{ $event->location }}@if($event->hall) · {{ $event->hall }}@endif</span>
                    </div>
                </div>
            </div>

            <!-- Numbers -->
            <div class="grid shrink-0 grid-cols-4 gap-4 border-t border-surface-100 pt-4 lg:w-[22rem] lg:border-l lg:border-t-0 lg:pl-5 lg:pt-0">
                <div>
                    <p class="text-[11px] font-medium text-surface-500">Guests</p>
                    <p class="mt-0.5 text-lg font-semibold tracking-tight text-surface-900">{{ number_format($event->guests_count) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-medium text-surface-500">Sent</p>
                    <p class="mt-0.5 text-lg font-semibold tracking-tight text-surface-900">{{ number_format($event->invitations_sent_count) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-medium text-surface-500">Attending</p>
                    <p class="mt-0.5 text-lg font-semibold tracking-tight text-surface-900">{{ number_format($event->rsvp_attending_count) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-medium text-surface-500">Checked in</p>
                    <p class="mt-0.5 text-lg font-semibold tracking-tight text-surface-900">{{ number_format($event->checked_in_count) }}</p>
                </div>
            </div>
        </div>

        <!-- Progress + actions -->
        <div class="flex flex-col gap-4 border-t border-surface-100 px-5 py-3.5 lg:flex-row lg:items-center">
            <div class="grid flex-1 gap-x-6 gap-y-3 sm:grid-cols-3">
                <div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-surface-500">Invitations delivered</span>
                        <span class="font-semibold text-surface-700">{{ $delivery }}%</span>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-100"><div class="h-full rounded-full bg-green-500" style="width: {{ $delivery }}%;"></div></div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-surface-500">Checked in</span>
                        <span class="font-semibold text-surface-700">{{ $checkin }}%</span>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-100"><div class="h-full rounded-full bg-primary-500" style="width: {{ $checkin }}%;"></div></div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-surface-500">TZS {{ $money($paid) }} of {{ $money($pledged) }}</span>
                        <span class="font-semibold text-surface-700">{{ $collection }}%</span>
                    </div>
                    <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-100"><div class="h-full rounded-full bg-gold-500" style="width: {{ $collection }}%;"></div></div>
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-1">
                <a href="{{ route('events.guests.index', $event) }}" class="{{ $quickLink }}"><i class="fas fa-users text-[11px] text-surface-400"></i> Guests</a>
                <a href="{{ route('events.invitations.index', $event) }}" class="{{ $quickLink }}"><i class="fas fa-paper-plane text-[11px] text-surface-400"></i> Invites</a>
                <a href="{{ route('events.scanner.index', $event) }}" class="{{ $quickLink }}"><i class="fas fa-qrcode text-[11px] text-surface-400"></i> Scan</a>
                <a href="{{ route('events.report', $event) }}" class="{{ $quickLink }}"><i class="fas fa-chart-pie text-[11px] text-surface-400"></i> Report</a>
                <a href="{{ route('events.show', $event) }}" class="btn btn-primary btn-sm ml-1">
                    Open event <i class="fas fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>
    </div>
    @endforeach
</div>
@endif
@endsection

@push('styles')
<style>
    .filter-pill { padding: .4rem .8rem; border-radius: .6rem; font-size: .8rem; font-weight: 500; color: #52525b; background: transparent; border: 1px solid transparent; transition: all .15s ease; white-space: nowrap; }
    .filter-pill:hover { background: #f4f4f5; }
    .filter-pill-active, .filter-pill-active:hover { background: #18181b; color: #fff; }
</style>
@endpush

@push('scripts')
<script>
    const searchInput = document.getElementById('event-search');
    const clearSearchBtn = document.getElementById('clear-search');
    const dateFilter = document.getElementById('date-filter');
    const ownerFilter = document.getElementById('owner-filter');
    const sortFilter = document.getElementById('sort-filter');
    const resetBtn = document.getElementById('reset-filters');
    const grid = document.getElementById('events-grid');
    const cards = Array.from(document.querySelectorAll('.event-card'));
    const noResults = document.getElementById('no-results');
    const noResultsTitle = document.getElementById('no-results-title');
    const noResultsSubtitle = document.getElementById('no-results-subtitle');
    const resultCount = document.getElementById('result-count');
    const pills = Array.from(document.querySelectorAll('.filter-pill'));
    const emptyViewClosed = document.getElementById('empty-view-closed');
    const emptyViewAll = document.getElementById('empty-view-all');

    let activeFilter = @json($initialFilter);

    function setActivePill(filterKey) {
        activeFilter = filterKey;
        pills.forEach(p => p.classList.toggle('filter-pill-active', p.dataset.filter === filterKey));
    }

    function matchesStatus(card) {
        if (activeFilter === 'all') return true;
        if (activeFilter === 'active') return card.dataset.activeUpcoming === '1';
        if (activeFilter === 'closed') return card.dataset.status === 'completed';
        if (activeFilter === 'past') return card.dataset.recentlyPassed === '1';
        return card.dataset.status === activeFilter;
    }

    function matchesDate(card) {
        const timeframe = dateFilter?.value || 'all';
        if (timeframe === 'all') return true;
        const diff = parseInt(card.dataset.daysDiff || '0', 10);
        if (timeframe === 'today') return diff === 0;
        if (timeframe === 'week') return diff >= 0 && diff <= 7;
        if (timeframe === 'month') return diff >= 0 && diff <= 30;
        if (timeframe === 'quarter') return diff >= 0 && diff <= 90;
        if (timeframe === 'past') return diff < 0;
        return true;
    }

    function matchesOwner(card) {
        const owner = ownerFilter?.value || 'all';
        if (owner === 'all') return true;
        return card.dataset.ownerId === owner;
    }

    function sortCards() {
        if (!grid || cards.length === 0) return;
        const mode = sortFilter?.value || 'date_asc';

        cards.sort((a, b) => {
            if (mode === 'date_asc') return Number(a.dataset.dateTs) - Number(b.dataset.dateTs);
            if (mode === 'date_desc') return Number(b.dataset.dateTs) - Number(a.dataset.dateTs);
            if (mode === 'guests_desc') return Number(b.dataset.guests) - Number(a.dataset.guests);
            if (mode === 'paid_desc') return Number(b.dataset.paid) - Number(a.dataset.paid);
            if (mode === 'name_asc') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
            return 0;
        });

        cards.forEach(card => grid.appendChild(card));
    }

    function applyFilters() {
        const term = (searchInput?.value || '').trim().toLowerCase();
        if (clearSearchBtn) clearSearchBtn.classList.toggle('hidden', term === '');

        sortCards();

        let visibleCount = 0;

        cards.forEach(card => {
            const matchesSearch = !term || (card.dataset.search || '').includes(term);
            const show = matchesSearch && matchesStatus(card) && matchesDate(card) && matchesOwner(card);
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        if (noResults) {
            noResults.classList.toggle('hidden', visibleCount !== 0);
            if (visibleCount === 0 && noResultsTitle && noResultsSubtitle) {
                const isDefaultActive = activeFilter === 'active'
                    && term === ''
                    && (dateFilter?.value || 'all') === 'all'
                    && (ownerFilter?.value || 'all') === 'all';

                noResultsTitle.textContent = isDefaultActive
                    ? 'No active upcoming events'
                    : 'No events match your filters';
                noResultsSubtitle.textContent = isDefaultActive
                    ? 'Only events whose date has not yet passed are shown by default.'
                    : 'Try a different search term, date range, or status filter.';
            }
        }

        if (resultCount) {
            resultCount.textContent = 'Showing ' + visibleCount + (visibleCount === 1 ? ' event' : ' events');
        }

        const hasCustomFilter = activeFilter !== 'active'
            || term !== ''
            || (dateFilter?.value || 'all') !== 'all'
            || (ownerFilter?.value || 'all') !== 'all'
            || (sortFilter?.value || 'date_asc') !== 'date_asc';

        if (resetBtn) resetBtn.classList.toggle('hidden', !hasCustomFilter);
    }

    searchInput?.addEventListener('input', applyFilters);

    clearSearchBtn?.addEventListener('click', () => {
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        applyFilters();
    });

    dateFilter?.addEventListener('change', applyFilters);
    ownerFilter?.addEventListener('change', applyFilters);
    sortFilter?.addEventListener('change', applyFilters);

    pills.forEach(pill => {
        pill.addEventListener('click', () => {
            setActivePill(pill.dataset.filter);
            applyFilters();
        });
    });

    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (dateFilter) dateFilter.value = 'all';
        if (ownerFilter) ownerFilter.value = 'all';
        if (sortFilter) sortFilter.value = 'date_asc';
        setActivePill('active');
        applyFilters();
    });

    emptyViewClosed?.addEventListener('click', () => {
        if (dateFilter) dateFilter.value = 'all';
        setActivePill('closed');
        applyFilters();
    });

    emptyViewAll?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (dateFilter) dateFilter.value = 'all';
        if (ownerFilter) ownerFilter.value = 'all';
        setActivePill('all');
        applyFilters();
    });

    applyFilters();
</script>
@endpush
