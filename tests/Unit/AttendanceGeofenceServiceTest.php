<?php

namespace Tests\Unit;

use App\Services\AttendanceGeofenceService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceGeofenceServiceTest extends TestCase
{
    private const CENTER_LATITUDE = -8.171111360407421;

    private const CENTER_LONGITUDE = 113.72755243407977;

    private const EARTH_RADIUS_METERS = 6_371_000.0;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('attendance.geofence.latitude', (string) self::CENTER_LATITUDE);
        config()->set('attendance.geofence.longitude', (string) self::CENTER_LONGITUDE);
        config()->set('attendance.geofence.radius_meters', '50');
    }

    #[DataProvider('operationalRadiusProvider')]
    public function test_applies_the_operational_50_meter_geofence(float $meters, bool $inside): void
    {
        [$latitude, $longitude] = $this->pointNorthOfCenter($meters);
        $result = app(AttendanceGeofenceService::class)->check($latitude, $longitude);

        self::assertSame($inside, $result->inside, "Unexpected acceptance at {$meters} meters.");
        self::assertEqualsWithDelta($meters, $result->distanceMeters, 0.001);
    }

    public static function operationalRadiusProvider(): array
    {
        return [
            'center' => [0.0, true],
            '25 meters' => [25.0, true],
            '49.9 meters' => [49.9, true],
            '50 meter boundary' => [50.0, true],
            '50.1 meters' => [50.1, false],
            '75 meters' => [75.0, false],
            '100 meters' => [100.0, false],
        ];
    }

    #[DataProvider('invalidCoordinateProvider')]
    public function test_rejects_invalid_request_coordinates(float $latitude, float $longitude): void
    {
        $result = app(AttendanceGeofenceService::class)->check($latitude, $longitude);

        self::assertFalse($result->validCoordinates);
        self::assertFalse($result->inside);
    }

    public static function invalidCoordinateProvider(): array
    {
        return [
            'latitude below range' => [-90.1, 106.8],
            'latitude above range' => [90.1, 106.8],
            'longitude below range' => [-6.2, -180.1],
            'longitude above range' => [-6.2, 180.1],
            'non-finite latitude' => [INF, 106.8],
        ];
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function test_invalid_geofence_configuration_fails_closed(array $configuration): void
    {
        foreach ($configuration as $key => $value) {
            config()->set("attendance.geofence.{$key}", $value);
        }

        $result = app(AttendanceGeofenceService::class)->check(-6.2, 106.8);

        self::assertFalse($result->configured);
        self::assertFalse($result->inside);
    }

    public static function invalidConfigurationProvider(): array
    {
        return [
            'missing latitude' => [['latitude' => null]],
            'missing longitude' => [['longitude' => null]],
            'missing radius' => [['radius_meters' => null]],
            'latitude outside range' => [['latitude' => 91]],
            'longitude outside range' => [['longitude' => 181]],
            'radius is zero' => [['radius_meters' => 0]],
            'radius is negative' => [['radius_meters' => -1]],
            'radius exceeds maximum' => [['radius_meters' => 100_001]],
            'radius is not numeric' => [['radius_meters' => 'nearby']],
        ];
    }

    private function pointNorthOfCenter(float $meters): array
    {
        // A meridian follows a great circle, so this angular offset produces the requested
        // geodesic distance exactly (apart from floating point representation).
        $latitude = self::CENTER_LATITUDE + rad2deg($meters / self::EARTH_RADIUS_METERS);

        return [$latitude, self::CENTER_LONGITUDE];
    }
}
