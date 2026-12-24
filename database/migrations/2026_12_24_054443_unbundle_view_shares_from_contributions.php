<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * A past migration auto-granted "View Shares" to every role that already held "View
 * Contributions", as a one-time backward-compatibility step when Shares was split into its
 * own page. The user asked to undo that for "Management" and "Member": Shares and
 * Contributions are independent permissions, and holding one should never imply the other.
 * Superuser keeps both (also now holding "Manage Shares", see
 * 2026_12_24_053837_create_manage_shares_permission.php).
 */
return new class extends Migration
{
    private const ROLE_NAMES = ['Management', 'Member'];

    public function up(): void
    {
        $viewShares = DB::table('permissions')->where('name', 'View Shares')->where('guard_name', 'web')->value('id');
        $roleIds = DB::table('roles')->whereIn('name', self::ROLE_NAMES)->pluck('id');

        if ($viewShares) {
            DB::table('role_has_permissions')->where('permission_id', $viewShares)->whereIn('role_id', $roleIds)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $viewShares = DB::table('permissions')->where('name', 'View Shares')->where('guard_name', 'web')->value('id');
        $roleIds = DB::table('roles')->whereIn('name', self::ROLE_NAMES)->pluck('id');

        if ($viewShares) {
            foreach ($roleIds as $roleId) {
                $exists = DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $viewShares)->exists();
                if (! $exists) {
                    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $viewShares]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
