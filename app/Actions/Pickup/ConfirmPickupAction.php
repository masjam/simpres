<?php

namespace App\Actions\Pickup;

use App\Enums\PickupStatus;
use App\Events\PickupConfirmed;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmPickupAction
{
    public function execute(User $actor, PickupRequest $pickup): PickupRequest
    {
        return DB::transaction(function () use ($actor, $pickup): PickupRequest {
            $locked = PickupRequest::query()
                ->whereKey($pickup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PickupStatus::PickedUp) {
                return $locked;
            }

            if ($locked->status === PickupStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'pickup' => 'Permintaan penjemputan yang sudah dibatalkan tidak dapat dikonfirmasi.',
                ]);
            }

            $locked->update([
                'status' => PickupStatus::PickedUp->value,
                'picked_up_at' => now(),
                'confirmed_by' => $actor->id,
            ]);

            $confirmed = $locked->fresh();

            DB::afterCommit(fn () => PickupConfirmed::dispatch($confirmed));

            return $confirmed;
        });
    }
}
