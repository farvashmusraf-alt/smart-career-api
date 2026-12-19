# Backend setup and safe verification

## 1. What is included

- Existing PHP backend and admin dashboard retained.
- Shared database config for legacy endpoints and API v2.
- New API v2 for student authentication, role selection, assessment lifecycle, review/history, learning, resources, topic progress and mini-tests.
- Admin v2 APIs for learning content, resources, question versions, bulk question import, sets, mini-tests, role availability and bank readiness.
- Admin `Learning & Question Studio` page.
- Claude Round 4 Phase 1 database package, with the MariaDB single-table UPDATE assignment correction and dynamic post-migration data checks.
- Existing Android Java/XML project is included unchanged by this backend update.

## 2. Local XAMPP configuration

1. Extract the package into your project folder.
2. Start Apache and MariaDB from XAMPP.
3. Copy:

   `config/database.local.php.example`

   to:

   `config/database.local.php`

4. For a default local XAMPP install, the example values are `127.0.0.1`, user `root`, blank password, database `smart_career_db_test`, port `3306`. The package defaults to the test database to avoid accidentally writing to the original `smart_career_db`. Change them if your local MySQL/MariaDB credentials differ.
5. Open the existing project URL in the browser to confirm Apache/PHP is serving the folder.
6. Run `tools/lint_php.bat` to lint every PHP file with the XAMPP PHP CLI.

The local config file is ignored by `.gitignore` and blocked from direct web access by `config/.htaccess`. Never upload it or include production credentials in a ZIP.

## 3. Database migration safety

The uploaded SQL dump identifies MariaDB 10.4.32. This build has **not** executed migrations against any database.

Do not run Phase 1 against `smart_career_db` (the original database). Use only `smart_career_db_test` or a disposable restored scratch database. First:

1. Stop app/admin writes and take a fresh backup.
2. Use the supplied `verify_backup.bat` to restore the backup to a new scratch database and verify all 14 original tables and fingerprints.
3. Run `pre_migration_checks.sql` against a scratch copy and review every recorded preflight check.
4. Apply migrations `000_helpers.sql` through `007_legacy_bridge.sql` to that scratch database only.
5. Run `preflight_gate_post.sql` and `post_migration_checks.sql`; investigate every FAIL/diagnostic row.
6. Test the legacy PHP endpoints against the scratch database.
7. Only after a successful rehearsal and a separate decision/maintenance window should a live migration be considered.

The batch simulator is not a Windows `cmd.exe` test. The SQL logic suite uses SQLite for logic regression tests, not MariaDB. A real MariaDB 10.4.32 run remains required.

## 4. API v2 activation

API v2 deliberately checks for migration version `007` before enabling protected student/admin routes. Until the migrations are applied and verified on a scratch database, routes that depend on new tables return `SCHEMA_NOT_READY`. Public `roles.list`, student registration and login can still be called, but do not switch the Android app to v2 before the database is ready.

Student API base:

`/smart_career_system/api/v2/index.php?route=`

Admin UI:

`/smart_career_system/admin/content_manager.php`

Admin UI requires the existing administrator login session and uses the CSRF-protected proxy.

## 5. Suggested API integration test sequence (scratch DB only)

Use a newly created test account and do not modify existing student records.

1. `GET roles.list` — verify Web Developer and Python Developer are available; Software Developer and Data Analyst are coming soon.
2. `POST student.register` — create a disposable test student.
3. `POST student.login` — retain the returned bearer token only in your local test environment.
4. `GET student.me` and `GET student.dashboard`.
5. `POST roles.select` with role ID 2 (Web Developer).
6. Verify `GET learning.modules` returns an empty list until content is published; this is expected because no learning content was fabricated.
7. Attempt `POST assessment.start`. It should refuse with `SET_NOT_READY` until all 200 Web Developer questions and four published sets exist.
8. Use admin login and `Learning & Question Studio` to create modules/topics/notes/resources and import curated questions.
9. Build/publish all four sets. Confirm readiness endpoint reports 200 published items, four sets, and 15/25/10 distribution.
10. `POST assessment.start`; verify it assigns 50 questions and returns a 60-minute deadline.
11. Save a subset of answers, reload `assessment.get`, and confirm saved selections persist.
12. Submit a partial answer list. Verify `correct + wrong + unanswered = 50`, `max_score = 50`, and `total_score <= 50`.
13. Confirm duplicate submit returns the existing result and does not create a second result.
14. Confirm review exposes correct answers/explanations only after submission.
15. Confirm role selection is blocked while the attempt is active and allowed after finalization.
16. Wait for expiry only in a disposable test environment or use a controlled test fixture; verify server timeout creates the result and releases the role lock.
17. Verify learning progress upsert and mini-test scoring.
18. Verify one student cannot read another student's attempt/result/review.

## 6. Content that is not included

The original dump's 200 legacy questions are preserved as archived `legacy_v0` snapshots by migration 003. They must not be used in new A/B/C/D sets.

The agreed new bank is 400 questions:
- Web Developer: 200 questions, four non-overlapping sets of 50.
- Python Developer: 200 questions, four non-overlapping sets of 50.
- Each set: 15 Easy, 25 Medium, 10 Hard.
- Each main-assessment question: 1 mark.

The supplied SQL dump does not contain these 400 new v1 questions. The bulk-import endpoint and JSON format are provided, but question content still needs to be supplied/curated and reviewed.

Learning modules, topics, Simple English notes, code examples/outputs, interview Q&A, exercises, YouTube links, books and external resources also require content authoring and publication. The API and admin content management routes are present; the content itself is not fabricated.

## 7. Known verification limitations

- PHP syntax lint is performed on the delivered PHP files.
- The current build container lacks `mysqli` and MariaDB client/server, so API/database integration tests cannot be executed here.
- No Windows `cmd.exe` execution has been performed.
- No live database has been changed.
- The current backend package is a code implementation and test handover, not a claim that the database is already migrated or that the app is production-deployed.
