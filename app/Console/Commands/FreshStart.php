<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('app:fresh-start
    {--setup : Also clear group rules: contribution settings, loan types, fine types and expense categories}
    {--keep-user=* : Email of an extra user to keep (can be repeated)}
    {--force : Skip the confirmation prompt}')]
#[Description('Delete all group data (members, contributions, payments, loans, expenses...) and keep only the Superuser login(s)')]
class FreshStart extends Command
{
    /**
     * Never touched: schema history, access control, system settings and payment setup.
     */
    private const KEEP = [
        'migrations',
        'roles',
        'permissions',
        'role_has_permissions',
        'settings',
        'payment_methods',
        'payment_types',
    ];

    /**
     * Group rules. Kept unless --setup is passed.
     */
    private const SETUP = [
        'contribution_settings',
        'loan_types',
        'fine_types',
        'expense_categories',
    ];

    /**
     * Handled row by row so the kept users stay.
     */
    private const USER_TABLES = ['users', 'model_has_roles', 'model_has_permissions'];

    public function handle(): int
    {
        $database = DB::connection()->getDatabaseName();

        $keepUserIds = $this->usersToKeep();

        if ($keepUserIds === []) {
            $this->components->error('No user with the Superuser role was found. Nothing was deleted.');

            return self::FAILURE;
        }

        $keep = self::KEEP;
        if (! $this->option('setup')) {
            $keep = array_merge($keep, self::SETUP);
        }

        // Only this app's database: without a schema, getTables() also lists every other
        // database on the MySQL server (masi, wadau, ...).
        $tables = collect(Schema::getTables($database))
            ->filter(fn ($t) => ! isset($t['schema']) || $t['schema'] === $database)
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
        $toClear = array_values(array_diff($tables, $keep, self::USER_TABLES));
        sort($toClear);

        $keptUsers = DB::table('users')->whereIn('id', $keepUserIds)->get(['id', 'name', 'email']);

        $this->newLine();
        $this->components->info("Database: {$database}");

        $this->line('  <options=bold>Logins that will be kept</>');
        $this->table(['ID', 'Name', 'Email'], $keptUsers->map(fn ($u) => [$u->id, $u->name, $u->email])->all());

        $this->line('  <options=bold>Tables that will be emptied</>');
        $this->table(['Table', 'Rows now'], array_map(fn ($t) => [$t, DB::table($t)->count()], $toClear));

        $this->line('  Other users to delete: '.DB::table('users')->whereNotIn('id', $keepUserIds)->count());
        $this->line('  Kept as they are: '.implode(', ', array_values(array_intersect($keep, $tables))));
        $this->newLine();

        if (! $this->option('force')) {
            $this->components->warn('This cannot be undone. Back up the database first.');

            if ($this->ask("Type the database name ({$database}) to continue") !== $database) {
                $this->components->info('Cancelled. Nothing was deleted.');

                return self::SUCCESS;
            }
        }

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($toClear as $table) {
                DB::table($table)->truncate();
            }

            DB::table('users')->whereNotIn('id', $keepUserIds)->delete();

            foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
                if (Schema::hasTable($pivot)) {
                    DB::table($pivot)
                        ->where(fn ($q) => $q->where('model_type', '!=', 'App\\Models\\User')
                            ->orWhereNotIn('model_id', $keepUserIds))
                        ->delete();
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->call('optimize:clear');

        $this->components->info('Done. The system is empty and ready for Family Friends.');

        return self::SUCCESS;
    }

    /**
     * IDs of every Superuser plus any --keep-user emails.
     *
     * @return array<int, int>
     */
    private function usersToKeep(): array
    {
        $ids = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Superuser')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->pluck('model_has_roles.model_id')
            ->all();

        $emails = array_filter((array) $this->option('keep-user'));

        if ($emails !== []) {
            $ids = array_merge($ids, DB::table('users')->whereIn('email', $emails)->pluck('id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
