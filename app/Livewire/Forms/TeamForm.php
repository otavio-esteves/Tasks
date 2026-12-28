<?php

namespace App\Livewire\Forms;

use App\Application\Teams\Data\CreateTeamData;
use App\Application\Teams\Data\UpdateTeamData;
use App\Application\Teams\SaveTeam;
use App\Models\Team;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Form;

class TeamForm extends Form
{
    #[Locked]
    public ?int $selected_id = null;

    #[Locked]
    public array $original = [];

    #[Validate('required|string|min:3|max:255')]
    public string $name = '';

    #[Validate('nullable|string')]
    public ?string $description = '';

    #[Validate('required|string|in:buildings,users-three,wrench,leaf,heartbeat,graduation-cap,shield-check,truck,lightbulb,briefcase')]
    public string $icon = 'buildings';

    public function setTeam(Team $team): void
    {
        $this->selected_id = $team->id;
        $this->name = $team->name;
        $this->description = $team->description;
        $this->icon = $team->icon;
        $this->original = $team->only(['name', 'description', 'icon']);
    }

    public function save(SaveTeam $saveTeam): void
    {
        $this->name = trim($this->name);
        $this->validate();

        $values = ['name' => $this->name, 'description' => $this->description, 'icon' => $this->icon];
        $original = $this->selected_id ? UpdateTeamData::fromArray($this->original) : null;
        $data = $this->selected_id ? UpdateTeamData::fromArray($values) : CreateTeamData::fromArray($values);

        $saveTeam->handle($this->selected_id, $data, $original);
    }
}
