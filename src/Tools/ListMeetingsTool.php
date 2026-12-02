<?php

namespace Platform\Gathering\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Gathering\Models\Meeting;
use Platform\Gathering\Tools\Concerns\ResolvesMeetingContext;

class ListMeetingsTool implements ToolContract, ToolMetadataContract
{
    use ResolvesMeetingContext;

    public function getName(): string
    {
        return 'gathering.meetings.GET';
    }

    public function getDescription(): string
    {
        return 'GET /gathering/meetings - Listet Meetings des Teams (neueste zuerst). Optional: project_id (Meetings an diesem Planner-Projekt), host_less=true (nur Meetings ohne Projekt/Host), search, limit, offset, team_id.';
    }

    public function getSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'team_id' => ['type' => 'integer', 'description' => 'Optional. Default: aktuelles Team.'],
                'project_id' => ['type' => 'integer', 'description' => 'Nur Meetings, die an diesem Planner-Projekt hängen.'],
                'host_less' => ['type' => 'boolean', 'description' => 'Nur Meetings ohne Host (noch keinem Projekt zugeordnet).'],
                'search' => ['type' => 'string'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 30.'],
                'offset' => ['type' => 'integer'],
            ],
        ];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $teamId = $this->teamId($arguments, $context);
        if (! $teamId) {
            return $this->noTeam();
        }

        $query = Meeting::query()->where('team_id', $teamId)
            ->orderByRaw('COALESCE(scheduled_at, created_at) DESC');

        if (! empty($arguments['project_id'])) {
            $query->forHost('project', (int) $arguments['project_id']);
        }
        if (! empty($arguments['host_less'])) {
            $query->whereNull('host_type');
        }
        if (! empty($arguments['search'])) {
            $query->where('title', 'like', '%' . $arguments['search'] . '%');
        }

        $total = (clone $query)->count();
        $meetings = $query->limit(min(200, (int) ($arguments['limit'] ?? 30)))
            ->offset((int) ($arguments['offset'] ?? 0))
            ->get();

        return ToolResult::success([
            'total' => $total,
            'count' => $meetings->count(),
            'meetings' => $meetings->map(fn (Meeting $m) => $this->meetingToArray($m))->all(),
        ]);
    }

    public function getMetadata(): array
    {
        return [
            'category' => 'inspection',
            'tags' => ['gathering', 'meetings', 'list'],
            'read_only' => true,
            'requires_auth' => true,
            'requires_team' => true,
            'risk_level' => 'read',
            'idempotent' => true,
        ];
    }
}
