<?php

namespace App\Domain\System\Exceptions;

use DomainException;

class InvalidPublicAccessUser extends DomainException
{
    public function __construct()
    {
        parent::__construct('Selecione um usuário comum vinculado a uma equipe ativa para o acesso sem login.');
    }
}
