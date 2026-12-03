<?php

namespace App\Services;

use App\Exceptions\R2ObjectStillReferencedException;
use App\Jobs\DeleteR2ObjectJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class R2ImageCleanupService
{
    private const OBJECT_KEY_PATTERN = '/\A(?:attendances|products)\/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp\z/iD';

    public function deleteOrQueue(string $path, string $operationId): bool
    {
        $this->assertAllowedObjectKey($path);

        try {
            $this->deleteIfUnreferenced($path);
            return true;
        } catch (R2ObjectStillReferencedException) {
            Log::info("R2 object cleanup skipped because attendance still references it.", [
                "object_key" => $path,
                "operation_id" => $operationId,
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::critical("R2 object cleanup failed; dispatching a retry job.", [
                "object_key" => $path,
                "operation_id" => $operationId,
                "exception" => $exception::class,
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
                ]);

                return false;
            }

            return false;
        }
    }

    public function deleteIfUnreferenced(string $path): bool
    {
        $this->assertAllowedObjectKey($path);

        if (str_starts_with($path, 'attendances/')) {
            // A database read failure must stop deletion so an ambiguous commit stays safe.
            if (DB::table('attendances')->where('selfie_image_url', $path)->exists()) {
                throw new R2ObjectStillReferencedException('Attendance still references the object key.');
            }
        }

        $disk = Storage::disk('r2');
        $disk->delete($path);

        if ($disk->exists($path)) {
            throw new \RuntimeException('R2 object remains after deletion attempt.');
        }

        return true;
    }

    public function assertAllowedObjectKey(string $path): void
    {
        if ($path === '' || !preg_match(self::OBJECT_KEY_PATTERN, $path)) {
            throw new \InvalidArgumentException('R2 cleanup object key is outside the allowed namespaces.');
        }
    }
}
