<?php

namespace App\Listeners;

use App\Events\LeadReceived;
use App\Jobs\NotifyZalo;

/** Báo lead mới vào nhóm Zalo — xem NotifyZalo. */
class SendLeadToZalo
{
    public function handle(LeadReceived $event): void
    {
        NotifyZalo::dispatchAfterResponse($event->lead);
    }
}
