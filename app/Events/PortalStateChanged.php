<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PortalStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  list<string>  $scopes
     * @param  array<string, mixed>  $entities
     * @param  list<string>  $channels
     */
    public function __construct(
        public readonly string $domain,
        public readonly string $action,
        public readonly array $scopes,
        public readonly array $entities,
        public readonly array $channels,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            static fn (string $channel): PrivateChannel => new PrivateChannel($channel),
            $this->channels
        );
    }

    public function broadcastAs(): string
    {
        return 'portal.state.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'domain' => $this->domain,
            'action' => $this->action,
            'scopes' => $this->scopes,
            'entities' => $this->entities,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
