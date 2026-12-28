<?php

namespace App\Domain\Users\Exceptions;

use DomainException;

final class UserTeamEditConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('Outra edição alterou os vínculos. Reabra o formulário para revisar as equipes antes de salvar.');
    }
}
