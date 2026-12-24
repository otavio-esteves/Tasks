<?php

namespace App\Domain\Documents\Exceptions;

use DomainException;

final class DocumentArchiveTooLarge extends DomainException
{
    public function __construct()
    {
        parent::__construct('O ZIP aceita até 100 arquivos e 100 MB por download. Baixe os demais documentos individualmente.');
    }
}
