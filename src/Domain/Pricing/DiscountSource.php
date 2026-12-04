<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

enum DiscountSource: string
{
    case Category = 'category';
    case Registered = 'registered';
    case PromoCode = 'promo_code';
}
