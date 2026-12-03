<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * "View Shares" opens the Shares page (menu, tab bar and dashboard links). Given to the
 * Superuser and to every role that could already see it through "View Contributions", so
 * nobody loses access; remove it from a role on the Roles page if needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (! DB::table('permissions')->where('name', 'View Shares')->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insert([
                'name' => 'View Shares',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $viewShares = DB::table('permissions')->where('name', 'View Shares')->where('guard_name', 'web')->value('id');
        $viewContributions = DB::table('permissions')->where('name', 'View Contributions')->where('guard_name', 'web')->value('id');

        $roleIds = DB::table('role_has_permissions')->where('permission_id', $viewContributions)->pluck('role_id')
            ->merge(DB::table('roles')->where('name', 'Superuser')->pluck('id'))
            ->unique();

        foreach ($roleIds as $roleId) {
            $exists = DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $viewShares)->exists();
            if (! $exists) {
                DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $viewShares]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'View Shares')->value('id');
        if ($id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
