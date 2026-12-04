<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

enum PromoCodeState: string
{
    case Active = 'active';
    case NotStarted = 'not_started';
    case Expired = 'expired';
}
