<?php

namespace App\Modules\Shared\Services\PayG;

use RuntimeException;

class MerchantQrUnavailable extends RuntimeException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? __('Merchant QRIS is currently unavailable.'));
    }
}
