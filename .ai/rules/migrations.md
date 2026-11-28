---
paths:
  - '**/database/migrations/**'
---

# Migrations

## Short names for indexes on several columns (MySQL max 64 characters)
MySQL allows at most 64 characters for index and foreign key names. The generated name (table_columns_unique/index) quickly gets longer with several columns or a long table name: pass a short name, e.g. `$table->unique([...], 'loan_component_checks_unique')`. The tests run on SQLite and do not catch this; only `php artisan migrate` on MySQL fails, and MySQL then leaves the half-created table behind (no DDL transaction).
