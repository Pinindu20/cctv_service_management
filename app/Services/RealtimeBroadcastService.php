<?php

namespace App\Services;

use App\Events\PortalStateChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RealtimeBroadcastService
{
    /**
     * @var array<string, array{
     *   domain: string,
     *   action: string,
     *   scopes: list<string>,
     *   entities: array<string, mixed>,
     *   channels: list<string>
     * }>
     */
    private array $pending = [];

    private bool $flushScheduled = false;

    /**
     * Buffer a state-change broadcast per unique sorted channel set and flush after DB commit.
     *
     * @param  list<string>  $scopes
     * @param  array<string, mixed>  $entities
     * @param  list<string>  $channels
     */
    public function queueBroadcast(
        string $domain,
        string $action,
        array $scopes,
        array $entities,
        array $channels,
    ): void {
        $normalizedChannels = array_values(array_unique(array_filter(
            $channels,
            static fn ($ch): bool => is_string($ch) && $ch !== ''
        )));

        if ($normalizedChannels === []) {
            return;
        }

        sort($normalizedChannels);
        $key = implode('|', $normalizedChannels);

        $normalizedScopes = array_values(array_unique(array_filter(
            $scopes,
            static fn ($s): bool => is_string($s) && $s !== ''
        )));

        $filteredEntities = array_filter(
            $entities,
            static fn ($v): bool => $v !== null
        );

        if (! isset($this->pending[$key])) {
            $this->pending[$key] = [
                'domain' => $domain,
                'action' => $action,
                'scopes' => $normalizedScopes,
                'entities' => $filteredEntities,
                'channels' => $normalizedChannels,
            ];
        } else {
            $this->pending[$key]['domain'] = $domain;
            $this->pending[$key]['action'] = $action;
            $this->pending[$key]['scopes'] = array_values(array_unique(array_merge(
                $this->pending[$key]['scopes'],
                $normalizedScopes
            )));
            $this->pending[$key]['entities'] = array_merge(
                $this->pending[$key]['entities'],
                $filteredEntities
            );
        }

        if (! $this->flushScheduled) {
            $this->flushScheduled = true;
            DB::afterCommit(fn () => $this->flush());
        }
    }

    public function reset(): void
    {
        $this->pending = [];
        $this->flushScheduled = false;
    }

    public function flush(): void
    {
        $batches = $this->pending;

        try {
            $this->pending = [];
            $this->flushScheduled = false;

            foreach ($batches as $batch) {
                try {
                    broadcast(new PortalStateChanged(
                        $batch['domain'],
                        $batch['action'],
                        $batch['scopes'],
                        $batch['entities'],
                        $batch['channels'],
                    ))->toOthers();
                } catch (\Throwable $e) {
                    Log::warning('Reverb portal state broadcast failed.', [
                        'domain' => $batch['domain'],
                        'action' => $batch['action'],
                        'channels' => $batch['channels'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } finally {
            $this->pending = [];
            $this->flushScheduled = false;
        }
    }
}
