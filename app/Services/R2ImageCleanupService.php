<?php

namespace App\Services;

use App\Jobs\DeleteR2ObjectJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class R2ImageCleanupService
{
    public function deleteOrQueue(string $path, string $operationId): bool
    {
        try {
            $disk = Storage::disk("r2");
            $disk->delete($path);

            if ($disk->exists($path)) {
                throw new \RuntimeException("R2 object remains after deletion attempt.");
            }

            return true;
        } catch (Throwable $exception) {
            Log::critical("R2 object cleanup failed; dispatching a retry job.", [
                "object_key" => $path,
                "operation_id" => $operationId,
                "exception" => $exception::class,
                "message" => $exception->getMessage(),
            ]);

            try {
                Bus::dispatch(
                    (new DeleteR2ObjectJob($path, $operationId))
                        ->onConnection("database")
                        ->onQueue("r2-cleanup"),
                );
            } catch (Throwable $queueException) {
                Log::critical("R2 object cleanup could not be queued.", [
                    "object_key" => $path,
                    "operation_id" => $operationId,
                    "cleanup_exception" => $exception::class,
                    "queue_exception" => $queueException::class,
                    "queue_message" => $queueException->getMessage(),
                ]);

                return false;
            }

            return false;
        }
    }
}
