<?php

namespace App\Actions\Pickup;

use App\Enums\PickupStatus;
use App\Events\PickupConfirmed;
use App\Models\PickupRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelPickupAction
{
    public function execute(User $actor, PickupRequest $pickup): PickupRequest
    {
        return DB::transaction(function () use ($actor, $pickup): PickupRequest {
            $locked = PickupRequest::query()
                ->whereKey($pickup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PickupStatus::Cancelled) {
                return $locked;
            }

            if ($locked->status === PickupStatus::PickedUp) {
                throw ValidationException::withMessages([
                    'pickup' => 'Penjemputan yang sudah dikonfirmasi tidak dapat dibatalkan.',
                ]);
            }

            $locked->update([
                'status' => PickupStatus::Cancelled->value,
                'confirmed_by' => $actor->id,
            ]);

            $cancelled = $locked->fresh();

            DB::afterCommit(fn () => PickupConfirmed::dispatch($cancelled));

            return $cancelled;
        });
    }
}
