<?php

namespace App\Domain\Tasks\Exceptions;

use DomainException;

final class TaskEditConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('Outra edição alterou o mesmo campo. Confira a versão atual da tarefa antes de salvar novamente.');
    }
}
