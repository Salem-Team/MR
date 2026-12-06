<?php

namespace App\Support\Work;

final class ProjectTeamHelper
{
    /**
     * @param  list<int|string>  $teamMemberIds
     * @return list<int>
     */
    public static function mergeProjectManagerIntoTeamIds(?int $projectManagerId, array $teamMemberIds): array
    {
        $ids = array_values(array_unique(array_map(static fn ($id) => (int) $id, $teamMemberIds)));
        if ($projectManagerId) {
            $pm = (int) $projectManagerId;
            if (! in_array($pm, $ids, true)) {
                $ids[] = $pm;
            }
        }

        return $ids;
    }
}
