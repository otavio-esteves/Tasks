<?php

namespace App\Livewire\Team;

use App\Application\Announcements\Queries\CountNotifications;
use App\Application\Categories\Data\CreateCategoryData;
use App\Application\Categories\SaveCategory;
use App\Application\Tasks\ChangeTaskStatus;
use App\Application\Tasks\CreateTask;
use App\Application\Tasks\Data\ChecklistChangeData;
use App\Application\Tasks\Data\CreateTaskAttachmentData;
use App\Application\Tasks\Data\CreateTaskData;
use App\Application\Tasks\Data\IndicatorPeriodData;
use App\Application\Tasks\Data\TaskListResult;
use App\Application\Tasks\Data\UpdateTaskData;
use App\Application\Tasks\DeleteTask;
use App\Application\Tasks\DeleteTaskAttachment;
use App\Application\Tasks\GetTask;
use App\Application\Tasks\Queries\ListMyTasks;
use App\Application\Tasks\Queries\ListTaskHistory;
use App\Application\Tasks\Queries\ListTasks;
use App\Application\Tasks\StoreTaskAttachments;
use App\Application\Tasks\UpdateTask;
use App\Application\Tasks\UpdateTaskChecklist;
use App\Application\Tasks\Validators\EnsureAssigneesBelongToTeam;
use App\Application\Teams\Queries\ListTeamOptions;
use App\Application\Users\Queries\ListTeamUsers;
use App\Domain\Categories\Exceptions\CategorySlugAlreadyExists;
use App\Domain\Tasks\Exceptions\ChecklistItemRemoved;
use App\Domain\Tasks\Exceptions\InvalidTaskAssignees;
use App\Domain\Tasks\Exceptions\InvalidTaskCategory;
use App\Domain\Tasks\Exceptions\InvalidTaskDateRange;
use App\Domain\Tasks\Exceptions\InvalidTaskStatusTransition;
use App\Domain\Tasks\Exceptions\TaskEditConflict;
use App\Domain\Tasks\Exceptions\TaskNotFound;
use App\Domain\Tasks\TaskStatus;
use App\Domain\Teams\Exceptions\TeamNotFound;
use App\Livewire\Actions\Logout;
use App\Livewire\Concerns\InteractsWithFriendlyExceptions;
use App\Livewire\Forms\TaskForm;
use App\Models\Category;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Rules\UploadBatchSize;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class TaskManager extends Component
{
    use AuthorizesRequests, InteractsWithFriendlyExceptions, WithFileUploads, WithPagination;

    private const INLINE_EDITABLE_FIELDS = ['title', 'location', 'category_id', 'due_date'];

    public Team $team;

    #[Locked]
    public string $activePanel = 'tasks';

    public TaskForm $form;

    #[Locked]
    public bool $creatingTask = false;

    #[Locked]
    public ?string $assigneePicker = null;

    public string $assigneeSearch = '';

    #[Locked]
    public array $originalTask = [];

    #[Locked]
    public array $originalInlineTask = [];

    #[Locked]
    public bool $historyOpen = false;

    #[Locked]
    public int $notificationCount = 0;

    public string $search = '';

    public string $filterCategoryId = '';

    public string $filterAssigneeId = '';

    public string $filterStatus = '';

    /** @var list<string> */
    #[Locked]
    public array $filterStatuses = [];

    /** @var list<string> */
    public array $myWorkStatuses = [];

    public string $filterUrgent = '';

    public string $indicatorStartDate = '';

    public string $indicatorEndDate = '';

    public string $indicatorGrouping = 'monthly';

    public string $reportAssigneeId = '';

    public string $reportStartDate = '';

    public string $reportEndDate = '';

    public string $reportChartStyle = 'lines';

    public string $quickFilter = 'total';

    public string $newCategoryName = '';

    public string $systemTab = 'teams';

    public ?int $inlineEditingTaskId = null;

    public string $inlineEditingField = '';

    public mixed $inlineEditValue = null;

    /** @var list<TemporaryUploadedFile> */
    public array $pendingAttachments = [];

    public function mount(Team $team): void
    {
        $this->authorize('view', $team);
        $this->authorize('viewAny', [Task::class, $team]);
        $this->team = $team;
        $this->indicatorStartDate = now()->startOfYear()->format('Y-m-d');
        $this->indicatorEndDate = now()->endOfYear()->format('Y-m-d');
        $view = request()->query('view');
        $this->selectPanel(is_string($view) ? $view : 'tasks');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openAssigneePicker(string $picker): void
    {
        $this->authorize('viewAny', [Task::class, $this->team]);
        if ($picker === 'editor') {
            $this->authorize('editAny', [Task::class, $this->team]);
        } elseif ($picker === 'report') {
            $this->authorize('viewReport', [Task::class, $this->team]);
        } elseif ($picker !== 'filter') {
            return;
        }

        $this->assigneePicker = $picker;
        $this->assigneeSearch = '';
        $this->resetPage('assigneesPage');
    }

    public function updatingAssigneeSearch(): void
    {
        $this->resetPage('assigneesPage');
    }

    public function closeAssigneePicker(): void
    {
        $this->reset(['assigneePicker', 'assigneeSearch']);
    }

    public function selectAssignee(?int $id, EnsureAssigneesBelongToTeam $validator): void
    {
        $this->authorize('viewAny', [Task::class, $this->team]);
        if ($id !== null) {
            try {
                $validator->handle($this->team->id, [$id]);
            } catch (InvalidTaskAssignees) {
                $this->closeAssigneePicker();

                return;
            }
        }

        if ($this->assigneePicker === 'report') {
            $this->authorize('viewReport', [Task::class, $this->team]);
            $this->reportAssigneeId = (string) $id;
        } elseif ($this->assigneePicker === 'filter') {
            $this->updatingFilterAssigneeId();
            $this->filterAssigneeId = (string) $id;
        }
        $this->closeAssigneePicker();
    }

    public function updatingFilterCategoryId(): void
    {
        $this->quickFilter = '';
        $this->resetPage();
    }

    public function updatingFilterAssigneeId(): void
    {
        $this->quickFilter = '';
        $this->resetPage();
    }

    public function updatingFilterStatus(string $status): void
    {
        $this->filterStatuses = TaskStatus::tryFrom($status) === null ? [] : [$status];
        $this->quickFilter = '';
        $this->resetPage();
    }

    public function toggleFilterStatus(string $status): void
    {
        if (TaskStatus::tryFrom($status) === null) {
            return;
        }

        if (in_array($status, $this->filterStatuses, true)) {
            $this->filterStatuses = array_values(array_diff($this->filterStatuses, [$status]));
        } else {
            $this->filterStatuses[] = $status;
        }

        $this->filterStatus = count($this->filterStatuses) === 1 ? $this->filterStatuses[0] : '';
        $this->quickFilter = '';
        $this->resetPage();
    }

    public function updatingFilterUrgent(): void
    {
        $this->quickFilter = '';
        $this->resetPage();
    }

    public function toggleMyWorkStatus(string $status): void
    {
        if (TaskStatus::tryFrom($status) === null) {
            return;
        }

        if (in_array($status, $this->myWorkStatuses, true)) {
            $this->myWorkStatuses = array_values(array_diff($this->myWorkStatuses, [$status]));
        } else {
            $this->myWorkStatuses[] = $status;
        }

        $this->resetPage('myWorkPage');
    }

    public function clearMyWorkStatuses(): void
    {
        $this->myWorkStatuses = [];
        $this->resetPage('myWorkPage');
    }

    public function updatedIndicatorGrouping(): void
    {
        if (! in_array($this->indicatorGrouping, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            $this->indicatorGrouping = 'monthly';
        }
    }

    public function updatingFormCategoryId(string|int $categoryId): void
    {
        if ($this->form->taskId || (string) $this->form->categoryId === (string) $categoryId) {
            return;
        }

        $this->authorize('create', [Task::class, $this->team]);

        /** @var Category|null $category */
        $category = $this->team->categories->find((int) $categoryId);
        $this->form->applyDefaultChecklist($category->default_checklist ?? []);
    }

    public function createNewCategory(SaveCategory $saveCategory): void
    {
        $this->authorize('create', Category::class);
        $this->newCategoryName = trim($this->newCategoryName);

        $validated = $this->validate([
            'newCategoryName' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $name = trim($validated['newCategoryName']);

        try {
            $data = CreateCategoryData::fromArray([
                'name' => $name,
                'team_id' => $this->team->id,
            ]);

            $category = $saveCategory->handle(null, $data);

            $this->team->load('categories');
            $this->updatingFormCategoryId($category->id);
            $this->form->categoryId = $category->id;
            $this->newCategoryName = '';
        } catch (CategorySlugAlreadyExists|TeamNotFound $e) {
            $this->addError('newCategoryName', $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->addError('newCategoryName', 'Erro ao criar categoria.');
        }
    }

    public function addChecklistItem(): bool
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if (! $this->form->taskId) {
            $this->form->addChecklistItem();

            return true;
        }

        $this->form->validateOnly('newChecklistItem');
        $label = trim($this->form->newChecklistItem);
        if ($label !== '') {
            $this->persistChecklistChange(ChecklistChangeData::add($label));
            $this->form->newChecklistItem = '';
        }

        return true;
    }

    public function removeChecklistItem(int $index, ?int $itemId = null): bool
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if (! $this->form->taskId) {
            $this->form->removeChecklistItem($index);

            return true;
        }

        $itemId ??= $this->form->checklistItems[$index]['id'] ?? null;
        if ($itemId === null) {
            return false;
        }

        return $this->persistChecklistChange(ChecklistChangeData::remove($itemId));
    }

    public function moveChecklistItem(int $from, int $to, ?int $itemId = null, ?int $targetId = null): bool
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if ($from === $to || $from < 0 || $to < 0) {
            return false;
        }
        if (! $this->form->taskId) {
            return $this->form->moveChecklistItem($from, $to);
        }

        $itemId ??= $this->form->checklistItems[$from]['id'] ?? null;
        $targetId ??= $this->form->checklistItems[$to]['id'] ?? null;
        if ($itemId === null || $targetId === null || $itemId === $targetId) {
            return false;
        }

        return $this->persistChecklistChange(ChecklistChangeData::move($itemId, $targetId, $from < $to));
    }

    public function closeModal(): true|string
    {
        try {
            if ($this->form->taskId && trim($this->form->newChecklistItem) !== '') {
                $this->addChecklistItem();
            }

            $this->resetForm();
            $this->dispatch('task-modal-closed');

            return true;
        } catch (TaskNotFound $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            report($e);

            return 'Não foi possível salvar a checklist agora. Tente novamente.';
        }
    }

    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }

    public function openLogin(Logout $logout): void
    {
        $logout();

        $this->redirectRoute('login', navigate: true);
    }

    public function selectSystemTab(string $tab): void
    {
        if (! in_array($tab, ['teams', 'categories', 'users', 'access'], true)) {
            return;
        }

        $resource = match ($tab) {
            'teams' => Team::class,
            'categories' => Category::class,
            default => User::class,
        };
        $this->authorize('viewAny', $resource);
        $this->systemTab = $tab;
    }

    public function selectStatus(string $status): void
    {
        if ($this->form->taskId) {
            $this->updateStatus((int) $this->form->taskId, $status);
        }
    }

    public function toggleAssignee(int $userId, EnsureAssigneesBelongToTeam $ensureAssigneesBelongToTeam): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        try {
            $ensureAssigneesBelongToTeam->handle($this->team->id, [$userId]);
        } catch (InvalidTaskAssignees) {
            return;
        }

        $selected = array_values(array_unique(array_map('intval', $this->form->assigneeIds)));

        if (in_array($userId, $selected, true)) {
            $this->form->assigneeIds = array_values(array_filter($selected, fn (int $id): bool => $id !== $userId));

            return;
        }

        $selected[] = $userId;
        $this->form->assigneeIds = $selected;
    }

    public function updateStatus(
        int $id,
        string $status,
        ?GetTask $getTask = null,
        ?ChangeTaskStatus $changeTaskStatus = null
    ): void {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $changeTaskStatus = $changeTaskStatus ?? app(ChangeTaskStatus::class);

        $validated = Validator::make(
            ['status' => $status],
            ['status' => ['required', Rule::enum(TaskStatus::class)]],
            ['status.enum' => 'O status selecionado e invalido.'],
        )->validate();

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('update', $task);

            $updated = $changeTaskStatus->handle($this->team->id, auth()->id(), $id, TaskStatus::from((string) $validated['status']));

            if ($this->form->taskId === $id) {
                $this->form->currentStatus = $updated->status->value;
            }

            $this->dispatch('task-status-updated');
        } catch (InvalidTaskCategory|InvalidTaskStatusTransition|TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel atualizar o status agora. Tente novamente.', 'error');
        }
    }

    public function cycleStatus(
        int $id,
        ?GetTask $getTask = null,
        ?ChangeTaskStatus $changeTaskStatus = null
    ): void {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $changeTaskStatus = $changeTaskStatus ?? app(ChangeTaskStatus::class);

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('update', $task);

            $changeTaskStatus->handle($this->team->id, auth()->id(), $id, $this->nextTaskStatus($task->status));
            $this->dispatch('task-status-updated');
        } catch (InvalidTaskCategory|InvalidTaskStatusTransition|TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel atualizar o status agora. Tente novamente.', 'error');
        }
    }

    public function cycleMyWorkStatus(
        int $teamId,
        int $id,
        ?GetTask $getTask = null,
        ?ChangeTaskStatus $changeTaskStatus = null
    ): void {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $changeTaskStatus = $changeTaskStatus ?? app(ChangeTaskStatus::class);

        try {
            $task = $getTask->handle($teamId, $id);
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');

            return;
        }

        $this->authorize('update', $task);
        abort_unless($task->assignees->contains('id', auth()->id()), 403);

        try {
            $changeTaskStatus->handle($teamId, auth()->id(), $id, $this->nextTaskStatus($task->status));
            $this->dispatch('task-status-updated');
        } catch (InvalidTaskStatusTransition|TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel atualizar o status agora. Tente novamente.', 'error');
        }
    }

    private function nextTaskStatus(TaskStatus $currentStatus): TaskStatus
    {
        $statuses = TaskStatus::cases();
        $currentIndex = array_search($currentStatus, $statuses, true);

        return $statuses[((int) $currentIndex + 1) % count($statuses)];
    }

    public function startInlineEdit(int $id, string $field, ?GetTask $getTask = null): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if (! in_array($field, self::INLINE_EDITABLE_FIELDS, true)) {
            return;
        }

        $getTask = $getTask ?? app(GetTask::class);

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('update', $task);
            $data = UpdateTaskData::fromTask($task, includeChecklist: false);
            $this->originalInlineTask = ['id' => $id, ...$data->editState()];

            $this->inlineEditingTaskId = $id;
            $this->inlineEditingField = $field;
            $this->inlineEditValue = match ($field) {
                'title' => $data->title,
                'location' => $data->location ?? '',
                'category_id' => $data->categoryId,
                'due_date' => $data->dueDate ?? '',
            };

            $this->resetErrorBag('inlineEditValue');
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel editar esta informacao agora.', 'error');
        }
    }

    public function saveInlineEdit(?GetTask $getTask = null, ?UpdateTask $updateTask = null): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if ($this->inlineEditingTaskId === null || ! in_array($this->inlineEditingField, self::INLINE_EDITABLE_FIELDS, true)) {
            return;
        }

        $validated = Validator::make(
            ['inlineEditValue' => $this->inlineEditValue],
            ['inlineEditValue' => $this->inlineValidationRules()],
            ['inlineEditValue.date_format' => 'Informe uma data final válida no formato dd/mm/aaaa.'],
        )->validate();

        $getTask = $getTask ?? app(GetTask::class);
        $updateTask = $updateTask ?? app(UpdateTask::class);

        try {
            $task = $getTask->handle($this->team->id, $this->inlineEditingTaskId);
            $this->authorize('update', $task);

            if (($this->originalInlineTask['id'] ?? null) !== $task->id) {
                throw new TaskEditConflict;
            }

            $original = UpdateTaskData::fromArray($this->originalInlineTask);
            $data = UpdateTaskData::fromArray([
                ...$original->editState(),
                $this->inlineEditingField => $validated['inlineEditValue'] ?? null,
            ]);
            $updateTask->handle($this->team->id, auth()->id(), $task->id, $data, writeChecklist: false, original: $original);

            $this->cancelInlineEdit();
            $this->dispatch('task-inline-updated');
        } catch (InvalidTaskDateRange|TaskEditConflict $e) {
            $this->addError('inlineEditValue', $e->getMessage());
        } catch (InvalidTaskAssignees|InvalidTaskCategory|TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel salvar esta informacao agora.', 'error');
        }
    }

    public function selectInlineCategory(int $categoryId): void
    {
        if ($this->inlineEditingField !== 'category_id') {
            return;
        }

        $this->inlineEditValue = $categoryId;
        $this->saveInlineEdit();
    }

    public function toggleInlineUrgency(
        int $id,
        ?GetTask $getTask = null,
        ?UpdateTask $updateTask = null
    ): void {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $updateTask = $updateTask ?? app(UpdateTask::class);

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('update', $task);

            $original = UpdateTaskData::fromTask($task, includeChecklist: false);
            $data = UpdateTaskData::fromArray([...$original->editState(), 'is_urgent' => ! $task->is_urgent]);
            $updateTask->handle($this->team->id, auth()->id(), $task->id, $data, writeChecklist: false, original: $original);

            $this->dispatch('task-inline-updated');
        } catch (InvalidTaskCategory|TaskNotFound|TaskEditConflict $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel atualizar a prioridade agora.', 'error');
        }
    }

    public function cancelInlineEdit(): void
    {
        $this->reset(['inlineEditingTaskId', 'inlineEditingField', 'inlineEditValue', 'originalInlineTask']);
        $this->resetErrorBag('inlineEditValue');
    }

    public function save(
        ?GetTask $getTask = null,
        ?CreateTask $createTask = null,
        ?UpdateTask $updateTask = null
    ): void {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $createTask = $createTask ?? app(CreateTask::class);
        $updateTask = $updateTask ?? app(UpdateTask::class);

        $this->resetErrorBag('taskConflict');
        $this->form->validate();

        try {
            if ($this->form->taskId) {
                $task = $getTask->handle($this->team->id, (int) $this->form->taskId);
                $this->authorize('update', $task);

                if (($this->originalTask['id'] ?? null) !== $task->id) {
                    throw new TaskEditConflict;
                }

                $data = UpdateTaskData::fromArray($this->form->formState());
                $draft = trim($this->form->newChecklistItem);
                $updateTask->handle(
                    $this->team->id,
                    auth()->id(),
                    $task->id,
                    $data,
                    writeChecklist: false,
                    checklistChange: $draft === '' ? null : ChecklistChangeData::add($draft),
                    original: UpdateTaskData::fromArray($this->originalTask),
                );
            } else {
                $this->authorize('create', [Task::class, $this->team]);
                $this->form->addChecklistItem();

                $data = CreateTaskData::fromArray($this->form->formState());
                $createTask->handle($this->team->id, auth()->id(), $data);
            }

            $this->resetForm();
            $this->dispatch('task-saved');
        } catch (TaskEditConflict $e) {
            $this->addError('taskConflict', $e->getMessage());
        } catch (InvalidTaskDateRange $e) {
            $this->addError('form.dueDate', $e->getMessage());
        } catch (InvalidTaskAssignees|InvalidTaskCategory|TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel salvar a tarefa agora. Tente novamente.', 'error');
        }
    }

    public function edit(int $id, string $view = 'details', ?GetTask $getTask = null): void
    {
        $getTask = $getTask ?? app(GetTask::class);

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('view', $task);

            $this->resetForm();
            $original = $this->form->setTask($task, includePrivateDetails: ! session()->get('public_access_authenticated'));
            $this->originalTask = ['id' => $id, ...$original->editState()];
            if ($view === 'history') {
                $this->openHistory();
            }
            $this->dispatch('open-task-modal', mode: 'edit', view: $view);
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel carregar a tarefa.', 'error');
        }
    }

    public function delete(int $id, ?GetTask $getTask = null, ?DeleteTask $deleteTask = null): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        $getTask = $getTask ?? app(GetTask::class);
        $deleteTask = $deleteTask ?? app(DeleteTask::class);

        try {
            $task = $getTask->handle($this->team->id, $id);
            $this->authorize('delete', $task);

            $deleteTask->handle($this->team->id, $id);

            if ($this->form->taskId === $id) {
                $this->resetForm();
                $this->dispatch('task-modal-closed');
            }

            session()->flash('success', 'Tarefa removida com sucesso!');
            $this->dispatch('task-deleted');
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Nao foi possivel remover a tarefa agora.', 'error');
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', [Task::class, $this->team]);
        $this->resetForm();
        $this->creatingTask = true;
        $this->dispatch('open-task-modal', mode: 'create', view: 'details');
    }

    public function resetForm(): void
    {
        $this->form->reset();
        $this->reset(['pendingAttachments', 'originalTask', 'historyOpen', 'creatingTask', 'assigneePicker', 'assigneeSearch']);
        $this->resetValidation();
        $this->resetPage('taskHistoryPage');
    }

    public function openHistory(): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);
        $this->resetPage('taskHistoryPage');
        $this->historyOpen = $this->form->taskId !== null;
    }

    public function closeHistory(): void
    {
        $this->historyOpen = false;
    }

    public function uploadAttachments(StoreTaskAttachments $storeTaskAttachments): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if (! $this->form->taskId) {
            return;
        }

        $this->validate([
            'pendingAttachments' => ['bail', 'required', 'array', 'max:'.UploadBatchSize::MAX_FILES, new UploadBatchSize],
            'pendingAttachments.*' => ['file', 'max:'.UploadBatchSize::MAX_FILE_SIZE_KB, 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,webp,txt'],
        ]);

        try {
            $task = app(GetTask::class)->handle($this->team->id, (int) $this->form->taskId);
            $this->authorize('update', $task);

            $uploads = array_map(
                static fn (TemporaryUploadedFile $file): CreateTaskAttachmentData => new CreateTaskAttachmentData(
                    sourcePath: $file->getRealPath(),
                    originalName: Str::limit($file->getClientOriginalName(), 240, ''),
                    mimeType: $file->getMimeType() ?: 'application/octet-stream',
                    size: (int) $file->getSize(),
                ),
                $this->pendingAttachments,
            );

            foreach ($storeTaskAttachments->handle($this->team->id, auth()->id(), $task->id, $uploads) as $attachment) {
                $this->form->attachments[] = [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'mimeType' => $attachment->mime_type,
                    'size' => $attachment->size,
                ];
            }

            $this->reset('pendingAttachments');
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Não foi possível enviar os arquivos agora. Tente novamente.', 'error');
        }
    }

    public function removeAttachment(int $attachmentId, DeleteTaskAttachment $deleteTaskAttachment): void
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        if (! $this->form->taskId) {
            return;
        }

        try {
            $task = app(GetTask::class)->handle($this->team->id, (int) $this->form->taskId);
            $this->authorize('update', $task);

            $attachment = $deleteTaskAttachment->handle($this->team->id, $task->id, $attachmentId);
            $this->form->attachments = array_values(array_filter(
                $this->form->attachments,
                fn (array $attachment): bool => $attachment['id'] !== $attachmentId,
            ));
        } catch (TaskNotFound $e) {
            $this->flashException($e, 'error');
        } catch (Throwable $e) {
            $this->flashUnexpected($e, 'Não foi possível remover o arquivo agora. Tente novamente.', 'error');
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterAssigneeId', 'filterCategoryId', 'filterStatus', 'filterStatuses', 'filterUrgent']);
        $this->closeAssigneePicker();
        $this->quickFilter = 'total';
        $this->resetPage();
    }

    public function openIndicators(): void
    {
        $this->reset(['search', 'filterAssigneeId', 'filterCategoryId', 'filterStatus', 'filterStatuses', 'filterUrgent']);
        $this->quickFilter = 'total';
        $this->activePanel = 'indicators';
        $this->resetPage();
    }

    public function selectPanel(string $panel, bool $resetIndicators = false): void
    {
        $this->authorize('viewAny', [Task::class, $this->team]);
        $this->closeAssigneePicker();
        $panels = session()->get('public_access_authenticated')
            ? ['tasks', 'announcements', 'documents', 'indicators']
            : ['tasks', 'my-work', 'announcements', 'documents', 'indicators', 'reports'];
        $this->activePanel = in_array($panel, $panels, true) ? $panel : 'tasks';

        if ($this->activePanel === 'indicators' && $resetIndicators) {
            $this->openIndicators();
        }
    }

    #[On('notification-count-changed')]
    public function refreshNotifications(CountNotifications $countNotifications): void
    {
        $this->authorize('viewAny', [Task::class, $this->team]);
        $this->notificationCount = $countNotifications->handle(auth()->user(), (bool) session()->get('public_access_authenticated'));
        $this->skipRender();
    }

    public function applyQuickFilter(string $filter): void
    {
        if ($filter === 'total') {
            $this->reset(['filterAssigneeId', 'filterCategoryId', 'filterStatus', 'filterStatuses', 'filterUrgent']);
            $this->quickFilter = 'total';
        } else {
            $this->quickFilter = $this->quickFilter === $filter ? 'total' : $filter;
        }

        $this->resetPage();
    }

    public function render(
        ListTasks $listTasks,
        ListMyTasks $listMyTasks,
        ListTeamOptions $listTeamOptions,
        ListTeamUsers $listTeamUsers,
        CountNotifications $countNotifications,
        ListTaskHistory $listTaskHistory,
    ) {
        $this->authorize('viewAny', [Task::class, $this->team]);

        /** @var User $currentUser */
        $currentUser = auth()->user();
        $isPublicVisitor = (bool) session()->get('public_access_authenticated');
        $includePeriods = $this->activePanel === 'indicators';
        if (in_array($this->activePanel, ['tasks', 'indicators'], true)) {
            $filters = $this->listFilters($includePeriods);
            $listing = $listTasks->handle($this->team->id, $this->search, $filters, 15, $includePeriods);
            if ($listing->tasks->currentPage() > $listing->tasks->lastPage()) {
                $this->setPage($listing->tasks->lastPage());
                $listing = $listTasks->handle($this->team->id, $this->search, $filters, 15, $includePeriods);
            }
        } else {
            $listing = new TaskListResult(new LengthAwarePaginator([], 0, 15), [
                'total' => 0, 'urgent' => 0, 'overdue' => 0, 'in_progress' => 0, 'completed' => 0,
            ], []);
        }

        $myTasks = new LengthAwarePaginator([], 0, 15);
        if ($this->activePanel === 'my-work' && ! $isPublicVisitor) {
            $myTasks = $listMyTasks->handle($currentUser, statuses: $this->myWorkStatuses);
            if ($myTasks->currentPage() > $myTasks->lastPage()) {
                $this->setPage($myTasks->lastPage(), 'myWorkPage');
                $myTasks = $listMyTasks->handle($currentUser, statuses: $this->myWorkStatuses);
            }
        }

        $history = null;
        if ($this->historyOpen && $this->form->taskId && ! $isPublicVisitor) {
            $this->authorize('editAny', [Task::class, $this->team]);
            try {
                $history = $listTaskHistory->handle($this->team->id, $this->form->taskId);
            } catch (TaskNotFound $e) {
                $this->closeHistory();
                $this->addError('taskConflict', $e->getMessage());
            }
        }

        $this->notificationCount = $countNotifications->handle($currentUser, $isPublicVisitor);
        $needsEditor = ! $isPublicVisitor && ($this->creatingTask || $this->form->taskId !== null);
        $needsFilters = in_array($this->activePanel, ['tasks', 'indicators'], true);
        $ids = $needsEditor ? $this->form->assigneeIds : [];
        if ($needsFilters && $this->filterAssigneeId !== '') {
            $ids[] = (int) $this->filterAssigneeId;
        }
        if ($this->activePanel === 'reports' && $this->reportAssigneeId !== '') {
            $ids[] = (int) $this->reportAssigneeId;
        }
        foreach ($history ?? [] as $entry) {
            $changes = $entry['metadata']['assignee_ids'] ?? [];
            $historyIds = [...($changes['from'] ?? []), ...($changes['to'] ?? [])];
            $ids = [...$ids, ...array_diff($historyIds, array_keys($changes['names'] ?? []))];
        }
        $ids = array_unique(array_map('intval', $ids));

        return view('livewire.team.task-manager', [
            'history' => $history,
            'tasks' => $listing->tasks,
            'myTasks' => $myTasks,
            'summary' => $listing->summary,
            'monthlyTasks' => $listing->monthlyTasks,
            'categories' => $needsFilters || $needsEditor ? $this->team->categories : collect(),
            'statusOptions' => TaskStatus::cases(),
            'teams' => $isPublicVisitor ? collect([$this->team]) : $listTeamOptions->handle(),
            'users' => $ids === [] ? collect() : $listTeamUsers->handle($this->team->id, $ids),
            'assigneeOptions' => $this->assigneePicker === null ? null : $listTeamUsers->search($this->team->id, $this->assigneeSearch),
            'isPublicVisitor' => $isPublicVisitor,
        ])->layout('layouts.app');
    }

    /**
     * @return array{category_id?:int,assignee_id?:int,statuses?:list<string>,urgent?:bool,quick_filter?:string,indicator_start_date?:string,indicator_end_date?:string,indicator_grouping?:string}
     */
    private function listFilters(bool $includePeriods): array
    {
        $filters = [];

        if ($this->filterCategoryId !== '') {
            $filters['category_id'] = (int) $this->filterCategoryId;
        }

        if ($this->filterAssigneeId !== '') {
            $filters['assignee_id'] = (int) $this->filterAssigneeId;
        }

        if ($this->filterStatuses !== []) {
            $filters['statuses'] = $this->filterStatuses;
        }

        if ($this->filterUrgent !== '') {
            $filters['urgent'] = $this->filterUrgent === '1';
        }

        if (! in_array($this->quickFilter, ['', 'total'], true)) {
            $filters['quick_filter'] = (string) $this->quickFilter;
        }

        if (! $includePeriods) {
            return $filters;
        }

        try {
            IndicatorPeriodData::fromInput($this->indicatorStartDate, $this->indicatorEndDate, $this->indicatorGrouping);
            $this->resetErrorBag('indicatorPeriod');
            $filters['indicator_start_date'] = $this->indicatorStartDate;
            $filters['indicator_end_date'] = $this->indicatorEndDate;
            $filters['indicator_grouping'] = $this->indicatorGrouping;
        } catch (InvalidArgumentException $e) {
            $this->addError('indicatorPeriod', $e->getMessage());
            $filters['indicator_start_date'] = now()->startOfYear()->format('Y-m-d');
            $filters['indicator_end_date'] = now()->endOfYear()->format('Y-m-d');
            $filters['indicator_grouping'] = 'monthly';
        }

        return $filters;
    }

    public function toggleChecklistItem(int $index, ?int $itemId = null, ?bool $completed = null): bool
    {
        $this->authorize('editAny', [Task::class, $this->team]);

        $item = $this->form->checklistItems[$index] ?? null;
        $hadErrors = $this->getErrorBag()->isNotEmpty();
        if ($this->form->taskId) {
            $itemId ??= $item['id'] ?? null;
            if ($itemId === null) {
                return false;
            }

            if (! $this->persistChecklistChange(ChecklistChangeData::complete($itemId, $completed ?? ! ($item['is_completed'] ?? false)))) {
                return false;
            }
        } elseif ($item !== null) {
            $this->form->checklistItems[$index]['is_completed'] = ! ($item['is_completed'] ?? false);
        } else {
            return false;
        }

        // Alpine usa o estado atualizado do formulário. Indicadores e histórico precisam do novo HTML.
        if ($this->activePanel === 'tasks' && ! $this->historyOpen && ! $hadErrors) {
            $this->skipRender();
        }

        return true;
    }

    private function persistChecklistChange(ChecklistChangeData $change): bool
    {
        $this->resetErrorBag('checklist');
        $task = app(GetTask::class)->handle($this->team->id, (int) $this->form->taskId);
        $this->authorize('update', $task);

        try {
            $updated = app(UpdateTaskChecklist::class)->handle($task, auth()->id(), $change);
        } catch (ChecklistItemRemoved $e) {
            $task = app(GetTask::class)->handle($this->team->id, (int) $this->form->taskId);
            $this->form->checklistItems = UpdateTaskData::fromTask($task)->checklistItemsForMutation();
            $this->addError('checklist', $e->getMessage());

            return false;
        }

        $this->form->checklistItems = UpdateTaskData::fromTask($updated)->checklistItemsForMutation();

        return true;
    }

    /**
     * @return array<int, mixed>
     */
    private function inlineValidationRules(): array
    {
        return match ($this->inlineEditingField) {
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'category_id' => [
                'required',
                'integer',
                'exists:categories,id,deleted_at,NULL',
            ],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            default => [],
        };
    }
}
