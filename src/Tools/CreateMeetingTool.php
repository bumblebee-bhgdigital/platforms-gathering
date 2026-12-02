<?php

namespace Platform\Gathering\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Gathering\Enums\MeetingStatus;
use Platform\Gathering\Models\Meeting;
use Platform\Gathering\Tools\Concerns\ResolvesMeetingContext;

class CreateMeetingTool implements ToolContract, ToolMetadataContract
{
    use ResolvesMeetingContext;

    public function getName(): string
    {
        return 'gathering.meetings.POST';
    }

    public function getDescription(): string
    {
        return 'POST /gathering/meetings - Legt ein Meeting an. ERFORDERLICH: title. Optional: scheduled_at, duration_minutes, location, project_id (hängt das Meeting an ein Planner-Projekt), team_id. Für Kalendertermine aus dem Eingang stattdessen gathering.meetings.from_item.POST.';
    }

    public function getSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'team_id' => ['type' => 'integer'],
                'title' => ['type' => 'string', 'description' => 'ERFORDERLICH.'],
                'scheduled_at' => ['type' => 'string', 'description' => 'Datum/Zeit, ISO 8601.'],
                'duration_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                'location' => ['type' => 'string'],
                'project_id' => ['type' => 'integer', 'description' => 'Planner-Projekt als Host.'],
            ],
            'required' => ['title'],
        ];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $teamId = $this->teamId($arguments, $context);
        if (! $teamId) {
            return $this->noTeam();
        }

        $title = trim((string) ($arguments['title'] ?? ''));
        if ($title === '') {
            return ToolResult::error('VALIDATION_ERROR', 'title ist erforderlich.');
        }

        $host = null;
        if (! empty($arguments['project_id'])) {
            $host = $this->findProject((int) $arguments['project_id'], $teamId);
            if (! $host) {
                return ToolResult::error('PROJECT_NOT_FOUND', 'Projekt nicht gefunden oder kein Zugriff.');
            }
        }

        try {
            $meeting = Meeting::create([
                'team_id' => $teamId,
                'host_type' => $host ? 'project' : null,
                'host_id' => $host?->id,
                'title' => mb_substr($title, 0, 255),
                'scheduled_at' => $arguments['scheduled_at'] ?? null,
                'duration_minutes' => $arguments['duration_minutes'] ?? null,
                'location' => $arguments['location'] ?? null,
                'status' => MeetingStatus::PLANNED->value,
                'created_by' => $context->user->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Meeting konnte nicht angelegt werden: ' . $e->getMessage());
        }

        return ToolResult::success($this->meetingToArray($meeting->fresh()));
    }

    public function getMetadata(): array
    {
        return [
            'category' => 'action',
            'tags' => ['gathering', 'meetings', 'create'],
            'read_only' => false,
            'requires_auth' => true,
            'requires_team' => true,
            'risk_level' => 'write',
            'idempotent' => false,
        ];
    }
}
