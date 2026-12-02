<?php

namespace App\Actions\ParentAuth;

use App\Models\User;

class ResetParentPinAction
{
    /**
     * Reset a parent's PIN to a newly generated 6-digit temporary PIN and clear lockouts.
     */
    public function execute(User $parent): string
    {
        $temporaryPin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $parent->update([
            'pin_hash' => $temporaryPin,
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        return $temporaryPin;
    }
}
