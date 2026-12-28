<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $settings = DB::table('system_settings')->orderBy('id')->lockForUpdate()->get();
            if ($settings->count() > 1) {
                $first = $settings->first();
                foreach ($settings as $setting) {
                    if ($setting->login_required !== $first->login_required || $setting->public_user_id !== $first->public_user_id) {
                        throw new RuntimeException('Há configurações de acesso divergentes em system_settings. Confirme qual deve prevalecer antes de repetir a migration.');
                    }
                }

                DB::table('system_settings')->where('id', '!=', $first->id)->delete();
            }

            // Todas as linhas têm a mesma chave, inclusive a primeira inserção concorrente.
            DB::statement('CREATE UNIQUE INDEX system_settings_singleton ON system_settings ((1))');
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX system_settings_singleton');
    }
};
