<?php

namespace Platform\Gathering\Tools\Concerns;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolResult;
use Platform\Gathering\Models\Meeting;

trait ResolvesMeetingContext
{
    protected function teamId(array $arguments, ToolContext $context): ?int
    {
        $teamId = (int) ($arguments['team_id'] ?? $context->team?->id ?? 0);
        if ($teamId <= 0 || ! $context->user->teams()->where('teams.id', $teamId)->exists()) {
            return null;
        }

        return $teamId;
    }

    protected function noTeam(): ToolResult
    {
        return ToolResult::error('MISSING_TEAM', 'Kein Team im Kontext oder kein Zugriff. Nutze "core.teams.GET".');
    }

    /** Projekt (Morph-Alias „project") im Team auflösen — null, wenn Planner fehlt oder Projekt nicht sichtbar. */
    protected function findProject(int $projectId, int $teamId): ?object
    {
        $class = \Platform\Planner\Models\PlannerProject::class;
        if (! class_exists($class)) {
            return null;
        }

        return $class::query()->where('team_id', $teamId)->find($projectId);
    }

    protected function meetingToArray(Meeting $m): array
    {
        return [
            'id' => $m->id,
            'uuid' => $m->uuid,
            'title' => $m->title,
            'status' => $m->status?->value,
            'scheduled_at' => $m->scheduled_at?->toIso8601String(),
            'duration_minutes' => $m->duration_minutes,
            'location' => $m->location,
            'host_type' => $m->host_type,
            'host_id' => $m->host_id,
            'host_name' => $m->hostName(),
            'inbox_item_id' => $m->inbox_item_id,
        ];
    }
}
