<?php

namespace App\Domain\Announcements\Exceptions;

use DomainException;

class AnnouncementEditConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('Outra edição alterou o mesmo campo. Copie seu rascunho e reabra o aviso para conferir a versão atual.');
    }
}
