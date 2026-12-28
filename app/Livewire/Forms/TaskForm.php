<?php

namespace App\Livewire\Forms;

use App\Application\Tasks\Data\ChecklistItemData;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Models\Task;
use Livewire\Attributes\Validate;
use Livewire\Form;

class TaskForm extends Form
{
    public ?int $taskId = null;

    #[Validate('required|string|min:3|max:255')]
    public string $title = '';

    #[Validate('nullable|string|max:255')]
    public string $location = '';

    #[Validate('required|integer|exists:categories,id,deleted_at,NULL')]
    public string|int $categoryId = '';

    #[Validate('nullable|date_format:Y-m-d', message: [
        'startDate.date_format' => 'Informe uma data inicial válida no formato dd/mm/aaaa.',
    ])]
    public string $startDate = '';

    #[Validate('nullable|date_format:Y-m-d|after_or_equal:startDate', message: [
        'dueDate.date_format' => 'Informe uma data final válida no formato dd/mm/aaaa.',
        'dueDate.after_or_equal' => 'A data final deve ser igual ou posterior à data inicial.',
    ])]
    public string $dueDate = '';

    #[Validate('boolean')]
    public bool $isUrgent = false;

    #[Validate([
        'assigneeIds' => 'array',
        'assigneeIds.*' => 'integer|distinct|exists:users,id',
    ])]
    public array $assigneeIds = [];

    #[Validate('nullable|string')]
    public string $observation = '';

    public string $currentStatus = 'pending';

    #[Validate('nullable|string|max:255')]
    public string $newChecklistItem = '';

    #[Validate([
        'checklistItems.*.id' => 'nullable|integer',
        'checklistItems.*.label' => 'nullable|string|max:255',
        'checklistItems.*.is_completed' => 'boolean',
        'checklistItems.*.sort_order' => 'integer|min:0',
    ])]
    public array $checklistItems = [];

    /** @var list<array{id:int,name:string,mimeType:string,size:int}> */
    public array $attachments = [];

    public function setTask(Task $task, bool $includePrivateDetails = true): UpdateTaskData
    {
        $original = UpdateTaskData::fromTask($task);
        $data = $original->toFormState();

        $this->taskId = $task->id;
        $this->title = $data['title'];
        $this->location = $data['location'];
        $this->categoryId = $data['categoryId'];
        $this->startDate = $data['startDate'];
        $this->dueDate = $data['dueDate'];
        $this->isUrgent = $data['isUrgent'];
        $this->assigneeIds = $data['assigneeIds'];
        $this->observation = $data['observation'];
        $this->currentStatus = $task->status->value;
        $this->checklistItems = $data['checklistItems'];
        $this->attachments = $includePrivateDetails ? $task->attachments->map(fn ($attachment): array => [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'mimeType' => $attachment->mime_type,
            'size' => $attachment->size,
        ])->all() : [];

        return $original;
    }

    public function addChecklistItem(): void
    {
        $this->validateOnly('newChecklistItem');

        $label = trim($this->newChecklistItem);

        if ($label === '') {
            return;
        }

        $this->checklistItems[] = [
            'id' => null,
            'label' => $label,
            'is_completed' => false,
            'sort_order' => $this->nextChecklistSortOrder(),
        ];

        $this->newChecklistItem = '';
    }

    public function removeChecklistItem(int $index): void
    {
        unset($this->checklistItems[$index]);
        $this->checklistItems = array_values($this->checklistItems);
    }

    public function moveChecklistItem(int $from, int $to): bool
    {
        if (! isset($this->checklistItems[$from], $this->checklistItems[$to])) {
            return false;
        }

        $moved = array_splice($this->checklistItems, $from, 1);
        array_splice($this->checklistItems, $to, 0, $moved);
        foreach ($this->checklistItems as $index => $item) {
            $this->checklistItems[$index]['sort_order'] = $index;
        }

        return true;
    }

    /** @param list<string> $labels */
    public function applyDefaultChecklist(array $labels): void
    {
        $customItems = array_filter($this->checklistItems, fn (array $item): bool => ! ($item['is_default'] ?? false));

        $this->checklistItems = [];

        foreach ($labels as $index => $label) {
            $this->checklistItems[] = [
                ...(new ChecklistItemData($label, false, $index))->toFormState(),
                'is_default' => true,
            ];
        }

        foreach ($customItems as $item) {
            $item['sort_order'] = count($this->checklistItems);
            $this->checklistItems[] = $item;
        }
    }

    public function formState(): array
    {
        return [
            'title' => $this->title,
            'location' => $this->location,
            'category_id' => $this->categoryId,
            'start_date' => $this->startDate,
            'due_date' => $this->dueDate,
            'is_urgent' => $this->isUrgent,
            'assignee_ids' => $this->assigneeIds,
            'observation' => $this->observation,
            'checklist_items' => $this->checklistItems,
        ];
    }

    private function nextChecklistSortOrder(): int
    {
        if ($this->checklistItems === []) {
            return 0;
        }

        return max(array_map(
            fn (array $item): int => (int) ($item['sort_order'] ?? 0),
            $this->checklistItems,
        )) + 1;
    }
}
