# Changelog

## 0.2.0 - 2026-12-27

- Column filters: `filterable()` offers a list, a range or a text to look for. `Criteria` has a new `filters` property that custom data sources must apply.
- Columns from other tables: `references()` shows, searches, sorts, exports and chooses a row by its name.
- Several rows at once: `selectable()` deletes or exports the ticked ones.
- Laravel: return a `GridPage` from a route to use the grid with Laravel's request, CSRF token and responses.
- `NamedCsrfGuard`, for other frameworks that check the CSRF token themselves.
- The demo is part of the repository, and the browser tests run on GitHub. Tested on PHP 8.5.

## 0.1.0 - 2026-12-26

First version: search, sorting, pagination, create/edit/delete, CSV and JSON export,
PDO (MySQL/MariaDB, PostgreSQL, SQLite) and array sources, English and Spanish texts.
Optional script without dependencies, light and dark themes, and browser tests.
