SMART CAREER SYSTEM - LEGACY API TESTS
======================================

The legacy endpoint test pages are stored OUTSIDE the Apache web root in:
    ..\qa\manual_legacy\

They were moved out of the web project so they cannot be opened accidentally by a browser.

HOW TO RUN A MANUAL TEST
------------------------
1. Ensure the PHP project's config\database.local.php points only to a disposable test DB
   such as smart_career_db_test or a restored scratch DB.
2. Read the selected test PHP file. Some tests create, update or delete database records.
3. Copy only the selected test file temporarily from qa\manual_legacy\ into:
   E:\xampp\htdocs\smart_career_system\
4. Start Apache and MariaDB in XAMPP.
5. Open the test file under http://localhost/smart_career_system/<test-file>.php.
6. When finished, delete the temporary test PHP file from the web root.

ADMIN TOKEN AUTHENTICATION
--------------------------
Protected admin test pages require a valid bearer token. Use the admin login flow,
keep the token private, and do not paste it into screenshots or share it.

SAFETY
------
- Never point tests at the original smart_career_db.
- Do not run delete/update tests on data you need to preserve.
- Do not leave temporary test PHP pages in the Apache web root.
- The test scripts are manual legacy endpoint tests; they do not validate API v2.
- API v2 checks are documented in docs\BACKEND_SETUP_AND_TESTING.md and docs\API_V2.md.
