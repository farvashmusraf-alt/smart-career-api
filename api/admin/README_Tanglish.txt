SMART CAREER ASSESSMENT SYSTEM - ADMIN API UPDATE PACK

Contains the 26 requested PHP files under api/admin/.

IMPORTANT:
1. Take a backup of your current working-copy api/admin folder first.
2. Extract this ZIP into your existing project root and allow it to replace ONLY these 26 files.
3. Do not replace auth.php, login.php, logout.php, verify_token.php, or any other already-tested admin files.
4. Keep your existing config/dbconnect.php and database unchanged.
5. No database records were modified by preparing this ZIP.

Changes made after reviewing the supplied working_copy.zip and SQL schema:
- Student list/search/detail endpoints now select only the latest career choice per student. This prevents duplicate student rows when a student has multiple career selections.
- Career statistics count distinct students per role and count unique students overall.
- Add/update learning-resource endpoints accept Documentation and Practice types already represented in the supplied database, in addition to Video, PDF and Website.
- The remaining requested endpoints were retained after review against the supplied schema and their existing request/validation logic.

Validation:
- All 26 included PHP files passed PHP 8.4 syntax checks.
- All 39 PHP files in the supplied api/admin folder passed PHP syntax checks.
- Runtime API/database tests were not executed in this packaging environment because it does not have access to your local XAMPP MySQL instance. Please run the read-only GET endpoint checks on your laptop after copying the files.
