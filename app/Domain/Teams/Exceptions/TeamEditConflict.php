<?php

namespace App\Domain\Teams\Exceptions;

use DomainException;

final class TeamEditConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('Outra edição alterou a equipe. Reabra o formulário para conferir a versão atual.');
    }
}
