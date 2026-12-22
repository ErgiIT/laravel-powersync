<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Testing;

use Illuminate\Testing\TestResponse;

trait InteractsWithPowerSync
{
    /**
     * Upload changes as a device would.
     *
     * @param  list<array{op: string, table: string, id: string, data?: array<string, mixed>}>  $batch
     */
    protected function postPowerSyncBatch(array $batch): TestResponse
    {
        return $this->postJson(route('powersync.upload'), ['batch' => $batch]);
    }
}
