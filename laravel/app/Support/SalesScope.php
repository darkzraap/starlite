<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Akun sales yang boleh dipantau seorang viewer. Admin, Site Manager, dan Super Admin melihat semua;
 * PIC hanya melihat sales yang kolom PIC-nya memuat nama PIC tersebut (getAdminDashboardData di Code.gs).
 */
final class SalesScope
{
    /** @return Collection<int, User> */
    public static function for(User $viewer): Collection
    {
        $sales = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', Roles::SALES))
            ->orderBy('name')
            ->get();

        if (self::isLimited($viewer)) {
            $picName = $viewer->picName();
            $sales = $sales->filter(fn (User $s) => PicMatcher::matches($s->pic, $picName))->values();
        }

        return $sales;
    }

    public static function isLimited(User $viewer): bool
    {
        return $viewer->hasRole(Roles::PIC) && ! $viewer->hasRole(Roles::ADMIN) && ! $viewer->isSuperAdmin();
    }
}
