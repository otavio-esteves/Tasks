<?php

namespace App\Http\Controllers;

use App\Application\Tasks\Queries\GetGeneralTaskReport;
use App\Application\Users\Queries\ListTeamUsers;
use App\Domain\Tasks\Exceptions\TaskReportTooLarge;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GeneralTaskReportController extends Controller
{
    public function __invoke(
        Request $request,
        Team $team,
        GetGeneralTaskReport $getGeneralTaskReport,
        ListTeamUsers $listTeamUsers,
    ) {
        Gate::authorize('viewReport', [Task::class, $team]);

        $validated = $request->validate([
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'chart_style' => ['nullable', 'in:lines,columns,pie'],
        ]);

        $users = $listTeamUsers->handle($team->id);
        $assigneeId = isset($validated['assignee_id']) ? (int) $validated['assignee_id'] : null;

        if ($assigneeId !== null && ! $users->contains('id', $assigneeId)) {
            abort(404);
        }

        try {
            $report = $getGeneralTaskReport->handle($team->id, [
                'assignee_id' => $assigneeId,
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
            ]);
        } catch (TaskReportTooLarge $e) {
            return response()->view('reports.too-large', [
                'team' => $team,
                'message' => $e->getMessage(),
            ], 422);
        }

        return view('reports.general', [
            'team' => $team,
            'report' => $report,
            'assignee' => $assigneeId === null ? null : $users->firstWhere('id', $assigneeId),
            'startDate' => $validated['start_date'] ?? null,
            'endDate' => $validated['end_date'] ?? null,
            'chartStyle' => $validated['chart_style'] ?? 'lines',
        ]);
    }
}
