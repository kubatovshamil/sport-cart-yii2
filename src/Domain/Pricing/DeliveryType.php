<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

enum DeliveryType: string
{
    case Standard = 'standard';
    case Express = 'express';
}
