<?php

namespace Database\Seeders;

use App\Domain\Tasks\TaskStatus;
use App\Models\Category;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(DevelopmentAccountSeeder::class);
        $teamId = User::query()->where('email', 'test@example.com')->sole()->team_id;
        $category = Category::firstOrCreate(
            [
                'team_id' => $teamId,
                'slug' => 'indicadores',
            ],
            [
                'name' => 'Indicadores',
                'description' => 'Tarefas de demonstração para os indicadores.',
            ],
        );

        $currentYear = now()->year;
        $tasks = [
            'planning' => ['Planejamento anual', $currentYear - 2, 11, 15, 10],
            'review' => ['Revisão anual', $currentYear - 1, 7, 10, 7],
            'maintenance' => ['Manutenção de janeiro', $currentYear, 1, 8, 5],
            'survey' => ['Vistoria de março', $currentYear, 3, 12, 3],
            'inventory' => ['Inventário de abril', $currentYear, 4, 22, 6],
            'update' => ['Atualização de maio', $currentYear, 5, 5, 10],
            'inspection' => ['Inspeção de junho', $currentYear, 6, 18, 4],
            'repair' => ['Reparo prioritário', $currentYear, 9, 3, 2],
            'conference' => ['Conferência operacional', $currentYear, 9, 8, 5],
            'training' => ['Treinamento de outubro', $currentYear, 10, 14, 8],
            'closing' => ['Fechamento de dezembro', $currentYear, 12, 2, 12],
        ];

        foreach ($tasks as $key => [$title, $year, $month, $day, $duration]) {
            $startDate = now()->setDate($year, $month, $day)->startOfDay();
            $this->createDemoTask($category, $key, $title, $startDate, $duration, $key === 'repair');
        }

        foreach (range(1, 45) as $index) {
            $startDate = now()->startOfYear()->addDays(($index - 1) * 7);
            $title = sprintf('Indicador periódico %02d', $index);

            $this->createDemoTask($category, "periodic-{$index}", $title, $startDate, 2 + ($index % 8), $index % 9 === 0);
        }
    }

    private function createDemoTask(Category $category, string $key, string $title, CarbonInterface $start, int $duration, bool $urgent): void
    {
        // Instalações antigas podem ter tarefas sem chave. Preserve também as excluídas.
        if (Task::withTrashed()->where('team_id', $category->team_id)->where('title', $title)->exists()) {
            return;
        }

        Task::withTrashed()->firstOrCreate(['demo_key' => $key], [
            'team_id' => $category->team_id,
            'title' => $title,
            'category_id' => $category->id,
            'location' => 'Operações',
            'observation' => 'Tarefa de demonstração para os indicadores.',
            'start_date' => $start->toDateString(),
            'due_date' => $start->copy()->addDays($duration)->toDateString(),
            'is_urgent' => $urgent,
            'status' => TaskStatus::Pending,
        ]);
    }
}
