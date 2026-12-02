<?php

namespace Platform\Gathering\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Gathering\Models\Meeting;
use Platform\Gathering\Tools\Concerns\ResolvesMeetingContext;

class AttachMeetingProjectTool implements ToolContract, ToolMetadataContract
{
    use ResolvesMeetingContext;

    public function getName(): string
    {
        return 'gathering.meetings.attach_project.PUT';
    }

    public function getDescription(): string
    {
        return 'PUT /gathering/meetings/{id}/project - Hängt ein Meeting an ein Planner-Projekt (setzt den Host; ein Meeting hat genau einen Host). ERFORDERLICH: meeting_id, project_id. Mit project_id=null wird die Zuordnung gelöst.';
    }

    public function getSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'team_id' => ['type' => 'integer'],
                'meeting_id' => ['type' => 'integer', 'description' => 'ERFORDERLICH.'],
                'project_id' => ['type' => ['integer', 'null'], 'description' => 'Planner-Projekt; null löst die Zuordnung.'],
            ],
            'required' => ['meeting_id'],
        ];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $teamId = $this->teamId($arguments, $context);
        if (! $teamId) {
            return $this->noTeam();
        }

        $meeting = Meeting::query()->where('team_id', $teamId)->find((int) ($arguments['meeting_id'] ?? 0));
        if (! $meeting) {
            return ToolResult::error('NOT_FOUND', 'Meeting nicht gefunden.');
        }

        if (empty($arguments['project_id'])) {
            $meeting->update(['host_type' => null, 'host_id' => null]);
        } else {
            $project = $this->findProject((int) $arguments['project_id'], $teamId);
            if (! $project) {
                return ToolResult::error('PROJECT_NOT_FOUND', 'Projekt nicht gefunden oder kein Zugriff.');
            }
            $meeting->update(['host_type' => 'project', 'host_id' => $project->id]);
        }

        return ToolResult::success($this->meetingToArray($meeting->fresh()));
    }

    public function getMetadata(): array
    {
        return [
            'category' => 'action',
            'tags' => ['gathering', 'meetings', 'project', 'attach'],
            'read_only' => false,
            'requires_auth' => true,
            'requires_team' => true,
            'risk_level' => 'write',
            'idempotent' => true,
        ];
    }
}
