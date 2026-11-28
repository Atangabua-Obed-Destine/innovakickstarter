// Tests for the browser lab terminal (public/js/iks-terminal.js). Run: node --test tests/js/
import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
await import(pathToFileURL(join(here, '..', '..', 'public', 'js', 'iks-terminal.js')).href);
const T = globalThis.IksTerminal;
const NOW = Date.parse('2026-03-14T09:30:00Z');
const example = JSON.parse(readFileSync(join(here, '..', '..', 'public', 'course-files', 'cybersecurity', 'labs', 'example-ssh-bruteforce.json'), 'utf8'));

const base = () => ({
  id: 'unit', hostname: 'lab-01', user: 'analyst', cwd: '/home/analyst', now: '2026-03-14T09:30:00Z',
  users: [{ name: 'analyst', uid: 1001, groups: ['adm'] }, { name: 'bob', uid: 1002, password_sha256: createHash('sha256').update('s4ltPassw0rd').digest('hex'), password_salt: 's4lt' }],
  sudoers: { analyst: ['/usr/bin/cat /etc/shadow', '/usr/bin/journalctl *', '/usr/sbin/ss *'] },
  files: {
    '/home/analyst/access.log': { lines: ['10.0.0.1 GET /index.html 200', '10.0.0.2 GET /admin 404', '10.0.0.1 POST /login 401', '10.0.0.3 GET /admin 404', '10.0.0.1 GET /admin 404'] },
    '/home/analyst/users.csv': { content: 'name,dept,age\nAda,IT,31\nBen,HR,45\nCleo,IT,28\n' },
    '/home/analyst/.hidden': 'secret-ish\n',
    '/home/analyst/notes/today.txt': 'Check the logs.\n',
    '/etc/shadow': { content: 'root:$6$x:19700:0:99999:7:::\n', mode: '640', group: 'shadow' },
    '/var/log/auth.log': { lines: ['Mar 14 02:10:01 lab-01 sshd[9]: Failed password for root from 203.0.113.77 port 4000 ssh2', 'Mar 14 02:31:44 lab-01 sshd[9]: Accepted password for deploy from 203.0.113.77 port 51122 ssh2'], owner: 'syslog', group: 'adm', mode: '640' },
    '/opt/run.sh': { content: '#!/bin/bash\necho hi\n', mode: '777', mtime: '2026-03-14T02:35:00Z' },
    '/opt/old.sh': { content: '#!/bin/sh\necho old\n', mode: '755', mtime: '2026-01-01T00:00:00Z' },
    '/tmp/bin.dat': { base64: 'f0VMRgIBAQAAAAAAAAAAAGhlbGxvLXdvcmxkAAAA' },
  },
  fixtures: { 'ps aux': 'USER PID COMMAND\nroot 1 /sbin/init\ndeploy 2290 /tmp/.x/agent\n', 'ss -tnp': { output: 'ESTAB 10.0.0.9:41566 198.51.100.23:4444', root: true } },
});
const shell = (sc) => new T.Shell(sc || base(), { clock: () => NOW });
const out = (sh, cmd) => { const r = sh.run(cmd); return r.stdout; };

describe('navigation and listing', () => {
  test('pwd, cd, cd -, cd ~ and the prompt', () => {
    const sh = shell();
    assert.equal(out(sh, 'pwd'), '/home/analyst\n');
    assert.equal(sh.prompt(), 'analyst@lab-01:~$ ');
    sh.run('cd /var/log');
    assert.equal(out(sh, 'pwd'), '/var/log\n');
    assert.equal(out(sh, 'cd -'), '/home/analyst\n');
    sh.run('cd notes && cd ..');
    assert.equal(sh.cwd, '/home/analyst');
    sh.run('cd /tmp; cd ~');
    assert.equal(sh.cwd, '/home/analyst');
    assert.match(sh.run('cd /root').stderr, /Permission denied/);
    assert.match(sh.run('cd nowhere').stderr, /No such file or directory/);
  });
  test('ls -a shows hidden files, -l shows modes, owners and sizes, -h human sizes', () => {
    const sh = shell();
    assert.doesNotMatch(out(sh, 'ls -1'), /\.hidden/);
    assert.match(out(sh, 'ls -a'), /\.hidden/);
    const long = out(sh, 'ls -l /opt');
    assert.match(long, /^total \d+/);
    assert.match(long, /-rwxrwxrwx 1 root root\s+20 Mar 14 02:35 run\.sh/);
    assert.match(long, /-rwxr-xr-x 1 root root\s+19 Jan  1 00:00 old\.sh/);
    sh.run('echo ' + 'x'.repeat(3000) + ' > big.txt');
    assert.match(out(sh, 'ls -lh big.txt'), / 3\.0K /);
    assert.match(out(sh, 'ls -la ~'), /^drwxr-x--- \d+ analyst analyst .* \.$/m);
  });
  test('ls -R recurses and ls -t sorts by time', () => {
    const sh = shell();
    const r = out(sh, 'ls -R');
    assert.match(r, /^\.:$/m);
    assert.match(r, /^\.\/notes:\ntoday\.txt$/m);
    assert.equal(out(sh, 'ls -1t /opt'), 'run.sh\nold.sh\n');
    assert.match(sh.run('ls /root').stderr, /cannot open directory '\/root': Permission denied/);
    assert.match(sh.run('ls nope').stderr, /cannot access 'nope'/);
  });
});

describe('reading files', () => {
  test('cat, cat -n, head, tail, less and more', () => {
    const sh = shell();
    assert.equal(out(sh, 'cat notes/today.txt'), 'Check the logs.\n');
    assert.equal(out(sh, 'cat -n users.csv').split('\n')[1], '     2\tAda,IT,31');
    assert.equal(out(sh, 'head -n 2 access.log').split('\n').length, 3);
    assert.equal(out(sh, 'head -2 access.log'), '10.0.0.1 GET /index.html 200\n10.0.0.2 GET /admin 404\n');
    assert.equal(out(sh, 'tail -n 1 access.log'), '10.0.0.1 GET /admin 404\n');
    assert.equal(out(sh, 'tail -n +5 access.log'), '10.0.0.1 GET /admin 404\n');
    assert.equal(out(sh, 'less notes/today.txt'), 'Check the logs.\n');
    assert.equal(out(sh, 'more notes/today.txt'), 'Check the logs.\n');
    assert.match(sh.run('cat /etc/shadow').stderr, /Permission denied/);
    assert.match(sh.run('cat notes').stderr, /Is a directory/);
  });
  test('group permissions: the adm group can read auth.log', () => {
    const sh = shell();
    assert.match(out(sh, 'cat /var/log/auth.log'), /Accepted password for deploy/);
  });
  test('file, stat, strings, xxd and hexdump', () => {
    const sh = shell();
    assert.equal(out(sh, 'file /opt/run.sh'), '/opt/run.sh: Bourne-Again shell script, ASCII text executable\n');
    assert.match(out(sh, 'file /tmp/bin.dat'), /ELF 64-bit/);
    assert.match(out(sh, 'file notes'), /directory/);
    assert.match(out(sh, 'file users.csv'), /ASCII text/);
    const st = out(sh, 'stat /opt/run.sh');
    assert.match(st, /Access: \(0777\/-rwxrwxrwx\)/);
    assert.match(st, /Modify: 2026-03-14 02:35:00/);
    assert.equal(out(sh, "stat -c '%a %U %n' /opt/run.sh"), '777 root /opt/run.sh\n');
    assert.equal(out(sh, 'strings /tmp/bin.dat'), 'hello-world\n');
    assert.equal(out(sh, 'echo -n Hello | xxd'), '00000000: 4865 6c6c 6f                             Hello\n');
    assert.equal(out(sh, 'echo hello | hexdump -C'), '00000000  68 65 6c 6c 6f 0a                                 |hello.|\n00000006\n');
  });
});

describe('text tools', () => {
  test('grep options -i -n -v -c -E -o -w -l -r', () => {
    const sh = shell();
    assert.equal(out(sh, 'grep -c 404 access.log'), '3\n');
    assert.equal(out(sh, 'grep -n POST access.log'), '3:10.0.0.1 POST /login 401\n');
    assert.equal(out(sh, 'grep -v 404 access.log | wc -l'), '2\n');
    assert.equal(out(sh, 'grep -i "get /ADMIN" access.log | wc -l'), '3\n');
    assert.equal(out(sh, "grep -oE '10\\.0\\.0\\.[0-9]+' access.log | sort -u"), '10.0.0.1\n10.0.0.2\n10.0.0.3\n');
    assert.equal(out(sh, "grep -E '401|200' access.log | wc -l"), '2\n');
    assert.equal(out(sh, "grep '40\\(1\\|4\\)' access.log | wc -l"), '4\n');
    assert.equal(out(sh, 'grep -w GE access.log'), '');
    assert.equal(sh.status, 1);
    assert.equal(out(sh, 'grep -l logs -r .'), './notes/today.txt\n');
    sh.run('cd notes');
    assert.equal(out(sh, 'grep -rl logs'), 'today.txt\n');
    sh.run('cd ..');
    assert.equal(out(sh, 'grep -r logs notes'), 'notes/today.txt:Check the logs.\n');
    assert.equal(out(sh, 'grep -A1 POST access.log'), '10.0.0.1 POST /login 401\n10.0.0.3 GET /admin 404\n');
    assert.equal(out(sh, "grep -c '[[:digit:]]\\{3\\}$' access.log"), '5\n');
  });
  test('find by name, type, permissions, owner, size and time', () => {
    const sh = shell();
    assert.equal(out(sh, "find /opt -name '*.sh'"), '/opt/old.sh\n/opt/run.sh\n');
    assert.equal(out(sh, "find . -iname 'TODAY*'"), './notes/today.txt\n');
    assert.equal(out(sh, 'find ~ -type d'), '/home/analyst\n/home/analyst/notes\n');
    assert.equal(out(sh, 'find / -perm -o+w -type f 2>/dev/null'), '/dev/null\n/opt/run.sh\n');
    assert.equal(out(sh, 'find /opt -perm 777'), '/opt/run.sh\n');
    assert.equal(out(sh, 'find /opt -type f -user root -newer /opt/old.sh'), '/opt/run.sh\n');
    assert.equal(out(sh, 'find /opt -type f -size -100c'), '/opt/old.sh\n/opt/run.sh\n');
    assert.equal(out(sh, 'find /opt -mtime -1'), '/opt/run.sh\n');
    assert.equal(out(sh, "find /opt -name '*.sh' -not -name 'old*'"), '/opt/run.sh\n');
    assert.match(out(sh, 'find /opt -name run.sh -exec ls -l {} \\;'), /-rwxrwxrwx 1 root root/);
    assert.match(sh.run('find /root').stderr, /find: '\/root': Permission denied/);
  });
  test('wc, sort, uniq and cut', () => {
    const sh = shell();
    assert.equal(out(sh, 'wc -l access.log'), '5 access.log\n');
    assert.equal(out(sh, 'cat access.log | wc -w'), '20\n');
    assert.equal(out(sh, 'echo abc | wc -c'), '4\n');
    assert.equal(out(sh, "cut -d' ' -f1 access.log | sort | uniq -c | sort -rn | head -1"), '      3 10.0.0.1\n');
    assert.equal(out(sh, 'cut -d, -f1,3 users.csv | tail -n 3'), 'Ada,31\nBen,45\nCleo,28\n');
    assert.equal(out(sh, 'tail -n +2 users.csv | sort -t, -k3 -n | cut -d, -f1'), 'Cleo\nAda\nBen\n');
    assert.equal(out(sh, 'tail -n +2 users.csv | sort -t, -k3,3nr | head -1'), 'Ben,HR,45\n');
    assert.equal(out(sh, "cut -d' ' -f4 access.log | sort | uniq -d"), '404\n');
    assert.equal(out(sh, "cut -c1-8 access.log | sort -u"), '10.0.0.1\n10.0.0.2\n10.0.0.3\n');
    assert.equal(out(sh, 'printf "b\\na\\nb\\n" | sort -u'), 'a\nb\n');
  });
  test('awk fields, -F, filters, counting arrays and END', () => {
    const sh = shell();
    assert.equal(out(sh, "awk '{print $1}' access.log | head -2"), '10.0.0.1\n10.0.0.2\n');
    assert.equal(out(sh, "awk '$4 == \"404\" {print $1}' access.log"), '10.0.0.2\n10.0.0.3\n10.0.0.1\n');
    assert.equal(out(sh, "awk -F, 'NR > 1 && $2 == \"IT\" {print $1, $3}' users.csv"), 'Ada 31\nCleo 28\n');
    assert.equal(out(sh, "awk -F, 'NR>1 {s += $3} END {print s, NR-1}' users.csv"), '104 3\n');
    assert.equal(out(sh, "awk '{c[$1]++} END {for (ip in c) print c[ip], ip}' access.log | sort -rn"), '3 10.0.0.1\n1 10.0.0.3\n1 10.0.0.2\n');
    assert.equal(out(sh, "awk '/POST/ {print NR\": \"$3}' access.log"), '3: /login\n');
    assert.equal(out(sh, "awk '{print $NF}' access.log | sort -u"), '200\n401\n404\n');
    assert.equal(out(sh, "awk -F: '$3 >= 1000 {print $1}' /etc/passwd"), 'analyst\nbob\n');
    assert.equal(out(sh, "awk 'BEGIN {printf \"%05.1f|%-4s|%x\\n\", 3.14159, \"ab\", 255}'"), '003.1|ab  |ff\n');
    assert.equal(out(sh, "echo 'a b c' | awk '{ $2 = \"X\"; print; print NF }'"), 'a X c\n3\n');
    assert.equal(out(sh, "echo 'Mixed Case' | awk '{print toupper($1), length($2), substr($0, 3, 3)}'"), 'MIXED 4 xed\n');
    assert.equal(out(sh, "awk 'BEGIN { if (x == 0) print \"empty is zero\"; else print \"no\" }'"), 'empty is zero\n');
    assert.match(sh.run("awk 'BEGIN { while (1) n++ }'").stderr, /too long/);
    assert.match(sh.run("awk '{ system(\"id\") }' access.log").stderr, /switched off/);
  });
  test('sed -n, s///, addresses, delete and -i', () => {
    const sh = shell();
    assert.equal(out(sh, "sed -n '2p' access.log"), '10.0.0.2 GET /admin 404\n');
    assert.equal(out(sh, "sed -n '2,3p' access.log | wc -l"), '2\n');
    assert.equal(out(sh, "sed 's/GET/FETCH/' access.log | head -1"), '10.0.0.1 FETCH /index.html 200\n');
    assert.equal(out(sh, "echo aaa | sed 's/a/b/g'"), 'bbb\n');
    assert.equal(out(sh, "echo 'user=root id=0' | sed -E 's/user=([a-z]+).*/\\1/'"), 'root\n');
    assert.equal(out(sh, "sed '/404/d' access.log | wc -l"), '2\n');
    assert.equal(out(sh, "sed -n '/POST/=' access.log"), '3\n');
    assert.equal(out(sh, "echo /usr/local/bin | sed 's|/usr|/opt|'"), '/opt/local/bin\n');
    sh.run("sed -i 's/Check/Read/' notes/today.txt");
    assert.equal(out(sh, 'cat notes/today.txt'), 'Read the logs.\n');
  });
  test('tr, echo with variables, quotes and printf', () => {
    const sh = shell();
    assert.equal(out(sh, "echo Hello | tr 'a-z' 'A-Z'"), 'HELLO\n');
    assert.equal(out(sh, "echo 'a,b,,c' | tr -s ',' '\\n'"), 'a\nb\nc\n');
    assert.equal(out(sh, "echo 'a1b2' | tr -d '[:digit:]'"), 'ab\n');
    assert.equal(out(sh, 'echo $USER in $HOME'), 'analyst in /home/analyst\n');
    assert.equal(out(sh, "echo '$USER' \"$USER\""), '$USER analyst\n');
    assert.equal(out(sh, 'NAME=web; echo "host: ${NAME}-01"'), 'host: web-01\n');
    assert.equal(out(sh, 'echo "I am $(whoami) on `hostname`"'), 'I am analyst on lab-01\n');
    assert.equal(out(sh, 'echo -e "a\\tb"'), 'a\tb\n');
    assert.equal(out(sh, 'printf "%s=%d\\n" a 1 b 2'), 'a=1\nb=2\n');
    assert.equal(out(sh, 'false; echo $?'), '1\n');
  });
});

describe('users, time and identity', () => {
  test('whoami, id, groups, hostname, date and uname', () => {
    const sh = shell();
    assert.equal(out(sh, 'whoami'), 'analyst\n');
    assert.match(out(sh, 'id'), /^uid=1001\(analyst\) gid=1001\(analyst\) groups=1001\(analyst\),\d+\(adm\)\n$/);
    assert.equal(out(sh, 'groups'), 'analyst adm\n');
    assert.equal(out(sh, 'hostname'), 'lab-01\n');
    assert.equal(out(sh, 'date'), 'Sat Mar 14 09:30:00 UTC 2026\n');
    assert.equal(out(sh, 'date +%F'), '2026-03-14\n');
    assert.match(out(sh, 'uname -a'), /^Linux lab-01 /);
  });
  test('sudo follows the scenario sudoers rules', () => {
    const sh = shell();
    assert.match(sh.run('sudo -l').stdout, /\(root\) NOPASSWD: \/usr\/bin\/cat \/etc\/shadow/);
    assert.match(out(sh, 'sudo cat /etc/shadow'), /^root:/);
    assert.match(sh.run('sudo ls /root').stderr, /not allowed to execute/);
    assert.match(sh.run('sudo -i').stderr, /not allowed/);
    assert.equal(out(sh, 'whoami'), 'analyst\n');
    const other = shell(Object.assign(base(), { user: 'bob', cwd: '/home/bob' }));
    assert.match(other.run('sudo id').stderr, /not in the sudoers file/);
    assert.match(sh.run('ss -tnp').stderr, /needs root/);
    assert.match(out(sh, 'sudo ss -tnp'), /198\.51\.100\.23:4444/);
  });
  test('sudo stops reading its own options at the command', () => {
    const sh = shell(Object.assign(base(), { sudoers: { analyst: ['ALL'] } }));
    assert.equal(out(sh, 'sudo grep -c Failed /var/log/auth.log'), '1\n');
    sh.run('sudo -i');
    assert.equal(out(sh, 'whoami'), 'root\n');
    assert.equal(sh.prompt(), 'root@lab-01:~# ');
    sh.run('exit');
    assert.equal(out(sh, 'whoami'), 'analyst\n');
  });
  test('su asks for the password and checks it against the salted hash', () => {
    const sh = shell();
    const r = sh.run('su bob');
    assert.deepEqual(r.prompt, { text: 'Password: ', secret: true });
    assert.match(sh.run('wrong').stderr, /Authentication failure/);
    sh.run('su - bob');
    sh.run('Passw0rd');
    assert.equal(out(sh, 'whoami'), 'bob\n');
    assert.equal(sh.cwd, '/home/bob');
    assert.ok(!sh.history.includes('Passw0rd'), 'passwords never go into the history');
    sh.run('exit');
    assert.equal(out(sh, 'whoami'), 'analyst\n');
  });
});

describe('changing files', () => {
  test('chmod octal and symbolic update ls -l', () => {
    const sh = shell();
    sh.run('touch t.sh && chmod 750 t.sh');
    assert.match(out(sh, 'ls -l t.sh'), /^-rwxr-x--- /);
    sh.run('chmod u-x,g+w,o=r t.sh');
    assert.match(out(sh, 'ls -l t.sh'), /^-rw-rwxr-- /);
    sh.run('chmod +x t.sh');
    assert.match(out(sh, 'ls -l t.sh'), /^-rwxrwxr-x /);
    sh.run('chmod -x t.sh');
    assert.match(out(sh, 'ls -l t.sh'), /^-rw-rw-r-- /);
    sh.run('chmod u+s t.sh');
    assert.match(out(sh, 'ls -l t.sh'), /^-rwSrw-r-- /);
    assert.match(sh.run('chmod 777 /opt/old.sh').stderr, /Operation not permitted/);
  });
  test('chown works only as root', () => {
    const sh = shell(Object.assign(base(), { sudoers: { analyst: ['ALL'] } }));
    sh.run('touch f');
    assert.match(sh.run('chown bob f').stderr, /Operation not permitted/);
    sh.run('sudo chown bob:adm f');
    assert.match(out(sh, 'ls -l f'), / bob adm /);
    assert.match(sh.run('sudo chown nobody2 f').stderr, /invalid user/);
  });
  test('touch, mkdir -p, cp, mv, rm and rmdir', () => {
    const sh = shell();
    sh.run('mkdir -p case/evidence && touch case/evidence/a.txt');
    assert.equal(out(sh, 'ls case/evidence'), 'a.txt\n');
    sh.run('cp access.log case/ && mv case/access.log case/web.log');
    assert.equal(out(sh, 'wc -l case/web.log'), '5 case/web.log\n');
    sh.run('cp -r case case2');
    assert.equal(out(sh, 'find case2 -type f'), 'case2/evidence/a.txt\ncase2/web.log\n');
    assert.match(sh.run('rm case').stderr, /Is a directory/);
    sh.run('rm -r case2 && rm case/web.log && rm case/evidence/a.txt && rmdir case/evidence');
    assert.equal(out(sh, 'ls case'), '');
    assert.match(sh.run('mkdir /etc/x').stderr, /Permission denied/);
    assert.match(sh.run('rm -rf /').stderr, /dangerous/);
    assert.match(sh.run('touch /opt/new').stderr, /Permission denied/);
  });
  test('redirects > >> 2> 2>&1 and pipes into tee', () => {
    const sh = shell();
    sh.run('echo one > r.txt; echo two >> r.txt');
    assert.equal(out(sh, 'cat r.txt'), 'one\ntwo\n');
    sh.run('cat /etc/shadow 2> err.txt');
    assert.match(out(sh, 'cat err.txt'), /Permission denied/);
    assert.match(out(sh, 'cat /etc/shadow 2>&1 | wc -l'), /^1\n$/);
    assert.equal(sh.run('cat /etc/shadow 2>/dev/null').stderr, '');
    assert.equal(out(sh, 'echo hi | tee t.txt'), 'hi\n');
    assert.equal(out(sh, 'cat < t.txt'), 'hi\n');
    assert.match(sh.run('echo x > /etc/passwd').stderr, /Permission denied/);
  });
  test('&&, || and ; respect exit codes', () => {
    const sh = shell();
    assert.equal(out(sh, 'false && echo no; echo yes'), 'yes\n');
    assert.equal(out(sh, 'false || echo fallback'), 'fallback\n');
    assert.equal(out(sh, 'true && echo ok || echo bad'), 'ok\n');
  });
  test('globbing with * ? and [] and hidden files', () => {
    const sh = shell();
    assert.equal(out(sh, 'echo /opt/*.sh'), '/opt/old.sh /opt/run.sh\n');
    assert.equal(out(sh, 'echo /opt/?un.sh'), '/opt/run.sh\n');
    assert.equal(out(sh, 'echo /opt/[or]*'), '/opt/old.sh /opt/run.sh\n');
    assert.equal(out(sh, 'echo *.nothing'), '*.nothing\n');
    assert.doesNotMatch(out(sh, 'echo *'), /\.hidden/);
    assert.match(out(sh, 'echo .h*'), /\.hidden/);
    assert.equal(out(sh, "echo '*.log'"), '*.log\n');
    assert.equal(out(sh, 'wc -l *.log'), '5 access.log\n');
  });
});

describe('hashes and encodings', () => {
  const vectors = ['', 'abc', 'hello\n', 'The quick brown fox jumps over the lazy dog', 'é ü 漢字 🔐', 'x'.repeat(1000)];
  test('sha256, sha1 and md5 match node:crypto', () => {
    for (const v of vectors) {
      for (const [fn, alg] of [[T.sha256, 'sha256'], [T.sha1, 'sha1'], [T.md5, 'md5']]) {
        assert.equal(fn(v), createHash(alg).update(v, 'utf8').digest('hex'), `${alg}(${JSON.stringify(v.slice(0, 20))})`);
      }
    }
    const bytes = new Uint8Array(300).map((_, i) => (i * 37) & 255);
    assert.equal(T.sha256(bytes), createHash('sha256').update(bytes).digest('hex'));
  });
  test('sha256sum, md5sum, sha1sum and sha256sum -c', () => {
    const sh = shell();
    const expect = createHash('sha256').update('Check the logs.\n').digest('hex');
    assert.equal(out(sh, 'sha256sum notes/today.txt'), `${expect}  notes/today.txt\n`);
    assert.equal(out(sh, 'echo -n abc | md5sum'), '900150983cd24fb0d6963f7d28e17f72  -\n');
    assert.equal(out(sh, 'echo -n abc | sha1sum'), 'a9993e364706816aba3e25717850c26c9cd0d89d  -\n');
    sh.run('sha256sum notes/today.txt access.log > SUMS');
    assert.equal(out(sh, 'sha256sum -c SUMS'), 'notes/today.txt: OK\naccess.log: OK\n');
    sh.run('echo tampered >> access.log');
    const r = sh.run('sha256sum -c SUMS');
    assert.match(r.stdout, /access\.log: FAILED/);
    assert.match(r.stderr, /1 computed checksum did NOT match/);
  });
  test('base64 encode and decode, binary safe', () => {
    const sh = shell();
    assert.equal(out(sh, 'echo hello | base64'), 'aGVsbG8K\n');
    assert.equal(out(sh, 'echo aGVsbG8K | base64 -d'), 'hello\n');
    assert.equal(out(sh, 'base64 /tmp/bin.dat | base64 -d | sha256sum'), out(sh, 'sha256sum < /tmp/bin.dat'));
    assert.match(sh.run('echo "%%%" | base64 -d').stderr, /invalid input/);
    assert.equal(T.unseal(T.seal('IKS{lab}', 'abc'), 'abc'), 'IKS{lab}');
    assert.notEqual(T.seal('IKS{lab}', 'abc'), T.b64encode(new TextEncoder().encode('IKS{lab}')));
  });
});

describe('shell features', () => {
  test('history, help, man, clear and unknown commands', () => {
    const sh = shell();
    sh.run('pwd');
    sh.run('whoami');
    assert.equal(out(sh, 'history'), '    1  pwd\n    2  whoami\n    3  history\n');
    assert.match(out(sh, 'help'), /grep/);
    assert.match(out(sh, 'man grep'), /^grep /);
    assert.match(out(sh, 'ls --help'), /^Usage: ls/);
    assert.equal(sh.run('clear').clear, true);
    const r = sh.run('frobnicate');
    assert.equal(r.code, 127);
    assert.match(r.stderr, /command not found\nHint: type 'help'/);
    assert.match(sh.run('nmap 10.0.0.1').stderr, /not available in this browser lab/);
    assert.match(sh.run('/opt/run.sh').stderr, /running programs and scripts is switched off/);
    assert.match(sh.run('echo "unclosed').stderr, /unexpected EOF/);
    assert.match(sh.run('ls |').stderr, /syntax error/);
    sh.run('history -c');
    assert.equal(sh.history.length, 0);
  });
  test('fixtures answer live-system commands, exact lines first', () => {
    const sh = shell();
    assert.match(out(sh, 'ps aux | grep agent'), /deploy 2290 \/tmp\/\.x\/agent/);
    assert.match(sh.run('last').stderr, /no live data/);
    assert.match(out(sh, 'ps'), /PID TTY/);
  });
  test('tab completion of commands and paths', () => {
    const sh = shell();
    assert.equal(sh.complete('whoa').line, 'whoami ');
    assert.equal(sh.complete('cat note').line, 'cat notes/');
    assert.equal(sh.complete('cat notes/to').line, 'cat notes/today.txt ');
    assert.deepEqual(sh.complete('ls /opt/').options, ['/opt/old.sh', '/opt/run.sh']);
    assert.equal(sh.complete('cat ~/acc').line, 'cat ~/access.log ');
  });
  test('snapshot and restore keep files, cwd and history; other scenarios are ignored', () => {
    const sh = shell();
    sh.run('mkdir -p work && echo found > work/ioc.txt && chmod 600 work/ioc.txt && rm users.csv && cd work');
    const snap = JSON.parse(JSON.stringify(sh.snapshot()));
    const again = shell();
    assert.equal(again.restore(snap), true);
    assert.equal(again.cwd, '/home/analyst/work');
    assert.equal(out(again, 'cat ioc.txt'), 'found\n');
    assert.match(out(again, 'ls -l ioc.txt'), /^-rw------- /);
    assert.match(again.run('cat ../users.csv').stderr, /No such file/);
    assert.equal(again.history[0], 'mkdir -p work && echo found > work/ioc.txt && chmod 600 work/ioc.txt && rm users.csv && cd work');
    const other = shell(Object.assign(base(), { id: 'other' }));
    assert.equal(other.restore(snap), false);
  });
  test('large files stay fast (2 MB)', () => {
    const lines = [];
    for (let i = 0; i < 25000; i++) lines.push(`2026-03-14T02:${String(i % 60).padStart(2, '0')}:00Z 10.0.${i % 250}.${i % 7} GET /p/${i} ${i % 13 === 0 ? 404 : 200} ${1000 + i}`);
    const sc = base();
    sc.files['/var/log/big.log'] = { lines };
    const sh = shell(sc);
    const t0 = Date.now();
    assert.equal(out(sh, 'grep -c " 404 " /var/log/big.log'), String(lines.filter((l) => l.includes(' 404 ')).length) + '\n');
    assert.equal(out(sh, "awk '{print $2}' /var/log/big.log | sort | uniq -c | sort -rn | wc -l"), '1750\n');
    assert.equal(out(sh, 'sha256sum /var/log/big.log').split(' ')[0], createHash('sha256').update(lines.join('\n') + '\n').digest('hex'));
    assert.ok(Date.now() - t0 < 4000, 'commands over 2 MB took ' + (Date.now() - t0) + ' ms');
  });
  test('input is interpreted, never evaluated as JavaScript', () => {
    const sh = shell();
    globalThis.__pwned = false;
    sh.run('echo $(globalThis.__pwned = true)');
    sh.run("awk 'BEGIN { constructor.constructor(\"globalThis.__pwned = true\")() }'");
    sh.run('echo "${constructor}"');
    assert.equal(globalThis.__pwned, false);
  });
});

describe('the example scenario', () => {
  test('a fellow can investigate the brute force end to end', () => {
    const sh = new T.Shell(example, { clock: () => Date.parse(example.now) });
    assert.match(out(sh, 'cat notes.txt'), /INC-0142/);
    const top = out(sh, "grep 'Failed password' /var/log/auth.log | awk '{print $(NF-3)}' | sort | uniq -c | sort -rn | head -1");
    assert.match(top, /^\s+\d+ 203\.0\.113\.77\n$/);
    assert.match(out(sh, "grep 'Accepted password' /var/log/auth.log"), /Accepted password for deploy from 203\.0\.113\.77/);
    assert.match(out(sh, 'cat /etc/crontab'), /\/opt\/scripts\/backup\.sh/);
    assert.match(out(sh, 'ls -l /opt/scripts'), /^-rwxrwxrwx 1 root root .* backup\.sh$/m);
    assert.match(out(sh, 'find / -perm -o+w -type f 2>/dev/null'), /\/opt\/scripts\/backup\.sh/);
    assert.match(out(sh, 'ls -la /tmp/.cache/.x'), /agent/);
    assert.match(out(sh, 'file /tmp/.cache/.x/agent'), /ELF 64-bit/);
    assert.match(out(sh, 'strings /tmp/.cache/.x/agent'), /sync-update\.example:4444/);
    assert.match(sh.run('cat /home/deploy/.bash_history').stderr, /Permission denied/);
    assert.match(out(sh, 'sudo cat /home/deploy/.bash_history'), /chmod \+x \.cache\/\.x\/agent/);
    assert.match(out(sh, 'sudo crontab -l -u deploy'), /@reboot \/tmp\/\.cache\/\.x\/agent/);
    assert.match(out(sh, 'ps aux | grep agent'), /deploy\s+2290/);
    assert.match(out(sh, 'sudo ss -tnp'), /198\.51\.100\.23:4444 users:\(\("agent"/);
    assert.match(out(sh, 'sudo sha256sum /tmp/.cache/.x/agent'), /^[0-9a-f]{64}  \/tmp\/\.cache\/\.x\/agent\n$/);
    assert.match(sh.run('sudo rm /tmp/.cache/.x/agent').stderr, /not allowed/);
  });
});
