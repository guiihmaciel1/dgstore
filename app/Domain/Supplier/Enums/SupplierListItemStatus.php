<?php

declare(strict_types=1);

namespace App\Domain\Supplier\Enums;

/**
 * Situação de um item em relação à lista anterior do mesmo fornecedor.
 */
enum SupplierListItemStatus: string
{
    case Base = 'base';           // primeira lista do fornecedor
    case New = 'new';             // entrou
    case Restocked = 'restocked'; // estava esgotado e voltou
    case Up = 'up';
    case Down = 'down';
    case Same = 'same';
    case Out = 'out';             // esgotou nesta lista
    case StillOut = 'still_out';  // já estava esgotado
}
