<?php

namespace Platform\Gathering\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Inbox\Models\InboxItem;
use Platform\Gathering\Inbox\GatheringMeetingFromItem;
use Platform\Gathering\Models\Meeting;
use Platform\Gathering\Tools\Concerns\ResolvesMeetingContext;

class MeetingFromItemTool implements ToolContract, ToolMetadataContract
{
    use ResolvesMeetingContext;

    public function getName(): string
    {
        return 'gathering.meetings.from_item.POST';
    }

    public function getDescription(): string
    {
        return 'POST /gathering/meetings/from-item - Macht aus einem Termin-Item des Eingangs (Kanal "meeting", z. B. Outlook-Kalender) ein Gathering-Meeting, optional direkt an ein Planner-Projekt gehängt. ERFORDERLICH: item_id. Optional: project_id. Idempotent — ein zweiter Aufruf liefert dasselbe Meeting. Items finden via inbox.items.list.GET(channel=meeting).';
    }

    public function getSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'item_id' => ['type' => 'integer', 'description' => 'Inbox-Item-ID (ERFORDERLICH).'],
                'project_id' => ['type' => 'integer', 'description' => 'Optional: Planner-Projekt als Host.'],
            ],
            'required' => ['item_id'],
        ];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $item = InboxItem::query()
            ->where('id', (int) ($arguments['item_id'] ?? 0))
            ->where('user_id', $context->user->id)
            ->first();
        if (! $item) {
            return ToolResult::error('NOT_FOUND', 'Item nicht gefunden oder kein Zugriff.');
        }

        $project = null;
        if (! empty($arguments['project_id'])) {
            $project = $this->findProject((int) $arguments['project_id'], (int) $item->team_id);
            if (! $project) {
                return ToolResult::error('PROJECT_NOT_FOUND', 'Projekt nicht gefunden oder kein Zugriff.');
            }
        }

        $maker = new GatheringMeetingFromItem();
        if (! $maker->fromItem($item, $context->user->id)) {
            return ToolResult::error('EXECUTION_ERROR', 'Meeting konnte nicht aus dem Item erzeugt werden.');
        }

        $meeting = Meeting::query()->where('inbox_item_id', $item->id)->first();
        if ($meeting && $project) {
            $meeting->update(['host_type' => 'project', 'host_id' => $project->id]);
        }

        return ToolResult::success($this->meetingToArray($meeting->fresh()));
    }

    public function getMetadata(): array
    {
        return [
            'category' => 'action',
            'tags' => ['gathering', 'meetings', 'inbox', 'calendar'],
            'read_only' => false,
            'requires_auth' => true,
            'requires_team' => true,
            'risk_level' => 'write',
            'idempotent' => true,
        ];
    }
}
