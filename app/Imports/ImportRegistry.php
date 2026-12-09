<?php

namespace App\Imports;

/** Daftar target impor, urut sesuai urutan impor yang disarankan. */
final class ImportRegistry
{
    /** @return array<string, class-string<ImportTarget>> */
    private const TARGETS = [
        'users' => UsersImport::class,
        'stations' => StationsImport::class,
        'settings' => SettingsImport::class,
        'attendances' => AttendancesImport::class,
        'gps-tracks' => GpsTracksImport::class,
        'leave-requests' => LeaveRequestsImport::class,
        'odp' => OdpImport::class,
        'odp-all' => OdpAllStationsImport::class,
    ];

    /** @return array<string, ImportTarget> */
    public function all(): array
    {
        return array_map(fn ($class) => new $class, self::TARGETS);
    }

    public function find(string $key): ?ImportTarget
    {
        $class = self::TARGETS[$key] ?? null;

        return $class ? new $class : null;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::TARGETS);
    }
}
