<?php

namespace Tests\Unit;

use App\Jobs\DeleteR2ObjectJob;
use App\Services\R2ImageCleanupService;
use App\Services\R2ImageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Intervention\Image\Format;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class R2ImageServiceTest extends TestCase
{
    public function test_product_image_upload_keeps_its_existing_path_and_webp_convention(): void
    {
        Storage::fake('r2');

        $result = app(R2ImageService::class)->uploadProductImage(
            UploadedFile::fake()->image('product.png', 640, 640),
        );

        $this->assertStringStartsWith('products/', $result['path']);
        $this->assertStringEndsWith('.webp', $result['path']);
        Storage::disk('r2')->assertExists($result['path']);
        $this->assertStringContainsString($result['path'], $result['url']);
    }

    public function test_attendance_image_is_watermarked_reencoded_and_uploaded_under_its_own_prefix(): void
    {
        Storage::fake('r2');
        $operationId = 'operation-123';
        $result = app(R2ImageService::class)->uploadAttendanceImage(
            UploadedFile::fake()->image('selfie.png', 640, 640),
            'EMP-009',
            CarbonImmutable::parse('2026-11-25 08:30:00', 'Asia/Jakarta'),
            -6.2,
            106.81666667,
            $operationId,
        );

        $this->assertStringStartsWith('attendances/', $result);
        $this->assertStringEndsWith('.webp', $result);
        Storage::disk('r2')->assertExists($result);

        $bytes = Storage::disk('r2')->get($result);
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes));

        $image = app(ImageManagerInterface::class)->decode($bytes);
        $this->assertSame(640, $image->width());
        $this->assertGreaterThan(640, $image->height());
        $bottomPixel = $image->colorAt(320, $image->height() - 2)->toHex();
        $this->assertLessThan(40, hexdec(substr($bottomPixel, 0, 2)));
        $this->assertLessThan(40, hexdec(substr($bottomPixel, 2, 2)));
        $this->assertLessThan(40, hexdec(substr($bottomPixel, 4, 2)));
    }

    public function test_attendance_watermark_scales_for_small_and_large_images_without_covering_the_photo(): void
    {
        Storage::fake('r2');
        $manager = app(ImageManagerInterface::class);

        foreach ([[480, 480], [1280, 720], [4000, 3000]] as [$width, $height]) {
            $source = $manager->createImage($width, $height)->fill('#356b8c');
            $uploaded = UploadedFile::fake()->createWithContent(
                "sample-{$width}.png",
                (string) $source->encodeUsingFormat(Format::PNG),
            );

            $path = app(R2ImageService::class)->uploadAttendanceImage(
                $uploaded,
                'EMP-009',
                CarbonImmutable::parse('2026-11-25 08:30:00', 'Asia/Jakarta'),
                -6.2,
                106.81666667,
                "sample-{$width}",
            );

            $processedBytes = Storage::disk('r2')->get($path);
            $processed = $manager->decode($processedBytes);
            $this->assertLessThanOrEqual(2048, max($processed->width(), $processed->height()));
            $scale = min(1, 2048 / max($width, $height));
            $photoHeight = (int) round($height * $scale);
            $this->assertGreaterThan($photoHeight, $processed->height());
            $photoBottom = $processed->colorAt((int) ($processed->width() / 2), $photoHeight - 2)->toHex();
            $this->assertGreaterThan(50, hexdec(substr($photoBottom, 2, 2)));
            $footer = $processed->colorAt((int) ($processed->width() / 2), $processed->height() - 2)->toHex();
            $this->assertLessThan(40, hexdec(substr($footer, 0, 2)));
        }
    }

    public function test_attendance_upload_does_not_generate_a_public_url(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturn(true);
        $disk->shouldReceive('exists')->once()->andReturn(true);
        $disk->shouldNotReceive('url');
        Storage::shouldReceive('disk')->with('r2')->andReturn($disk);

        $path = app(R2ImageService::class)->uploadAttendanceImage(
            UploadedFile::fake()->image('selfie.png', 640, 640),
            'EMP-011',
            CarbonImmutable::parse('2026-11-25 08:30:00', 'Asia/Jakarta'),
            -6.2,
            106.8,
            'operation-no-url',
        );

        $this->assertStringStartsWith('attendances/', $path);
    }

    public function test_failed_r2_cleanup_is_logged_and_queued_for_retry(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('delete')
            ->once()
            ->with('attendances/orphan.webp')
            ->andThrow(new RuntimeException('R2 unavailable'));
        Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);
        Bus::fake();

        app(R2ImageCleanupService::class)->deleteOrQueue(
            'attendances/orphan.webp',
            'operation-456',
        );

        Bus::assertDispatched(DeleteR2ObjectJob::class, fn(DeleteR2ObjectJob $job): bool =>
            $job->path === 'attendances/orphan.webp' && $job->operationId === 'operation-456'
        );
    }

    public function test_upload_exception_schedules_cleanup_for_the_generated_object_key(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->andThrow(new RuntimeException('connection dropped'));
        $disk->shouldReceive('delete')->once()->andThrow(new RuntimeException('R2 unavailable'));
        Storage::shouldReceive('disk')->with('r2')->andReturn($disk);
        Bus::fake();

        try {
            app(R2ImageService::class)->uploadAttendanceImage(
                UploadedFile::fake()->image('selfie.png', 640, 640),
                'EMP-010',
                CarbonImmutable::parse('2026-11-25 08:30:00', 'Asia/Jakarta'),
                -6.2,
                106.8,
                'operation-upload-failed',
            );
            $this->fail('An upload exception should be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Attendance image upload failed.', $exception->getMessage());
        }

        Bus::assertDispatched(DeleteR2ObjectJob::class, fn(DeleteR2ObjectJob $job): bool =>
            str_starts_with($job->path, 'attendances/') &&
            $job->operationId === 'operation-upload-failed'
        );
    }

    public function test_cleanup_job_deletes_only_its_target_object(): void
    {
        Storage::fake('r2');
        Storage::disk('r2')->put('attendances/failed-operation.webp', 'new object');
        Storage::disk('r2')->put('attendances/existing.webp', 'existing object');

        (new DeleteR2ObjectJob('attendances/failed-operation.webp', 'operation-789'))->handle();

        Storage::disk('r2')->assertMissing('attendances/failed-operation.webp');
        Storage::disk('r2')->assertExists('attendances/existing.webp');
    }

    public function test_cleanup_job_uses_bounded_backoff_and_logs_exhaustion(): void
    {
        $job = new DeleteR2ObjectJob('attendances/orphan.webp', 'operation-exhausted');
        $this->assertSame(12, $job->tries);
        $this->assertSame([60, 300, 900, 1800, 3600, 10800], $job->backoff);

        \Illuminate\Support\Facades\Log::shouldReceive('critical')
            ->once()
            ->with('R2 object cleanup exhausted queue retries.', Mockery::on(
                fn(array $context): bool =>
                    $context['object_key'] === 'attendances/orphan.webp' &&
                    $context['operation_id'] === 'operation-exhausted',
            ));

        $job->failed(new RuntimeException('still unavailable'));
    }
}
