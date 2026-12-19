#!/usr/bin/env python3
"""Round-5 source-level regression checks; does not connect to MariaDB."""
from pathlib import Path
import re
HERE = Path(__file__).resolve()
ROOT = next((p for p in HERE.parents if (p / "migrations" / "006_triggers.sql").is_file()), None)
if ROOT is None:
    raise SystemExit("Cannot locate Phase1_Database root")
m = ROOT / "migrations"
rb = ROOT / "rollback"
val = ROOT / "validation"
checks = []
skipped = []
def ck(name, ok):
    checks.append((name, bool(ok)))
def skip(name):
    skipped.append(name)
m002 = (m / "002_alter_existing.sql").read_text()
m006 = (m / "006_triggers.sql").read_text()
m007 = (m / "007_legacy_bridge.sql").read_text()
m003 = (m / "003_backfill_legacy.sql").read_text()
r007 = (rb / "007_rollback.sql").read_text()
post = (val / "post_migration_checks.sql").read_text()
ck("student/status composite index exists", "idx_attempt_student_status" in m002)
ck("one-active trigger locks the student row", "FROM students WHERE student_id = NEW.student_id FOR UPDATE" in m006)
ck("one-active trigger uses a locking read for active attempts", "LIMIT 1 FOR UPDATE" in m006)
ck("legacy counter seeded from existing attempt numbers", "MAX(attempt_no)" in m007 and "bank_version=0" in m007)
ck("legacy attempt numbering increments atomically", "attempts_started=attempts_started+1" in m007)
ck("legacy attempt number reads the counter row", "SET NEW.attempt_no = (SELECT attempts_started" in m007)
ck("attempt question pinning fails closed", "Cannot assign legacy question without an immutable question snapshot" in m007)
ck("student answer pinning fails closed", "Cannot save legacy answer without an immutable question snapshot" in m007)
ck("question metadata updates sync role and skill", "role_id = COALESCE(v_role_id, role_id)" in m007 and "skill_id = NEW.skill_id" in m007)
ck("legacy attempt starts lock selected career", "trg_attempt_legacy_lock_bi" in m007 and "trg_attempt_legacy_lock_ai" in m007)
ck("legacy attempt finalization releases career lock", "trg_attempt_legacy_unlock_au" in m007)
triggers = re.findall(r"CREATE TRIGGER (\w+)", m006 + m007)
ck("all migration 007 triggers have rollback drops", all(f"DROP TRIGGER IF EXISTS {x}" in r007 for x in re.findall(r"CREATE TRIGGER (\w+)",m007)))
ck("post-check expects the exact installed trigger inventory", "'triggers installed (6 from 006 + 9 from 007)', '15'" in post and all(f"'{x}'" in post for x in triggers))
ck("all four existing roles remain available", "SET availability  = 'available'" in m003 and "role_name IN ('Web Developer','Python Developer','Software Developer','Data Analyst')" in m003)
ck("post-check requires all four existing roles available", "'all four existing roles are available'" in post and "'no existing role is marked coming_soon'" in post)
pre = (val / "pre_migration_checks.sql").read_text()
pre104 = (val / "pre_migration_checks_mariadb104.sql").read_text()
ck("canonical preflight uses qualified MariaDB 10.4-safe projection", "SELECT t.check_name, t.problem_count, (t.problem_count = 0)" in pre and "WHERE @sc_ledger_exists = 0" in pre and "SELECT check_name, problem_count, problem_count = 0" not in pre)
ck("MariaDB 10.4 reference preflight matches canonical file", pre == pre104)
project_candidates = list(ROOT.parents)
project = next((x for x in project_candidates if (x / "config" / "database.local.php.example").is_file()), None)
if project is None:
    project = next((x / "php_backend" / "smart_career_system" for x in project_candidates
                    if (x / "php_backend" / "smart_career_system" / "config" / "database.local.php.example").is_file()), None)
if project is None:
    skip("database connection example defaults to test DB (PHP project not included in this Phase1-only ZIP)")
else:
    ck("database connection example defaults to test DB",
       "'database' => 'smart_career_db_test'" in (project / "config" / "database.local.php.example").read_text())
failed = [name for name, ok in checks if not ok]
for name, ok in checks:
    print(("PASS " if ok else "FAIL ") + name)
print(f"\\n{len(checks)-len(failed)}/{len(checks)} checks passed; {len(skipped)} skipped")
for name in skipped:
    print("SKIP " + name)
raise SystemExit(1 if failed else 0)
