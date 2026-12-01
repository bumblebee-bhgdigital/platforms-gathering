<?php

namespace Platform\Gathering\Organization;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Platform\Organization\Contracts\EntityLinkProvider;
use Platform\Organization\Contracts\HasContextParent;

/**
 * Gathering ist KEIN eigener Verknüpfungs-Typ: ein Meeting wird nie direkt per
 * Dimension Bridge an eine Entität gehängt (darum morphAliases() = []). Seine
 * Verortung erbt es von seinem Host (worum geht's) — Projekt, Package, Gremium …
 *
 * Nur dafür existiert dieser Provider: contextParent(gathering_meeting) → Host.
 * So rollt Zeit (und jede Kontext-Auflösung) über den Host zur Einheit hoch,
 * generisch für alle Host-Typen, ohne dass gathering die Host-Module kennt.
 */
class GatheringEntityLinkProvider implements EntityLinkProvider, HasContextParent
{
    public function morphAliases(): array
    {
        return [];
    }

    public function linkTypeConfig(): array
    {
        return [];
    }

    public function applyEagerLoading(Builder $query, string $morphAlias, string $fqcn): void
    {
        // kein eigener Link-Typ
    }

    public function extractMetadata(string $morphAlias, mixed $model): array
    {
        return [];
    }

    public function metadataDisplayRules(): array
    {
        return [];
    }

    public function timeTrackableCascades(): array
    {
        return [];
    }

    public function metrics(string $morphAlias, array $linksByEntity): array
    {
        return [];
    }

    public function activityChildren(string $morphAlias, array $linkableIds): array
    {
        return [];
    }

    /**
     * Das Meeting erbt seine Verortung vom Host. host_type trägt bereits den
     * Morph-Alias des Hosts (z. B. dev_package, management_book_committee).
     */
    public function contextParent(string $morphAlias, Model $object): ?array
    {
        if ($morphAlias !== 'gathering_meeting') {
            return null;
        }

        return ($object->host_type && $object->host_id)
            ? [(string) $object->host_type, (int) $object->host_id]
            : null;
    }
}
