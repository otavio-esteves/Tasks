<?php

namespace App\Domain\Documents\Exceptions;

use DomainException;

class DocumentFolderAlreadyExists extends DomainException
{
    public function __construct()
    {
        parent::__construct('Já existe uma pasta com esse nome neste local.');
    }
}
