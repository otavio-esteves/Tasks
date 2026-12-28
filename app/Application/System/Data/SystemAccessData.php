<?php

namespace App\Application\System\Data;

final readonly class SystemAccessData
{
    public function __construct(
        public bool $loginRequired,
        public ?int $publicUserId,
    ) {}

    public function usesPublicAccount(int $userId): bool
    {
        return ! $this->loginRequired && $this->publicUserId === $userId;
    }
}
