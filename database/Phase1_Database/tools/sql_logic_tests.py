#!/usr/bin/env python3
"""sql_logic_tests.py - logic tests that EXECUTE the exact SQL text of
   * migrations/004_legacy_attempt_resolution.sql   (audit INSERT + status UPDATE)
   * validation/preflight_gate_post.sql              (attempt-status gate)
   * validation/state_probe_004.sql                  (state probe)
against small fixture databases.

HONEST SCOPE: the engine is SQLite (the only SQL engine available where this was written), NOT MariaDB 10.4.32.
The statements are read from the real files and only mechanically translated for SQLite (CONCAT/NOW as functions,
"UPDATE t alias SET alias.col" -> "UPDATE t AS alias SET col", SET SESSION lines removed, CAST ... AS CHAR works as is).
So the PREDICATES and set logic are really executed, but MariaDB parsing/semantics (e.g. INSERT ... SELECT from the
target table, collation behaviour) are NOT proven. Run validation on a MariaDB copy for that.

Usage:  python sql_logic_tests.py            run all tests
        python sql_logic_tests.py --selftest  also mutate the SQL files (in a temp copy) and require the tests to notice
"""
import os, re, sys, shutil, sqlite3, tempfile, traceback
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = [os.path.dirname(HERE)]          # mutable so --selftest can point at a mutated copy
NOW = '2026-11-14 12:00:00'
ACTION, ETYPE = 'legacy_attempt_marked_abandoned', 'assessment_attempt'

def read(rel): return open(os.path.join(ROOT[0], rel), encoding='utf8').read()
def no_comments(t): return re.sub(r'(?m)--[^\n]*$', '', t)
def statements(t): return [s.strip() for s in re.split(r';\s*(?:\n|$)', no_comments(t)) if s.strip()]

def to_sqlite(sql):
    s = re.sub(r'(?im)^\s*SET\s+(SESSION|NAMES)[^\n]*', '', sql)
    m = re.match(r'(?is)\s*UPDATE\s+(\w+)\s+(\w+)\s+SET\s+(.*?)\s+WHERE\s+(.*)$', s)
    if m:
        t, al, setp, where = m.groups(); setp = re.sub(r'\b%s\.' % al, '', setp)
        s = f'UPDATE {t} AS {al} SET {setp} WHERE {where}'
    return s

def db():
    c = sqlite3.connect(':memory:')
    c.create_function('CONCAT', -1, lambda *a: None if any(x is None for x in a) else ''.join(str(x) for x in a))
    c.create_function('NOW', 0, lambda: NOW)
    c.executescript('''
    CREATE TABLE assessment_attempts (attempt_id INTEGER PRIMARY KEY, student_id INT, assessment_id INT, role_id INT,
        question_model TEXT DEFAULT 'legacy', status TEXT, started_at TEXT, submitted_at TEXT, deadline_at TEXT, finalize_reason TEXT);
    CREATE TABLE student_answers (answer_id INTEGER PRIMARY KEY, attempt_id INT);
    CREATE TABLE assessment_results (result_id INTEGER PRIMARY KEY, attempt_id INT);
    CREATE TABLE attempt_questions (attempt_question_id INTEGER PRIMARY KEY, attempt_id INT);
    CREATE TABLE admin_audit_log (log_id INTEGER PRIMARY KEY AUTOINCREMENT, admin_id INT, action TEXT, entity_type TEXT,
        entity_id TEXT, details TEXT, created_at TEXT);
    CREATE TABLE migration_baseline_attempts (attempt_id INTEGER PRIMARY KEY, status TEXT);
    CREATE TABLE migration_baseline_v2 (table_name TEXT PRIMARY KEY, row_count INT, fingerprint TEXT, complete INT);
    CREATE TABLE migration_preflight_v2 (check_name TEXT PRIMARY KEY, problem_count INT, passed INT);
    CREATE TABLE v_migration_fingerprints (table_name TEXT, row_count INT, fingerprint TEXT, complete INT);
    CREATE VIEW DUAL AS SELECT 1 AS dummy;''')
    for i in range(14):
        c.execute('INSERT INTO migration_baseline_v2 VALUES (?,?,?,1)', (f't{i}', 3, 'h%d' % i))
        c.execute('INSERT INTO v_migration_fingerprints VALUES (?,?,?,1)', (f't{i}', 3, 'h%d' % i))
    for i in range(16): c.execute('INSERT INTO migration_preflight_v2 VALUES (?,0,1)', (f'chk{i}',))
    return c

def attempt(c, aid, status='in_progress', started='2026-11-05 12:36:02', deadline='2026-11-05 13:36:02', model='legacy',
            reason=None, submitted=None, answers=0, results=0, assigned=50):
    c.execute('INSERT INTO assessment_attempts VALUES (?,?,?,?,?,?,?,?,?,?)', (aid, 1, 1, 1, model, status, started, submitted, deadline, reason))
    c.execute('INSERT INTO migration_baseline_attempts VALUES (?,?)', (aid, 'in_progress' if status in ('in_progress', 'abandoned') else status))
    for _ in range(answers): c.execute('INSERT INTO student_answers (attempt_id) VALUES (?)', (aid,))
    for _ in range(results): c.execute('INSERT INTO assessment_results (attempt_id) VALUES (?)', (aid,))
    for _ in range(assigned): c.execute('INSERT INTO attempt_questions (attempt_id) VALUES (?)', (aid,))

def audit(c, aid, action=ACTION, etype=ETYPE, eid=None, details='{"migration":"004","original_status":"in_progress"}'):
    c.execute('INSERT INTO admin_audit_log (admin_id, action, entity_type, entity_id, details) VALUES (NULL,?,?,?,?)',
              (action, etype, str(aid) if eid is None else eid, details))

def m004():
    ins = upd = None
    for st in statements(read('migrations/004_legacy_attempt_resolution.sql')):
        if st.upper().startswith('INSERT INTO ADMIN_AUDIT_LOG'): ins = to_sqlite(st)
        elif re.match(r'(?is)UPDATE\s+assessment_attempts\s+aa\b', st): upd = to_sqlite(st)
    assert ins and upd, 'could not find the audit INSERT and the status UPDATE in migration 004'
    return ins, upd
def run_004(c, only=None):
    ins, upd = m004()
    if only != 'update': c.execute(ins)
    if only != 'insert': c.execute(upd)
    c.commit()
def audits(c, aid=None):
    q = 'SELECT COUNT(*) FROM admin_audit_log WHERE action=? AND entity_type=?'; a = [ACTION, ETYPE]
    if aid is not None: q += ' AND entity_id=?'; a.append(str(aid))
    return c.execute(q, a).fetchone()[0]
def status(c, aid): return c.execute('SELECT status, finalize_reason FROM assessment_attempts WHERE attempt_id=?', (aid,)).fetchone()
def gate_post(c):
    sql = to_sqlite(read('validation/preflight_gate_post.sql'))
    return sorted(r[0] for r in c.execute(sql).fetchall())
def probe_004(c):
    sql = to_sqlite(read('validation/state_probe_004.sql'))
    return c.execute(sql).fetchone()[0]
def ok(cond, msg):
    if not cond: raise AssertionError(msg)

# ---------------------------- migration 004 ----------------------------
def t_004_first_run():
    c = db(); attempt(c, 4); run_004(c)
    ok(status(c, 4) == ('abandoned', 'legacy_interrupted_expired'), status(c, 4)); ok(audits(c, 4) == 1, 'one audit record')
    d = c.execute('SELECT details FROM admin_audit_log').fetchone()[0]; ok('"original_status":"in_progress"' in d and '"assigned_questions":50' in d, d)
def t_004_rerun_after_complete_is_noop():
    c = db(); attempt(c, 4); run_004(c); run_004(c); run_004(c)
    ok(audits(c) == 1 and status(c, 4)[0] == 'abandoned', 'a completed migration re-run must change nothing')
def t_004_recovery_insert_ok_update_failed():
    c = db(); attempt(c, 4); run_004(c, only='insert')                      # first run: audit inserted, UPDATE never ran
    ok(audits(c, 4) == 1 and status(c, 4)[0] == 'in_progress', 'setup: half-finished state')
    run_004(c)                                                              # confirmed recovery run: full statement pair again
    ok(audits(c, 4) == 1, 'recovery must NOT create a duplicate audit record (found %d)' % audits(c, 4))
    ok(status(c, 4) == ('abandoned', 'legacy_interrupted_expired'), 'recovery must NOT skip the required status update')
def t_004_recovery_repeated_inserts_never_duplicate():
    c = db(); attempt(c, 4)
    for _ in range(4): run_004(c, only='insert')
    ok(audits(c, 4) == 1, 'repeated inserts must not duplicate: %d' % audits(c, 4)); run_004(c); ok(status(c, 4)[0] == 'abandoned' and audits(c, 4) == 1, 'final')
def t_004_multiple_candidates_each_exactly_once():
    c = db()
    attempt(c, 4); attempt(c, 9); attempt(c, 12)
    attempt(c, 20, answers=1)                                               # has a saved answer -> not a candidate
    attempt(c, 21, deadline='2026-11-20 00:00:00')                          # not expired yet -> not a candidate
    attempt(c, 22, results=1)                                               # has a result -> not a candidate
    attempt(c, 23, model='versioned')                                       # not legacy -> not a candidate
    audit(c, 9)                                                             # attempt 9 was half-done by an earlier interrupted run
    run_004(c)
    for aid in (4, 9, 12): ok(audits(c, aid) == 1, f'attempt {aid}: exactly one audit record, got {audits(c, aid)}'); ok(status(c, aid)[0] == 'abandoned', f'attempt {aid} updated')
    for aid in (20, 21, 22, 23): ok(audits(c, aid) == 0 and status(c, aid)[0] == 'in_progress', f'attempt {aid} must be untouched')
def t_004_dedupe_uses_action_entitytype_and_id():
    c = db(); attempt(c, 4)
    audit(c, 4, action='something_else')                                    # other action, same entity
    audit(c, 4, etype='question')                                           # other entity type, same id
    audit(c, 4, eid='44')                                                   # same action/type, other entity id
    run_004(c, only='insert')
    ok(audits(c, 4) == 1, 'unrelated audit rows must not suppress the required record (right action+type+id count = %d)' % audits(c, 4))
    run_004(c, only='insert'); ok(audits(c, 4) == 1, 'and the matching record is not duplicated')
def t_004_recovery_never_touches_other_statuses():
    c = db(); attempt(c, 1, status='completed', submitted='2026-11-02 10:00:00', results=1); attempt(c, 4)
    run_004(c); ok(status(c, 1) == ('completed', None), 'completed attempt untouched'); ok(audits(c, 1) == 0, 'no audit for it')

# ---------------------------- post gate ----------------------------
def approved(c, aid, n_audits=1, **kw):
    attempt(c, aid, **kw); c.execute("UPDATE assessment_attempts SET status='abandoned', finalize_reason='legacy_interrupted_expired' WHERE attempt_id=?", (aid,))
    for _ in range(n_audits): audit(c, aid)
def t_gate_clean_and_single_approved():
    c = db(); attempt(c, 1, status='completed', submitted='2026-11-02 10:00:00'); approved(c, 4)
    ok(gate_post(c) == [], 'one approved transition with its audit record must pass: %s' % gate_post(c))
def t_gate_multiple_legitimate_each_with_own_audit():
    c = db()
    for aid in (4, 9, 12): approved(c, aid)
    ok(gate_post(c) == [], 'several qualifying attempts, each with its own record, must pass: %s' % gate_post(c))
def t_gate_one_of_many_missing_audit():
    c = db()
    for aid in (4, 9): approved(c, aid)
    approved(c, 12, n_audits=0)
    g = gate_post(c); ok(len(g) == 1 and '12' in g[0] and 'audit' in g[0], 'only attempt 12 may be reported: %s' % g)
def t_gate_missing_audit():
    c = db(); approved(c, 4, n_audits=0); g = gate_post(c); ok(len(g) == 1 and 'without exactly one matching audit record: 4' in g[0], g)
def t_gate_mismatched_audit_records():
    for label, kw in (('action', dict(action='other_action')), ('entity type', dict(etype='question')), ('entity id', dict(eid='5')),
                      ('details', dict(details='{"original_status":"completed"}'))):
        c = db(); approved(c, 4, n_audits=0); audit(c, 4, **kw)
        g = gate_post(c); ok(len(g) == 1 and 'matching audit record: 4' in g[0], f'audit with wrong {label} must not authorise: {g}')
def t_gate_audit_for_other_attempt_does_not_authorise():
    c = db(); approved(c, 4, n_audits=0); attempt(c, 5); audit(c, 5)        # audit exists, but for attempt 5
    g = gate_post(c); ok(any('matching audit record: 4' in r for r in g), 'attempt 4 has no record of its own: %s' % g)
def t_gate_duplicate_audit():
    c = db(); approved(c, 4, n_audits=2); g = gate_post(c)
    ok(any('without exactly one' in r for r in g) and any('duplicate audit records for attempt: 4' in r for r in g), 'duplicates must be reported: %s' % g)
def t_gate_unauthorized_changes():
    cases = {
      'completed -> timed_out': lambda c: (attempt(c, 1, status='completed', submitted='x'), c.execute("UPDATE assessment_attempts SET status='timed_out' WHERE attempt_id=1")),
      'in_progress -> completed': lambda c: (attempt(c, 1), c.execute("UPDATE assessment_attempts SET status='completed' WHERE attempt_id=1")),
      'in_progress -> abandoned without finalize_reason': lambda c: (attempt(c, 1), audit(c, 1), c.execute("UPDATE assessment_attempts SET status='abandoned' WHERE attempt_id=1")),
      'abandoned although it has saved answers': lambda c: (attempt(c, 1, answers=2), audit(c, 1), c.execute("UPDATE assessment_attempts SET status='abandoned', finalize_reason='legacy_interrupted_expired' WHERE attempt_id=1")),
      'abandoned although it has a result': lambda c: (attempt(c, 1, results=1), audit(c, 1), c.execute("UPDATE assessment_attempts SET status='abandoned', finalize_reason='legacy_interrupted_expired' WHERE attempt_id=1")),
      'abandoned although versioned': lambda c: (attempt(c, 1, model='versioned'), audit(c, 1), c.execute("UPDATE assessment_attempts SET status='abandoned', finalize_reason='legacy_interrupted_expired' WHERE attempt_id=1")),
      'abandoned although already submitted': lambda c: (attempt(c, 1, submitted='2026-11-05 13:00:00'), audit(c, 1), c.execute("UPDATE assessment_attempts SET status='abandoned', finalize_reason='legacy_interrupted_expired' WHERE attempt_id=1")),
    }
    for label, f in cases.items():
        c = db(); f(c); g = gate_post(c)
        ok(any('unauthorized attempt status change: 1' in r for r in g), f'"{label}" must be reported as unauthorized: {g}')
def t_gate_additional_change_not_silently_accepted():
    c = db(); approved(c, 4); attempt(c, 1, status='completed', submitted='x'); c.execute("UPDATE assessment_attempts SET status='in_progress' WHERE attempt_id=1")
    g = gate_post(c); ok(len(g) == 1 and 'unauthorized attempt status change: 1' in g[0], 'the approved change must pass but the extra change must be reported: %s' % g)
def t_gate_half_finished_004_is_not_an_unauthorized_change():
    c = db(); attempt(c, 4); audit(c, 4)                                    # audit inserted, UPDATE not yet run
    ok(gate_post(c) == [], 'audit without status change is a recoverable state, not a violation: %s' % gate_post(c))
def t_gate_new_and_missing_attempts_and_preflight():
    c = db(); approved(c, 4); c.execute("INSERT INTO assessment_attempts (attempt_id, student_id, status, question_model) VALUES (99,1,'in_progress','legacy')")
    c.execute('DELETE FROM migration_preflight_v2 WHERE check_name=?', ('chk0',)); c.execute("UPDATE migration_baseline_v2 SET complete=0 WHERE table_name='t1'")
    g = gate_post(c); ok(any('attempt not in baseline: 99' in r for r in g) and any('exactly 16 checks' in r for r in g) and any('14 complete' in r for r in g), g)

# ---------------------------- state probe 004 ----------------------------
def t_probe_states():
    c = db(); attempt(c, 4); ok(probe_004(c) == '004:NONE', probe_004(c))
    audit(c, 4); ok(probe_004(c) == '004:PARTIAL', 'audit inserted but update missing -> PARTIAL: ' + probe_004(c))
    run_004(c); ok(probe_004(c) == '004:COMPLETE', probe_004(c))
    audit(c, 4); ok(probe_004(c) == '004:PARTIAL', 'duplicate audit records need a human: ' + probe_004(c))

TESTS = [t_004_first_run, t_004_rerun_after_complete_is_noop, t_004_recovery_insert_ok_update_failed,
         t_004_recovery_repeated_inserts_never_duplicate, t_004_multiple_candidates_each_exactly_once,
         t_004_dedupe_uses_action_entitytype_and_id, t_004_recovery_never_touches_other_statuses,
         t_gate_clean_and_single_approved, t_gate_multiple_legitimate_each_with_own_audit, t_gate_one_of_many_missing_audit,
         t_gate_missing_audit, t_gate_mismatched_audit_records, t_gate_audit_for_other_attempt_does_not_authorise,
         t_gate_duplicate_audit, t_gate_unauthorized_changes, t_gate_additional_change_not_silently_accepted,
         t_gate_half_finished_004_is_not_an_unauthorized_change, t_gate_new_and_missing_attempts_and_preflight, t_probe_states]

def run_all(quiet=False):
    failed = []
    for t in TESTS:
        try: t(); res = 'PASS'
        except Exception as ex:
            res = 'FAIL'; failed.append((t.__name__, ex))
            if not quiet: print('   ', ''.join(traceback.format_exception_only(type(ex), ex)).strip()[:300])
        if not quiet: print(f'{res}  {t.__name__}')
    return failed

def selftest():
    muts = [
      ('004: audit insert not deduplicated', 'migrations/004_legacy_attempt_resolution.sql', "   AND NOT EXISTS (SELECT 1 FROM admin_audit_log l\n                    WHERE l.action      = 'legacy_attempt_marked_abandoned'\n                      AND l.entity_type = 'assessment_attempt'\n                      AND l.entity_id   = CAST(aa.attempt_id AS CHAR));", ";"),
      ('004: dedupe ignores entity type', 'migrations/004_legacy_attempt_resolution.sql', "                      AND l.entity_type = 'assessment_attempt'\n", ""),
      ('004: dedupe ignores entity id', 'migrations/004_legacy_attempt_resolution.sql', "                      AND l.entity_id   = CAST(aa.attempt_id AS CHAR));", "                      );"),
      ('004: dedupe ignores action', 'migrations/004_legacy_attempt_resolution.sql', "                    WHERE l.action      = 'legacy_attempt_marked_abandoned'\n                      AND l.entity_type", "                    WHERE 1 = 1\n                      AND l.entity_type"),
      ('004: update skipped when an audit record exists', 'migrations/004_legacy_attempt_resolution.sql',  "UPDATE assessment_attempts aa\n   SET status          = 'abandoned',\n       finalize_reason = 'legacy_interrupted_expired'\n WHERE aa.question_model = 'legacy'", "UPDATE assessment_attempts aa\n   SET status          = 'abandoned',\n       finalize_reason = 'legacy_interrupted_expired'\n WHERE NOT EXISTS (SELECT 1 FROM admin_audit_log z WHERE z.entity_id = CAST(aa.attempt_id AS CHAR)) AND aa.question_model = 'legacy'"),
      ('gate: audit-count condition removed', 'validation/preflight_gate_post.sql', "             AND l.details LIKE '%\"original_status\":\"in_progress\"%') <> 1", "             AND l.details LIKE '%\"original_status\":\"in_progress\"%') <> 1 AND 1 = 0"),
      ('gate: audit entity type not matched', 'validation/preflight_gate_post.sql', "WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt'\n             AND l.entity_id", "WHERE l.action = 'legacy_attempt_marked_abandoned'\n             AND l.entity_id"),
      ('gate: audit action not matched', 'validation/preflight_gate_post.sql', "WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt'\n             AND l.entity_id", "WHERE l.entity_type = 'assessment_attempt'\n             AND l.entity_id"),
      ('gate: audit entity id not matched', 'validation/preflight_gate_post.sql', "             AND l.entity_id = CAST(a.attempt_id AS CHAR)\n", ""),
      ('gate: original_status in details not checked', 'validation/preflight_gate_post.sql', "\n             AND l.details LIKE '%\"original_status\":\"in_progress\"%') <> 1", ") <> 1"),
      ('gate: unauthorized-change check removed', 'validation/preflight_gate_post.sql', "  UNION ALL SELECT CONCAT('unauthorized attempt status change: '", "  UNION ALL SELECT CONCAT('X', "),
      ('gate: duplicate audit not reported', 'validation/preflight_gate_post.sql', "   GROUP BY l.entity_id HAVING COUNT(*) > 1", "   GROUP BY l.entity_id HAVING COUNT(*) > 99"),
      ('gate: saved answers allowed on approved attempt', 'validation/preflight_gate_post.sql', "              AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id = a.attempt_id)\n              AND NOT EXISTS (SELECT 1 FROM student_answers sa WHERE sa.attempt_id = a.attempt_id))", "              AND NOT EXISTS (SELECT 1 FROM assessment_results r WHERE r.attempt_id = a.attempt_id))"),
      ('probe 004: duplicates ignored', 'validation/state_probe_004.sql', "WHEN dups > 0 THEN 'PARTIAL' ", ""),
    ]
    tmp = tempfile.mkdtemp(prefix='sqlmut_'); undetected = []; real = ROOT[0]
    try:
        for label, rel, a, b in muts:
            if os.path.exists(tmp + '/r'): shutil.rmtree(tmp + '/r')
            shutil.copytree(real, tmp + '/r', ignore=shutil.ignore_patterns('__pycache__'))
            p = tmp + '/r/' + rel; s = open(p, encoding='utf8').read()
            if a not in s: undetected.append((label, 'mutation pattern not found')); continue
            open(p, 'w', encoding='utf8', newline='\n').write(s.replace(a, b, 1)); ROOT[0] = tmp + '/r'
            try: failed = run_all(quiet=True)
            except Exception as ex: failed = [('crash', ex)]
            print(('DETECTED     ' if failed else 'NOT DETECTED ') + label)
            if not failed: undetected.append((label, 'tests still green'))
    finally: ROOT[0] = real; shutil.rmtree(tmp, ignore_errors=True)
    return undetected

if __name__ == '__main__':
    failed = run_all()
    print('\n%d tests, %d failed  (SQLite executing the exact SQL text; NOT MariaDB)' % (len(TESTS), len(failed)))
    if '--selftest' in sys.argv and not failed:
        print('\n--- self-test: deliberately mutated SQL ---'); und = selftest()
        if und:
            for l, w in und: print('UNDETECTED MUTATION:', l, '-', w)
            sys.exit(2)
        print('all deliberate mutations were detected')
    sys.exit(1 if failed else 0)
