{{-- Kunden-Tor · Meeting „Überblick": Zusammenfassung der Aufnahme(n), Beschlüsse, Agenda, Teilnehmende — knapp, nie das Transkript.
     Daten: $recordings, $decisions, $agenda, $people, $state (GatheringShareView::shareDetail). --}}
@include('gathering::share._md-style')
<div class="gp-wrap py-6">
    <div class="grid max-w-6xl gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="min-w-0 space-y-6">
            {{-- Zusammenfassung --}}
            @forelse ($recordings as $r)
                <section class="gp-card px-5 py-4">
                    <div class="mb-2 flex flex-wrap items-baseline gap-x-2 text-xs text-[color:var(--nx-faint)]">
                        <span class="font-medium uppercase tracking-wide text-[color:var(--nx-muted)]">Zusammenfassung</span>
                        <span>aus der Aufnahme {{ $r['title'] }}@if ($r['when']) · {{ $r['when'] }}@endif @if ($r['duration']) · {{ $r['duration'] }}@endif</span>
                    </div>
                    @if ($r['tldr'])
                        <p class="m-0 text-[15px] font-medium leading-relaxed text-[color:var(--nx-text)]">{{ $r['tldr'] }}</p>
                    @endif
                    @if ($r['summary_html'])
                        <div x-data="{ more: false }" @class(['mt-3' => $r['tldr']])>
                            <div class="gm-md" :class="more ? '' : 'max-h-64 overflow-hidden [mask-image:linear-gradient(to_bottom,black_70%,transparent)]'">{!! $r['summary_html'] !!}</div>
                            <button type="button" x-on:click="more = ! more" class="mt-2 text-xs font-medium text-[color:var(--nx-muted)] hover:text-[color:var(--nx-text)]" x-text="more ? 'Weniger' : 'Ganze Zusammenfassung'"></button>
                        </div>
                    @elseif ($r['pending'])
                        <p class="m-0 text-sm text-[color:var(--nx-muted)]">Die Zusammenfassung wird gerade erstellt.</p>
                    @elseif (! $r['tldr'])
                        <p class="m-0 text-sm text-[color:var(--nx-muted)]">Zu dieser Aufnahme gibt es noch keine Zusammenfassung.</p>
                    @endif
                    @if ($r['actions'] !== [])
                        <div class="mt-4 border-t border-[color:var(--nx-line)] pt-3">
                            <div class="mb-1.5 text-xs font-medium uppercase tracking-wide text-[color:var(--nx-muted)]">Nächste Schritte</div>
                            <ul class="m-0 list-none space-y-1 p-0">
                                @foreach ($r['actions'] as $a)
                                    <li class="flex gap-2 text-sm"><span class="mt-[7px] h-1.5 w-1.5 shrink-0 rounded-full bg-[color:var(--nx-info)]"></span><span>{{ $a }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>
            @empty
                @if ($state === 'planned')
                    <div class="rounded-[12px] border border-dashed border-[color:var(--nx-line-strong)] px-4 py-6 text-center text-sm text-[color:var(--nx-faint)]">Das Meeting steht noch bevor.</div>
                @endif
            @endforelse

            {{-- Beschlüsse --}}
            @if ($decisions !== [])
                <section>
                    <h3 class="mb-2 text-sm font-semibold">Beschlüsse</h3>
                    <div class="gp-card divide-y divide-[color:var(--nx-line)]">
                        @foreach ($decisions as $d)
                            <div class="flex items-start gap-3 px-4 py-2.5">
                                <span class="mt-0.5 shrink-0" style="color: {{ $d['done'] ? 'var(--nx-success)' : 'var(--nx-warning)' }}">@svg($d['done'] ? 'heroicon-s-check-circle' : 'heroicon-o-clock', 'w-4 h-4')</span>
                                <div class="min-w-0 flex-1 text-sm leading-snug">{{ $d['text'] }}</div>
                                <span class="shrink-0 text-right text-xs text-[color:var(--nx-faint)]">
                                    {{ $d['status'] }}@if ($d['due']) · bis {{ $d['due']->copy()->locale('de')->isoFormat('D. MMM') }}@endif
                                    @if ($d['owner'])<span class="block">{{ $d['owner'] }}</span>@endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            @if ($agenda !== [])
                <section>
                    <h3 class="mb-2 text-sm font-semibold">Agenda</h3>
                    <ol class="m-0 list-none space-y-1.5 p-0">
                        @foreach ($agenda as $i => $a)
                            <li class="flex gap-2 text-sm">
                                <span class="w-4 shrink-0 text-right tabular-nums text-[color:var(--nx-faint)]">{{ $i + 1 }}</span>
                                <span class="min-w-0 flex-1">{{ $a['title'] }}</span>
                                @if ($a['minutes'])<span class="shrink-0 text-xs tabular-nums text-[color:var(--nx-faint)]">{{ $a['minutes'] }} Min</span>@endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
            @if ($people !== [])
                <section>
                    <h3 class="mb-2 text-sm font-semibold">Dabei</h3>
                    <ul class="m-0 list-none space-y-1 p-0">
                        @foreach ($people as $p)
                            <li @class(['flex items-baseline justify-between gap-2 text-sm', 'opacity-60' => $p['attended'] === false])>
                                <span class="truncate">{{ $p['name'] }}</span>
                                @if ($p['role'])<span class="shrink-0 text-xs text-[color:var(--nx-faint)]">{{ $p['role'] }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</div>
