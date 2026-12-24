<?php

namespace App\Application\Users;

use App\Application\Users\Contracts\UserRepository;

final readonly class DeleteOwnAccount
{
    public function __construct(private UserRepository $users) {}

    public function handle(int $userId): void
    {
        $this->users->deleteAccount($userId);
    }
}
