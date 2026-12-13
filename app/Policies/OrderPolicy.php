<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * من يقدر يشوف الطلب أو يعدّله.
 * قبل: الشرط «role_id === role->id» كان صحيح لأي مستخدم إله دور، فأي زبون كان يقدر يفتح طلبات غيره.
 */
class OrderPolicy
{
    /** صاحبة الطلب، صاحب المتجر، المندوب المسند، أو موظفو اللوحة. */
    public function view(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order)
            || $this->isVendorOwner($user, $order)
            || $this->isAssignedDriver($user, $order)
            || $user->isPanelUser();
    }

    /** تعديل الطلب: صاحب المتجر أو موظفو اللوحة. */
    public function update(User $user, Order $order): bool
    {
        return $this->isVendorOwner($user, $order) || $user->isPanelUser();
    }

    /** تأكيد التسليم برمز OTP: المندوب المسند أو موظفو اللوحة — مو الزبونة نفسها. */
    public function deliver(User $user, Order $order): bool
    {
        return $this->isAssignedDriver($user, $order) || $user->isPanelUser();
    }

    private function isOwner(User $user, Order $order): bool
    {
        return $order->user_id !== null && (int) $order->user_id === (int) $user->id;
    }

    private function isVendorOwner(User $user, Order $order): bool
    {
        $ownerId = $order->vendor?->owner_id;

        return $ownerId !== null && (int) $ownerId === (int) $user->id;
    }

    private function isAssignedDriver(User $user, Order $order): bool
    {
        return $order->driver_id !== null && (int) $order->driver_id === (int) $user->id;
    }
}
