{{-- Kunden-Tor · Meeting „Protokoll": nur das freigegebene Protokoll. Daten: $html (Markdown ohne rohes HTML), $approved_at. --}}
@include('gathering::share._md-style')
<div class="gp-wrap py-6">
    <article class="gp-card max-w-4xl px-5 py-4">
        @if ($approved_at)
            <div class="mb-3 text-xs text-[color:var(--nx-faint)]">Freigegeben am {{ $approved_at->copy()->locale('de')->isoFormat('D. MMMM YYYY') }}</div>
        @endif
        <div class="gm-md">{!! $html !!}</div>
    </article>
</div>
