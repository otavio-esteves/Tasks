<?php

namespace App\Domain\Tasks\Exceptions;

use DomainException;

final class InvalidTaskDateRange extends DomainException
{
    public function __construct()
    {
        parent::__construct('A data final deve ser igual ou posterior à data inicial.');
    }
}
