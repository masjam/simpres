<?php

namespace App\Events;

use App\Models\PickupRequest;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PickupConfirmed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public PickupRequest $pickup)
    {
        $this->pickup->loadMissing([
            'student:id,name,nickname,pronunciation_name',
            'student.activeEnrollment.classroom:id,name',
        ]);
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('school.pickups'),
            new PrivateChannel('parent.'.$this->pickup->parent_id),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $student = $this->pickup->student;

        return [
            'id' => $this->pickup->id,
            'nickname' => $student?->pronunciation_name
                ?: ($student?->nickname ?: ($student?->name ?? '')),
            'classroom_name' => $student?->activeEnrollment?->classroom?->name,
            'status' => $this->pickup->status->value,
        ];
    }
}
