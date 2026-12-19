#!/usr/bin/env python3
"""Static (offline) checker for the Phase 1 migrations. NOT a database test.
Checks: statement/quote/paren balance, MySQL8-only or MariaDB>=10.5-only syntax, migration bookkeeping, rollback
presence, FK target existence and column-type equality, fingerprint/trigger/gate/probe consistency, batch-script style
rules, the batch-flow simulation and the SQLite logic tests.

THE ORIGINAL DUMP (smart_career_db.sql) IS NOT PART OF THIS PACKAGE (it holds your data). Checks that need it are
reported as SKIPPED when it is absent, and a run without it is labelled LIMITED, never FULL.

Usage examples (run from anywhere):
    python tools/static_check.py --dump C:\\path\\to\\working_copy\\smart_career_db.sql --full      FULL validation
    python tools/static_check.py --dump /path/to/smart_career_db.sql --full
    python tools/static_check.py                                         limited if the dump is not next to database/
    set SC_DUMP=C:\\path\\to\\smart_career_db.sql   (environment variable, used when --dump is not given)
Exit codes: 0 passed (FULL, or LIMITED when --full was not requested) | 1 a check failed |
            3 --full was requested but the dump is missing/unreadable/not the expected 14-table dump (nothing is claimed)."""
import re, sys, glob, os, argparse
HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
_ap = argparse.ArgumentParser(description='Static checker for the Phase 1 database package (not a database test).',
                              epilog='Example: python tools/static_check.py --dump /path/to/smart_career_db.sql --full')
_ap.add_argument('--dump', metavar='PATH', help='path to the ORIGINAL smart_career_db.sql (default: ../../smart_career_db.sql next to database/, or env SC_DUMP)')
_ap.add_argument('--full', action='store_true', help='require the dump: exit 3 instead of running a limited validation when it is missing')
ARGS = _ap.parse_args()
DUMP = ARGS.dump or os.environ.get('SC_DUMP') or os.path.join(os.path.dirname(ROOT), 'smart_career_db.sql')
FULL = ARGS.full
dump_ok = os.path.isfile(DUMP)
TABLES14 = ['admin_tokens', 'admins', 'assessment_attempts', 'assessment_results', 'assessments', 'attempt_questions',
            'career_roles', 'learning_resources', 'questions', 'skills', 'student_answers', 'student_careers', 'student_tokens', 'students']
SKIPPED = []   # (check group, why) - printed exactly in the final banner
errors, warns = [], []
def err(m): errors.append(m)
DUMP_DEPENDENT = [
    'Foreign keys that touch an ORIGINAL table: target existence and column-type equality (needs the original column types)',
    'Fingerprint view coverage: every column of all 14 original tables is fingerprinted (needs the original column lists)',
    'Embedded fingerprint view and tools/verify_restore_fingerprints.sql equal the generator output (the generator reads the dump)',
    'The 14 original table names used by the restore-verification SQL equal the tables in the dump']
if FULL and not dump_ok:
    print('FULL VALIDATION REQUESTED BUT THE ORIGINAL DUMP WAS NOT FOUND: %s' % DUMP)
    print('Nothing was validated and no result is claimed. These checks need the dump:')
    for d in DUMP_DEPENDENT: print('  - ' + d)
    print('Re-run with:  python tools/static_check.py --dump PATH_TO/smart_career_db.sql --full')
    sys.exit(3)

BANNED = [  # (regex, reason)
 (r'utf8mb4_0900', 'MySQL 8 collation'), (r'GENERATED\s+ALWAYS|\bPERSISTENT\b|\bSTORED\b', 'generated column (deliberately not used)'),
 (r'RENAME\s+COLUMN', 'MariaDB >= 10.5'), (r'\bRETURNING\b', 'MariaDB >= 10.5'), (r'JSON_TABLE', 'MariaDB >= 10.6 / MySQL 8'),
 (r'SKIP\s+LOCKED', 'MariaDB >= 10.6'), (r'\bNOWAIT\b', 'avoid; version-sensitive'), (r'\bINVISIBLE\b', 'MySQL 8 / MariaDB 10.3 semantics differ'),
 (r'->>?', 'MySQL JSON operator'), (r'\bANY_VALUE\b', 'MySQL only'), (r'\bLATERAL\b', 'MySQL 8 only'),
 (r'ENFORCED', 'MySQL 8 CHECK syntax'), (r'SET\s+PERSIST', 'MySQL 8 only'), (r'CREATE\s+ROLE', 'avoid in migrations'),
 (r'\bDROP\s+DATABASE\b|\bTRUNCATE\b', 'destructive'), (r'\bDROP\s+TABLE\s+(?!IF\s+EXISTS\s+(question_set_items|question_sets|admin_audit_log|student_role_attempt_counter|career_selection_history|question_versions|question_items|mini_test_attempt_answers|mini_test_attempts|mini_test_questions|mini_tests|external_links|recommended_books|youtube_resources|topic_progress|learning_notes|learning_topics|learning_modules|schema_migrations|migration_baseline)\b)', 'DROP TABLE of a non-new table'),
 (r'\bDELETE\s+FROM\s+(students|admins|questions|assessments|assessment_attempts|attempt_questions|student_answers|career_roles|skills|student_tokens|admin_tokens|student_careers|assessment_results|learning_resources)\b', 'DELETE on original table'),
 (r'\bDEFAULT\s*\(', 'expression default (not portable)'),
]
def split_statements(text):
    out, delim, buf, i = [], ';', '', 0
    lines = text.split('\n'); stmts = []
    cur = ''
    for line in lines:
        s = line.strip()
        if s.upper().startswith('DELIMITER '): delim = s.split()[1]; continue
        if s.startswith('--') and not cur.strip(): continue
        cur += line + '\n'
        # statement ends when the trimmed text ends with the delimiter (outside quotes)
        t = cur.rstrip()
        if t.endswith(delim):
            body = t[:-len(delim)].strip()
            # procedure bodies with ';' inside use '//' so ';' lines never end a statement there
            stmts.append(body); cur = ''
    if cur.strip() and not all(l.strip().startswith('--') or not l.strip() for l in cur.split('\n')):
        stmts.append(cur.strip())
    return stmts

def strip_comments(sql):
    return re.sub(r'(?m)--[^\n]*$', '', sql)

def balanced(stmt, fname):
    s = strip_comments(stmt); q = None; depth = 0; i = 0
    while i < len(s):
        c = s[i]
        if q:
            if c == '\\': i += 2; continue
            if c == q:
                if i + 1 < len(s) and s[i+1] == q: i += 2; continue
                q = None
        else:
            if c in "'\"`": q = c
            elif c == '(': depth += 1
            elif c == ')': depth -= 1
            if depth < 0: err(f'{fname}: unbalanced ")" in: {stmt[:70]!r}'); return
        i += 1
    if q or depth: err(f'{fname}: unbalanced quote/paren in: {stmt[:70]!r}')

def norm_type(t):
    t = t.lower().strip(); t = re.sub(r'\((\d+)\)', '', t) if t.startswith(('int','bigint','tinyint','smallint')) else t
    return re.sub(r'\s+', ' ', t)

# ---------- model of the schema (dump + migrations) ----------
model = {}
def parse_create_tables(sql, src):
    for m in re.finditer(r'CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\((.*?)\n\)([^;]*);', sql, re.S):
        tbl, body = m.group(1), m.group(2); cols = {}
        for line in re.split(r',\n', body):
            l = line.strip()
            cm = re.match(r'`?(\w+)`?\s+([A-Za-z]+(?:\([^)]*\))?(?:\s+unsigned)?)', l)
            if cm and cm.group(1).upper() not in ('PRIMARY','UNIQUE','KEY','CONSTRAINT','INDEX','CHECK','FOREIGN','FULLTEXT'):
                cols[cm.group(1)] = norm_type(cm.group(2))
        model[tbl] = cols
dump = open(DUMP, encoding='utf8').read() if dump_ok else ''
parse_create_tables(dump, 'dump')
if dump_ok and sorted(re.findall(r'CREATE TABLE `(\w+)`', dump)) != sorted(TABLES14):
    print('The file %s is not the expected 14-table original dump (found: %s)' % (DUMP, sorted(re.findall(r'CREATE TABLE `(\w+)`', dump))))
    sys.exit(3 if FULL else 1)

files = sorted(glob.glob(os.path.join(ROOT, 'migrations', '*.sql')))
versions = []
fk_defs = []   # (file, table, name, cols, reftable, refcols)
for f in files:
    name = os.path.basename(f); text = open(f, encoding='utf8').read()
    ver = name[:3]; versions.append(ver)
    stmts = split_statements(text)
    for st in stmts: balanced(st, name)
    clean = strip_comments(text)
    for rx, why in BANNED:
        if re.search(rx, clean, re.I): err(f'{name}: banned construct ({why}) matches /{rx[:40]}/')
    if ver != '000':
        if f"sc_begin_migration('{ver}')" not in text: err(f'{name}: missing sc_begin_migration')
        if not re.search(r"INSERT INTO schema_migrations .*?VALUES \('%s'" % ver, text, re.S): err(f'{name}: missing schema_migrations record')
        prev = f'{int(ver)-1:03d}'
        if f"sc_require_migration('{prev}')" not in text: err(f'{name}: missing sc_require_migration({prev})')
    if not os.path.exists(os.path.join(ROOT, 'rollback', f'{ver}_rollback.sql')): err(f'{name}: no rollback file')
    parse_create_tables(clean, name)
    for m in re.finditer(r'CONSTRAINT\s+(\w+)\s+FOREIGN KEY\s*\(([^)]*)\)\s*REFERENCES\s+`?(\w+)`?\s*\(([^)]*)\)', clean):
        # table = last CREATE TABLE before this match
        pre = clean[:m.start()]; t = re.findall(r'CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)', pre)[-1]
        fk_defs.append((name, t, m.group(1), [c.strip(' `') for c in m.group(2).split(',')], m.group(3), [c.strip(' `') for c in m.group(4).split(',')]))
    for m in re.finditer(r"CALL sc_add_fk\('(\w+)',\s*'(\w+)',\s*'FOREIGN KEY \(([^)]*)\) REFERENCES (\w+) \(([^)]*)\)", clean):
        fk_defs.append((name, m.group(1), m.group(2), [c.strip() for c in m.group(3).split(',')], m.group(4), [c.strip() for c in m.group(5).split(',')]))
    # ADD COLUMN IF NOT EXISTS -> extend model
    for m in re.finditer(r'ALTER TABLE (\w+)(.*?);', clean, re.S):
        tbl = m.group(1)
        for c in re.finditer(r'(?:ADD|MODIFY) COLUMN(?: IF NOT EXISTS)? (\w+)\s+([A-Za-z]+(?:\([^)]*\))?)', m.group(2)):
            if tbl in model: model[tbl][c.group(1)] = norm_type(c.group(2))

if versions != [f'{i:03d}' for i in range(len(versions))]: err(f'migration numbering has gaps: {versions}')

# ---------- FK validation ----------
n_ok = 0; fk_skipped = []
for (f, t, n, cols, rt, rcols) in fk_defs:
    if not dump_ok and (t in TABLES14 or rt in TABLES14): fk_skipped.append(n); continue
    if t not in model: err(f'{f}: FK {n}: table {t} unknown'); continue
    if rt not in model: err(f'{f}: FK {n}: referenced table {rt} unknown'); continue
    if len(cols) != len(rcols): err(f'{f}: FK {n}: column count mismatch'); continue
    for c, rc in zip(cols, rcols):
        if c not in model[t]: err(f'{f}: FK {n}: {t}.{c} unknown'); continue
        if rc not in model[rt]: err(f'{f}: FK {n}: {rt}.{rc} unknown'); continue
        a, b = model[t][c], model[rt][rc]
        if a != b: err(f'{f}: FK {n}: type mismatch {t}.{c}={a} vs {rt}.{rc}={b}')
    n_ok += 1
# every CREATE TABLE in migrations must be InnoDB utf8mb4 general_ci
for f in files:
    for m in re.finditer(r'CREATE TABLE IF NOT EXISTS (\w+)\s*\(.*?\n\)\s*([^;]*);', open(f, encoding='utf8').read(), re.S):
        opts = m.group(2)
        if 'InnoDB' not in opts or 'utf8mb4' not in opts or 'utf8mb4_general_ci' not in opts: err(f'{os.path.basename(f)}: table {m.group(1)} options {opts!r}')
# rollbacks: syntax balance and banned
for f in sorted(glob.glob(os.path.join(ROOT, 'rollback', '*.sql'))):
    t = open(f, encoding='utf8').read()
    for st in split_statements(t): balanced(st, os.path.basename(f))
for f in sorted(glob.glob(os.path.join(ROOT, 'validation', '*.sql'))):
    t = open(f, encoding='utf8').read()
    for st in split_statements(t): balanced(st, os.path.basename(f))
    for rx, why in BANNED[:12]:
        if re.search(rx, strip_comments(t), re.I): err(f'{os.path.basename(f)}: banned construct ({why})')


# ---------- round-2 policy checks ----------
import subprocess
gen = subprocess.run([sys.executable, os.path.join(HERE, 'generate_fingerprint_view.py'), '--dump', DUMP], capture_output=True, text=True).stdout.strip() if dump_ok else ''
pre = open(os.path.join(ROOT, 'validation', 'pre_migration_checks.sql'), encoding='utf8').read()
bm = re.search(r'-- BEGIN GENERATED FINGERPRINT VIEW[^\n]*\n(.*?)\n-- END GENERATED FINGERPRINT VIEW', pre, re.S)
orig = {}
for m in re.finditer(r"CREATE TABLE `(\w+)` \((.*?)\n\)", dump, re.S):
    orig[m.group(1)] = [re.match(r"\s*`(\w+)`", l).group(1) for l in m.group(2).split('\n') if re.match(r"\s*`(\w+)`", l)]
if not dump_ok: SKIPPED.append((DUMP_DEPENDENT[1], 'dump not found: ' + DUMP)); SKIPPED.append((DUMP_DEPENDENT[2] + ' [embedded view part]', 'dump not found'))
elif not bm or bm.group(1).strip() != gen: err('pre_migration_checks.sql: embedded fingerprint view differs from generate_fingerprint_view.py output')
else:
    # every column of every original table (except attempts.status) must be fingerprinted; all 14 tables
    orig = {}
    for m in re.finditer(r"CREATE TABLE `(\w+)` \((.*?)\n\)", dump, re.S):
        orig[m.group(1)] = [re.match(r"\s*`(\w+)`", l).group(1) for l in m.group(2).split('\n') if re.match(r"\s*`(\w+)`", l)]
    if len(orig) != 14: err(f'dump has {len(orig)} original tables, expected 14')
    for t, cols in orig.items():
        blk = re.search(r"SELECT '%s' AS table_name.*?FROM `%s`" % (t, t), gen, re.S)
        if not blk: err(f'fingerprint view: table {t} missing'); continue
        for c in cols:
            present = f"CAST(`{c}` AS CHAR)" in blk.group(0)
            if (t, c) == ('assessment_attempts', 'status'):
                if present: err('fingerprint must exclude assessment_attempts.status')
            elif not present: err(f'fingerprint view: {t}.{c} not fingerprinted')
    print(f'fingerprint view covers all columns of {len(orig)} original tables (status of attempts compared separately)')
for f in glob.glob(os.path.join(ROOT, 'validation', '*.sql')):
    t = strip_comments(open(f, encoding='utf8').read())
    if re.search(r'CRC32|v_migration_checksums|migration_baseline\b(?!_)', t): err(f'{os.path.basename(f)}: legacy CRC32/old baseline reference')
# triggers: every trigger in migrations is dropped by its rollback and counted in post_migration_checks
post = open(os.path.join(ROOT, 'validation', 'post_migration_checks.sql'), encoding='utf8').read()
all_trg = []
for f in sorted(glob.glob(os.path.join(ROOT, 'migrations', '*.sql'))):
    v = os.path.basename(f)[:3]; names = re.findall(r'CREATE TRIGGER (\w+)', open(f, encoding='utf8').read()); all_trg += names
    rb = open(os.path.join(ROOT, 'rollback', f'{v}_rollback.sql'), encoding='utf8').read()
    for n in names:
        if f'DROP TRIGGER IF EXISTS {n}' not in rb: err(f'rollback {v}: trigger {n} is not dropped')
for n in all_trg:
    if f"'{n}'" not in post: err(f'post_migration_checks.sql: trigger {n} not in the trigger check')
mm = re.search(r"SELECT 'triggers installed[^']*', '(\d+)'", post)
if not mm or int(mm.group(1)) != len(all_trg): err(f'post_migration_checks.sql: trigger count {mm.group(1) if mm else None} != {len(all_trg)} defined')
else: print(f'triggers: {len(all_trg)} defined, all dropped by rollbacks and counted in post-check')
# batch scripts: safety policy (static text checks only; the scripts were NOT executed)
def bat(n): return open(os.path.join(HERE, n), encoding='utf8').read()
vb, am = bat('verify_backup.bat'), bat('apply_migrations.bat')
if re.search(r'DROP\s+DATABASE|IF\s+NOT\s+EXISTS\s+%SCRATCH%', vb, re.I): err('verify_backup.bat must never drop a database')
if 'CREATE DATABASE %SCRATCH%' not in vb or 'scratchexists' not in vb: err('verify_backup.bat: scratch-exists stop missing')
orig_names = set(TABLES14)
if dump_ok and set(orig.keys()) != orig_names: err('the 14 original table names known to the checker differ from the dump')
if not dump_ok: SKIPPED.append((DUMP_DEPENDENT[3], 'dump not found; the checker compared against its built-in list of the 14 original table names instead'))
for n in ('verify_restore_tables.sql', 'verify_restore_counts.sql'):
    t = open(os.path.join(HERE, n), encoding='utf8').read()
    listed = set(re.findall(r"(?:SELECT|UNION ALL SELECT) '(\w+)'(?: AS table_name)?", t)) - {'MATCH', 'MISMATCH'}
    if listed != orig_names: err(f'{n}: table list {sorted(listed ^ orig_names)} differs from the 14 original tables')
    if re.search(r'\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE)\b', strip_comments(t), re.I): err(f'{n}: must be read-only')
if re.search(r'set\s+"DB=smart_career_db"', am, re.I): err('apply_migrations.bat must not default the target to the live database')
if 'APPLY TO LIVE smart_career_db' not in am or 'last_verified_backup.txt' not in am or 'preflight_gate_' not in am: err('apply_migrations.bat: live safeguards missing')
if 'set "DB=%~1"' not in am or 'goto :usage' not in am: err('apply_migrations.bat: explicit target argument missing')
if not os.path.exists(os.path.join(HERE, 'apply_to_restore_test.bat')): err('apply_to_restore_test.bat missing')
for n in ('verify_backup.bat', 'apply_migrations.bat', 'apply_to_restore_test.bat', 'backup_db.bat'):
    for i, line in enumerate(bat(n).split('\n'), 1):
        if line.strip().lower().startswith('rem'): continue
        if line.count('"') % 2 and '%VB:"=%' not in line: err(f'{n}:{i}: odd number of double quotes')
print('batch scripts: static policy checks done (scripts not executed)')


# ---------- round-3 checks: no client-only SOURCE; redirection only; restore fingerprints ----------
def non_rem(txt): return '\n'.join(l for l in txt.split('\n') if not l.strip().lower().startswith('rem'))
for n in ('verify_backup.bat', 'apply_migrations.bat', 'apply_to_restore_test.bat', 'backup_db.bat'):
    t = non_rem(bat(n)).replace('%SOURCE%', '').replace('"SOURCE=', '"')
    if re.search(r'SOURCE\s+[^=%\s]+\.sql|-e\s+"[^"]*\bSOURCE\s', t): err(f'{n}: uses the mysql client command SOURCE (use input redirection instead)')
for f in glob.glob(os.path.join(ROOT, '**', '*.sql'), recursive=True):
    for i, line in enumerate(open(f, encoding='utf8').read().split('\n'), 1):
        if re.match(r'\s*(SOURCE\s|\\\.\s)', line, re.I): err(f'{os.path.relpath(f, ROOT)}:{i}: client-only command {line.strip()[:20]!r}')
vbt = bat('verify_backup.bat')
for helper in ('verify_restore_tables.sql', 'verify_restore_counts.sql', 'verify_restore_fingerprints.sql'):
    if not re.search(r'(type|<)\s+"%~dp0' + re.escape(helper), vbt): err(f'verify_backup.bat does not feed {helper} by type/redirection')
if not re.search(r'mysql\.exe[^\n]*<\s*"%SQLTMP%"', vbt): err('verify_backup.bat: parameterised SQL must be redirected from the temp file')
for token in ('INCOMPLETE', 'exit /b 5'):
    if token not in vbt: err(f'verify_backup.bat: missing {token!r}')
if not re.search(r'fc "%FPS%" "%FPD%" >nul\s*\r?\n\s*if errorlevel 1 goto :fpmismatch', vbt): err('verify_backup.bat: the source-vs-restored fingerprint comparison (fc + error check) is missing')
if not re.search(r'findstr /C:"MISMATCH" "%TMPF%" >nul\s*\r?\n\s*if not errorlevel 1 goto :mismatch', vbt): err('verify_backup.bat: row-count MISMATCH check is missing')
if 'goto :scratchexists' not in vbt or 'exit /b 2' not in vbt: err('verify_backup.bat: scratch-exists stop is missing')
sel = subprocess.run([sys.executable, os.path.join(HERE, 'generate_fingerprint_view.py'), '--select', '--dump', DUMP], capture_output=True, text=True).stdout if dump_ok else ''
selfile = open(os.path.join(HERE, 'verify_restore_fingerprints.sql'), encoding='utf8').read()
if dump_ok and sel.strip() != selfile.strip(): err('verify_restore_fingerprints.sql differs from generate_fingerprint_view.py --select output')
if not dump_ok: SKIPPED.append((DUMP_DEPENDENT[2] + ' [restore SELECT part]', 'dump not found'))
code = strip_comments(selfile)
if re.search(r'\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE)\b', code, re.I): err('verify_restore_fingerprints.sql must be read-only')
for t, cols in orig.items():
    blk = re.search(r"SELECT '%s' AS table_name.*?FROM `%s`" % (t, t), selfile, re.S)
    if not blk: err(f'verify_restore_fingerprints.sql: {t} missing'); continue
    for c in cols:
        if f"CAST(`{c}` AS CHAR)" not in blk.group(0): err(f'verify_restore_fingerprints.sql: {t}.{c} not fingerprinted')
def _colsets(text, label):
    """column set per table; each block contains the row expression TWICE (hash list and length check): both copies must agree."""
    res = {}
    for t_ in TABLES14:
        m_ = re.search(r"SELECT '%s' AS table_name.*?FROM `%s`" % (t_, t_), text, re.S)
        if not m_: res[t_] = None; continue
        seq = re.findall(r"CAST\(`(\w+)` AS CHAR\)", m_.group(0)); h = len(seq) // 2
        if len(seq) % 2 or seq[:h] != seq[h:]: err(f'{label}: the two copies of the row expression for {t_} list different columns')
        res[t_] = set(seq)
    return res
_view_text = bm.group(1) if bm else ''
_vc, _sc = _colsets(_view_text, 'embedded fingerprint view'), _colsets(selfile, 'verify_restore_fingerprints.sql')
for t_ in TABLES14:
    if _vc[t_] is None: err(f'embedded fingerprint view: table {t_} missing')
    if _sc[t_] is None: err(f'verify_restore_fingerprints.sql: table {t_} missing')
    if _vc[t_] is not None and _sc[t_] is not None:
        want = _vc[t_] | ({'status'} if t_ == 'assessment_attempts' else set())
        if _sc[t_] != want: err(f'fingerprint column sets disagree for {t_}: view vs restore SELECT differ by {sorted(_sc[t_] ^ want)}')
if 'status' in (_vc.get('assessment_attempts') or set()): err('embedded fingerprint view must exclude assessment_attempts.status')
print('round-3: no SOURCE client command anywhere; helper SQL fed by redirection; the view and the restore SELECT fingerprint the same columns of all 14 tables (dump-independent consistency check)')


# ---------- round-4: batch style rules, ledger/gate/probe consistency, simulation suite ----------
def bat_lines(n):
    return [(i, l.rstrip('\r')) for i, l in enumerate(open(os.path.join(HERE, n), encoding='utf8').read().split('\n'), 1)]
def unquoted(l):
    out, q, i = '', False, 0
    while i < len(l):
        ch = l[i]
        if ch == '^' and not q and i + 1 < len(l): out += '\x01\x01'; i += 2; continue
        if ch == '"': q = not q; out += ' '; i += 1; continue
        out += ' ' if q else ch; i += 1
    return out
SAFE_ECHO_VARS = {'DB', 'SCRATCH', 'SOURCE', 'NEXT', 'FROM', 'RESUME', '1', '2'}
for n in ('verify_backup.bat', 'apply_migrations.bat', 'apply_to_restore_test.bat'):
    L = bat_lines(n); labels = {l.strip()[1:].split()[0].lower() for _, l in L if l.strip().startswith(':') and not l.strip().startswith('::')}
    code_lines = [(i, l.strip()) for i, l in L if l.strip() and not l.strip().lower().startswith('rem')]
    for i, l in L:
        if l.strip().lower().startswith('rem') and re.search(r'(?<!\^)[<>|&]', l.strip()[3:]): err(f'{n}:{i}: unescaped <, >, | or & in a REM comment')
    for k, (i, l) in enumerate(code_lines):
        u = unquoted(l)
        if '&' in u.replace('\x01', '').replace('2>&1', ''): err(f'{n}:{i}: command chaining with & is not allowed: {l[:60]}')
        if '||' in u or '&&' in u: err(f'{n}:{i}: || / && not allowed')
        if re.search(r'(?<!\^)\|', u) and not l.lower().startswith('set '): err(f'{n}:{i}: pipe only allowed in "set X | findstr": {l[:60]}')
        if re.search(r'\(\s*$', u) or l.startswith(')') or re.search(r'\belse\b', u, re.I): err(f'{n}:{i}: parenthesised block / else not allowed: {l[:60]}')
        if re.search(r'for\s+/f|if\s+/i\s+not|\bgoto\s+:eof', l, re.I): err(f'{n}:{i}: construct outside the reviewed subset: {l[:60]}')
        if l.lower().startswith('echo ') or l.lower().startswith('echo.'):
            for v in re.findall(r'%([A-Za-z_0-9~]+)%', u):
                if v.upper() not in SAFE_ECHO_VARS: err(f'{n}:{i}: echo of %{v}% must be inside double quotes')
        for tgt in re.findall(r'(?:goto|call)\s+:(\w+)', l, re.I):
            if tgt.lower() not in labels: err(f'{n}:{i}: unknown label :{tgt}')
        risky = re.search(r'mysql\.exe|^certutil|^copy |^move |^call :(?!nomarkers|flag|needrow)', l, re.I) and not l.lower().startswith(('for ', 'echo'))
        if risky and not re.search(r'^(copy|move)\s', l, re.I) or (risky and re.match(r'(copy|move)\s', l, re.I)):
            nxt = code_lines[k + 1][1] if k + 1 < len(code_lines) else ''
            if not re.match(r'if errorlevel 1 (goto :|exit /b)', nxt): err(f'{n}:{i}: external command not followed by "if errorlevel 1 goto/exit": {l[:60]}')
    if n != 'apply_to_restore_test.bat' and not re.match(r'exit /b \d', code_lines[-1][1]): err(f'{n}: script must end with exit /b N')
am_lines = [l for _, l in bat_lines('apply_migrations.bat')]
for l in am_lines:
    if 'mysql.exe' in l and '%MIG%' not in l and 'RO' != '' and not l.lstrip().lower().startswith('rem'):
        if 'READ ONLY' not in l: err('apply_migrations.bat: every mysql call except the migration run must start a READ ONLY session: ' + l[:70])
vb_text, am_text = bat('verify_backup.bat'), bat('apply_migrations.bat')
first_real = [l for _, l in bat_lines('verify_backup.bat') if l.strip() and not l.strip().lower().startswith(('rem', '@echo', 'setlocal', 'set "'))]
if not first_real or first_real[0].strip() != 'call :nomarkers': err('verify_backup.bat: markers must be deleted before ANY other action')
for key in ('last_verified_backup.txt', 'last_verified_backup.sha256', 'last_verified_source_db.txt', 'last_verified_fingerprints.txt'):
    if key not in vb_text or key not in am_text: err(f'marker file {key} must be used by both scripts')
for label in ('mismatch', 'fpincomplete', 'fpbad', 'fpmismatch', 'restorefail', 'missingtables', 'scratchexists', 'hashfail', 'markerfail', 'backupchanged'):
    m = re.search(r'\n:%s\r?\n(.*?)\nexit /b' % label, vb_text, re.S)
    if not m or 'call :nomarkers' not in m.group(1): err(f'verify_backup.bat: failure label :{label} must delete the markers')
# Windows batch files MUST use CRLF line endings (cmd.exe can mis-resolve labels in LF-only files)
for _n in sorted(glob.glob(os.path.join(HERE, '*.bat'))):
    _b = open(_n, 'rb').read()
    if b'\n' in _b and (_b.count(b'\r\n') != _b.count(b'\n')): err(f'{os.path.basename(_n)}: must use CRLF line endings throughout (found {_b.count(b"\n") - _b.count(b"\r\n")} LF-only line(s))')
# SHA-256 handling: one validated subroutine, upper/lower-case hex accepted, exactly 64 characters required
HEX64 = 'set SHA_OUT | findstr /R /X /C:"SHA_OUT=' + '.' * 64 + '" >nul'
for nm_, txt_ in (('verify_backup.bat', vb_text), ('apply_migrations.bat', am_text)):
    m_ = re.search(r'\n:readsha\r?\n(.*?)\nexit /b 0', txt_, re.S)
    if not m_: err(f'{nm_}: :readsha subroutine missing'); continue
    body = m_.group(1)
    if 'certutil -hashfile "%~1" SHA256' not in body: err(f'{nm_}: :readsha must hash its argument with certutil')
    if 'findstr /R /X "[0-9a-fA-F][0-9a-fA-F]*"' not in body: err(f'{nm_}: :readsha must accept upper- AND lower-case hexadecimal')
    if HEX64 not in body: err(f'{nm_}: :readsha must require exactly 64 characters')
    if not re.search(r'certutil[^\n]*\n\s*if errorlevel 1 exit /b 1', body): err(f'{nm_}: certutil in :readsha must be followed by an errorlevel check')
    if re.search(r'\[0-9a-f\]\[0-9a-f\]\*', txt_): err(f'{nm_}: lowercase-only hexadecimal pattern found (certutil may print upper case)')
    if txt_.count('certutil -hashfile') != 1: err(f'{nm_}: certutil may only be called inside :readsha')
if vb_text.count('call :readsha "%BACKUP_FULL%"') < 2: err('verify_backup.bat: the backup must be hashed before the restore and again at the end')
if 'if /I "%BSHA2%"=="%BSHA%"' not in vb_text: err('verify_backup.bat: the two backup hashes must be compared case-insensitively')
if 'if /I "%SHA_OUT%"=="%VSHA%"' not in am_text: err('apply_migrations.bat: the marker hash must be compared case-insensitively')
for nm_, txt_ in (('verify_backup.bat', vb_text), ('apply_migrations.bat', am_text)):
    if re.search(r'if not "%(BSHA2|SHA_OUT|CSHA)%"==', txt_): err(f'{nm_}: case-sensitive hash comparison found')
if '%VB:"=%' not in am_text: err('apply_migrations.bat: marker path read from file must have its quotes stripped before use in if comparisons')
# ledger / gate / probe consistency
for need in ('SELECT version FROM schema_migrations ORDER BY version', 'state_probe_structure.sql', 'state_probe_003.sql', 'state_probe_004.sql', 'preflight_gate_pre.sql', 'preflight_gate_post.sql', 'GTR "%NEXT%"', 'must equal the next unrecorded', 'RESUME PARTIAL'):
    if need not in am_text: err(f'apply_migrations.bat: missing {need!r}')
migs = sorted(glob.glob(os.path.join(ROOT, 'migrations', '*.sql'))); names = [os.path.basename(f)[:-4] for f in migs]
for nm in names:
    if f'call :step {nm[:3]} {nm}' not in am_text: err(f'apply_migrations.bat: step for {nm} missing or names a wrong file')
if len(names) != 8: err(f'expected 8 migrations, found {len(names)}')
for h in ('preflight_gate_pre', 'preflight_gate_post', 'state_probe_structure', 'state_probe_003', 'state_probe_004'):
    t = open(os.path.join(ROOT, 'validation', h + '.sql'), encoding='utf8').read()
    if f'-- SC_HELPER: {h}' not in t: err(f'{h}.sql: missing SC_HELPER tag')
    if re.search(r'\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE)\b', strip_comments(t), re.I): err(f'{h}.sql must be read-only')
spt = subprocess.run([sys.executable, os.path.join(HERE, 'generate_state_probe.py')], capture_output=True, text=True).stdout
if spt.strip() != open(os.path.join(ROOT, 'validation', 'state_probe_structure.sql'), encoding='utf8').read().strip(): err('state_probe_structure.sql differs from generate_state_probe.py output')
if re.search(r'FROM\s+(?!information_schema)(question_|assessment_|student_|career_|admin_)', strip_comments(open(os.path.join(ROOT, 'validation', 'state_probe_structure.sql'), encoding='utf8').read()), re.I): err('state_probe_structure.sql must use information_schema only')
pre_t = open(os.path.join(ROOT, 'validation', 'pre_migration_checks.sql'), encoding='utf8').read()
blk = re.search(r'-- BEGIN PREFLIGHT RECORD(.*?)-- END PREFLIGHT RECORD', pre_t, re.S).group(1)
n_checks = len(re.findall(r"(?:SELECT|UNION ALL SELECT) '([a-z0-9_]+)'(?: AS check_name)?,", blk))
for g in ('preflight_gate_pre', 'preflight_gate_post'):
    t = open(os.path.join(ROOT, 'validation', g + '.sql'), encoding='utf8').read()
    mm = re.search(r'EXPECTED_PREFLIGHT_CHECKS: (\d+)', t)
    if not mm or int(mm.group(1)) != n_checks or f'<> {n_checks}' not in t: err(f'{g}.sql expects a different number of preflight checks than pre_migration_checks.sql records ({n_checks})')
gp, gq = (open(os.path.join(ROOT, 'validation', g + '.sql'), encoding='utf8').read() for g in ('preflight_gate_pre', 'preflight_gate_post'))
if 'finalize_reason' in gp or 'finalize_reason' not in gq: err('gate files: only the post gate may reference finalize_reason (it does not exist before migration 002)')
for t_ in ('v_migration_fingerprints', 'migration_baseline_v2', 'migration_baseline_attempts', 'migration_preflight_v2'):
    if t_ not in gp or t_ not in gq: err(f'gate files must check {t_}')
print(f'round-4: batch style rules, {n_checks} preflight checks recorded and gated, ledger/gate/probe wiring consistent')
# the simulation suite (a simulation of the batch flow with a fake mysql - NOT a Windows run)
sys.path.insert(0, HERE)
try:
    import batch_tests
    failed = batch_tests.run_all(quiet=True)
    if failed:
        for nm, ex in failed: err(f'simulation scenario failed: {nm}: {str(ex)[:200]}')
    else: print(f'simulation suite: {len(batch_tests.TESTS)} scenarios passed (fake mysql; not a Windows run)')
except Exception as ex: err(f'simulation suite crashed: {ex}')


# cleanup must remove every helper object that pre_migration_checks.sql creates
_pre = open(os.path.join(ROOT, 'validation', 'pre_migration_checks.sql'), encoding='utf8').read()
_clean = open(os.path.join(ROOT, 'validation', 'cleanup_baseline.sql'), encoding='utf8').read()
for _t in re.findall(r'CREATE TABLE IF NOT EXISTS (migration_\w+)', _pre):
    if f'DROP TABLE IF EXISTS {_t}' not in _clean: err(f'cleanup_baseline.sql does not drop helper table {_t}')
for _v in re.findall(r'CREATE OR REPLACE VIEW (\w+)', _pre):
    if f'DROP VIEW  IF EXISTS {_v}' not in _clean and f'DROP VIEW IF EXISTS {_v}' not in _clean: err(f'cleanup_baseline.sql does not drop view {_v}')

try:
    import sql_logic_tests
    _f = sql_logic_tests.run_all(quiet=True)
    for nm, ex in _f: err(f'SQL logic test failed: {nm}: {str(ex)[:200]}')
    if not _f: print(f'SQL logic tests: {len(sql_logic_tests.TESTS)} passed (exact SQL text of migration 004 / post gate / probe run in SQLite; NOT MariaDB)')
except Exception as ex: err(f'SQL logic tests crashed: {ex}')

print(f'migrations checked: {len(files)}  | FKs type-checked: {n_ok}/{len(fk_defs)}' + (f' ({len(fk_skipped)} skipped: they touch original tables)' if fk_skipped else '') + f' | tables in model: {len(model)}')
if fk_skipped: SKIPPED.insert(0, (DUMP_DEPENDENT[0] + f' [{len(fk_skipped)} of {len(fk_defs)} FKs: {", ".join(fk_skipped)}]', 'dump not found: ' + DUMP))
for w in warns: print('WARN', w)
if errors:
    print('FAIL'); [print(' -', e) for e in errors]; sys.exit(1)
if SKIPPED:
    if FULL:                                    # cannot happen (exit 3 earlier) - belt and braces: never claim FULL with skips
        print('INTERNAL ERROR: --full requested but checks were skipped'); [print('  - ' + a + ' (' + b + ')') for a, b in SKIPPED]; sys.exit(3)
    print('\nLIMITED VALIDATION PASSED - this is NOT a full validation. The original dump was not available (%s).' % DUMP)
    print('%d check group(s) were SKIPPED:' % len(SKIPPED))
    for a, b in SKIPPED: print('  - SKIPPED: ' + a + '  [' + b + ']')
    print('Run  python tools/static_check.py --dump PATH_TO/smart_career_db.sql --full  for the full validation.')
    sys.exit(0)
print('\nFULL VALIDATION PASSED (original dump: %s; 14 original tables; no check skipped).' % DUMP)
print('This is a static check, NOT a database execution test.')
