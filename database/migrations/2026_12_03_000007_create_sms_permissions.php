<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * "View SMS" opens the SMS menu and page; "Send SMS" sends messages from it.
 * Both go to the Superuser and to every role that can open Settings.
 */
return new class extends Migration
{
    private const NAMES = ['View SMS', 'Send SMS'];

    public function up(): void
    {
        $now = now();

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', DB::table('permissions')->where('name', 'View Settings')->where('guard_name', 'web')->value('id'))
            ->pluck('role_id')
            ->merge(DB::table('roles')->where('name', 'Superuser')->pluck('id'))
            ->unique();

        foreach (self::NAMES as $name) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            }

            $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

            foreach ($roleIds as $roleId) {
                if (! DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::NAMES as $name) {
            $id = DB::table('permissions')->where('name', $name)->value('id');
            if ($id) {
                DB::table('role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
