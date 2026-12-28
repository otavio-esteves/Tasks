<?php

namespace App\Application\Teams;

use App\Application\Teams\Contracts\TeamRepository;
use App\Application\Teams\Data\TeamMutationData;
use App\Application\Teams\Data\UpdateTeamData;
use App\Domain\Teams\Exceptions\TeamNameAlreadyExists;
use App\Models\Team;
use Illuminate\Support\Str;

class SaveTeam
{
    public function __construct(
        private readonly TeamRepository $teams,
        private readonly GetTeam $getTeam,
    ) {}

    public function handle(?int $teamId, TeamMutationData $data, ?UpdateTeamData $original = null): Team
    {
        $team = $teamId === null ? null : $this->getTeam->handle($teamId);
        if ($original !== null && $data instanceof UpdateTeamData && $team !== null) {
            $data = $data->mergeChanges($original, $team);
        }

        $slug = Str::slug($data->name);

        if ($this->teams->nameOrSlugExists($data->name, $slug, $team?->id)) {
            throw new TeamNameAlreadyExists;
        }

        return $this->teams->save($team, $data, $slug);
    }
}
