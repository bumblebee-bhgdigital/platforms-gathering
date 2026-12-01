<?php

namespace Platform\Gathering\Inbox;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Platform\Core\Inbox\Contracts\MeetingFromItem;
use Platform\Core\Inbox\Models\InboxItem;
use Platform\Core\Inbox\Models\InboxItemHandoff;
use Platform\Gathering\Enums\MeetingStatus;
use Platform\Gathering\Models\Meeting;

/**
 * Macht aus einem Termin-Inbox-Item (z. B. aus dem Outlook-Kalender, Kanal „meeting")
 * ein echtes Meeting — die Erzeugungs-Seite der Core-MeetingFromItem-Naht.
 *
 * Bewusst host-los: das „worum geht's" (Projekt/Gremium) hängt man erst im Kontext
 * dran (Panel „Bestehendes Meeting zuordnen"). Das Meeting trägt nur Titel + Termin
 * aus dem Item und einen Rückverweis (inbox_item_id → jump-to-source).
 *
 * Idempotent über Meeting.inbox_item_id: ein zweiter Handoff liefert dasselbe Meeting.
 */
class GatheringMeetingFromItem implements MeetingFromItem
{
    public function available(): bool
    {
        return class_exists(Meeting::class) && Schema::hasTable('gathering_meetings');
    }

    public function fromItem(InboxItem $item, int $userId): bool
    {
        if (! $this->available()) {
            return false;
        }

        // Idempotent: schon ein Meeting aus diesem Item? Dann fertig (nicht duplizieren).
        if (Meeting::query()->where('inbox_item_id', $item->id)->exists()) {
            return true;
        }

        [$start, $durationMinutes] = $this->timing($item);

        try {
            $meeting = Meeting::create([
                'team_id' => $item->team_id,
                'host_type' => null,            // host-los: Bezug kommt später im Kontext
                'host_id' => null,
                'title' => $this->title($item),
                'scheduled_at' => $start,
                'duration_minutes' => $durationMinutes,
                'inbox_item_id' => $item->id,   // Rückverweis in den Eingang
                'external_calendar_ref' => $item->ical_uid ?: null,
                'status' => MeetingStatus::PLANNED->value,
                'created_by' => $userId,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Gathering: Meeting aus Termin-Item fehlgeschlagen', [
                'item_id' => $item->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        // Handoff-Zeile für den Eingang-Marker („schon zum Meeting gemacht") — best effort.
        try {
            InboxItemHandoff::create([
                'inbox_item_id' => $item->id,
                'kind' => InboxItemHandoff::KIND_GATHERING_MEETING,
                'target_type' => 'gathering_meeting',
                'target_id' => $meeting->id,
                'enrichment_id' => null,
                'action_item_index' => null,
                'user_id' => $userId,
                'meta' => ['scope' => 'item'],
            ]);
        } catch (\Throwable $e) {
            // Marker ist Komfort, nicht kritisch — Meeting steht trotzdem.
        }

        return true;
    }

    /** Titel aus dem Item (Betreff), sonst ein knappes Fallback. */
    protected function title(InboxItem $item): string
    {
        $subject = trim((string) ($item->subject ?? ''));

        return mb_substr($subject !== '' ? $subject : 'Meeting', 0, 255);
    }

    /**
     * Start + Dauer aus dem Item ableiten. Bevorzugt die präzisen Zeiten der
     * Connector-Session (start_at/end_at); fällt defensiv auf received_at zurück,
     * weil der source-Morph fehlen kann (gepruntes/entferntes Quell-Model).
     *
     * @return array{0: ?Carbon, 1: ?int}
     */
    protected function timing(InboxItem $item): array
    {
        $source = null;
        try {
            $source = $item->source;
        } catch (\Throwable $e) {
            $source = null;
        }

        $start = $source && ($source->start_at ?? null)
            ? Carbon::parse($source->start_at)
            : ($item->received_at ? Carbon::parse($item->received_at) : null);

        $end = $source && ($source->end_at ?? null) ? Carbon::parse($source->end_at) : null;

        $duration = ($start && $end && $end->greaterThan($start))
            ? $start->diffInMinutes($end)
            : null;

        return [$start, $duration];
    }
}
