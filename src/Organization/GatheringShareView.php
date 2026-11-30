<?php

namespace Platform\Gathering\Organization;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Platform\Gathering\Enums\AttendeeRole;
use Platform\Gathering\Enums\DecisionStatus;
use Platform\Gathering\Enums\MeetingStatus;
use Platform\Gathering\Models\Meeting;
use Platform\Organization\Contracts\ProvidesShareView;

/**
 * Kundenansicht für geteilte Knoten (Kunden-Tor): Meetings mit Termin, Status und Beschlüssen;
 * Detailseite knapp — Zusammenfassung der angehängten Aufnahme, Beschlüsse, Agenda, Teilnehmende,
 * Protokoll nur wenn freigegeben. Nie das Transkript.
 *
 * opt_in: Meetings sind oft intern — sie erscheinen nur in Freigaben, die den Typ ausdrücklich wählen.
 * Zusammenfassung: KI-Anreicherung des Eingangs-Items der Aufnahme (core inbox), sonst die Notiz des
 * Anbieters (z. B. Plaud, whisper source_note). Alles lose — fehlt whisper oder inbox, entfällt der Teil.
 */
class GatheringShareView implements ProvidesShareView
{
    public function shareTypes(): array
    {
        return [
            'gathering_meeting' => ['label' => 'Meetings', 'singular' => 'Meeting', 'icon' => 'calendar-days', 'featured' => false, 'slug' => 'meeting', 'group' => 'arbeit', 'order' => 30, 'opt_in' => true],
        ];
    }

    public function shareItems(string $alias, Collection $models, array $options): array
    {
        if ($alias !== 'gathering_meeting') {
            return [];
        }

        $openDecisions = \Platform\Gathering\Models\Decision::whereIn('meeting_id', $models->pluck('id'))
            ->where('status', DecisionStatus::OPEN->value)
            ->selectRaw('meeting_id, COUNT(*) as n')->groupBy('meeting_id')->pluck('n', 'meeting_id');

        return $models->map(function (Meeting $m) use ($openDecisions) {
            [$state, $label] = $this->state($m);
            $open = (int) ($openDecisions[$m->id] ?? 0);

            return [
                'id' => $m->id,
                'title' => $m->title ?: 'Meeting',
                'subtitle' => $this->when($m),
                'state' => $state,
                'state_label' => $label,
                'due' => $state === 'planned' ? $m->scheduled_at : null,
                'updated_at' => $m->updated_at,
                'counts' => ['open' => $open, 'done' => 0],
            ];
        })->values()->all();
    }

    /** Durchgeführte Meetings der letzten 60 Tage für den Aktivitätsstrom. */
    public function shareActivity(string $alias, Collection $models, array $options): array
    {
        if ($alias !== 'gathering_meeting') {
            return [];
        }
        $from = now()->subDays(60);

        return $models->filter(fn ($m) => $m->status === MeetingStatus::HELD && $m->scheduled_at?->gte($from))
            ->map(fn ($m) => ['at' => $m->scheduled_at, 'kind' => 'meeting', 'title' => $m->title ?: 'Meeting', 'text' => null, 'parent_id' => $m->id])
            ->values()->all();
    }

    public function shareDetail(string $alias, Model $model, array $options): ?array
    {
        if ($alias !== 'gathering_meeting' || ! $model instanceof Meeting || ($options['sub'] ?? null) !== null) {
            return null;
        }
        $model->load(['agendaItems', 'decisions.ownerUser', 'decisions.ownerAgent', 'attendees.user', 'attendees.agent', 'minutes']);
        [$state, $label] = $this->state($model);

        $recordings = $this->recordings($model);
        $decisions = $model->decisions
            ->reject(fn ($d) => $d->status === DecisionStatus::DISCARDED)
            ->map(fn ($d) => [
                'text' => (string) $d->text,
                'status' => $d->status?->label() ?? 'Offen',
                'done' => $d->status === DecisionStatus::IMPLEMENTED,
                'owner' => $this->name($d->ownerUser?->name ?? $d->ownerAgent?->name),
                'due' => $d->due_date,
            ])->values()->all();
        $agenda = $model->agendaItems->map(fn ($a) => ['title' => (string) $a->title, 'minutes' => $a->duration_minutes])->values()->all();
        $people = $model->attendees->map(fn ($a) => [
            'name' => $this->name($a->user?->name ?? $a->agent?->name),
            'role' => $a->role ? (AttendeeRole::tryFrom($a->role)?->label() ?? null) : null,
            'attended' => $a->attended,
        ])->filter(fn ($p) => $p['name'])->values()->all();
        $minutes = $model->minutes->whereNotNull('approved_at')->sortByDesc('approved_at')->first();

        $facts = array_values(array_filter([
            $model->scheduled_at ? ['label' => 'Termin', 'value' => $this->when($model)] : null,
            $model->location ? ['label' => 'Ort', 'value' => $model->location] : null,
            ($host = $model->hostName()) ? ['label' => 'Worum', 'value' => $host] : null,
            $people !== [] ? ['label' => 'Dabei', 'value' => count($people) . ' Personen'] : null,
        ]));

        $tabs = [[
            'key' => 'ueberblick', 'label' => 'Überblick', 'count' => null, 'order' => 10,
            'view' => 'gathering::share.meeting',
            'data' => compact('recordings', 'decisions', 'agenda', 'people', 'state'),
        ]];
        if ($minutes && trim((string) $minutes->content) !== '') {
            $tabs[] = [
                'key' => 'protokoll', 'label' => 'Protokoll', 'count' => null, 'order' => 40,
                'view' => 'gathering::share.minutes',
                'data' => ['html' => $this->markdown($minutes->content), 'approved_at' => $minutes->approved_at],
            ];
        }

        return [
            'title' => $model->title ?: 'Meeting',
            'subtitle' => $this->when($model),
            'description' => null,
            'state' => $state,
            'state_label' => $label,
            'progress' => null,
            'facts' => $facts,
            'tabs' => $tabs,
        ];
    }

    // ── Aufnahmen ──────────────────────────────────────────────

    /** Angehängte, fertig transkribierte Aufnahmen mit Zusammenfassung — ohne Transkript. */
    protected function recordings(Meeting $m): array
    {
        if (! class_exists(\Platform\Whisper\Services\RecordingLinks::class)) {
            return [];
        }
        try {
            $recs = app(\Platform\Whisper\Services\RecordingLinks::class)->recordingsFor('gathering_meeting', $m->id, (int) $m->team_id);
        } catch (\Throwable) {
            return [];
        }

        return $recs->map(function ($r) {
            $e = $this->enrichment($r->target_inbox_item_id ? (int) $r->target_inbox_item_id : null);
            $note = trim((string) ($r->source_note ?? ''));
            $summary = $e['summary'] ?? null;

            return [
                'title' => (string) ($r->title ?: 'Aufnahme'),
                'when' => ($r->recorded_at ?? $r->created_at)?->copy()->locale('de')->isoFormat('D. MMM YYYY'),
                'duration' => method_exists($r, 'durationLabel') ? $r->durationLabel() : null,
                'tldr' => $e['tldr'] ?? null,
                'summary_html' => $summary ? $this->markdown($summary) : ($note !== '' ? $this->markdown($note) : null),
                'actions' => $e['actions'] ?? [],
                'pending' => $summary === null && $note === '' && ($e['running'] ?? false),
            ];
        })->values()->all();
    }

    /** KI-Anreicherung des Eingangs-Items (core inbox) — beste fertige zuerst. */
    protected function enrichment(?int $inboxItemId): array
    {
        $class = \Platform\Core\Inbox\Models\InboxItemEnrichment::class;
        if (! $inboxItemId || ! class_exists($class)) {
            return [];
        }
        try {
            $done = $class::where('inbox_item_id', $inboxItemId)->where('status', $class::STATUS_DONE)
                ->orderByDesc('is_primary')->orderByDesc('run_at')->first();
            if (! $done) {
                return ['running' => $class::where('inbox_item_id', $inboxItemId)->whereIn('status', [$class::STATUS_PENDING, $class::STATUS_RUNNING])->exists()];
            }
        } catch (\Throwable) {
            return [];
        }
        $out = is_array($done->output) ? $done->output : [];
        $actions = collect((array) ($out['action_items'] ?? []))
            ->map(fn ($a) => is_array($a) ? trim(($a['text'] ?? '') . (! empty($a['suggested_owner']) ? ' — ' . $a['suggested_owner'] : '')) : trim((string) $a))
            ->filter()->take(8)->values()->all();

        return [
            'tldr' => is_string($out['tldr'] ?? null) ? $out['tldr'] : null,
            'summary' => is_string($out['summary'] ?? null) && trim($out['summary']) !== '' ? $out['summary'] : null,
            'actions' => $actions,
        ];
    }

    // ── Helfer ─────────────────────────────────────────────────

    protected function state(Meeting $m): array
    {
        return match ($m->status) {
            MeetingStatus::HELD => ['done', 'Durchgeführt'],
            MeetingStatus::CANCELLED => ['paused', 'Abgesagt'],
            MeetingStatus::PREPARED => ['planned', 'Vorbereitet'],
            default => ($m->scheduled_at && $m->scheduled_at->isPast()) ? ['active', 'Stattgefunden'] : ['planned', 'Geplant'],
        };
    }

    protected function when(Meeting $m): ?string
    {
        if (! $m->scheduled_at) {
            return null;
        }
        $at = $m->scheduled_at->copy()->timezone(config('app.timezone'))->locale('de');
        $text = $at->isoFormat('dd., D. MMM YYYY, HH:mm');
        if ($m->duration_minutes) {
            $text .= '–' . $at->copy()->addMinutes($m->duration_minutes)->format('H:i');
        }

        return $text . ' Uhr';
    }

    /** „MARTIN ERREN" → „Martin Erren"; gemischte Schreibweise bleibt. */
    protected function name(?string $name): ?string
    {
        $name = $name !== null ? trim($name) : null;
        if (! $name) {
            return null;
        }

        return mb_strtoupper($name) === $name ? mb_convert_case(mb_strtolower($name), MB_CASE_TITLE) : $name;
    }

    /** Markdown ohne rohes HTML — Inhalte kommen aus KI/Anbietern und gehen nach außen. */
    protected function markdown(string $text): string
    {
        return Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
