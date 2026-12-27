<?php

namespace App\Support;

/**
 * Pemetaan peran database (Indonesia) <-> kode peran yang dipakai frontend Vue.
 */
class Roles
{
    public const FRONT = [
        'KEPALA_KELUARGA'  => 'RESIDENT_HEAD',
        'ANGGOTA_KELUARGA' => 'RESIDENT_MEMBER',
        'BENDAHARA'        => 'TREASURER',
        'KETUA_RT'         => 'RT_ADMIN',
        'KETUA_RW'         => 'RW_ADMIN',
        'SUPER_ADMIN'      => 'PLATFORM_ADMIN',
    ];

    public const PERMISSIONS = [
        'KEPALA_KELUARGA'  => ['VIEW_BILLS', 'PAY_BILLS', 'INVITE_MEMBERS'],
        'ANGGOTA_KELUARGA' => ['VIEW_BILLS'],
        'BENDAHARA'        => ['VERIFY_PAYMENTS', 'VIEW_REPORTS', 'MANAGE_FEES', 'VIEW_PAYMENT_PROOF'],
        'KETUA_RT'         => ['MANAGE_HOUSEHOLDS', 'GENERATE_BILLS', 'MANAGE_ANNOUNCEMENTS', 'VIEW_REPORTS', 'VIEW_PAYMENT_PROOF'],
        'KETUA_RW'         => ['MANAGE_HOUSEHOLDS', 'GENERATE_BILLS', 'MANAGE_ANNOUNCEMENTS', 'VIEW_REPORTS', 'VIEW_RW_RECAP', 'VIEW_PAYMENT_PROOF'],
        'SUPER_ADMIN'      => ['VERIFY_ENV', 'CONFIG_PLATFORM', 'VIEW_AUDIT_LOGS', 'VIEW_PAYMENT_PROOF'],
    ];

    public static function front(string $peran): string
    {
        return self::FRONT[$peran] ?? 'RESIDENT_MEMBER';
    }

    public static function db(string $front): ?string
    {
        $key = array_search($front, self::FRONT, true);

        return $key !== false ? $key : null;
    }

    public static function permissions(string $peran): array
    {
        return self::PERMISSIONS[$peran] ?? [];
    }
}
