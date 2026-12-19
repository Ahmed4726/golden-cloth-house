<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class ProductSoldOut
{
    use Dispatchable;

    public function __construct(public int $productId) {}
}
