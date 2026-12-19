#!/usr/bin/env python3
"""Static contract checks for Smart Career API v2. No database is contacted."""
from pathlib import Path
import re, subprocess, sys

_HERE = Path(__file__).resolve()
ROOT = next((p for p in _HERE.parents
             if (p / "api" / "v2" / "index.php").is_file()
             and (p / "database" / "Phase1_Database" / "migrations").is_dir()), None)
if ROOT is not None:
    APP = ROOT
    DBROOT = ROOT / "database" / "Phase1_Database"
    DOCROOT = ROOT / "docs"
else:
    ROOT = next((p for p in _HERE.parents
                 if (p / "php_backend" / "smart_career_system" / "api" / "v2").is_dir()
                 and (p / "docs" / "API_V2.md").is_file()
                 and (p / "database" / "Phase1_Database" / "migrations").is_dir()), None)
    if ROOT is None:
        raise SystemExit("Could not locate the Smart Career project root")
    APP = ROOT / "php_backend" / "smart_career_system"
    DBROOT = ROOT / "database" / "Phase1_Database"
    DOCROOT = ROOT / "docs"
API = APP / "api" / "v2"

ROUTER = (API / "index.php").read_text(encoding="utf-8")
BOOT = (API / "bootstrap.php").read_text(encoding="utf-8")
PROXY = (APP / "admin" / "api_proxy.php").read_text(encoding="utf-8")
DOC = (DOCROOT / "API_V2.md").read_text(encoding="utf-8")
M004 = (DBROOT / "migrations" / "004_legacy_attempt_resolution.sql").read_text(encoding="utf-8")
POST = (DBROOT / "validation" / "post_migration_checks.sql").read_text(encoding="utf-8")
M003 = (DBROOT / "migrations" / "003_backfill_legacy.sql").read_text(encoding="utf-8")

checks = []
def check(name, condition, detail=""):
    checks.append((name, bool(condition), detail))

required_routes = [
    "student.register","student.login","student.logout","student.me","student.profile.update","student.dashboard",
    "roles.list","roles.select","assessment.start","assessment.get","assessment.save_answer","assessment.submit",
    "assessment.result","assessment.review","assessment.skill_gap","assessment.history",
    "learning.modules","learning.topics","learning.topic","learning.progress.update","learning.resources",
    "mini_test.list","mini_test.get","mini_test.submit",
    "admin.modules","admin.topics","admin.notes","admin.resources","admin.questions",
    "admin.questions.bulk_import","admin.questions.bulk_status","admin.question_bank_status",
    "admin.sets","admin.mini_tests","admin.mini_test_questions"
]
check("required API routes declared", all(f"'{r}'" in ROUTER for r in required_routes))
check("schema version 007 gate", "version='007'" in BOOT and "api_require_schema()" in ROUTER)
check("student bearer tokens stored hashed", "hash('sha256', api_bearer())" in BOOT)
check("admin proxy has session and CSRF protection", 'empty($_SESSION["admin_token"])' in PROXY and 'X-CSRF-Token' in PROXY and 'hash_equals' in PROXY)
check("admin v2 proxy route allowlist includes bulk status", '"admin.questions.bulk_status" => ["POST"]' in PROXY)
check("assessment start enforces 4 published sets", "COUNT(*) AS n FROM question_sets WHERE role_id=? AND bank_version=1 AND status='published'" in ROUTER)
check("assessment start validates 50 questions and 15/25/10", "easy_count" in ROUTER and "medium_count" in ROUTER and "hard_count" in ROUTER and "!==50" in ROUTER)
check("main bank enforces one mark", "main assessment bank questions must carry exactly 1 mark" in ROUTER)
check("server-side deadline and timeout finalization", "deadline_at" in BOOT and "deadline_expired" in BOOT and "api_finalize_attempt" in ROUTER)
check("partial submission creates unanswered rows", "selected_answer, is_correct, answered_at" in BOOT and "NOT EXISTS (SELECT 1 FROM student_answers" in BOOT)
check("result separates correct/wrong/unanswered", "unanswered_answers" in BOOT and "wrong_answers" in BOOT and "correct_answers" in BOOT)
check("post-submit review checks saved result before revealing key", "JOIN assessment_results r ON r.attempt_id=aa.attempt_id" in ROUTER and "qv.correct_option" in ROUTER)
check("question edits blocked after published set", "PUBLISHED_SET_IMMUTABLE" in ROUTER)
check("bulk import validates 1-200 questions", "count($questions)>200" in ROUTER)
check("legacy max_score is backfilled", "SET max_score = (" in M003 and "SUM(q.marks)" in M003)
check("migration 004 uses unqualified SET targets", re.search(r"UPDATE assessment_attempts aa\s+SET status\s*=.*?finalize_reason\s*=", M004, re.S) is not None)
check("post checks do not hardcode attempt 4", "attempt_id=4" not in POST and "attempt 4:" not in POST)
check("post checks use live baseline for attempt count", "migration_baseline_v2 WHERE table_name='assessment_attempts'" in POST)
check("post checks validate legacy result max score", "legacy result max_score matches assigned question marks" in POST)
check("API documentation covers skill gap and auto-build", "assessment.skill_gap" in DOC and "auto_build" in DOC)

php = sorted(APP.rglob("*.php"))
php_fail = []
for file in php:
    result = subprocess.run(["php", "-l", str(file)], capture_output=True, text=True)
    if result.returncode:
        php_fail.append((str(file.relative_to(APP)), result.stdout + result.stderr))
check("PHP syntax lint", not php_fail, f"{len(php)} PHP files checked; failures={len(php_fail)}")

js_file = APP / "admin" / "assets" / "js" / "content_manager.js"
node = subprocess.run(["node", "--check", str(js_file)], capture_output=True, text=True)
check("admin Content Studio JavaScript syntax", node.returncode == 0, node.stdout + node.stderr)

for name, passed, detail in checks:
    print(("PASS" if passed else "FAIL") + "  " + name + ((" — " + detail) if detail else ""))
failed = [c for c in checks if not c[1]]
print(f"\n{len(checks)-len(failed)}/{len(checks)} static checks passed.")
if failed:
    sys.exit(1)
