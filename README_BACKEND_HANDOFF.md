# Smart Career Assessment System — consolidated handoff

## Project layout

- This folder is the PHP web project root; copy it to `E:\xampp\htdocs\smart_career_system`.
- Existing PHP APIs and admin dashboard are retained.
- API v2 is at `api/v2/index.php`.
- Phase 1 migrations and validation are at `database/Phase1_Database/`.
- Android Java/XML source projects are separate folders at the package root and were not modified.

## Start here

1. Read `docs/BACKEND_IMPLEMENTATION_REPORT.md`.
2. Read `docs/BACKEND_SETUP_AND_TESTING.md`.
3. Read `docs/API_V2.md` before wiring Android API calls.
4. Copy `config/database.local.php.example` to `config/database.local.php` and set the database to a test/scratch DB only.
5. Read `docs/MIGRATION_GUIDE.md` before running migrations.

## Database safety

- The sample and fallback connection target `smart_career_db_test`.
- Never use `smart_career_db` for migration rehearsal.
- Migrations 000–007 have not been executed against MariaDB in this package build.
- The original database must remain unchanged until a separate verified migration plan is approved.

## Content status

The legacy question data is preserved as archived `legacy_v0` snapshots by migration 003. It is not used in new A/B/C/D sets.

The new 400-question v1 bank (200 Web Developer + 200 Python Developer) and learning content are not included in the supplied source. They must be authored, reviewed and imported through the Admin Content Studio before new assessments can start.
