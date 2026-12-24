---
paths:
  - 'database/**'
---

# Database

## The app is migration-managed
All schema, including the tables that predate migrations (users, members, settings,
permissions, reminders, expenses, expense_categories — see the `2020_01_01_*` baseline
migrations), is now tracked in `database/migrations` and applied with `php artisan migrate`.
Make schema changes with `php artisan make:migration`, as normal for Laravel. Still agree a
schema change with the user before writing it, since this is production data.
