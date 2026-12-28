<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Exceptions;

use RuntimeException;

class StaleSupplierListException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Outra lista deste fornecedor foi salva ou desfeita enquanto isso. Atualize e interprete de novo.');
    }
}
