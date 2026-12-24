---
paths:
  - 'app/Models/**'
---

# Models

## Persist by assigning attributes then save() on hand-built tables
Models for tables that predate migrations (e.g. `Member`, `Setting`, `User`) don't declare
`$fillable`: create and update them with `$model = new Model; $model->field = $request->field; ... $model->save();`,
not `Model::create([...])` or `->update([...])`. Models added since the app adopted migrations
(e.g. `SmsMessage`, `SmsTemplate`, `SmsUsageSummary`) do declare `$fillable` and use
`Model::create([...])`/`->update([...])` as usual. Follow whichever convention the model you're
touching already uses.

## Always declare the table on hand-built models
Tables that predate migrations don't follow Laravel's naming conventions (table names, no
`created_at`/`updated_at` on some). Always set `protected $table` on these models, and set
`public $timestamps = false;` when the table has no timestamp columns. Check columns with the
`database-schema` tool.
