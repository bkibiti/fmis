<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Member logins are given the "Member Login" role (MemberLoginController). The Family Friends
 * database was copied without it, so adding a member login failed with "There is no role
 * named `Member Login`". Create it (with View Dashboard) if it is missing; safe to run on any
 * database, it changes nothing where the role already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (! DB::table('roles')->where('name', 'Member Login')->where('guard_name', 'web')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Member Login',
                'description' => 'Every member\'s own login: group dashboard, My Account, loan applications and guarantee responses',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('permissions')->where('name', 'View Dashboard')->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insert([
                'name' => 'View Dashboard',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleId = DB::table('roles')->where('name', 'Member Login')->where('guard_name', 'web')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'View Dashboard')->where('guard_name', 'web')->value('id');

        $granted = DB::table('role_has_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $granted) {
            DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Left in place: member logins depend on this role.
    }
};
