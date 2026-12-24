<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions that no route, controller or view checks anywhere in the app: they were
 * seeded for a workflow (loan approval/disbursement, settings management, expense reports)
 * or a menu grouping (Masters, User Management) that either never shipped or was later
 * folded into more specific permissions. "View Dashboard" and "View Expense Management" are
 * deliberately kept even though they are similarly unchecked - see DashboardTest and the
 * Expenses menu section, which still rely on them.
 */
return new class extends Migration
{
    private const NAMES = [
        'View Fines',
        'Approve Loans',
        'Disburse Loans',
        'View Expense Reports',
        'Manage Settings',
        'View Masters',
        'View User Management',
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->whereIn('name', self::NAMES)->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::NAMES as $name) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
