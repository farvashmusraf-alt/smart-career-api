#!/usr/bin/env python3
"""batch_sim.py - a small interpreter for the RESTRICTED subset of Windows batch used by
verify_backup.bat, apply_migrations.bat and apply_to_restore_test.bat.

WHAT THIS IS: a static simulation of the scripts' control flow against a FAKE mysql.exe, written from
my understanding of cmd.exe semantics.  It finds logic mistakes (wrong order, missing stop, stale
marker accepted, ledger not checked ...).
WHAT THIS IS NOT: a Windows run.  It does not prove that cmd.exe, findstr, fc, certutil or mysql.exe
behave as modelled.  Any construct outside the subset raises BatchError, so it also acts as a style check.

Supported: REM, labels, @echo off, setlocal/endlocal (no-op), set "N=V", set N | findstr, set /p,
echo (with ^ escapes and redirection), if [/I] [not] (exist|defined|errorlevel|==|LSS|GTR) ... <cmd>
(nesting allowed), goto, call :label / call "script.bat", exit /b, single-line for ... in (...) do <cmd>,
type, findstr, fc, del, mkdir, copy, move, certutil -hashfile, mysql.exe (fake), pipes into findstr.
"""
import os, re, shutil, hashlib, random, tempfile

class BatchError(Exception): pass

def split_unquoted(s, ch):
    out, cur, q = [], '', False
    i = 0
    while i < len(s):
        c = s[i]
        if c == '^' and not q and i + 1 < len(s): cur += s[i:i+2]; i += 2; continue
        if c == '"': q = not q
        if c == ch and not q: out.append(cur); cur = ''
        else: cur += c
        i += 1
    out.append(cur); return out

def lex(line):
    """-> (words, redirs). words keep their quotes; ^ escapes are resolved; redirs = [(op, target)]."""
    toks, cur, q, i, n = [], '', False, 0, len(line)
    def flush():
        nonlocal cur
        if cur != '': toks.append(('w', cur)); cur = ''
    while i < n:
        c = line[i]
        if c == '^' and not q and i + 1 < n: cur += line[i+1]; i += 2; continue
        if c == '"': q = not q; cur += c; i += 1; continue
        if not q and c in ' \t': flush(); i += 1; continue
        if not q and c in '<>':
            digit = ''
            if c == '>' and cur in ('1', '2'): digit, cur = cur, ''
            flush()
            if c == '>':
                op = digit + '>'; i += 1
                if i < n and line[i] == '>': op += '>'; i += 1
            else: op = '<'; i += 1
            toks.append(('op', op)); continue
        cur += c; i += 1
    flush()
    words, redirs, k = [], [], 0
    while k < len(toks):
        t, v = toks[k]
        if t == 'op':
            if k + 1 >= len(toks): raise BatchError('redirection without target: ' + line)
            redirs.append((v, toks[k+1][1])); k += 2
        else: words.append(v); k += 1
    return words, redirs

def unq(w): return w.replace('"', '')

class MysqlCall:
    def __init__(self, args, sql, stdin_file, default_db, init, e_sql):
        self.args, self.sql, self.stdin_file, self.default_db, self.init, self.e_sql = args, sql, stdin_file, default_db, init, e_sql

class Sim:
    def __init__(self, script, args, tools_dir, temp_dir, mysql, inputs=None, shared=None, max_steps=20000):
        self.script, self.args, self.tools_dir, self.temp = script, list(args), tools_dir, temp_dir
        self.mysql = mysql; self.inputs = inputs if inputs is not None else []
        self.shared = shared if shared is not None else {'out': [], 'calls': [], 'cmds': []}
        self.out = self.shared['out']; self.vars = {}; self.errorlevel = 0; self.max_steps = max_steps
        self.lines, self.labels = [], {}
        for raw in open(script, encoding='utf8').read().split('\n'):
            s = raw.strip()
            if not s or s.lower().startswith('rem ') or s.lower() == 'rem': continue
            if s.startswith(':') and not s.startswith('::'):
                self.labels[s[1:].split()[0].lower()] = len(self.lines); continue
            self.lines.append(s)

    # ---------------- paths and expansion ----------------
    def hp(self, p):
        p = unq(p).replace('\\', '/')
        return p
    def expand(self, s, frame_args):
        s = s.replace('%%', '\x00')
        def rep(m):
            if m.group(0) == '%~dp0': return self.tools_dir
            if m.group(1) is not None:
                t = m.group(1)
                if t.startswith('~'):
                    k = int(t[1:]); return unq(frame_args[k]) if k < len(frame_args) else ''
                k = int(t); return frame_args[k] if k < len(frame_args) else ''
            t = m.group(2).upper()
            if t == 'RANDOM': return str(random.randint(1000, 32767))
            if t == 'ERRORLEVEL': return str(self.errorlevel)
            if t == 'TEMP': return self.temp
            return self.vars.get(t, '')
        t_ = re.sub(r'%([A-Za-z_][A-Za-z0-9_]*):"=%', lambda m: self.vars.get(m.group(1).upper(), '').replace('"', ''), s)
        out = re.sub(r'%~dp0|%(~?\d)|%([A-Za-z_][A-Za-z0-9_]*)%', rep, t_)
        return out.replace('\x00', '%%')

    # ---------------- execution ----------------
    def run(self):
        pc, stack, steps = 0, [], 0
        frame = [self.script] + self.args
        while pc < len(self.lines):
            steps += 1
            if steps > self.max_steps: raise BatchError('step limit (infinite loop?)')
            line = self.lines[pc]
            res = self.exec_line(line, frame)
            if res is None: pc += 1; continue
            kind, val = res
            if kind == 'goto':
                if val not in self.labels: raise BatchError('unknown label ' + val)
                pc = self.labels[val]
            elif kind == 'call':
                label, cargs = val
                if label not in self.labels: raise BatchError('unknown label ' + label)
                stack.append((pc + 1, frame)); frame = [':' + label] + cargs; pc = self.labels[label]
            elif kind == 'exit':
                self.errorlevel = val
                if not stack: return val
                pc, frame = stack.pop()
        return self.errorlevel

    def exec_line(self, line, frame):
        self.shared['cmds'].append(line)
        if line.lower().startswith('@echo') or line.lower().startswith('setlocal') or line.lower().startswith('endlocal'): return None
        line = self.expand(line, frame)
        m = re.match(r'for\s+%%(\w)\s+in\s+(.*)$', line, re.I)
        if m: return self.do_for(m.group(1), m.group(2), frame)
        return self.exec_cmd(line.replace('%%', '%'), frame)

    def do_for(self, var, rest, frame):
        if not rest.startswith('('): raise BatchError('for: expected (')
        i, q = 1, False
        while i < len(rest):
            if rest[i] == '"': q = not q
            if rest[i] == ')' and not q: break
            i += 1
        items_raw, tail = rest[1:i], rest[i+1:].strip()
        if not tail.lower().startswith('do '): raise BatchError('for: expected do')
        cmd = tail[3:].strip()
        items = [w for w in lex(items_raw)[0]]
        for it in items:
            c = cmd
            val = unq(it)
            c = c.replace('%%~f' + var, os.path.abspath(self.hp(val)))
            c = c.replace('%%~z' + var, str(os.path.getsize(self.hp(val))) if os.path.exists(self.hp(val)) else '0')
            c = c.replace('%%' + var, val)
            res = self.exec_cmd(c, frame)
            if res is not None: return res
        return None

    def exec_cmd(self, cmd, frame):
        cmd = cmd.strip()
        if not cmd: return None
        low = cmd.lower()
        if low.startswith('if '): return self.do_if(cmd[3:].strip(), frame)
        if low.startswith('goto '): return ('goto', cmd.split(None, 1)[1].lstrip(':').lower())
        if low.startswith('exit /b'):
            n = cmd[7:].strip()
            return ('exit', int(n) if n else self.errorlevel)
        if low.startswith('call '):
            rest = cmd[5:].strip()
            if rest.startswith(':'):
                parts = lex(rest)[0]
                return ('call', (parts[0][1:].lower(), parts[1:]))
            words, _ = lex(rest)
            sub = Sim(self.hp(words[0]), words[1:], self.tools_dir, self.temp, self.mysql, self.inputs, self.shared)
            self.errorlevel = sub.run(); return None
        if low.startswith('set '): return self.do_set(cmd[4:].strip(), frame)
        # everything else: pipeline / external / echo / type ...
        return self.do_pipeline(cmd)

    def do_if(self, s, frame):
        ci = False
        if s.lower().startswith('/i '): ci = True; s = s[3:].strip()
        neg = False
        if s.lower().startswith('not '): neg = True; s = s[4:].strip()
        m = re.match(r'exist\s+(.*)$', s, re.I)
        if m:
            path, rest = self.take_path(m.group(1)); cond = os.path.exists(self.hp(path))
        else:
            m = re.match(r'defined\s+(\w+)\s+(.*)$', s, re.I)
            if m: cond = bool(self.vars.get(m.group(1).upper())); rest = m.group(2)
            else:
                m = re.match(r'errorlevel\s+(\d+)\s+(.*)$', s, re.I)
                if m: cond = self.errorlevel >= int(m.group(1)); rest = m.group(2)
                else:
                    m = re.match(r'("[^"]*"|[^\s=]+)\s*==\s*("[^"]*"|[^\s]+)\s+(.*)$', s)
                    if m:
                        a, b = m.group(1), m.group(2)
                        cond = (a.lower() == b.lower()) if ci else (a == b); rest = m.group(3)
                    else:
                        m = re.match(r'("[^"]*")\s+(LSS|GTR|EQU|NEQ|LEQ|GEQ)\s+("[^"]*")\s+(.*)$', s, re.I)
                        if not m: raise BatchError('unsupported if: ' + s)
                        a, b = unq(m.group(1)), unq(m.group(3)); op = m.group(2).upper()
                        cond = {'LSS': a < b, 'GTR': a > b, 'EQU': a == b, 'NEQ': a != b, 'LEQ': a <= b, 'GEQ': a >= b}[op]
                        rest = m.group(4)
        if neg: cond = not cond
        return self.exec_cmd(rest, frame) if cond else None

    def take_path(self, s):
        s = s.strip()
        if s.startswith('"'):
            j = s.index('"', 1); return s[1:j], s[j+1:].strip()
        a = s.split(None, 1); return a[0], (a[1] if len(a) > 1 else '')

    def do_set(self, s, frame):
        m = re.match(r'/p\s+(\w+)=<(.*)$', s, re.I)
        if m:
            path = self.hp(m.group(2).strip())
            try: line = open(path, encoding='utf8', errors='replace').readline().rstrip('\r\n')
            except OSError: line = ''
            if line == '': self.errorlevel = 1
            else: self.vars[m.group(1).upper()] = line; self.errorlevel = 0
            return None
        m = re.match(r'/p\s+"(\w+)=(.*)"\s*$', s, re.I)
        if m:
            if not self.inputs: raise BatchError('script asked for input but the test gave none: ' + m.group(2))
            self.vars[m.group(1).upper()] = self.inputs.pop(0); self.shared['out'].append('PROMPT: ' + m.group(2)); return None
        m = re.match(r'"([^=]+)=(.*)"\s*$', s)
        if m: self.vars[m.group(1).upper()] = m.group(2); return None
        return self.do_pipeline('set ' + s)

    # ---------------- external commands ----------------
    def do_pipeline(self, cmd):
        parts = split_unquoted(cmd, '|')
        data = None
        for idx, part in enumerate(parts):
            data = self.do_simple(part.strip(), data, last=(idx == len(parts) - 1))
        return None

    def emit(self, text, redirs):
        target = None; mode = 'w'
        for op, tgt in redirs:
            if op in ('>', '1>'): target, mode = tgt, 'w'
            elif op in ('>>', '1>>'): target, mode = tgt, 'a'
        if target is not None:
            t = unq(target)
            if t.lower() == 'nul': return
            open(self.hp(t), mode, encoding='utf8', newline='').write(text)
        else: self.out.append(text)

    def read(self, w):
        p = self.hp(w)
        if not os.path.exists(p): raise FileNotFoundError(p)
        return open(p, encoding='utf8', errors='replace').read()

    def do_simple(self, cmd, stdin, last):
        words, redirs = lex(cmd)
        if not words:
            return None
        name = unq(words[0]).replace('\\', '/').split('/')[-1].lower()
        args = words[1:]
        text_out = ''
        if name in ('echo', 'echo.'):
            msg = '' if name == 'echo.' else ' '.join(args)
            text_out = msg + '\r\n'
            if last: self.emit(text_out, redirs)
            return text_out
        if name == 'set':
            key = unq(args[0]).upper() if args else ''
            lines = ''.join('%s=%s\r\n' % (k, v) for k, v in sorted(self.vars.items()) if k.startswith(key))
            if last: self.emit(lines, redirs)
            return lines
        if name == 'type':
            if args and unq(args[0]).lower() == 'nul': text = ''
            else:
                try: text = self.read(args[0])
                except FileNotFoundError: self.errorlevel = 1; return ''
            self.emit(text, redirs); self.errorlevel = 0; return text
        if name == 'findstr': return self.cmd_findstr(args, redirs, stdin, last)
        if name == 'fc': return self.cmd_fc(args, redirs)
        if name == 'del': return self.cmd_del(args)
        if name == 'mkdir': os.makedirs(self.hp(args[0]), exist_ok=True); return ''
        if name in ('copy', 'move'): return self.cmd_copy(name, args)
        if name in ('certutil', 'certutil.exe'): return self.cmd_certutil(args, redirs)
        if name == 'mysql.exe': return self.cmd_mysql(args, redirs)
        raise BatchError('unsupported command: ' + cmd)

    def cmd_findstr(self, args, redirs, stdin, last):
        flags, pats, files = set(), [], []
        for a in args:
            u = unq(a)
            if a.startswith('/') and len(u) > 1 and u[1].upper() in 'IRXBLVNSGC':
                if u.upper().startswith('/G:'): raise BatchError('findstr /G is not supported')
                if u.upper().startswith('/C:'): pats.append(u[3:]); continue
                if len(u) == 2: flags.add(u[1].upper()); continue
                raise BatchError('findstr: unsupported option ' + a)
            files.append(u)
        if not pats:
            if not files: raise BatchError('findstr without pattern')
            pats.append(files.pop(0)); explicit_c = False
        else: explicit_c = True
        literal = ('L' in flags) or (explicit_c and 'R' not in flags)
        lines = []
        if files:
            for f in files:
                p = self.hp(f)
                if not os.path.exists(p): self.errorlevel = 2; return ''
                lines += open(p, encoding='utf8', errors='replace').read().splitlines()
        else: lines = (stdin or '').splitlines()
        def hit(l):
            for p in pats:
                if literal:
                    a, b = (l.lower(), p.lower()) if 'I' in flags else (l, p)
                    ok = (a == b) if 'X' in flags else (a.startswith(b) if 'B' in flags else b in a)
                else:
                    rx = p
                    if 'B' in flags and not rx.startswith('^'): rx = '^' + rx
                    fl = re.I if 'I' in flags else 0
                    ok = bool(re.fullmatch(rx, l, fl)) if 'X' in flags else bool(re.search(rx, l, fl))
                if ok: return True
            return False
        sel = [l for l in lines if (not hit(l)) == ('V' in flags)] if 'V' in flags else [l for l in lines if hit(l)]
        text = ''.join(l + '\r\n' for l in sel)
        self.errorlevel = 0 if sel else 1
        self.emit(text, redirs)
        return text

    def cmd_fc(self, args, redirs):
        a, b = self.hp(args[0]), self.hp(args[1])
        if not (os.path.exists(a) and os.path.exists(b)): self.errorlevel = 2; return ''
        na = open(a, encoding='utf8', errors='replace').read().replace('\r\n', '\n')
        nb = open(b, encoding='utf8', errors='replace').read().replace('\r\n', '\n')
        self.errorlevel = 0 if na == nb else 1
        self.emit('FC: no differences encountered\r\n' if na == nb else 'FC: differences found\r\n', redirs)
        return ''

    def cmd_del(self, args):
        for a in args:
            if a.startswith('/'): continue
            p = self.hp(unq(a))
            if os.path.isfile(p): os.remove(p)
        self.errorlevel = 0; return ''

    def cmd_copy(self, name, args):
        paths = [self.hp(a) for a in args if not a.startswith('/')]
        src, dst = paths[0], paths[1]
        if not os.path.isfile(src): self.errorlevel = 1; return ''
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        (shutil.copyfile if name == 'copy' else shutil.move)(src, dst); self.errorlevel = 0; return ''

    def cmd_certutil(self, args, redirs):
        u = [unq(a) for a in args]
        if u[0].lower() != '-hashfile': raise BatchError('certutil: only -hashfile')
        p = self.hp(u[1])
        if not os.path.isfile(p): self.errorlevel = 1; return ''
        h = hashlib.sha256(open(p, 'rb').read()).hexdigest()
        mode = self.shared.get('certutil', 'lower')
        if isinstance(mode, list): mode = mode.pop(0) if len(mode) > 1 else mode[0]
        shown = {'lower': h, 'upper': h.upper(), 'mixed': h[:32].upper() + h[32:], 'short': h[:63], 'long': h + 'a',
                 'nonhex': h[:-1] + 'g', 'spaced': ' '.join(h[i:i+2] for i in range(0, 64, 2)), 'empty': None}[mode]
        body = '' if shown is None else shown + '\r\n'
        self.emit('SHA256 hash of %s:\r\n%sCertUtil: -hashfile command completed successfully.\r\n' % (u[1], body), redirs)
        self.errorlevel = 0; return ''

    def cmd_mysql(self, args, redirs):
        toks = [unq(a) for a in args]
        if not toks or not toks[0].startswith('--defaults-extra-file='): raise BatchError('--defaults-extra-file must be the first mysql argument')
        init, e_sql, db, i = None, None, None, 1
        while i < len(toks):
            t = toks[i]
            if t.startswith('--init-command='): init = t.split('=', 1)[1]
            elif t == '-e': e_sql = toks[i+1]; i += 1
            elif t.startswith('-'): pass
            else: db = t
            i += 1
        stdin_file, sql = None, e_sql
        for op, tgt in redirs:
            if op == '<': stdin_file = self.hp(tgt); sql = open(stdin_file, encoding='utf8', errors='replace').read() if os.path.exists(stdin_file) else ''
            if op == '<' and not os.path.exists(stdin_file): self.errorlevel = 1; self.shared['calls'].append(MysqlCall(toks, '', stdin_file, db, init, e_sql)); return ''
        call = MysqlCall(toks, sql or '', stdin_file, db, init, e_sql)
        self.shared['calls'].append(call)
        stdout, rc, err = self.mysql(call)
        quiet = any(op == '2>' for op, _ in redirs)
        if err and not quiet: self.out.append(err)
        self.emit(stdout, [r for r in redirs if r[0] != '<'])
        self.errorlevel = rc; return stdout


def run_script(script_path, args, tools_dir, temp_dir, mysql, inputs=None, certutil='lower'):
    sim = Sim(script_path, args, tools_dir, temp_dir, mysql, inputs)
    sim.shared['certutil'] = list(certutil) if isinstance(certutil, list) else certutil
    code = sim.run()
    return code, ''.join(sim.shared['out']), sim.shared['calls'], sim.shared['cmds']
