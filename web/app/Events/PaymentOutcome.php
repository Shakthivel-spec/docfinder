<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment reached a final, VERIFIED outcome: 'paid' | 'failed' | 'refunded' | 'refund_failed' | 'late' (money arrived
 * after the reservation ended, a refund is being arranged).
 */
class PaymentOutcome
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly string $outcome) {}
}
