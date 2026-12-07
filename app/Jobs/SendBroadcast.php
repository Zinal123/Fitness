<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Services\BroadcastService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Delivers one announcement. With QUEUE_CONNECTION=sync it runs right away; with a real queue it runs in the background. */
class SendBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** An announcement is never retried by the queue: BroadcastService marks it failed instead of sending twice. */
    public int $tries = 1;

    public function __construct(public Broadcast $broadcast)
    {
    }

    public function handle(BroadcastService $service): void
    {
        $service->send($this->broadcast);
    }
}
