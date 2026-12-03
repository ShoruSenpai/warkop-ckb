<?php

namespace App\Services;

class AttendanceGeofenceService
{
    private const EARTH_RADIUS_METERS = 6_371_000.0;

    private const MAX_RADIUS_METERS = 100_000.0;

    public function check(mixed $latitude, mixed $longitude): AttendanceGeofenceResult
    {
        $centerLatitude = $this->finiteNumber(config('attendance.geofence.latitude'));
        $centerLongitude = $this->finiteNumber(config('attendance.geofence.longitude'));
        $radius = $this->finiteNumber(config('attendance.geofence.radius_meters'));

        $configured = $centerLatitude !== null &&
            $centerLongitude !== null &&
            $radius !== null &&
            $centerLatitude >= -90 && $centerLatitude <= 90 &&
            $centerLongitude >= -180 && $centerLongitude <= 180 &&
            $radius > 0 && $radius <= self::MAX_RADIUS_METERS;

        $requestLatitude = $this->finiteNumber($latitude);
        $requestLongitude = $this->finiteNumber($longitude);
        $validCoordinates = $requestLatitude !== null &&
            $requestLongitude !== null &&
            $requestLatitude >= -90 && $requestLatitude <= 90 &&
            $requestLongitude >= -180 && $requestLongitude <= 180;

        if (!$configured || !$validCoordinates) {
            return new AttendanceGeofenceResult($configured, $validCoordinates, false, null);
        }

        $latitudeDelta = deg2rad($requestLatitude - $centerLatitude);
        $longitudeDelta = deg2rad($requestLongitude - $centerLongitude);
        $centerLatitudeRadians = deg2rad($centerLatitude);
        $requestLatitudeRadians = deg2rad($requestLatitude);

        $haversine = sin($latitudeDelta / 2) ** 2 +
            cos($centerLatitudeRadians) * cos($requestLatitudeRadians) *
            sin($longitudeDelta / 2) ** 2;
        $haversine = min(1.0, max(0.0, $haversine));
        $distanceMeters = 2 * self::EARTH_RADIUS_METERS * asin(sqrt($haversine));

        return new AttendanceGeofenceResult(
            true,
            true,
            $distanceMeters <= $radius,
            $distanceMeters,
        );
    }

    private function finiteNumber(mixed $value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) ? $number : null;
    }
}
