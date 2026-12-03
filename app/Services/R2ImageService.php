<?php

namespace App\Services;

use App\Exceptions\AttendanceImageUploadException;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Alignment;
use Intervention\Image\Color;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Intervention\Image\Typography\FontFactory;
use RuntimeException;
use Throwable;

class R2ImageService
{
    public function __construct(
        private ImageManagerInterface $imageManager,
        private R2ImageCleanupService $cleanupService,
    ) {}

    /**
     * Convert an uploaded image to WebP and upload it to R2.
     */
    public function uploadProductImage(UploadedFile $file): array
    {
        $image = $this->imageManager->decode($file);

        $encodedImage = $image->encodeUsingFormat(Format::WEBP, quality: 85);

        $path = "products/" . Str::uuid() . ".webp";

        Storage::disk("r2")->put($path, (string) $encodedImage, [
            "ContentType" => "image/webp",
            "CacheControl" => "public, max-age=31536000",
        ]);

        return [
            "path" => $path,
            "url" => Storage::disk("r2")->url($path),
        ];
    }

    public function uploadAttendanceImage(
        UploadedFile $file,
        string $employeeCode,
        CarbonInterface $clockIn,
        float $latitude,
        float $longitude,
        string $operationId,
    ): string {
        try {
            $image = $this->imageManager->decode($file)
                ->orient()
                ->scaleDown(2048, 2048);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                "selfie_image" => "The selfie image could not be decoded.",
            ]);
        }

        $this->applyAttendanceWatermark(
            $image,
            $employeeCode,
            $clockIn,
            $latitude,
            $longitude,
        );

        $encodedImage = $image->encodeUsingFormat(
            Format::WEBP,
            quality: 85,
            strip: true,
        );
        $path = "attendances/" . Str::uuid() . ".webp";

        try {
            $disk = Storage::disk("r2");
            $written = $disk->put($path, (string) $encodedImage, [
                "ContentType" => "image/webp",
                "CacheControl" => "private, no-store, max-age=0",
            ]);

            if (!$written || !$disk->exists($path)) {
                throw new RuntimeException("R2 did not confirm the attendance image upload.");
            }
        } catch (Throwable $exception) {
            Log::error("Attendance image upload did not complete.", [
                "object_key" => $path,
                "operation_id" => $operationId,
                "exception" => $exception::class,
            ]);

            $this->cleanupService->deleteOrQueue($path, $operationId);

            throw new AttendanceImageUploadException("Attendance image upload failed.", 0, $exception);
        }

        return $path;
    }

    /**
     * Delete an image from R2.
     */
    public function delete(string $path): void
    {
        $this->cleanupService->deleteOrQueue($path, (string) Str::uuid());
    }

    private function applyAttendanceWatermark(
        $image,
        string $employeeCode,
        CarbonInterface $clockIn,
        float $latitude,
        float $longitude,
    ): void {
        $width = $image->width();
        $height = $image->height();
        $fontSize = match (true) {
            $width >= 1600 => 5,
            $width >= 900 => 4,
            default => 3,
        };
        $fontWidth = imagefontwidth($fontSize);
        $fontHeight = imagefontheight($fontSize);
        $padding = max(8, min(32, (int) round($width * 0.015)));
        $lineHeight = max($fontHeight + 2, (int) ceil($fontHeight * 1.3));
        $lines = 4;
        $footerHeight = ($padding * 2) + ($lineHeight * $lines);
        $safeEmployeeCode = preg_replace("/[\\x00-\\x1F\\x7F]+/", " ", $employeeCode) ?? "";
        $serverTime = $clockIn
            ->setTimezone(new \DateTimeZone("Asia/Jakarta"))
            ->format("Y-m-d H:i:s") . " WIB";
        $watermark = implode("\n", [
            "WARKOP CAK KEBO | ATTENDANCE EVIDENCE",
            "EMPLOYEE: {$safeEmployeeCode}",
            "TIME: {$serverTime}",
            sprintf("GPS: %.8f, %.8f", $latitude, $longitude),
        ]);

        // Add an opaque footer below the photograph so facial features are never covered.
        $image->resizeCanvas(
            $width,
            $height + $footerHeight,
            Color::rgb(14, 20, 26),
            Alignment::TOP,
        );

        $image->text(
            $watermark,
            $padding,
            $height + $padding,
            function (FontFactory $font) use ($width, $padding, $fontSize, $fontWidth): void {
                $font->size($fontSize);
                $font->color("ffffff");
                $font->stroke("000000", 1);
                $font->align("left", "top");
                $font->lineHeight(1.3);
                $font->wrap(max($fontWidth, $width - 2 * $padding));
            },
        );
    }
}
