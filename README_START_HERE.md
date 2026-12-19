# Smart Career — consolidated handoff

This package combines the latest supplied PHP project with the completed API v2 backend, updated Phase 1 database package, documentation, and the two Android source-project variants.

## 1. Web/PHP project

The web project is in `smart_career_system/`.

1. Back up your current `E:\xampp\htdocs\smart_career_system` folder first.
2. Copy the contents of `smart_career_system/` into `E:\xampp\htdocs\smart_career_system`.
3. Keep your existing local `config\database.local.php` private. If you do not have one, copy `config\database.local.php.example` to `config\database.local.php`.
4. The example and fallback connection target `smart_career_db_test`, not the original `smart_career_db`.
5. Start Apache and MariaDB in XAMPP.
6. Run the PHP syntax check from Command Prompt:
   `E:\xampp\php\php.exe -l E:\xampp\htdocs\smart_career_system\api\v2\index.php`
   Or run `tools\lint_php.bat`.

Do not copy any local password file into a shared ZIP. The package intentionally does not include `database.local.php`.

## 2. Database

Read `smart_career_system\docs\MIGRATION_GUIDE.md` before running any SQL.

- `smart_career_db` is the original database. Leave it untouched during testing.
- Use `smart_career_db_test` or a separate restored scratch database only.
- Do not run migrations 000–007 until the backup/restore verification and preflight checks pass.
- The package includes static/simulation tests, but no real MariaDB 10.4.32 migration was run during this audit.

## 3. Android projects

Two Android project variants from the supplied completed archive are preserved:
- `android_app/`
- `android_project/SmartCareerAssessment/`

Generated build/cache folders and machine-specific `local.properties` files were omitted. Open the intended project in Android Studio and set the local Android SDK path if required.

Android Java/XML source was not modified in this backend handoff. API v2 documentation is in `smart_career_system/docs/API_V2.md`.

## 4. QA material

The old root-level `test_*.php` endpoint scripts were moved to `qa/manual_legacy/` so they are not directly web-accessible. They may create/update/delete records; read them before use and run only against a disposable database.

## 5. What is included vs. still pending

Included:
- Legacy PHP APIs and admin dashboard.
- API v2 student/admin routes and Learning & Question Studio.
- Phase 1 migrations 000–007, rollback files, validation SQL and migration scripts.
- Updated migration/implementation/testing documentation.
- PHP, API contract, migration static, SQL logic and batch simulation test tools.

Still pending:
- Real Windows 10 + XAMPP + MariaDB 10.4.32 scratch-database rehearsal.
- Android integration with API v2 and Android Studio build/test.
- Authoring/review/import of 400 new v1 questions (200 Web Developer + 200 Python Developer) and learning modules/resources. These contents were not present in the supplied files and have not been fabricated.

See `smart_career_system/docs/BACKEND_IMPLEMENTATION_REPORT.md` for exact test results and limitations.
