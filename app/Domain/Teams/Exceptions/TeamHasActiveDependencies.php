<?php

namespace App\Domain\Teams\Exceptions;

use DomainException;

class TeamHasActiveDependencies extends DomainException
{
    public function __construct()
    {
        parent::__construct('A equipe possui usuários, categorias, tarefas, pastas ou documentos e não pode ser removida.');
    }
}
