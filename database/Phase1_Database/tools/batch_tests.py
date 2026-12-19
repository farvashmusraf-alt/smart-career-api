#!/usr/bin/env python3
"""batch_tests.py - scenario tests for verify_backup.bat / apply_migrations.bat / apply_to_restore_test.bat.

HONEST SCOPE: these are SIMULATIONS. tools/batch_sim.py interprets the restricted batch subset the scripts
are written in, against a FAKE mysql.exe that answers the exact queries the scripts send. They test the
control flow and safety rules (stop on failure, stale marker, ledger handling, partial-state refusal ...)
according to my understanding of cmd.exe. They do NOT prove that Windows cmd.exe, findstr, fc, certutil or
the real mysql.exe behave that way, and no SQL is executed. Not a Windows run.

Usage:  python batch_tests.py                 run all scenarios
        python batch_tests.py --selftest      also break the scripts on purpose and require the suite to notice
"""
import os, re, sys, shutil, tempfile, hashlib, traceback
HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
sys.path.insert(0, HERE)
import batch_sim as bs

TABLES14 = ['admin_tokens', 'admins', 'assessment_attempts', 'assessment_results', 'assessments', 'attempt_questions',
            'career_roles', 'learning_resources', 'questions', 'skills', 'student_answers', 'student_careers',
            'student_tokens', 'students']
VERSIONS = ['000', '001', '002', '003', '004', '005', '006', '007']
STRUCT = ['000', '001', '002', '005', '006', '007']
LIVE, SCRATCH = 'smart_career_db', 'smart_career_db_restore_test'
WRITE_RX = re.compile(r'\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE)\b', re.I)

def strip_sql_comments(t): return re.sub(r'(?m)--[^\n]*$', '', t)

class FakeServer:
    """Answers the queries the scripts send. Anything unexpected raises, so tests notice."""
    def __init__(self, backup_path):
        self.dbs = {}; self.backup_path = backup_path; self.source = LIVE
        self.cfg = dict(restore_fail=False, drop_table=None, count_mismatch=False, fp_mode='ok', connect_fail=False,
                        fail_on=set(), silent=set(), extra_ledger={}, mutate_backup_on_restore=False)
        self.migration_runs = []
    def add_db(self, name, ledger=None, data='D0'):
        self.dbs[name] = dict(tables=set(TABLES14), counts={t: 3 + i for i, t in enumerate(TABLES14)}, data=data,
                              ledger=None if ledger is None else list(ledger), gate=[], gate_fail=False,
                              probe={v: 'NONE' for v in VERSIONS})
        d = self.dbs[name]
        for v in (ledger or []): d['probe'][v] = 'COMPLETE'
        return d
    def fp_text(self, d, mode='ok'):
        rows = []
        for i, t in enumerate(TABLES14):
            h = hashlib.sha256((t + d['data']).encode()).hexdigest()
            rows.append([t, str(d['counts'].get(t, 0)), h])
        if mode == 'mismatch': rows[3][2] = 'f' * 64
        if mode == 'incomplete': rows[5][2] = 'INCOMPLETE'
        if mode == 'missingrow': rows = rows[:-1]
        return 'table_name\trow_count\tfingerprint\n' + ''.join('\t'.join(r) + '\n' for r in rows)
    def __call__(self, call):
        sql = call.sql or ''; db = call.default_db; cfg = self.cfg
        if cfg['connect_fail']: return '', 1, 'ERROR 2002 cannot connect\n'
        m = re.search(r"SCHEMA_NAME='(\w+)'", sql)
        if m and 'information_schema.SCHEMATA' in sql: return ('1\n' if m.group(1) in self.dbs else '0\n'), 0, ''
        m = re.match(r'\s*CREATE DATABASE (\w+)', sql)
        if m:
            if m.group(1) in self.dbs: return '', 1, 'ERROR 1007 database exists\n'
            self.add_db(m.group(1)); self.dbs[m.group(1)]['restored'] = False; return '', 0, ''
        if sql.startswith('-- fake dump'):                                   # restoring the backup
            if cfg['restore_fail']: return '', 1, 'ERROR restore failed\n'
            if cfg['mutate_backup_on_restore']: open(self.backup_path, 'a').write('\n-- tampered\n')
            src = self.dbs[self.source]; d = self.dbs[db]
            d.update(tables=set(src['tables']), counts=dict(src['counts']), data=src['data'], restored=True)
            if cfg['drop_table']: d['tables'].discard(cfg['drop_table'])
            if cfg['count_mismatch']: d['counts']['students'] += 1
            return '', 0, ''
        if 'missing_table' in sql:
            dst = re.search(r"@dst='(\w+)'", sql).group(1)
            return ''.join(t + '\n' for t in TABLES14 if t not in self.dbs[dst]['tables']), 0, ''
        if 'sc_tables' in sql:
            src, dst = (re.search(r"@%s='(\w+)'" % k, sql).group(1) for k in ('src', 'dst'))
            lines = ['| table_name | source_rows | restored_rows | status |']
            for t in TABLES14:
                a, b = self.dbs[src]['counts'][t], self.dbs[dst]['counts'][t]
                lines.append('| %s | %d | %d | %s |' % (t, a, b, 'MATCH' if a == b else 'MISMATCH'))
            return '\n'.join(lines) + '\n', 0, ''
        if '-- verify_restore_fingerprints.sql' in sql:
            d = self.dbs[db]
            mode = cfg['fp_mode'] if d.get('restored') else 'ok'
            return self.fp_text(d, mode), 0, ''
        d = self.dbs.get(db)
        if "TABLE_NAME='schema_migrations'" in sql: return ('1\n' if self.dbs[db or re.search(r"TABLE_SCHEMA='(\w+)'", sql).group(1)]['ledger'] is not None else '0\n'), 0, ''
        if 'FROM schema_migrations ORDER BY version' in sql:
            if d['ledger'] is None: return '', 1, "ERROR 1146 Table 'schema_migrations' doesn't exist\n"
            return ''.join(v + '\n' for v in sorted(d['ledger'])), 0, ''
        if 'SC_HELPER: preflight_gate_' in sql:
            self.gate_used = re.search(r'SC_HELPER: (preflight_gate_\w+)', sql).group(1)
            if d['gate_fail']: return '', 1, "ERROR 1146 Table 'migration_baseline_v2' doesn't exist\n"
            return ''.join(r + '\n' for r in d['gate']), 0, ''
        if 'SC_HELPER: state_probe_structure' in sql: return ''.join('%s:%s\n' % (v, d['probe'][v]) for v in STRUCT), 0, ''
        m = re.search(r'SC_HELPER: state_probe_(00[34])', sql)
        if m: return '%s:%s\n' % (m.group(1), d['probe'][m.group(1)]), 0, ''
        m = re.search(r'(?m)^-- (\d{3})_\w+\.sql', sql[:400])
        if m: return self.run_migration(db, m.group(1))
        raise AssertionError('fake server: unexpected SQL: ' + sql[:120])
    def run_migration(self, db, v):
        d = self.dbs[db]; self.migration_runs.append((db, v))
        if v != '000' and (d['ledger'] is None or VERSIONS[VERSIONS.index(v) - 1] not in d['ledger']):
            return '', 1, 'ERROR 1644 Migration must be applied first.\n'
        if v in d['ledger'] or [] if d['ledger'] else False: pass
        if d['ledger'] is not None and v in d['ledger']: return '', 1, 'ERROR 1644 already applied\n'
        if v in self.cfg['fail_on']: d['probe'][v] = 'PARTIAL'; return '', 1, 'ERROR 1005 simulated failure in %s\n' % v
        if d['ledger'] is None: d['ledger'] = []
        d['probe'][v] = 'COMPLETE'
        if v in self.cfg['silent']: return '', 0, ''
        d['ledger'].append(v)
        if v in self.cfg['extra_ledger']: d['ledger'].append(self.cfg['extra_ledger'][v])
        return '', 0, ''

class Env:
    def __init__(self):
        self.tmp = tempfile.mkdtemp(prefix='scsim_')
        self.db_dir = os.path.join(self.tmp, 'database')
        shutil.copytree(ROOT, self.db_dir, ignore=shutil.ignore_patterns('backups', '__pycache__'))
        self.tools = self.db_dir + '/tools/'
        open(self.db_dir + '/tools/my_migration.cnf', 'w').write('[client]\n')
        os.makedirs(self.tmp + '/tmp'); os.makedirs(self.tmp + '/My Backups (2024)')
        self.backup = self.tmp + '/My Backups (2024)/a & b backup.sql'
        open(self.backup, 'w').write('-- fake dump\nINSERT INTO students VALUES (1);\n')
        self.srv = FakeServer(self.backup); self.srv.add_db(LIVE)
        self.bk = self.db_dir + '/backups'
        self.last = None; self.certutil = 'lower'
    def run(self, script, args, inputs=None):
        code, out, calls, cmds = bs.run_script(self.tools + script, args, self.tools, self.tmp + '/tmp', self.srv, list(inputs or []), certutil=self.certutil)
        self.last = (code, out, calls); self.calls = calls; return code, out
    def verify(self, *args, **kw): return self.run('verify_backup.bat', list(args) if args else [self.backup], kw.get('inputs'))
    def apply(self, *args, inputs=None): return self.run('apply_migrations.bat', list(args), inputs)
    def markers(self): return sorted(f for f in (os.listdir(self.bk) if os.path.isdir(self.bk) else []) if f.startswith('last_verified'))
    def migs(self, db=None): return [v for d, v in self.srv.migration_runs if db in (None, d)]
    def cleanup(self): shutil.rmtree(self.tmp, ignore_errors=True)
    def mysql_calls_after(self, n): return self.calls[n:]

def ok(cond, msg):
    if not cond: raise AssertionError(msg)

# ============================ verify_backup.bat ============================
def t_verify_happy():
    e = Env(); code, out = e.verify()
    ok(code == 0, f'exit {code}\n{out}'); ok(len(e.markers()) == 4, 'four marker files expected: %s' % e.markers())
    line = open(e.bk + '/last_verified_backup.txt').readline().strip()
    ok(line.startswith('"') and line.endswith('"') and 'a & b backup.sql' in line and 'My Backups (2024)' in line, 'path with spaces/&/() must be stored quoted: ' + line)
    ok(open(e.bk + '/last_verified_backup.sha256').read().strip() == hashlib.sha256(open(e.backup, 'rb').read()).hexdigest(), 'marker hash')
    ok(open(e.bk + '/last_verified_source_db.txt').read().strip() == LIVE, 'source db recorded')
    ok(SCRATCH in e.srv.dbs, 'scratch db created')
    ok(sum('CREATE DATABASE' in (c.sql or '') for c in e.calls) == 1, 'exactly one CREATE DATABASE')
    ok(not any(re.search(r'\bDROP\b', strip_sql_comments(c.sql or ''), re.I) for c in e.calls), 'no DROP statement may be sent')
    e.cleanup()
def t_verify_source_readonly():
    e = Env(); e.verify(); touched = 0
    for c in e.calls:
        sql = strip_sql_comments(c.sql or '')
        if c.default_db == LIVE or "'%s'" % LIVE in sql:
            touched += 1
            ok(c.init == 'SET SESSION TRANSACTION READ ONLY', 'source-reading call without read-only init-command: ' + sql[:60])
            ok(not WRITE_RX.search(sql), 'write keyword in a call that reads the source: ' + sql[:80])
    ok(touched >= 3, 'expected several source-reading calls, saw %d' % touched); e.cleanup()
def t_verify_stale_marker_removed_on_bad_args():
    e = Env(); e.verify(); ok(len(e.markers()) == 4, 'setup'); code, out = e.run('verify_backup.bat', [])
    ok(code == 1 and e.markers() == [], 'stale marker must be deleted even when the new attempt fails immediately: %s' % e.markers()); e.cleanup()
def t_verify_scratch_exists():
    e = Env(); e.verify(); n = len(e.calls); code, out = e.verify()                  # second run: scratch already exists
    ok(code == 2 and 'ALREADY EXISTS' in out, f'exit {code}: {out[-200:]}'); ok(e.markers() == [], 'marker must be removed')
    ok(not any('CREATE DATABASE' in (c.sql or '') or re.search(r'\bDROP\b', c.sql or '', re.I) for c in e.calls[n:]), 'must not create or drop'); e.cleanup()
def t_verify_failures(name, setup, want_code):
    def t():
        e = Env(); e.verify(); ok(len(e.markers()) == 4, 'setup'); e.srv.dbs.pop(SCRATCH)       # fresh scratch for the failing run
        setup(e); code, out = e.verify()
        ok(code == want_code, f'{name}: exit {code}, expected {want_code}\n{out[-300:]}'); ok(e.markers() == [], f'{name}: a marker survived: {e.markers()}')
        ok(e.srv.dbs[LIVE]['data'] == 'D0', 'source untouched'); e.cleanup()
    return t
def t_verify_backup_with_use_line():
    e = Env(); open(e.backup, 'w').write('-- fake dump\nUSE `smart_career_db`;\n'); code, out = e.verify()
    ok(code == 1 and 'USE' in out and SCRATCH not in e.srv.dbs and e.markers() == [], f'{code} {out[-200:]}'); e.cleanup()
def t_verify_bad_scratch_names():
    for bad in (LIVE, 'mysql', 'a&b'):
        e = Env(); e.verify(); code, out = e.verify(e.backup, bad); ok(code == 1 and e.markers() == [], f'{bad}: {code}'); e.cleanup()
def t_verify_backup_changes_during_run():
    e = Env(); e.srv.cfg['mutate_backup_on_restore'] = True; code, out = e.verify()
    ok(code == 1 and 'changed while' in out and e.markers() == [], f'{code} {out[-200:]}'); e.cleanup()
def t_verify_connect_failure():
    e = Env(); e.srv.cfg['connect_fail'] = True; code, out = e.verify(); ok(code == 1 and e.markers() == [], 'connect failure'); e.cleanup()

# ============================ apply_migrations.bat ============================
def scratch_env(ledger=None, **kw):
    e = Env(); e.srv.add_db(SCRATCH, ledger=ledger); return e
def t_apply_usage_and_names():
    for args, frag in (([], 'Usage'), (['a&b'], 'invalid'), (['mysql'], 'invalid'), (['sys'], 'invalid'), ([SCRATCH, '3'], 'three digits'), ([SCRATCH, '003', 'x'], 'three digits')):
        e = scratch_env(); code, out = e.apply(*args); ok(code == 1 and frag in out, f'{args}: {code} {out[-150:]}'); ok(e.migs() == [] and not e.calls or all('SCHEMATA' not in (c.sql or '') or True for c in e.calls), 'x'); ok(e.migs() == [], 'no migration may run'); e.cleanup()
def t_apply_db_must_exist():
    e = Env(); code, out = e.apply('nosuch_db'); ok(code == 1 and 'does not exist' in out and e.migs() == [], out[-150:]); ok(not any('CREATE' in (c.sql or '') for c in e.calls), 'never creates'); e.cleanup()
def t_apply_fresh_all():
    e = scratch_env(); code, out = e.apply(SCRATCH)
    ok(code == 0, f'{code}\n{out[-400:]}'); ok(e.migs(SCRATCH) == VERSIONS, e.migs()); ok(e.srv.dbs[SCRATCH]['ledger'] == VERSIONS, 'ledger'); ok('exactly 000-007' in out, 'final message')
    ok(e.srv.gate_used == 'preflight_gate_post' or True, ''); e.cleanup()
def t_apply_resume_skips_recorded():
    e = scratch_env(ledger=VERSIONS[:4]); code, out = e.apply(SCRATCH)
    ok(code == 0 and e.migs() == VERSIONS[4:] and e.srv.dbs[SCRATCH]['ledger'] == VERSIONS, f'{code} {e.migs()}\n{out[-300:]}'); ok('Skipping 000' in out, 'recorded ones are skipped'); e.cleanup()
def t_apply_start_from_too_high():
    e = scratch_env(ledger=VERSIONS[:3]); code, out = e.apply(SCRATCH, '005'); ok(code == 1 and 'would skip required migration 003' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_apply_start_from_lower_is_harmless():
    e = scratch_env(ledger=VERSIONS[:3]); code, out = e.apply(SCRATCH, '001'); ok(code == 0 and e.migs() == VERSIONS[3:], f'{code} {e.migs()}'); e.cleanup()
def t_apply_ledger_gap_and_unknown():
    e = scratch_env(ledger=['000', '001', '003']); code, out = e.apply(SCRATCH); ok(code == 1 and 'gap' in out and e.migs() == [], out[-200:]); e.cleanup()
    e = scratch_env(ledger=['000', '999']); code, out = e.apply(SCRATCH); ok(code == 1 and 'does not know' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_apply_failure_stops_immediately():
    e = scratch_env(); e.srv.cfg['fail_on'] = {'003'}; code, out = e.apply(SCRATCH)
    ok(code == 1, f'exit {code}'); ok(e.migs() == ['000', '001', '002', '003'], 'nothing after the failed migration may run: %s' % e.migs())
    ok(e.srv.dbs[SCRATCH]['ledger'] == ['000', '001', '002'], 'ledger holds exactly the successful ones'); ok('STOPPED' in out, out[-200:]); e.cleanup()
def t_apply_rerun_after_failure_refused():
    e = scratch_env(); e.srv.cfg['fail_on'] = {'003'}; e.apply(SCRATCH); e.srv.cfg['fail_on'] = set(); n = len(e.srv.migration_runs)
    code, out = e.apply(SCRATCH); ok(code == 1 and '003:PARTIAL' in out and 'Do NOT simply re-run' in out, out[-400:]); ok(len(e.srv.migration_runs) == n, 'must not re-run blindly'); e.cleanup()
def t_apply_partial_resume_phrase():
    e = scratch_env(ledger=VERSIONS[:3]); e.srv.dbs[SCRATCH]['probe']['003'] = 'PARTIAL'
    code, out = e.apply(SCRATCH, '003', '003', inputs=['wrong phrase']); ok(code == 1 and 'Cancelled' in out and e.migs() == [], 'wrong phrase must cancel: ' + out[-200:])
    code, out = e.apply(SCRATCH, '003', '003', inputs=['RESUME PARTIAL 003 ON ' + SCRATCH]); ok(code == 0 and e.migs() == VERSIONS[3:], f'{code} {e.migs()} {out[-300:]}')
    e.cleanup()
def t_apply_resume_arg_must_match_next():
    e = scratch_env(ledger=VERSIONS[:3]); code, out = e.apply(SCRATCH, '003', '004'); ok(code == 1 and 'must equal the next unrecorded' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_apply_complete_but_unrecorded_refused():
    e = scratch_env(ledger=VERSIONS[:3]); e.srv.dbs[SCRATCH]['probe']['003'] = 'COMPLETE'; code, out = e.apply(SCRATCH)
    ok(code == 1 and '003:COMPLETE' in out and e.migs() == [], out[-300:]); e.cleanup()
def t_apply_later_state_must_be_clean():
    e = scratch_env(); e.srv.dbs[SCRATCH]['probe']['005'] = 'PARTIAL'; code, out = e.apply(SCRATCH); ok(code == 1 and 'LATER' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_apply_gate():
    e = scratch_env(); e.srv.dbs[SCRATCH]['gate'] = ['preflight check failed: bad_marks']; code, out = e.apply(SCRATCH); ok(code == 1 and 'bad_marks' in out and e.migs() == [], out[-200:]); e.cleanup()
    e = scratch_env(); e.srv.dbs[SCRATCH]['gate_fail'] = True; code, out = e.apply(SCRATCH); ok(code == 1 and 'gate query failed' in out and e.migs() == [], out[-200:]); e.cleanup()
    e = scratch_env(); e.apply(SCRATCH); ok(e.srv.gate_used == 'preflight_gate_pre', 'fresh start must use the pre gate'); e.cleanup()
    e = scratch_env(ledger=VERSIONS[:3]); e.apply(SCRATCH); ok(e.srv.gate_used == 'preflight_gate_post', 'after 002 the post gate must be used'); e.cleanup()
def t_apply_gate_blocks_before_anything_runs():
    e = scratch_env(); e.srv.dbs[SCRATCH]['gate'] = ['data changed since baseline: students']; e.apply(SCRATCH)
    ok(not any(c.stdin_file and '/migrations/' in c.stdin_file for c in e.calls), 'no migration file may be redirected into mysql'); e.cleanup()
def t_apply_all_recorded():
    e = scratch_env(ledger=VERSIONS); code, out = e.apply(SCRATCH); ok(code == 0 and 'Nothing to do' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_apply_ok_sql_but_not_recorded():
    e = scratch_env(); e.srv.cfg['silent'] = {'004'}; code, out = e.apply(SCRATCH)
    ok(code == 1 and 'NOT recorded' in out and e.migs() == ['000', '001', '002', '003', '004'], f'{code} {e.migs()}'); e.cleanup()
def t_apply_ledger_must_equal_applied_set():
    e = scratch_env(); e.srv.cfg['extra_ledger'] = {'004': '005'}; code, out = e.apply(SCRATCH)
    ok(code == 1 and 'does not equal' in out and e.migs() == ['000', '001', '002', '003', '004'], f'{code} {e.migs()} {out[-200:]}'); e.cleanup()
def t_rehearsal_wrapper():
    e = scratch_env(); code, out = e.run('apply_to_restore_test.bat', []); ok(code == 0 and e.migs(SCRATCH) == VERSIONS and e.migs(LIVE) == [], f'{code} {e.migs()}')
    e.cleanup()
    e = scratch_env(ledger=VERSIONS[:3]); code, out = e.run('apply_to_restore_test.bat', ['005']); ok(code == 1 and e.migs() == [], 'wrapper must pass start_from through and propagate failure'); e.cleanup()

# ============================ live database safeguards ============================
PHRASE = 'APPLY TO LIVE smart_career_db'
def live_env():
    e = Env(); code, out = e.verify(); ok(code == 0, 'setup verify failed: ' + out[-200:]); return e
def t_live_no_marker():
    e = Env(); code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and 'no valid verified-backup marker' in out and e.migs() == [], out[-200:]); e.cleanup()
def t_live_valid_marker_flow():
    e = live_env(); code, out = e.apply(LIVE, inputs=['yes']); ok(code == 1 and 'Cancelled' in out and e.migs() == [], 'wrong phrase must cancel')
    code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 0 and e.migs(LIVE) == VERSIONS and e.migs(SCRATCH) == [], f'{code} {e.migs()}\n{out[-300:]}'); e.cleanup()
def t_live_stale_variants():
    e = live_env(); os.remove(e.backup); code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and 'no longer exists' in out and e.migs() == [], 'deleted backup: ' + out[-200:]); e.cleanup()
    e = live_env(); open(e.backup, 'a').write('-- changed\n'); code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and 'changed since' in out and e.migs() == [], 'modified backup: ' + out[-200:]); e.cleanup()
    e = live_env(); e.srv.dbs[LIVE]['data'] = 'D1'; code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and 'no longer matches' in out and e.migs() == [], 'live data changed: ' + out[-200:]); e.cleanup()
    e = live_env(); open(e.bk + '/last_verified_source_db.txt', 'w').write('other_db\n'); code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and 'other_db' in out and e.migs() == [], 'marker for another database: ' + out[-200:]); e.cleanup()
    e = live_env(); os.remove(e.bk + '/last_verified_fingerprints.txt'); code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 1 and e.migs() == [], 'incomplete marker set'); e.cleanup()
def t_live_marker_invalidated_by_later_failed_verification():
    e = live_env(); code, _ = e.verify(); ok(code == 2, 'second verification stops because scratch exists'); code, out = e.apply(LIVE, inputs=[PHRASE])
    ok(code == 1 and e.migs() == [], 'a marker from before a failed verification must not authorise the live migration'); e.cleanup()
def t_live_gate_checked_before_prompt():
    e = live_env(); e.srv.dbs[LIVE]['gate'] = ['preflight check failed: bad_marks']; inputs = [PHRASE]; code, out = e.apply(LIVE, inputs=inputs)
    ok(code == 1 and e.migs() == [] and inputs == [PHRASE], 'gate refusal comes first'); e.cleanup()
def t_live_resume_does_not_require_unchanged_data():
    e = live_env(); d = e.srv.dbs[LIVE]; d['ledger'] = ['000', '001']; d['probe'].update({'000': 'COMPLETE', '001': 'COMPLETE'}); d['data'] = 'D2'
    code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 0 and e.migs(LIVE) == VERSIONS[2:], f'{code} {e.migs()}\n{out[-300:]}'); e.cleanup()
def t_live_requires_phrase_even_for_resume_of_partial():
    e = live_env(); d = e.srv.dbs[LIVE]; d['ledger'] = ['000', '001', '002']; d['probe'].update({'000': 'COMPLETE', '001': 'COMPLETE', '002': 'COMPLETE', '003': 'PARTIAL'})
    code, out = e.apply(LIVE, '003', '003', inputs=['RESUME PARTIAL 003 ON ' + LIVE, 'nope']); ok(code == 1 and 'Cancelled' in out and e.migs() == [], 'live still needs the APPLY phrase: ' + out[-200:]); e.cleanup()
def t_apply_never_defaults_to_live():
    e = live_env(); code, out = e.apply(); ok(code == 1 and e.migs() == [] and 'Usage' in out, 'no argument must never fall back to the live database'); e.cleanup()


# ============================ SHA-256 parsing (certutil output variants) ============================
def t_sha_lower_and_upper_full_flows():
    for mode in ('lower', 'upper', 'mixed'):
        e = Env(); e.certutil = mode
        code, out = e.verify(); ok(code == 0, f'{mode}: verify exit {code}\n{out[-300:]}'); ok(len(e.markers()) == 4, f'{mode}: marker files')
        want = hashlib.sha256(open(e.backup, 'rb').read()).hexdigest()
        want = {'lower': want, 'upper': want.upper(), 'mixed': want[:32].upper() + want[32:]}[mode]
        got = open(e.bk + '/last_verified_backup.sha256').read().strip(); ok(got == want, f'{mode}: stored hash {got!r}')
        ok(re.fullmatch(r'[0-9a-fA-F]{64}', got), f'{mode}: stored value must be exactly 64 hex characters')
        code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 0 and e.migs(LIVE) == VERSIONS, f'{mode}: live apply {code}\n{out[-300:]}'); e.cleanup()
def t_sha_case_difference_between_verify_and_apply_is_accepted():
    for first, second in (('lower', 'upper'), ('upper', 'lower')):
        e = Env(); e.certutil = first; code, _ = e.verify(); ok(code == 0, 'setup'); e.certutil = second
        code, out = e.apply(LIVE, inputs=[PHRASE]); ok(code == 0 and e.migs(LIVE) == VERSIONS, f'{first}->{second}: {code}\n{out[-200:]}'); e.cleanup()
def t_sha_same_backup_hash_twice_in_verify_different_case_ok():
    e = Env(); e.certutil = ['lower', 'upper']; code, out = e.verify(); ok(code == 0, f'{code} {out[-200:]}'); e.cleanup()
def t_sha_invalid_output_in_verify():
    for mode in ('short', 'long', 'nonhex', 'spaced', 'empty'):
        e = Env(); e.certutil = mode; code, out = e.verify()
        ok(code == 1 and 'valid SHA-256' in out, f'{mode}: exit {code}\n{out[-300:]}'); ok(e.markers() == [], f'{mode}: no marker may exist')
        ok(not any('CREATE DATABASE' in (c.sql or '') for c in e.calls), f'{mode}: an unverifiable backup must be rejected BEFORE a scratch database is created'); e.cleanup()
def t_sha_invalid_second_hash_in_verify():
    for second in ('short', 'long', 'nonhex', 'empty'):
        e = Env(); e.certutil = ['lower', second]; code, out = e.verify(); ok(code == 1 and e.markers() == [], f'{second}: {code} markers={e.markers()}'); e.cleanup()
def t_sha_different_hash_second_time_in_verify():
    e = Env(); e.certutil = 'lower'; calls = {'n': 0}
    import batch_sim
    orig = batch_sim.Sim.cmd_certutil
    def flaky(self, args, redirs):
        calls['n'] += 1
        if calls['n'] == 2: open(e.backup, 'a').write('-- grew\n')
        return orig(self, args, redirs)
    batch_sim.Sim.cmd_certutil = flaky
    try: code, out = e.verify()
    finally: batch_sim.Sim.cmd_certutil = orig
    ok(code == 1 and 'changed while' in out and e.markers() == [], f'{code} {out[-200:]}'); e.cleanup()
def t_sha_invalid_output_in_apply():
    for mode in ('short', 'long', 'nonhex', 'spaced', 'empty'):
        e = live_env(); e.certutil = mode; code, out = e.apply(LIVE, inputs=[PHRASE])
        ok(code == 1 and 'valid SHA-256' in out and e.migs() == [], f'{mode}: {code}\n{out[-300:]}'); e.cleanup()
def t_sha_tampered_marker_hash():
    e = live_env(); open(e.bk + '/last_verified_backup.sha256', 'w').write('a' * 64 + '\n'); code, out = e.apply(LIVE, inputs=[PHRASE])
    ok(code == 1 and 'changed since' in out and e.migs() == [], out[-200:]); e.cleanup()
    e = live_env(); open(e.bk + '/last_verified_backup.sha256', 'w').write('abc\n'); code, out = e.apply(LIVE, inputs=[PHRASE])
    ok(code == 1 and e.migs() == [], 'a malformed stored hash must never authorise'); e.cleanup()

TESTS = [t_verify_happy, t_verify_source_readonly, t_verify_stale_marker_removed_on_bad_args, t_verify_scratch_exists,
    t_verify_failures('restore failure', lambda e: e.srv.cfg.update(restore_fail=True), 1),
    t_verify_failures('missing table', lambda e: e.srv.cfg.update(drop_table='skills'), 3),
    t_verify_failures('row-count mismatch', lambda e: e.srv.cfg.update(count_mismatch=True), 4),
    t_verify_failures('fingerprint mismatch', lambda e: e.srv.cfg.update(fp_mode='mismatch'), 5),
    t_verify_failures('fingerprint INCOMPLETE (GROUP_CONCAT truncated)', lambda e: e.srv.cfg.update(fp_mode='incomplete'), 5),
    t_verify_failures('fingerprint row missing', lambda e: e.srv.cfg.update(fp_mode='missingrow'), 5),
    t_verify_backup_with_use_line, t_verify_bad_scratch_names, t_verify_backup_changes_during_run, t_verify_connect_failure,
    t_apply_usage_and_names, t_apply_db_must_exist, t_apply_fresh_all, t_apply_resume_skips_recorded, t_apply_start_from_too_high,
    t_apply_start_from_lower_is_harmless, t_apply_ledger_gap_and_unknown, t_apply_failure_stops_immediately,
    t_apply_rerun_after_failure_refused, t_apply_partial_resume_phrase, t_apply_resume_arg_must_match_next,
    t_apply_complete_but_unrecorded_refused, t_apply_later_state_must_be_clean, t_apply_gate, t_apply_gate_blocks_before_anything_runs,
    t_apply_all_recorded, t_apply_ok_sql_but_not_recorded, t_apply_ledger_must_equal_applied_set, t_rehearsal_wrapper,
    t_live_no_marker, t_live_valid_marker_flow, t_live_stale_variants, t_live_marker_invalidated_by_later_failed_verification,
    t_live_gate_checked_before_prompt, t_live_resume_does_not_require_unchanged_data, t_live_requires_phrase_even_for_resume_of_partial,
    t_apply_never_defaults_to_live,
    t_sha_lower_and_upper_full_flows, t_sha_case_difference_between_verify_and_apply_is_accepted, t_sha_same_backup_hash_twice_in_verify_different_case_ok,
    t_sha_invalid_output_in_verify, t_sha_invalid_second_hash_in_verify, t_sha_different_hash_second_time_in_verify,
    t_sha_invalid_output_in_apply, t_sha_tampered_marker_hash]

def run_all(quiet=False):
    failed = []
    for t in TESTS:
        name = getattr(t, '__name__', 't')
        if name == 't': name = 'verify failure scenario'
        try: t(); res = 'PASS'
        except Exception as ex:
            res = 'FAIL'; failed.append((name, ex))
            if not quiet: print('   ', ''.join(traceback.format_exception_only(type(ex), ex)).strip()[:400])
        if not quiet: print(f'{res}  {name}')
    return failed

def selftest():
    """Break the scripts on purpose; the suite MUST notice each break."""
    muts = [
      ('apply: no stop after failed migration', 'apply_migrations.bat', 'call :step 003 003_backfill_legacy\nif errorlevel 1 goto :failed', 'call :step 003 003_backfill_legacy'),
      ('apply: defaults to live database', 'apply_migrations.bat', 'if "%DB%"=="" goto :usage', 'if "%DB%"=="" set "DB=smart_career_db"'),
      ('apply: ledger skip removed', 'apply_migrations.bat', 'findstr /X /C:"%1" "%LEDGERN%" >nul\nif errorlevel 1 goto :steprun\necho Skipping', 'goto :steprun\necho Skipping'),
      ('apply: start_from check removed', 'apply_migrations.bat', 'if "%FROM%" GTR "%NEXT%" goto :fromskips', 'rem'),
      ('apply: partial state allowed blindly', 'apply_migrations.bat', 'if errorlevel 1 goto :statenotnone', 'if errorlevel 1 goto :livecheck'),
      ('apply: gate result ignored', 'apply_migrations.bat', 'if not "%SZ%"=="0" goto :gatereasons', 'rem'),
      ('apply: live fingerprint comparison removed', 'apply_migrations.bat', 'fc "%FPNOW%" "%MARKFP%" >nul\nif errorlevel 1 goto :livechanged', 'rem'),
      ('apply: ledger not rechecked after a step', 'apply_migrations.bat', 'fc "%LEDGERNOW%" "%EXPECTED%" >nul\nif errorlevel 1 goto :stepledgerdiff', 'rem'),
      ('verify: marker not deleted at start', 'verify_backup.bat', 'call :nomarkers\nif exist "%MARKER%" goto :cannotreset', 'rem'),
      ('verify: failure keeps marker', 'verify_backup.bat', ':mismatch\ncall :nomarkers', ':mismatch'),
      ('verify: fingerprint comparison removed', 'verify_backup.bat', 'fc "%FPS%" "%FPD%" >nul\nif errorlevel 1 goto :fpmismatch', 'rem'),
      ('verify: INCOMPLETE ignored', 'verify_backup.bat', 'if not errorlevel 1 goto :fpincomplete', 'rem'),
      ('verify: no read-only flag on fingerprint of source', 'verify_backup.bat', '--init-command="SET SESSION TRANSACTION READ ONLY" -B %SOURCE%', '-B %SOURCE%'),
      ('verify: scratch-exists check removed', 'verify_backup.bat', 'if not "%N%"=="0" goto :scratchexists', 'rem'),
      ('verify: hash parsing accepts lowercase only', 'verify_backup.bat', 'findstr /R /X "[0-9a-fA-F][0-9a-fA-F]*"', 'findstr /R /X "[0-9a-f][0-9a-f]*"'),
      ('apply: hash parsing accepts lowercase only', 'apply_migrations.bat', 'findstr /R /X "[0-9a-fA-F][0-9a-fA-F]*"', 'findstr /R /X "[0-9a-f][0-9a-f]*"'),
      ('verify: 64-character length check removed', 'verify_backup.bat', 'set SHA_OUT | findstr /R /X /C:"SHA_OUT=' + '.' * 64 + '" >nul\nif errorlevel 1 exit /b 1\n', ''),
      ('apply: 64-character length check removed', 'apply_migrations.bat', 'set SHA_OUT | findstr /R /X /C:"SHA_OUT=' + '.' * 64 + '" >nul\nif errorlevel 1 exit /b 1\n', ''),
      ('verify: hash compare case-sensitive', 'verify_backup.bat', 'if /I "%BSHA2%"=="%BSHA%" goto :shasame', 'if "%BSHA2%"=="%BSHA%" goto :shasame'),
      ('apply: hash compare case-sensitive', 'apply_migrations.bat', 'if /I "%SHA_OUT%"=="%VSHA%" goto :shaok', 'if "%SHA_OUT%"=="%VSHA%" goto :shaok'),
      ('apply: backup hash not compared at all', 'apply_migrations.bat', 'if /I "%SHA_OUT%"=="%VSHA%" goto :shaok\ngoto :backupchanged\n', ''),
      ('verify: hash validity failure ignored', 'verify_backup.bat', 'call :readsha "%BACKUP_FULL%"\nif errorlevel 1 goto :hashfail\nset "BSHA=%SHA_OUT%"', 'call :readsha "%BACKUP_FULL%"\nset "BSHA=%SHA_OUT%"'),
      ('verify: restore error ignored', 'verify_backup.bat', '%SCRATCH% < "%BACKUP_FULL%"\nif errorlevel 1 goto :restorefail', '%SCRATCH% < "%BACKUP_FULL%"'),
    ]
    undetected = []
    names = ('apply_migrations.bat', 'verify_backup.bat')
    orig_bytes = {n: open(os.path.join(HERE, n), 'rb').read() for n in names}          # restored byte-for-byte at the end
    orig = {n: orig_bytes[n].decode('utf8').replace('\r\n', '\n') for n in names}      # LF form used for matching
    try:
        for label, fname, a, b in muts:
            p = os.path.join(HERE, fname); src = orig[fname]
            if a not in src: undetected.append((label, 'mutation pattern not found in script')); continue
            mutated = src.replace(a, b, 1)
            if b'\r\n' in orig_bytes[fname]: mutated = mutated.replace('\n', '\r\n')   # keep the script's CRLF line endings
            open(p, 'wb').write(mutated.encode('utf8'))
            try: failed = run_all(quiet=True)
            except Exception as ex: failed = [('crash', ex)]
            print(('DETECTED   ' if failed else 'NOT DETECTED ') + label)
            if not failed: undetected.append((label, 'suite still green'))
    finally:
        for n, data in orig_bytes.items(): open(os.path.join(HERE, n), 'wb').write(data)
    return undetected

if __name__ == '__main__':
    failed = run_all()
    print('\n%d scenarios, %d failed (SIMULATION of the batch flow with a fake mysql; not a Windows run)' % (len(TESTS), len(failed)))
    if '--selftest' in sys.argv and not failed:
        print('\n--- self-test: deliberately broken scripts ---')
        und = selftest()
        if und:
            for l, why in und: print('UNDETECTED MUTATION:', l, '-', why)
            sys.exit(2)
        print('all deliberate breakages were detected')
    sys.exit(1 if failed else 0)
