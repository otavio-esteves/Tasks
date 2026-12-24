<?php

namespace App\Livewire\Forms;

use App\Application\Categories\Data\CreateCategoryData;
use App\Application\Categories\Data\UpdateCategoryData;
use App\Application\Categories\SaveCategory;
use App\Domain\Categories\DefaultChecklists;
use App\Models\Category;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Form;

class CategoryForm extends Form
{
    #[Locked]
    public ?int $selected_id = null;

    #[Validate('required|string|min:3|max:255')]
    public string $name = '';

    #[Validate('required|integer|exists:teams,id,deleted_at,NULL')]
    public string|int|null $team_id = '';

    #[Validate('nullable|string')]
    public ?string $description = '';

    #[Validate('string')]
    public string $defaultChecklist = '';

    #[Locked]
    public array $original = [];

    public function setCategory(Category $category): void
    {
        $this->selected_id = $category->id;
        $this->name = $category->name;
        $this->team_id = $category->team_id;
        $this->description = $category->description;
        $this->defaultChecklist = implode("\n", $category->default_checklist ?? []);
        $this->original = [
            'name' => $category->name,
            'team_id' => $category->team_id,
            'description' => $category->description,
            'default_checklist' => $category->default_checklist ?? [],
        ];
    }

    public function save(SaveCategory $saveCategory): void
    {
        $this->name = trim($this->name);
        $this->validate();

        $labels = DefaultChecklists::fromText($this->defaultChecklist);
        $original = $this->selected_id ? UpdateCategoryData::fromArray($this->original) : null;
        $values = [
            'name' => $this->name,
            'team_id' => $this->team_id,
            'description' => $this->description,
            'default_checklist' => $labels === ($original->defaultChecklist ?? []) ? null : $labels,
        ];
        $data = $this->selected_id
            ? UpdateCategoryData::fromArray($values)
            : CreateCategoryData::fromArray($values);

        $saveCategory->handle($this->selected_id, $data, $original);
    }
}
