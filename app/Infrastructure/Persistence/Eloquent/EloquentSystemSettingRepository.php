<?php

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\System\Contracts\SystemSettingRepository;
use App\Application\System\Data\SystemAccessData;
use App\Domain\System\Exceptions\InvalidPublicAccessUser;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EloquentSystemSettingRepository implements SystemSettingRepository
{
    public function getAccess(): SystemAccessData
    {
        $setting = SystemSetting::query()->first();

        if ($setting === null) {
            return new SystemAccessData(loginRequired: true, publicUserId: null);
        }

        return new SystemAccessData(
            loginRequired: (bool) $setting->login_required,
            publicUserId: $setting->public_user_id,
        );
    }

    public function saveAccess(SystemAccessData $data): SystemAccessData
    {
        return DB::transaction(function () use ($data): SystemAccessData {
            if (! $data->loginRequired) {
                $user = User::query()->lockForUpdate()->find($data->publicUserId);
                if ($user === null || $user->isAdmin() || ! $user->team()->exists()) {
                    throw new InvalidPublicAccessUser;
                }
            }

            $now = now();
            DB::table('system_settings')->upsert([
                'login_required' => $data->loginRequired,
                'public_user_id' => $data->publicUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ], [DB::raw('(1)')], ['login_required', 'public_user_id', 'updated_at']);

            return $data;
        });
    }
}
