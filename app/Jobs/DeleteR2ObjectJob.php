<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DeleteR2ObjectJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;

    public array $backoff = [60, 300, 900, 1800, 3600, 10800];

    public function __construct(
        public string $path,
        public string $operationId,
    ) {}

    public function handle(): void
    {
        try {
            $disk = Storage::disk("r2");
            $disk->delete($this->path);

            if ($disk->exists($this->path)) {
                throw new RuntimeException("R2 object remains after retry deletion.");
            }
        } catch (Throwable $exception) {
            Log::error("R2 object cleanup retry failed.", [
                "object_key" => $this->path,
                "operation_id" => $this->operationId,
                "attempt" => $this->attempts(),
                "exception" => $exception::class,
                "message" => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::critical("R2 object cleanup exhausted queue retries.", [
            "object_key" => $this->path,
            "operation_id" => $this->operationId,
            "exception" => $exception?->getMessage(),
        ]);
    }
}
