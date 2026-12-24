<?php

use App\Domain\Categories\DefaultChecklists;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DefaultChecklists::BY_SLUG as $slug => $labels) {
            DB::table('categories')
                ->where('slug', $slug)
                ->whereNull('deleted_at')
                ->whereNull('default_checklist')
                ->update(['default_checklist' => json_encode($labels, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        // Keep the populated checklists, including any edits made after the upgrade.
    }
};
