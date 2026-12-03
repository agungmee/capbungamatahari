<?php

use App\Services\PaymentInstructions;

/*
| Unit murni tanpa DB: format rupiah (PRD §7.5 — "Rp 14.000").
*/

it('formats rupiah with dot thousands separator', function () {
    expect(PaymentInstructions::rp(0))->toBe('0')
        ->and(PaymentInstructions::rp(14000))->toBe('14.000')
        ->and(PaymentInstructions::rp(191000))->toBe('191.000')
        ->and(PaymentInstructions::rp(1234567890))->toBe('1.234.567.890');
});
