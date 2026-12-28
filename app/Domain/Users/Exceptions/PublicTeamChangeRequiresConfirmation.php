<?php

namespace App\Domain\Users\Exceptions;

use DomainException;

final class PublicTeamChangeRequiresConfirmation extends DomainException
{
    public function __construct()
    {
        parent::__construct('Confirme a equipe que ficará disponível aos visitantes sem login.');
    }
}
