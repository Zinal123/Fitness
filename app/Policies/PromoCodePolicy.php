<?php

namespace App\Policies;

use App\Models\PromoCode;
use App\Models\User;

class PromoCodePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('promo_codes.view');
    }

    public function view(User $actor, PromoCode $promoCode): bool
    {
        return $actor->can('promo_codes.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('promo_codes.create');
    }

    public function update(User $actor, PromoCode $promoCode): bool
    {
        return $actor->can('promo_codes.edit');
    }

    public function delete(User $actor, PromoCode $promoCode): bool
    {
        return $actor->can('promo_codes.delete');
    }
}
