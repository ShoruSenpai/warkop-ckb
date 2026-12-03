<?php

namespace App\Jobs;

use App\Exceptions\R2ObjectStillReferencedException;
use App\Services\R2ImageCleanupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeleteR2ObjectJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;

    public int $timeout = 60;

    public array $backoff = [60, 300, 900, 1800, 3600, 10800];

    public function __construct(
        public string $path,
        public string $operationId,
    ) {}

    public function handle(R2ImageCleanupService $cleanupService): void
    {
        try {
            $cleanupService->deleteIfUnreferenced($this->path);
        } catch (R2ObjectStillReferencedException) {
            Log::info("R2 object cleanup job skipped because attendance still references it.", [
                "object_key" => $this->path,
                "operation_id" => $this->operationId,
            ]);
        } catch (Throwable $exception) {
            Log::error("R2 object cleanup retry failed.", [
                "object_key" => $this->path,
                "operation_id" => $this->operationId,
                "attempt" => $this->attempts(),
                "exception" => $exception::class,
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::critical("R2 object cleanup exhausted queue retries.", [
            "object_key" => $this->path,
            "operation_id" => $this->operationId,
            "exception" => $exception ? $exception::class : null,
        ]);
    }
}
