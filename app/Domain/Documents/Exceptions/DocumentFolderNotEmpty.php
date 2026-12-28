<?php

namespace App\Domain\Documents\Exceptions;

use DomainException;

final class DocumentFolderNotEmpty extends DomainException
{
    public function __construct()
    {
        parent::__construct('Exclua os arquivos e as subpastas antes de excluir esta pasta.');
    }
}
