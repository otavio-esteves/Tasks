<?php

namespace App\Domain\Tasks\Exceptions;

use DomainException;

final class ChecklistItemRemoved extends DomainException
{
    public function __construct()
    {
        parent::__construct('Esta etapa foi removida em outra edição. O checklist foi atualizado.');
    }
}
