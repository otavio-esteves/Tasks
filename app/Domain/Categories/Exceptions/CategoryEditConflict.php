<?php

namespace App\Domain\Categories\Exceptions;

use DomainException;

final class CategoryEditConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('Outra edição alterou a categoria. Reabra o formulário para conferir a versão atual.');
    }
}
