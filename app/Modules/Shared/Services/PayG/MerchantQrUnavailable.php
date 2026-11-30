<?php

namespace App\Modules\Shared\Services\PayG;

use RuntimeException;

class MerchantQrUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('Merchant QRIS is currently unavailable.'));
    }
}
