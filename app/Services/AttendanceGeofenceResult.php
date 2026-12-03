<?php

namespace App\Services;

final readonly class AttendanceGeofenceResult
{
    public function __construct(
        public bool $configured,
        public bool $validCoordinates,
        public bool $inside,
        public ?float $distanceMeters,
    ) {}
}
