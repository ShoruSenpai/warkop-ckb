<?php

namespace Tests\Feature;

use App\Jobs\DeleteR2ObjectJob;
use App\Services\R2ImageCleanupService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DatabaseQueueCleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedBigInteger('reserved_at')->nullable();
            $table->unsignedBigInteger('available_at');
            $table->unsignedBigInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
            $table->index(['connection', 'queue', 'failed_at']);
        });

        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.connection', 'sqlite');
        config()->set('queue.connections.database.table', 'jobs');
        config()->set('queue.connections.database.queue', 'default');
        config()->set('queue.connections.database.retry_after', 90);
        config()->set('queue.connections.database.after_commit', false);
        config()->set('queue.failed.driver', 'database-uuids');
        config()->set('queue.failed.database', 'sqlite');
        config()->set('queue.failed.table', 'failed_jobs');
        config()->set('cache.default', 'array');
        Storage::fake('r2');
    }

    public function test_cleanup_failure_is_persisted_and_database_worker_deletes_only_its_object(): void
    {
        $objectKey = 'attendances/operation-to-clean.webp';
        $operationId = 'operation-cleanup-success';
        $r2 = Storage::disk('r2');
        $r2->put($objectKey, 'temporary attendance image');
        $r2->put('attendances/unrelated.webp', 'existing attendance image');

        $initialDeleteFailure = Mockery::mock();
        $initialDeleteFailure->shouldReceive('delete')
            ->once()
            ->with($objectKey)
            ->andThrow(new RuntimeException('temporary R2 failure'));
        Storage::shouldReceive('disk')
            ->twice()
            ->with('r2')
            ->andReturn($initialDeleteFailure, $r2);

        $this->assertFalse(app(R2ImageCleanupService::class)->deleteOrQueue($objectKey, $operationId));
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame('r2-cleanup', DB::table('jobs')->value('queue'));

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'r2-cleanup',
            '--once' => true,
            '--sleep' => 0,
            '--timeout' => 60,
            '--tries' => 12,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
        $r2->assertMissing($objectKey);
        $r2->assertExists('attendances/unrelated.webp');
    }

    public function test_exhausted_cleanup_job_is_recorded_with_operation_context(): void
    {
        $objectKey = 'attendances/operation-to-fail.webp';
        $operationId = 'operation-cleanup-failure';
        $job = (new DeleteR2ObjectJob($objectKey, $operationId))
            ->onConnection('database')
            ->onQueue('r2-cleanup');
        $job->tries = 1;
        Bus::dispatch($job);

        $r2Failure = Mockery::mock();
        $r2Failure->shouldReceive('delete')
            ->once()
            ->with($objectKey)
            ->andThrow(new RuntimeException('persistent R2 failure'));
        Storage::shouldReceive('disk')->once()->with('r2')->andReturn($r2Failure);

        Log::spy();

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'r2-cleanup',
            '--once' => true,
            '--sleep' => 0,
            '--timeout' => 60,
            '--tries' => 1,
        ]);

        Log::shouldHaveReceived('critical')
            ->once()
            ->with('R2 object cleanup exhausted queue retries.', Mockery::on(
                fn (array $context): bool =>
                    $context['object_key'] === $objectKey &&
                    $context['operation_id'] === $operationId,
            ));

        $this->assertSame(0, DB::table('jobs')->count());
        $failedJob = DB::table('failed_jobs')->first();
        $this->assertNotNull($failedJob);
        $this->assertSame('database', $failedJob->connection);
        $this->assertSame('r2-cleanup', $failedJob->queue);
        $payload = json_decode($failedJob->payload, true, flags: JSON_THROW_ON_ERROR);
        $serializedJob = $payload['data']['command'];
        $this->assertStringContainsString($objectKey, $serializedJob);
        $this->assertStringContainsString($operationId, $serializedJob);
    }
}
