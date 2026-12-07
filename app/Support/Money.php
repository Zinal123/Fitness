<?php

namespace App\Support;

class Money
{
    /** 1500 => "₹1,500", 99.5 => "₹99.50". */
    public static function format(float|int|string|null $amount): string
    {
        $amount = (float) $amount;
        $decimals = fmod($amount, 1.0) === 0.0 ? 0 : 2;

        return config('gym.currency').number_format($amount, $decimals);
    }
}
