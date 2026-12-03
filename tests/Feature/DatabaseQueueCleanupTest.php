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
use InvalidArgumentException;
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

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->string('selfie_image_url', 2048);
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
        $objectKey = 'attendances/11111111-1111-4111-8111-111111111111.webp';
        $operationId = 'operation-cleanup-success';
        $r2 = Storage::disk('r2');
        $r2->put($objectKey, 'temporary attendance image');
        $r2->put('attendances/22222222-2222-4222-8222-222222222222.webp', 'existing attendance image');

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
        $r2->assertExists('attendances/22222222-2222-4222-8222-222222222222.webp');
    }

    public function test_exhausted_cleanup_job_is_recorded_with_operation_context(): void
    {
        $objectKey = 'attendances/33333333-3333-4333-8333-333333333333.webp';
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

    public function test_cleanup_rejects_path_traversal_without_touching_storage(): void
    {
        $disk = Storage::disk('r2');
        $disk->put('products/44444444-4444-4444-8444-444444444444.webp', 'keep');

        $this->expectException(InvalidArgumentException::class);

        app(R2ImageCleanupService::class)->deleteOrQueue(
            '../products/44444444-4444-4444-8444-444444444444.webp',
            'invalid-path',
        );
    }

    public function test_cleanup_allows_product_namespace_keys(): void
    {
        $objectKey = 'products/55555555-5555-4555-8555-555555555555.webp';
        Storage::disk('r2')->put($objectKey, 'product image');

        self::assertTrue(app(R2ImageCleanupService::class)->deleteOrQueue($objectKey, 'product-cleanup'));

        Storage::disk('r2')->assertMissing($objectKey);
    }

    public function test_cleanup_does_not_delete_attendance_image_that_is_still_referenced(): void
    {
        $objectKey = 'attendances/66666666-6666-4666-8666-666666666666.webp';
        Storage::disk('r2')->put($objectKey, 'attendance image');
        DB::table('attendances')->insert(['selfie_image_url' => $objectKey]);

        self::assertTrue(app(R2ImageCleanupService::class)->deleteOrQueue($objectKey, 'referenced'));
        (new DeleteR2ObjectJob($objectKey, 'referenced-job'))->handle(app(R2ImageCleanupService::class));

        Storage::disk('r2')->assertExists($objectKey);
    }

    public function test_cleanup_job_rejects_unknown_namespace_and_path_traversal(): void
    {
        $objectKey = '../products/88888888-8888-4888-8888-888888888888.webp';

        try {
            (new DeleteR2ObjectJob($objectKey, 'invalid-job'))->handle(app(R2ImageCleanupService::class));
            self::fail('The cleanup job must reject paths outside its allowlist.');
        } catch (InvalidArgumentException) {
            self::assertSame([], Storage::disk('r2')->allFiles());
        }
    }

    public function test_cleanup_job_does_not_delete_when_database_reference_check_fails(): void
    {
        $objectKey = 'attendances/77777777-7777-4777-8777-777777777777.webp';
        Storage::disk('r2')->put($objectKey, 'attendance image');
        Bus::dispatch((new DeleteR2ObjectJob($objectKey, 'database-unavailable'))
            ->onConnection('database')
            ->onQueue('r2-cleanup'));
        Schema::drop('attendances');

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'r2-cleanup',
            '--once' => true,
            '--sleep' => 0,
            '--timeout' => 60,
            '--tries' => 12,
        ]);

        $job = DB::table('jobs')->first();
        self::assertNotNull($job);
        self::assertSame('r2-cleanup', $job->queue);
        self::assertSame(1, (int) $job->attempts);
        self::assertSame(0, DB::table('failed_jobs')->count());
        Storage::disk('r2')->assertExists($objectKey);
    }
}
