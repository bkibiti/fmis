<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * "View Shares" only let someone look at the Shares page; buying shares went through the
 * generic "Record Payments" permission shared with every other payment type, so Shares was
 * never really separable from Contributions. "Manage Shares" is the write permission for
 * shares specifically (PaymentController checks it for the "Shares" payment type, the same
 * way "Record Loan Repayments" gates loan-type payments). Given to the Superuser and to every
 * role that already holds "Record Payments", so nobody loses the ability to buy shares.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (! DB::table('permissions')->where('name', 'Manage Shares')->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insert([
                'name' => 'Manage Shares',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $manageShares = DB::table('permissions')->where('name', 'Manage Shares')->where('guard_name', 'web')->value('id');
        $recordPayments = DB::table('permissions')->where('name', 'Record Payments')->where('guard_name', 'web')->value('id');

        $roleIds = DB::table('role_has_permissions')->where('permission_id', $recordPayments)->pluck('role_id')
            ->merge(DB::table('roles')->where('name', 'Superuser')->pluck('id'))
            ->unique();

        foreach ($roleIds as $roleId) {
            $exists = DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $manageShares)->exists();
            if (! $exists) {
                DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $manageShares]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'Manage Shares')->value('id');
        if ($id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
