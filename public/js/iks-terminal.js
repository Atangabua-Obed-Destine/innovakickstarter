/*
 * IKS lab terminal: a simulated Linux shell that runs entirely in the fellow's browser.
 *
 * Nothing is executed on a server and nothing the fellow types is ever eval'd: command lines
 * are tokenised, parsed and interpreted by this file over a virtual filesystem loaded from a
 * public scenario JSON (see docs at the bottom of this file and the example under
 * public/course-files/cybersecurity/labs/). Hashes are computed in plain JavaScript, so the
 * terminal also works where WebCrypto is unavailable.
 *
 *   IksTerminal.Shell     the shell (no DOM): new Shell(scenario).run('ls -la') -> {stdout, stderr, code, chunks}
 *   IksTerminal.mount     the terminal UI: mount(element, {scenarioUrl, storageKey})
 *   IksTerminal.storedHistory(storageKey)  the commands typed in a saved session (for evidence)
 *   IksTerminal.seal(text, scenarioId)     obfuscate a file for "sealed" scenario content
 */
(function (root) {
  'use strict';

  const SNAPSHOT_VERSION = 1;
  const MAX_HISTORY = 1000;
  const MAX_OUTPUT_LINES = 2000;

  // ======================================================================= bytes and text
  const enc = new TextEncoder();
  const dec = new TextDecoder('utf-8');
  const isBytes = (d) => d instanceof Uint8Array;
  const toText = (d) => (d == null ? '' : isBytes(d) ? dec.decode(d) : String(d));
  const toBytes = (d) => (isBytes(d) ? d : enc.encode(d == null ? '' : String(d)));
  const hexOf = (bytes) => { let s = ''; for (let i = 0; i < bytes.length; i++) s += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16); return s; };
  function concatData(a, b) {
    if (!isBytes(a) && !isBytes(b)) return String(a || '') + String(b || '');
    const x = toBytes(a), y = toBytes(b), o = new Uint8Array(x.length + y.length);
    o.set(x); o.set(y, x.length);
    return o;
  }
  function splitLines(text) {
    if (text === '') return [];
    const lines = text.split('\n');
    if (lines[lines.length - 1] === '') lines.pop();
    return lines;
  }
  const joinLines = (lines) => (lines.length ? lines.join('\n') + '\n' : '');
  const isBinary = (d) => isBytes(d) && !looksText(d);
  function looksText(bytes) {
    const n = Math.min(bytes.length, 4096);
    for (let i = 0; i < n; i++) if (bytes[i] === 0) return false;
    try { new TextDecoder('utf-8', { fatal: true }).decode(bytes.subarray(0, n === bytes.length ? n : Math.max(0, n - 4))); return true; } catch (e) { return false; }
  }

  // ======================================================================= hashes (pure JS)
  function padWords(b, littleEndian) {
    const l = b.length, words = new Uint32Array(((l + 9 + 63) >> 6) << 4);
    for (let i = 0; i < l; i++) words[i >> 2] |= b[i] << (littleEndian ? (i & 3) * 8 : 24 - (i & 3) * 8);
    words[l >> 2] |= 0x80 << (littleEndian ? (l & 3) * 8 : 24 - (l & 3) * 8);
    const lo = (l * 8) >>> 0, hi = Math.floor(l / 0x20000000);
    if (littleEndian) { words[words.length - 2] = lo; words[words.length - 1] = hi; } else { words[words.length - 1] = lo; words[words.length - 2] = hi; }
    return words;
  }
  const K256 = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3,
    0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174, 0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967, 0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13,
    0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208,
    0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
  const rotr = (x, n) => (x >>> n) | (x << (32 - n));
  function sha256(data) {
    const words = padWords(toBytes(data), false), w = new Uint32Array(64);
    const H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
    for (let off = 0; off < words.length; off += 16) {
      for (let t = 0; t < 16; t++) w[t] = words[off + t];
      for (let t = 16; t < 64; t++) {
        const x = w[t - 15], y = w[t - 2];
        w[t] = w[t - 16] + (rotr(x, 7) ^ rotr(x, 18) ^ (x >>> 3)) + w[t - 7] + (rotr(y, 17) ^ rotr(y, 19) ^ (y >>> 10));
      }
      let a = H[0], b = H[1], c = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
      for (let t = 0; t < 64; t++) {
        const t1 = (h + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + ((e & f) ^ (~e & g)) + K256[t] + w[t]) >>> 0;
        const t2 = ((rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) >>> 0;
        h = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
      }
      H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0;
      H[4] = (H[4] + e) >>> 0; H[5] = (H[5] + f) >>> 0; H[6] = (H[6] + g) >>> 0; H[7] = (H[7] + h) >>> 0;
    }
    return H.map((x) => x.toString(16).padStart(8, '0')).join('');
  }
  function sha1(data) {
    const words = padWords(toBytes(data), false), w = new Uint32Array(80);
    const H = [0x67452301, 0xefcdab89, 0x98badcfe, 0x10325476, 0xc3d2e1f0];
    for (let off = 0; off < words.length; off += 16) {
      for (let t = 0; t < 16; t++) w[t] = words[off + t];
      for (let t = 16; t < 80; t++) { const x = w[t - 3] ^ w[t - 8] ^ w[t - 14] ^ w[t - 16]; w[t] = (x << 1) | (x >>> 31); }
      let a = H[0], b = H[1], c = H[2], d = H[3], e = H[4];
      for (let t = 0; t < 80; t++) {
        let f, k;
        if (t < 20) { f = (b & c) | (~b & d); k = 0x5a827999; } else if (t < 40) { f = b ^ c ^ d; k = 0x6ed9eba1; } else if (t < 60) { f = (b & c) | (b & d) | (c & d); k = 0x8f1bbcdc; } else { f = b ^ c ^ d; k = 0xca62c1d6; }
        const tmp = (((a << 5) | (a >>> 27)) + f + e + k + w[t]) >>> 0;
        e = d; d = c; c = ((b << 30) | (b >>> 2)) >>> 0; b = a; a = tmp;
      }
      H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0; H[4] = (H[4] + e) >>> 0;
    }
    return H.map((x) => x.toString(16).padStart(8, '0')).join('');
  }
  const MD5_S = [7, 12, 17, 22, 7, 12, 17, 22, 7, 12, 17, 22, 7, 12, 17, 22, 5, 9, 14, 20, 5, 9, 14, 20, 5, 9, 14, 20, 5, 9, 14, 20,
    4, 11, 16, 23, 4, 11, 16, 23, 4, 11, 16, 23, 4, 11, 16, 23, 6, 10, 15, 21, 6, 10, 15, 21, 6, 10, 15, 21, 6, 10, 15, 21];
  const MD5_K = Array.from({ length: 64 }, (_, i) => Math.floor(Math.abs(Math.sin(i + 1)) * 4294967296) >>> 0);
  function md5(data) {
    const words = padWords(toBytes(data), true);
    let a0 = 0x67452301, b0 = 0xefcdab89, c0 = 0x98badcfe, d0 = 0x10325476;
    for (let off = 0; off < words.length; off += 16) {
      let A = a0, B = b0, C = c0, D = d0;
      for (let i = 0; i < 64; i++) {
        let F, g;
        if (i < 16) { F = (B & C) | (~B & D); g = i; } else if (i < 32) { F = (D & B) | (~D & C); g = (5 * i + 1) % 16; } else if (i < 48) { F = B ^ C ^ D; g = (3 * i + 5) % 16; } else { F = C ^ (B | ~D); g = (7 * i) % 16; }
        F = (F + A + MD5_K[i] + words[off + g]) >>> 0;
        A = D; D = C; C = B; B = (B + ((F << MD5_S[i]) | (F >>> (32 - MD5_S[i])))) >>> 0;
      }
      a0 = (a0 + A) >>> 0; b0 = (b0 + B) >>> 0; c0 = (c0 + C) >>> 0; d0 = (d0 + D) >>> 0;
    }
    return [a0, b0, c0, d0].map((x) => [0, 8, 16, 24].map((s) => ((x >>> s) & 255).toString(16).padStart(2, '0')).join('')).join('');
  }

  // ======================================================================= base64 and sealing
  const B64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
  function b64encode(bytes) {
    const parts = [];
    for (let i = 0; i < bytes.length; i += 3) {
      const n = (bytes[i] << 16) | ((bytes[i + 1] || 0) << 8) | (bytes[i + 2] || 0);
      parts.push(B64[(n >> 18) & 63] + B64[(n >> 12) & 63] + (i + 1 < bytes.length ? B64[(n >> 6) & 63] : '=') + (i + 2 < bytes.length ? B64[n & 63] : '='));
    }
    return parts.join('');
  }
  function b64decode(str) {
    const s = String(str).replace(/[\s]/g, '').replace(/-/g, '+').replace(/_/g, '/').replace(/=+$/, '');
    if (!/^[A-Za-z0-9+/]*$/.test(s) || s.length % 4 === 1) return null;
    const out = new Uint8Array(Math.floor(s.length * 3 / 4));
    let o = 0;
    for (let i = 0; i < s.length; i += 4) {
      const n = (B64.indexOf(s[i]) << 18) | (B64.indexOf(s[i + 1]) << 12) | ((i + 2 < s.length ? B64.indexOf(s[i + 2]) : 0) << 6) | (i + 3 < s.length ? B64.indexOf(s[i + 3]) : 0);
      out[o++] = (n >> 16) & 255;
      if (i + 2 < s.length) out[o++] = (n >> 8) & 255;
      if (i + 3 < s.length) out[o++] = n & 255;
    }
    return out.subarray(0, o);
  }
  function keystream(key, n) {
    let h = 2166136261;
    for (let i = 0; i < key.length; i++) { h ^= key.charCodeAt(i); h = Math.imul(h, 16777619) >>> 0; }
    let x = h || 1;
    const out = new Uint8Array(n);
    for (let i = 0; i < n; i++) { x ^= x << 13; x >>>= 0; x ^= x >>> 17; x ^= x << 5; x >>>= 0; out[i] = x & 255; }
    return out;
  }
  /** Obfuscates a text so it does not show up when someone reads the scenario JSON. Not encryption. */
  function seal(text, key) {
    const b = toBytes(text), k = keystream(String(key), b.length), o = new Uint8Array(b.length);
    for (let i = 0; i < b.length; i++) o[i] = b[i] ^ k[i];
    return b64encode(o);
  }
  function unseal(sealed, key) {
    const b = b64decode(sealed) || new Uint8Array(0), k = keystream(String(key), b.length), o = new Uint8Array(b.length);
    for (let i = 0; i < b.length; i++) o[i] = b[i] ^ k[i];
    return looksText(o) ? dec.decode(o) : o;
  }

  // ======================================================================= errors
  const FS_MSG = { ENOENT: 'No such file or directory', EACCES: 'Permission denied', ENOTDIR: 'Not a directory', EISDIR: 'Is a directory',
    EEXIST: 'File exists', ENOTEMPTY: 'Directory not empty', EPERM: 'Operation not permitted', EINVAL: 'Invalid argument' };
  class ShellError extends Error {}
  class CmdError extends Error { constructor(msg, code) { super(msg); this.code = code == null ? 1 : code; } }
  class FsError extends Error { constructor(code, path) { super(FS_MSG[code] || code); this.fs = code; this.path = path; } }

  // ======================================================================= filesystem nodes and modes
  let inodeSeq = 131000;
  function mkNode(t, meta, data) {
    const n = { t, mode: meta.mode, owner: meta.owner, group: meta.group, mtime: meta.mtime, ino: ++inodeSeq };
    if (t === 'd') n.kids = new Map(); else { n.data = data == null ? '' : data; n.size = null; }
    return n;
  }
  function nodeSize(n) {
    if (n.t === 'd') return 4096;
    if (n.size == null) n.size = isBytes(n.data) ? n.data.length : enc.encode(n.data).length;
    return n.size;
  }
  function setData(n, d) { n.data = d; n.size = null; }
  function parseMode(m, fallback) {
    if (m == null || m === '') return fallback;
    const v = parseInt(String(m), 8);
    return isNaN(v) ? fallback : v & 0o7777;
  }
  function parseTime(t, fallback) {
    if (t == null || t === '') return fallback;
    if (typeof t === 'number') return t;
    const v = Date.parse(t);
    return isNaN(v) ? fallback : v;
  }
  function modeString(n) {
    const m = n.mode;
    const tri = (r, w, x, sp, spc) => (m & r ? 'r' : '-') + (m & w ? 'w' : '-') + (m & sp ? (m & x ? spc : spc.toUpperCase()) : (m & x ? 'x' : '-'));
    return (n.t === 'd' ? 'd' : '-') + tri(0o400, 0o200, 0o100, 0o4000, 's') + tri(0o40, 0o20, 0o10, 0o2000, 's') + tri(0o4, 0o2, 0o1, 0o1000, 't');
  }
  /** chmod-style mode change: octal ("640") or symbolic ("u+x,go-w", "a=r", "+x"). */
  function applyMode(spec, cur, isDir) {
    if (/^[0-7]{1,4}$/.test(spec)) return parseInt(spec, 8);
    let m = cur;
    for (const clause of spec.split(',')) {
      const c = /^([ugoa]*)((?:[-+=][rwxXst]*)+)$/.exec(clause);
      if (!c) throw new CmdError(`invalid mode: '${spec}'`);
      const who = c[1] || 'a';
      let mask = 0;
      if (who.includes('u') || who.includes('a')) mask |= 0o4700;
      if (who.includes('g') || who.includes('a')) mask |= 0o2070;
      if (who.includes('o') || who.includes('a')) mask |= 0o1007;
      const re = /([-+=])([rwxXst]*)/g;
      let op;
      while ((op = re.exec(c[2]))) {
        let bits = 0;
        for (const p of op[2]) {
          if (p === 'r') bits |= 0o444;
          else if (p === 'w') bits |= 0o222;
          else if (p === 'x') bits |= 0o111;
          else if (p === 'X') { if (isDir || (m & 0o111)) bits |= 0o111; }
          else if (p === 's') bits |= 0o6000;
          else if (p === 't') bits |= 0o1000;
        }
        bits &= mask;
        if (op[1] === '+') m |= bits;
        else if (op[1] === '-') m &= ~bits;
        else m = (m & ~mask) | bits;
      }
    }
    return m & 0o7777;
  }

  // ======================================================================= dates
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const p2 = (n) => String(n).padStart(2, '0');
  function fmtDate(ms, fmt) {
    const d = new Date(ms);
    const map = {
      Y: d.getUTCFullYear(), m: p2(d.getUTCMonth() + 1), d: p2(d.getUTCDate()), e: String(d.getUTCDate()).padStart(2, ' '), H: p2(d.getUTCHours()),
      M: p2(d.getUTCMinutes()), S: p2(d.getUTCSeconds()), a: DAYS[d.getUTCDay()], A: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][d.getUTCDay()],
      b: MONTHS[d.getUTCMonth()], h: MONTHS[d.getUTCMonth()], s: Math.floor(ms / 1000), Z: 'UTC', z: '+0000', y: p2(d.getUTCFullYear() % 100), n: '\n', t: '\t', '%': '%',
      j: String(Math.floor((ms - Date.UTC(d.getUTCFullYear(), 0, 1)) / 86400000) + 1).padStart(3, '0'), u: d.getUTCDay() || 7,
    };
    map.F = `${map.Y}-${map.m}-${map.d}`; map.T = `${map.H}:${map.M}:${map.S}`; map.D = `${map.m}/${map.d}/${map.y}`; map.R = `${map.H}:${map.M}`;
    return fmt.replace(/%([a-zA-Z%])/g, (all, k) => (map[k] !== undefined ? String(map[k]) : all));
  }
  const defaultDate = (ms) => fmtDate(ms, '%a %b %e %H:%M:%S %Z %Y');
  const isoTime = (ms) => fmtDate(ms, '%Y-%m-%d %H:%M:%S') + '.000000000 +0000';

  // ======================================================================= regular expressions (POSIX -> JS)
  const POSIX_CLASS = { alpha: 'A-Za-z', digit: '0-9', alnum: 'A-Za-z0-9', upper: 'A-Z', lower: 'a-z', space: ' \\t\\n\\r\\f\\v', blank: ' \\t',
    punct: '!-\\/:-@\\[-`{-~', xdigit: '0-9A-Fa-f', print: ' -~', graph: '!-~', cntrl: '\\x00-\\x1f\\x7f', word: 'A-Za-z0-9_' };
  function posixToJs(p, ere) {
    let out = '', i = 0;
    while (i < p.length) {
      const c = p[i];
      if (c === '[') {
        let j = i + 1, body = '';
        if (p[j] === '^') { body += '^'; j++; }
        if (p[j] === ']') { body += '\\]'; j++; }
        while (j < p.length && p[j] !== ']') {
          if (p[j] === '[' && p[j + 1] === ':') {
            const k = p.indexOf(':]', j + 2);
            if (k > 0) { body += POSIX_CLASS[p.slice(j + 2, k)] || ''; j = k + 2; continue; }
          }
          if (p[j] === '\\') { body += '\\' + (p[j + 1] || '\\'); j += 2; continue; }
          if (p[j] === '[') { body += '\\['; j++; continue; }
          body += p[j++];
        }
        if (j >= p.length) throw new CmdError('Unmatched [, [^, [:, [., or [=', 2);
        out += '[' + body + ']';
        i = j + 1;
        continue;
      }
      if (c === '\\') {
        const n = p[i + 1];
        i += 2;
        if (n === undefined) { out += '\\\\'; continue; }
        if (!ere && '(){}|+?'.includes(n)) { out += n; continue; }
        if (n === '<' || n === '>') { out += '\\b'; continue; }
        out += '\\' + n;
        continue;
      }
      if (!ere && '(){}|+?'.includes(c)) { out += '\\' + c; i++; continue; }
      if (c === '*' && (out === '' || out === '^' || out.endsWith('(') || out.endsWith('|'))) { out += '\\*'; i++; continue; }
      if (ere && c === '{' && !/^\{\d+(,\d*)?\}/.test(p.slice(i))) { out += '\\{'; i++; continue; }
      out += c;
      i++;
    }
    return out;
  }
  function makeRegex(src, flags) {
    try { return new RegExp(src, flags); } catch (e) { throw new CmdError('invalid regular expression: ' + String(e.message || '').replace(/^Invalid regular expression: /, ''), 2); }
  }
  const escapeRe = (s) => s.replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&');
  function globToRe(seg, flags) {
    let s = '^';
    for (let i = 0; i < seg.length; i++) {
      const c = seg[i];
      if (c === '*') s += '.*';
      else if (c === '?') s += '.';
      else if (c === '[') {
        const j = seg.indexOf(']', i + 2);
        if (j < 0) { s += '\\['; continue; }
        let body = seg.slice(i + 1, j);
        if (body[0] === '!') body = '^' + body.slice(1);
        s += '[' + body.replace(/\\/g, '\\\\') + ']';
        i = j;
      } else s += escapeRe(c);
    }
    return new RegExp(s + '$', flags || '');
  }

  // ======================================================================= printf-style formatting
  function gFormat(n, p) {
    if (!isFinite(n)) return String(n);
    if (n === 0) return '0';
    p = p || 1;
    const e = Math.floor(Math.log10(Math.abs(n)));
    let s;
    if (e < -4 || e >= p) {
      s = n.toExponential(p - 1).replace(/\.?0+e/, 'e');
      return s.replace(/e([+-])(\d)$/, 'e$10$2');
    }
    s = n.toFixed(Math.max(0, p - 1 - e));
    return s.includes('.') ? s.replace(/\.?0+$/, '') : s;
  }
  function formatPrintf(fmt, args, num, str) {
    let out = '', ai = 0, i = 0;
    const next = () => args[ai++];
    while (i < fmt.length) {
      const c = fmt[i];
      if (c !== '%') { out += c; i++; continue; }
      const m = /^%([-+ 0#]*)(\*|\d+)?(?:\.(\*|\d+))?([diouxXeEfgGcs%])/.exec(fmt.slice(i));
      if (!m) { out += c; i++; continue; }
      i += m[0].length;
      const flags = m[1], conv = m[4];
      if (conv === '%') { out += '%'; continue; }
      const width = m[2] === '*' ? num(next()) : (m[2] ? +m[2] : 0);
      const prec = m[3] === '*' ? num(next()) : (m[3] !== undefined ? +m[3] : undefined);
      const arg = next();
      let s, sign = '';
      if ('di'.includes(conv)) { const n = Math.trunc(num(arg)); s = String(Math.abs(n)); if (prec !== undefined) s = s.padStart(prec, '0'); sign = n < 0 ? '-' : flags.includes('+') ? '+' : flags.includes(' ') ? ' ' : ''; }
      else if (conv === 'o') s = (Math.trunc(num(arg)) >>> 0).toString(8);
      else if (conv === 'u') s = String(Math.trunc(num(arg)) >>> 0);
      else if ('xX'.includes(conv)) { s = (Math.trunc(num(arg)) >>> 0).toString(16); if (conv === 'X') s = s.toUpperCase(); }
      else if ('eEfgG'.includes(conv)) {
        const n = num(arg), pr = prec === undefined ? 6 : prec;
        s = conv === 'f' ? Math.abs(n).toFixed(pr) : 'eE'.includes(conv) ? Math.abs(n).toExponential(pr).replace(/e([+-])(\d)$/, 'e$10$2') : gFormat(Math.abs(n), pr || 1);
        if ('EG'.includes(conv)) s = s.toUpperCase();
        sign = n < 0 ? '-' : flags.includes('+') ? '+' : flags.includes(' ') ? ' ' : '';
      }
      else if (conv === 'c') s = typeof arg === 'number' ? String.fromCharCode(arg) : str(arg == null ? '' : arg).charAt(0);
      else { s = str(arg == null ? '' : arg); if (prec !== undefined) s = s.slice(0, prec); }
      let full = sign + s;
      if (full.length < width) {
        if (flags.includes('-')) full = full.padEnd(width);
        else if (flags.includes('0') && conv !== 's' && conv !== 'c') full = sign + s.padStart(width - sign.length, '0');
        else full = full.padStart(width);
      }
      out += full;
    }
    return { text: out, used: ai };
  }
  function unescapeC(s) {
    return s.replace(/\\(x[0-9a-fA-F]{1,2}|0[0-7]{0,3}|[abefnrtv\\])/g, (all, e) => {
      if (e[0] === 'x') return String.fromCharCode(parseInt(e.slice(1), 16));
      if (e[0] === '0') return String.fromCharCode(parseInt(e, 8) || 0);
      return { a: '\x07', b: '\b', e: '\x1b', f: '\f', n: '\n', r: '\r', t: '\t', v: '\v', '\\': '\\' }[e];
    });
  }

  // ======================================================================= option parsing
  function getopts(args, spec) {
    const o = {}, rest = [];
    const flags = spec.flags || '', withArg = spec.withArg || '', multi = spec.multi || '', long = spec.long || {};
    for (let i = 0; i < args.length; i++) {
      const a = args[i];
      if (a === '--') { rest.push(...args.slice(i + 1)); break; }
      if (spec.numeric && /^-\d+$/.test(a)) { o.num = +a.slice(1); continue; }
      if (a.startsWith('--') && a.length > 2) {
        const eq = a.indexOf('='), name = eq > 0 ? a.slice(2, eq) : a.slice(2), key = long[name];
        if (!key) throw new CmdError(`unrecognized option '${a}'`, 2);
        if (withArg.includes(key)) { const v = eq > 0 ? a.slice(eq + 1) : args[++i]; if (v === undefined) throw new CmdError(`option '${a}' requires an argument`, 2); if (multi.includes(key)) (o[key] = o[key] || []).push(v); else o[key] = v; }
        else o[key] = true;
        continue;
      }
      if (a.length > 1 && a[0] === '-' && !(spec.stopAtNumber && /^-\d/.test(a))) {
        for (let j = 1; j < a.length; j++) {
          const f = a[j];
          if (withArg.includes(f)) {
            const v = j + 1 < a.length ? a.slice(j + 1) : args[++i];
            if (v === undefined) throw new CmdError(`option requires an argument -- '${f}'`, 2);
            if (multi.includes(f)) (o[f] = o[f] || []).push(v); else o[f] = v;
            break;
          }
          if (!flags.includes(f)) throw new CmdError(`invalid option -- '${f}'`, 2);
          o[f] = true;
        }
        continue;
      }
      if (spec.stopAtFirst) { rest.push(...args.slice(i)); break; }
      rest.push(a);
    }
    return { o, rest };
  }

  // ======================================================================= tokenizer and parser
  function tokenize(line) {
    const toks = [];
    let i = 0, word = null;
    const n = line.length;
    const ensure = () => { if (!word) word = { parts: [] }; return word; };
    const lit = (s, q) => {
      const w = ensure(), last = w.parts[w.parts.length - 1];
      if (last && last.k === 'lit' && last.q === q) last.s += s; else w.parts.push({ k: 'lit', s, q });
    };
    const endWord = () => { if (word) { toks.push({ type: 'word', word }); word = null; } };
    const findClose = (start) => {
      let depth = 1, j = start, q = null;
      for (; j < n; j++) {
        const c = line[j];
        if (q) { if (c === q) q = null; else if (c === '\\' && q === '"') j++; continue; }
        if (c === "'" || c === '"') q = c;
        else if (c === '\\') j++;
        else if (c === '(') depth++;
        else if (c === ')' && --depth === 0) return j;
      }
      throw new ShellError("bash: syntax error: unexpected end of file (missing ')')");
    };
    const dollar = (q) => {
      const c = line[i + 1];
      if (c === '(') {
        if (line[i + 2] === '(') throw new ShellError('bash: $(( )) arithmetic is not supported in this lab terminal');
        const j = findClose(i + 2);
        ensure().parts.push({ k: 'sub', cmd: line.slice(i + 2, j), q });
        i = j + 1;
        return;
      }
      if (c === '{') {
        const j = line.indexOf('}', i + 2);
        if (j < 0) throw new ShellError('bash: bad substitution');
        ensure().parts.push({ k: 'var', name: line.slice(i + 2, j), q });
        i = j + 1;
        return;
      }
      const m = /^([A-Za-z_][A-Za-z0-9_]*|[?$#0-9!@*])/.exec(line.slice(i + 1));
      if (m) { ensure().parts.push({ k: 'var', name: m[1], q }); i += 1 + m[1].length; return; }
      lit('$', q);
      i++;
    };
    while (i < n) {
      const c = line[i];
      if (c === ' ' || c === '\t' || c === '\n' || c === '\r') { endWord(); i++; continue; }
      if (c === '#' && !word) break;
      if (c === "'") {
        const j = line.indexOf("'", i + 1);
        if (j < 0) throw new ShellError("bash: unexpected EOF while looking for matching `''");
        lit(line.slice(i + 1, j), true);
        i = j + 1;
        continue;
      }
      if (c === '"') {
        lit('', true);
        i++;
        while (i < n && line[i] !== '"') {
          const d = line[i];
          if (d === '\\' && i + 1 < n && '$`"\\\n'.includes(line[i + 1])) { lit(line[i + 1], true); i += 2; continue; }
          if (d === '$') { dollar(true); continue; }
          if (d === '`') {
            const j = line.indexOf('`', i + 1);
            if (j < 0) throw new ShellError('bash: unexpected EOF while looking for matching ``\'');
            ensure().parts.push({ k: 'sub', cmd: line.slice(i + 1, j), q: true });
            i = j + 1;
            continue;
          }
          lit(d, true);
          i++;
        }
        if (i >= n) throw new ShellError('bash: unexpected EOF while looking for matching `"\'');
        i++;
        continue;
      }
      if (c === '\\') { if (i + 1 < n) lit(line[i + 1], true); i += 2; continue; }
      if (c === '$') { dollar(false); continue; }
      if (c === '`') {
        const j = line.indexOf('`', i + 1);
        if (j < 0) throw new ShellError('bash: unexpected EOF while looking for matching ``\'');
        ensure().parts.push({ k: 'sub', cmd: line.slice(i + 1, j), q: false });
        i = j + 1;
        continue;
      }
      if (c === '|') { endWord(); if (line[i + 1] === '|') { toks.push({ type: 'op', op: '||' }); i += 2; } else { toks.push({ type: 'op', op: '|' }); i++; } continue; }
      if (c === '&') {
        endWord();
        if (line[i + 1] === '&') { toks.push({ type: 'op', op: '&&' }); i += 2; continue; }
        if (line[i + 1] === '>') { i += 2; let op = '>'; if (line[i] === '>') { op = '>>'; i++; } toks.push({ type: 'redir', fd: 'both', op }); continue; }
        toks.push({ type: 'op', op: '&' });
        i++;
        continue;
      }
      if (c === ';') { endWord(); toks.push({ type: 'op', op: ';' }); i++; continue; }
      if (c === '>' || c === '<') {
        let fd = c === '>' ? 1 : 0;
        if (word && word.parts.length === 1 && word.parts[0].k === 'lit' && !word.parts[0].q && /^[0-9]$/.test(word.parts[0].s)) { fd = +word.parts[0].s; word = null; } else endWord();
        i++;
        let op = c;
        if (c === '>' && line[i] === '>') { op = '>>'; i++; }
        if (c === '>' && line[i] === '&') {
          i++;
          const m = /^[0-9]/.exec(line.slice(i));
          if (m) { toks.push({ type: 'redir', fd, op: 'dup', to: +m[0] }); i++; continue; }
          fd = 'both';
        }
        if (c === '<' && line[i] === '<') throw new ShellError('bash: here-documents (<<) are not supported in this lab terminal');
        toks.push({ type: 'redir', fd, op });
        continue;
      }
      if (c === '(' || c === ')') throw new ShellError(`bash: syntax error near unexpected token \`${c}' (subshells are not supported in this lab terminal)`);
      lit(c, false);
      i++;
    }
    endWord();
    return toks;
  }
  function parse(toks) {
    const seq = [];
    let cmd = { words: [], redirs: [] }, pipeline = [cmd], op = ';';
    const flush = (nextOp) => {
      const empty = pipeline.length === 1 && !cmd.words.length && !cmd.redirs.length;
      if (empty) {
        if (nextOp !== ';' || seq.length && op !== ';') throw new ShellError(`bash: syntax error near unexpected token \`${nextOp}'`);
      } else {
        if (!cmd.words.length && !cmd.redirs.length) throw new ShellError(`bash: syntax error near unexpected token \`${nextOp}'`);
        seq.push({ op, pipeline });
      }
      op = nextOp;
      cmd = { words: [], redirs: [] };
      pipeline = [cmd];
    };
    for (let k = 0; k < toks.length; k++) {
      const t = toks[k];
      if (t.type === 'word') cmd.words.push(t.word);
      else if (t.type === 'redir') {
        if (t.op === 'dup') { cmd.redirs.push(t); continue; }
        const target = toks[k + 1];
        if (!target || target.type !== 'word') throw new ShellError("bash: syntax error near unexpected token `newline'");
        cmd.redirs.push({ fd: t.fd, op: t.op, target: target.word });
        k++;
      } else if (t.op === '|') {
        if (!cmd.words.length) throw new ShellError("bash: syntax error near unexpected token `|'");
        cmd = { words: [], redirs: [] };
        pipeline.push(cmd);
      } else if (t.op === '&') {
        throw new ShellError('bash: background jobs (&) are not supported in this lab terminal');
      } else flush(t.op);
    }
    if (pipeline.length > 1 && !cmd.words.length) throw new ShellError("bash: syntax error near unexpected token `|'");
    if (cmd.words.length || cmd.redirs.length || pipeline.length > 1) seq.push({ op, pipeline });
    else if (op !== ';') throw new ShellError('bash: syntax error: unexpected end of file');
    return seq;
  }

  // ======================================================================= help texts
  const MAN = {
    ls: 'ls [-laAhRtrSd1] [path...]  list directory contents (-l long, -a hidden files, -h human sizes, -R recursive, -t by time)',
    cd: 'cd [dir]  change directory (cd ~ home, cd - previous, cd .. up)',
    pwd: 'pwd  print the current directory',
    cat: 'cat [-n] [file...]  print files (-n numbers the lines)',
    head: 'head [-n N] [-c N] [file...]  first N lines (default 10)',
    tail: 'tail [-n N|+N] [file...]  last N lines (default 10); tail -n +N starts at line N',
    less: 'less file  show a file (in this lab: like cat; pipe to head/grep to narrow it down)',
    more: 'more file  show a file (in this lab: like cat)',
    grep: 'grep [-inv c r E F o w x l L h H q A B C m e] pattern [file...]  search for lines matching a pattern',
    find: 'find [path...] [-name -iname -type -perm -user -group -size -newer -mtime -mmin -maxdepth -empty -not -o -exec]  search for files',
    wc: 'wc [-l -w -c -m] [file...]  count lines, words and bytes',
    sort: 'sort [-n -r -u -f -k N[,M] -t sep] [file...]  sort lines',
    uniq: 'uniq [-c -d -u -i] [file]  drop repeated adjacent lines (-c counts them); sort first',
    cut: 'cut -d sep -f list | -c list [file...]  print selected fields or characters (e.g. cut -d: -f1,7)',
    awk: "awk [-F sep] [-v var=val] 'program' [file...]  pattern scanning, e.g. awk '{print $1}' or awk -F: '$3 == 0 {print $1}'",
    sed: "sed [-n] [-E] [-i] 'script' [file...]  stream editor: s/old/new/g, -n '5,10p', '/re/d'",
    tr: "tr [-d] [-s] [-c] set1 [set2]  translate or delete characters, e.g. tr 'a-z' 'A-Z'",
    echo: 'echo [-n] [-e] [text...]  print text ($VAR is expanded)',
    printf: 'printf format [args...]  formatted output (%s %d %5.2f \\n)',
    whoami: 'whoami  print the current user name',
    id: 'id [user]  print user and group ids',
    groups: 'groups [user]  print the groups a user is in',
    hostname: 'hostname  print the machine name',
    uname: 'uname [-a -s -n -r -m]  print system information',
    date: 'date [+FORMAT]  print the date and time (e.g. date +%F)',
    file: 'file file...  guess what kind of data a file holds',
    stat: "stat [-c format] file...  show a file's size, owner, permissions and times",
    chmod: 'chmod [-R] mode file...  change permissions (octal like 640, or symbolic like o-w,u+x)',
    chown: 'chown [-R] user[:group] file...  change owner (root only)',
    chgrp: 'chgrp [-R] group file...  change group (root only)',
    touch: 'touch file...  create an empty file or update its time',
    mkdir: 'mkdir [-p] dir...  create directories',
    rmdir: 'rmdir dir...  remove empty directories',
    rm: 'rm [-r] [-f] file...  remove files (only in this lab machine)',
    cp: 'cp [-r] [-p] source... dest  copy files',
    mv: 'mv source... dest  move or rename files',
    sha256sum: 'sha256sum [-c] [file...]  SHA-256 hashes (-c checks a list of hashes)',
    sha1sum: 'sha1sum [-c] [file...]  SHA-1 hashes',
    md5sum: 'md5sum [-c] [file...]  MD5 hashes',
    base64: 'base64 [-d] [-w cols] [file]  encode or decode (-d) base64',
    xxd: 'xxd [-l len] [-s offset] [-p] [file]  hex dump',
    hexdump: 'hexdump -C [file]  canonical hex + ASCII dump',
    strings: 'strings [-n min] [file...]  printable text inside a (binary) file',
    history: 'history [-c]  list the commands you typed (-c clears)',
    clear: 'clear  clear the screen',
    help: 'help  list the commands this lab terminal knows',
    man: 'man command  one-line help for a command',
    sudo: 'sudo [-l] [-u user] command  run a command as root, if the sudoers rules allow it (-l lists them)',
    su: 'su [-] [user]  switch user (asks for that user\'s password)',
    exit: 'exit  leave a su / sudo -i session',
    env: 'env  print environment variables',
    printenv: 'printenv [VAR]  print environment variables',
    export: 'export VAR=value  set an environment variable',
    unset: 'unset VAR  remove a variable',
    which: 'which command  where a command lives',
    type: 'type command  how a command name is interpreted',
    tee: 'tee [-a] file  copy standard input to a file and to the screen',
    nl: 'nl [file]  number lines',
    rev: 'rev [file]  reverse each line',
    basename: 'basename path [suffix]  last part of a path',
    dirname: 'dirname path  directory part of a path',
    realpath: 'realpath path  absolute path',
    seq: 'seq [first [step]] last  print a sequence of numbers',
    true: 'true  do nothing, successfully',
    false: 'false  do nothing, unsuccessfully',
    sleep: 'sleep N  (instant in this lab)',
    crontab: 'crontab -l [-u user]  list scheduled jobs',
    getent: 'getent passwd|group [name]  look up users or groups',
    ps: 'ps [aux]  list running processes (lab data)',
    ss: 'ss [-tulpn]  list network sockets (lab data)',
    netstat: 'netstat [-tulpn]  list network connections (lab data)',
    last: 'last  recent logins (lab data)',
    lastlog: 'lastlog  last login of each user (lab data)',
    who: 'who  who is logged in (lab data)',
    w: 'w  who is logged in and what they do (lab data)',
    journalctl: 'journalctl [-u unit]  system journal (lab data)',
    systemctl: 'systemctl [status|list-units] ...  services (lab data)',
    ip: 'ip a | ip r  network interfaces and routes (lab data)',
    ifconfig: 'ifconfig  network interfaces (lab data)',
    uptime: 'uptime  how long the system has been running',
    df: 'df [-h]  disk usage (lab data)',
    free: 'free [-h]  memory usage (lab data)',
    lsof: 'lsof  open files (lab data)',
    dmesg: 'dmesg  kernel messages (lab data)',
  };
  const BUILTINS = new Set(['cd', 'pwd', 'echo', 'printf', 'history', 'export', 'unset', 'exit', 'logout', 'type', 'help', 'true', 'false', 'clear']);
  const LIVE = new Set(['ps', 'ss', 'netstat', 'last', 'lastlog', 'who', 'w', 'journalctl', 'systemctl', 'service', 'ip', 'ifconfig', 'uptime', 'df', 'free', 'lsof', 'dmesg', 'ufw', 'iptables', 'top', 'crontab', 'getent', 'uname', 'arp', 'route', 'mount', 'lsblk', 'dpkg', 'auditctl', 'ausearch', 'aureport']);
  const UNAVAILABLE = ['vi', 'vim', 'nano', 'emacs', 'python', 'python3', 'perl', 'ruby', 'node', 'php', 'gcc', 'make', 'apt', 'apt-get', 'yum', 'dnf', 'snap', 'pip', 'pip3',
    'curl', 'wget', 'ssh', 'scp', 'sftp', 'ftp', 'telnet', 'nc', 'ncat', 'netcat', 'nmap', 'masscan', 'nikto', 'sqlmap', 'hydra', 'john', 'hashcat', 'tcpdump', 'tshark',
    'wireshark', 'msfconsole', 'docker', 'kubectl', 'git', 'tar', 'gzip', 'gunzip', 'zcat', 'zip', 'unzip', 'ping', 'traceroute', 'dig', 'nslookup', 'host', 'whois', 'passwd',
    'useradd', 'usermod', 'userdel', 'adduser', 'deluser', 'kill', 'killall', 'pkill', 'reboot', 'shutdown', 'poweroff', 'htop', 'bash', 'sh', 'zsh', 'source', '.', 'exec', 'openssl', 'gpg', 'diff', 'watch', 'xargs'];

  // ======================================================================= awk (a safe interpreter for a useful subset)
  class AwkError extends Error {}
  const AWK_FUNCS = new Set(['length', 'substr', 'index', 'split', 'sub', 'gsub', 'match', 'sprintf', 'tolower', 'toupper', 'int', 'sqrt', 'exp', 'log', 'sin', 'cos', 'atan2', 'rand', 'srand', 'system', 'close']);
  const AWK_KW = new Set(['BEGIN', 'END', 'print', 'printf', 'if', 'else', 'for', 'in', 'while', 'do', 'next', 'exit', 'delete', 'getline', 'function', 'return', 'break', 'continue']);
  function awkLex(src) {
    const toks = [];
    let i = 0, last = null;
    const push = (t) => { toks.push(t); last = t; };
    const regexOk = () => !last || last.t === 'nl' || (last.t === 'op' && last.v !== ')' && last.v !== ']' && last.v !== '$' && last.v !== '++' && last.v !== '--') || (last.t === 'kw' && last.v !== 'getline');
    while (i < src.length) {
      const c = src[i];
      if (c === ' ' || c === '\t' || c === '\r') { i++; continue; }
      if (c === '\\' && src[i + 1] === '\n') { i += 2; continue; }
      if (c === '\n') { push({ t: 'nl' }); i++; continue; }
      if (c === '#') { while (i < src.length && src[i] !== '\n') i++; continue; }
      if (c === '"') {
        let s = '';
        i++;
        while (i < src.length && src[i] !== '"') {
          if (src[i] === '\\' && i + 1 < src.length) { const e = src[i + 1]; s += { n: '\n', t: '\t', r: '\r', '\\': '\\', '"': '"', '/': '/' }[e] ?? '\\' + e; i += 2; } else s += src[i++];
        }
        if (i >= src.length) throw new AwkError('unterminated string');
        i++;
        push({ t: 'str', v: s });
        continue;
      }
      if (c === '/' && regexOk()) {
        let s = '';
        i++;
        while (i < src.length && src[i] !== '/') {
          if (src[i] === '\n') throw new AwkError('newline in regex');
          if (src[i] === '\\' && i + 1 < src.length) { s += src[i + 1] === '/' ? '/' : src[i] + src[i + 1]; i += 2; } else s += src[i++];
        }
        if (i >= src.length) throw new AwkError('unterminated regexp');
        i++;
        push({ t: 're', v: s });
        continue;
      }
      const num = /^(?:\d+\.?\d*(?:[eE][-+]?\d+)?|\.\d+(?:[eE][-+]?\d+)?)/.exec(src.slice(i, i + 40));
      if (num && /[0-9.]/.test(c)) { push({ t: 'num', v: parseFloat(num[0]) }); i += num[0].length; continue; }
      const nm = /^[A-Za-z_][A-Za-z0-9_]*/.exec(src.slice(i, i + 80));
      if (nm) { const v = nm[0]; push(AWK_KW.has(v) ? { t: 'kw', v } : { t: 'name', v }); i += v.length; continue; }
      const two = src.slice(i, i + 2);
      if (['&&', '||', '==', '!=', '<=', '>=', '++', '--', '+=', '-=', '*=', '/=', '%=', '^=', '!~', '>>'].includes(two)) { push({ t: 'op', v: two }); i += 2; continue; }
      if ('{}()[];,+-*/%^!<>?:~$=|'.includes(c)) { push({ t: 'op', v: c }); i++; continue; }
      throw new AwkError(`unexpected character '${c}'`);
    }
    push({ t: 'eof' });
    return toks;
  }
  class AwkParser {
    constructor(toks) { this.t = toks; this.i = 0; }
    peek(o) { return this.t[this.i + (o || 0)]; }
    is(v, type) { const k = this.peek(); return k.t === (type || 'op') && k.v === v; }
    eat(v, type) { if (!this.is(v, type)) throw new AwkError(`syntax error near ${this.describe()}`); return this.t[this.i++]; }
    describe() { const k = this.peek(); return k.t === 'eof' ? 'end of program' : k.t === 'nl' ? 'newline' : `'${k.v}'`; }
    nl() { while (this.peek().t === 'nl') this.i++; }
    term() { while (this.peek().t === 'nl' || this.is(';')) this.i++; }
    program() {
      const prog = { begin: [], end: [], rules: [] };
      this.term();
      while (this.peek().t !== 'eof') {
        if (this.is('BEGIN', 'kw')) { this.i++; this.nl(); prog.begin.push(...this.block()); }
        else if (this.is('END', 'kw')) { this.i++; this.nl(); prog.end.push(...this.block()); }
        else if (this.is('function', 'kw')) throw new AwkError('user-defined functions are not supported in this lab');
        else {
          const pattern = this.is('{') ? null : this.expr();
          if (this.is(',')) throw new AwkError('range patterns (a, b) are not supported in this lab');
          prog.rules.push({ pattern, action: this.is('{') ? this.block() : null });
        }
        this.term();
      }
      return prog;
    }
    block() {
      this.eat('{');
      const body = [];
      this.term();
      while (!this.is('}')) {
        if (this.peek().t === 'eof') throw new AwkError("missing '}'");
        body.push(this.stmt());
        this.term();
      }
      this.eat('}');
      return body;
    }
    body() { this.nl(); if (this.is(';')) { this.i++; return { k: 'block', body: [] }; } return this.is('{') ? { k: 'block', body: this.block() } : this.stmt(); }
    endSimple() { const k = this.peek(); return k.t === 'nl' || k.t === 'eof' || this.is(';') || this.is('}'); }
    stmt() {
      const k = this.peek();
      if (this.is('{')) return { k: 'block', body: this.block() };
      if (k.t === 'kw') {
        switch (k.v) {
          case 'if': {
            this.i++; this.eat('('); const c = this.expr(); this.eat(')');
            const a = this.body();
            const save = this.i;
            this.term();
            if (this.is('else', 'kw')) { this.i++; return { k: 'if', c, a, b: this.body() }; }
            this.i = save;
            return { k: 'if', c, a };
          }
          case 'for': {
            this.i++; this.eat('(');
            if (this.peek().t === 'name' && this.peek(1).t === 'kw' && this.peek(1).v === 'in' && this.peek(2).t === 'name' && this.peek(3).t === 'op' && this.peek(3).v === ')') {
              const v = this.t[this.i].v, arr = this.t[this.i + 2].v;
              this.i += 4;
              return { k: 'forin', v, arr, body: this.body() };
            }
            const init = this.is(';') ? null : this.expr(); this.eat(';'); this.nl();
            const cond = this.is(';') ? null : this.expr(); this.eat(';'); this.nl();
            const step = this.is(')') ? null : this.expr(); this.eat(')');
            return { k: 'for', init, cond, step, body: this.body() };
          }
          case 'while': { this.i++; this.eat('('); const c = this.expr(); this.eat(')'); return { k: 'while', c, body: this.body() }; }
          case 'do': throw new AwkError('do-while loops are not supported in this lab');
          case 'next': this.i++; return { k: 'next' };
          case 'break': this.i++; return { k: 'break' };
          case 'continue': this.i++; return { k: 'continue' };
          case 'exit': this.i++; return { k: 'exit', e: this.endSimple() ? null : this.expr() };
          case 'delete': {
            this.i++;
            const name = this.peek();
            if (name.t !== 'name') throw new AwkError('delete needs an array name');
            this.i++;
            let subs = null;
            if (this.is('[')) { this.i++; subs = this.exprList(false); this.eat(']'); }
            return { k: 'delete', name: name.v, subs };
          }
          case 'print': case 'printf': {
            this.i++;
            let args = [];
            if (!this.endSimple() && !this.is('>') && !this.is('>>') && !this.is('|')) args = this.exprList(true);
            if (args.length === 1 && args[0].k === 'group') args = args[0].list;
            if (this.is('>') || this.is('>>') || this.is('|')) throw new AwkError('redirection inside awk is not supported in this lab: redirect the whole command instead (awk ... > file)');
            if (k.v === 'printf' && !args.length) throw new AwkError('printf needs a format');
            return { k: 'print', printf: k.v === 'printf', args };
          }
          case 'getline': case 'return': case 'function': throw new AwkError(`'${k.v}' is not supported in this lab`);
          default: break;
        }
      }
      return { k: 'expr', e: this.expr() };
    }
    exprList(noGt) {
      const out = [this.expr(noGt)];
      while (this.is(',')) { this.i++; this.nl(); out.push(this.expr(noGt)); }
      return out;
    }
    expr(noGt) { return this.assign(noGt); }
    assign(noGt) {
      const left = this.ternary(noGt);
      const k = this.peek();
      if (k.t === 'op' && ['=', '+=', '-=', '*=', '/=', '%=', '^='].includes(k.v)) {
        if (!['var', 'field', 'idx'].includes(left.k)) throw new AwkError('cannot assign to that expression');
        this.i++;
        this.nl();
        return { k: 'assign', op: k.v, target: left, e: this.assign(noGt) };
      }
      return left;
    }
    ternary(noGt) {
      const c = this.or(noGt);
      if (this.is('?')) { this.i++; this.nl(); const a = this.ternary(noGt); this.nl(); this.eat(':'); this.nl(); const b = this.ternary(noGt); return { k: 'cond', c, a, b }; }
      return c;
    }
    or(noGt) { let a = this.and(noGt); while (this.is('||')) { this.i++; this.nl(); a = { k: 'or', a, b: this.and(noGt) }; } return a; }
    and(noGt) { let a = this.inop(noGt); while (this.is('&&')) { this.i++; this.nl(); a = { k: 'and', a, b: this.inop(noGt) }; } return a; }
    inop(noGt) {
      let a = this.match(noGt);
      while (this.is('in', 'kw')) {
        this.i++;
        const name = this.peek();
        if (name.t !== 'name') throw new AwkError("'in' needs an array name");
        this.i++;
        a = { k: 'in', key: a, arr: name.v };
      }
      return a;
    }
    match(noGt) {
      let a = this.compare(noGt);
      while (this.is('~') || this.is('!~')) {
        const neg = this.t[this.i++].v === '!~';
        a = { k: 'match', neg, a, re: this.compare(noGt) };
      }
      return a;
    }
    compare(noGt) {
      const a = this.concat(noGt);
      const k = this.peek();
      if (k.t === 'op' && ['<', '<=', '==', '!=', '>=', '>'].includes(k.v) && !(noGt && k.v === '>')) {
        this.i++;
        return { k: 'cmp', op: k.v, a, b: this.concat(noGt) };
      }
      return a;
    }
    startsOperand() {
      const k = this.peek();
      return k.t === 'num' || k.t === 'str' || k.t === 'name' || (k.t === 'op' && (k.v === '$' || k.v === '(' || k.v === '!' || k.v === '-' && false));
    }
    concat(noGt) {
      let a = this.additive();
      while (this.startsOperand() && !this.is('!')) a = { k: 'concat', a, b: this.additive() };
      return a;
    }
    additive() { let a = this.mul(); while (this.is('+') || this.is('-')) { const op = this.t[this.i++].v; a = { k: 'bin', op, a, b: this.mul() }; } return a; }
    mul() { let a = this.unary(); while (this.is('*') || this.is('/') || this.is('%')) { const op = this.t[this.i++].v; a = { k: 'bin', op, a, b: this.unary() }; } return a; }
    unary() {
      if (this.is('!')) { this.i++; return { k: 'not', a: this.unary() }; }
      if (this.is('-')) { this.i++; return { k: 'neg', a: this.unary() }; }
      if (this.is('+')) { this.i++; return { k: 'pos', a: this.unary() }; }
      return this.pow();
    }
    pow() { const a = this.postfix(); if (this.is('^')) { this.i++; return { k: 'bin', op: '^', a, b: this.unary() }; } return a; }
    postfix() {
      if (this.is('++') || this.is('--')) { const op = this.t[this.i++].v; const target = this.postfix(); return { k: 'incdec', op, prefix: true, target }; }
      const a = this.primary();
      if ((this.is('++') || this.is('--')) && ['var', 'field', 'idx'].includes(a.k)) { const op = this.t[this.i++].v; return { k: 'incdec', op, prefix: false, target: a }; }
      return a;
    }
    primary() {
      const k = this.peek();
      if (k.t === 'num') { this.i++; return { k: 'num', v: k.v }; }
      if (k.t === 'str') { this.i++; return { k: 'str', v: k.v }; }
      if (k.t === 're') { this.i++; return { k: 're', v: k.v }; }
      if (this.is('$')) { this.i++; const e = (this.is('++') || this.is('--')) ? this.postfix() : this.primary(); return { k: 'field', e }; }
      if (this.is('(')) {
        this.i++;
        const e = this.expr(false);
        if (this.is(',')) { const list = [e]; while (this.is(',')) { this.i++; list.push(this.expr(false)); } this.eat(')'); return { k: 'group', list }; }
        this.eat(')');
        return { k: 'paren', e };
      }
      if (k.t === 'name') {
        this.i++;
        if (AWK_FUNCS.has(k.v)) {
          if (this.is('(')) {
            this.i++;
            const args = this.is(')') ? [] : this.exprList(false);
            this.eat(')');
            return { k: 'call', name: k.v, args };
          }
          if (k.v === 'length') return { k: 'call', name: 'length', args: [] };
        }
        if (this.is('[')) { this.i++; const subs = this.exprList(false); this.eat(']'); return { k: 'idx', name: k.v, subs }; }
        return { k: 'var', name: k.v };
      }
      throw new AwkError(`syntax error near ${this.describe()}`);
    }
  }
  const NUMERIC_RE = /^\s*[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?\s*$/;
  const LEADING_NUM = /^\s*[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/;
  class Brk {} class Cont {} class NextRec {} class ExitProg { constructor(code) { this.code = code; } }
  class AwkVM {
    constructor(prog, opts) {
      this.prog = prog;
      this.vars = Object.create(null);
      this.arrays = Object.create(null);
      this.FS = opts.fs == null ? ' ' : opts.fs;
      this.OFS = ' '; this.ORS = '\n'; this.SUBSEP = '\x1c';
      this.NR = 0; this.FNR = 0; this.FILENAME = '';
      this.RSTART = 0; this.RLENGTH = -1;
      this.rec = ''; this.fields = [''];
      this.out = [];
      this.steps = 0;
      this.reCache = new Map();
      for (const [k, v] of Object.entries(opts.vars || {})) this.setVar(k, v);
    }
    tick() { if (++this.steps > 3000000) throw new AwkError('the program ran for too long (an endless loop?) and was stopped'); }
    num(v) { if (typeof v === 'number') return v; const m = LEADING_NUM.exec(v); return m ? parseFloat(m[0]) : 0; }
    str(v) { if (typeof v === 'string') return v; if (Number.isInteger(v)) return String(v); return gFormat(v, 6); }
    bool(v) { if (typeof v === 'number') return v !== 0; return NUMERIC_RE.test(v) ? this.num(v) !== 0 : v !== ''; }
    regex(src) {
      let r = this.reCache.get(src);
      if (!r) { r = makeRegex(posixToJs(src, true), ''); this.reCache.set(src, r); }
      return r;
    }
    reOf(node) { return node.k === 're' ? this.regex(node.v) : this.regex(this.str(this.eval(node))); }
    splitRec(s) {
      const fs = this.FS;
      if (s === '') return [];
      if (fs === ' ') { const t = s.trim(); return t === '' ? [] : t.split(/[ \t\n]+/); }
      if (fs.length === 1 && fs !== '\\') return s.split(fs);
      return s.split(this.regex(fs));
    }
    setRec(s) { this.rec = s; this.fields = [s, ...this.splitRec(s)]; }
    getVar(name) {
      switch (name) {
        case 'NR': return this.NR; case 'FNR': return this.FNR; case 'NF': return this.fields.length - 1; case 'FS': return this.FS; case 'OFS': return this.OFS;
        case 'ORS': return this.ORS; case 'FILENAME': return this.FILENAME; case 'SUBSEP': return this.SUBSEP; case 'RSTART': return this.RSTART; case 'RLENGTH': return this.RLENGTH;
        case 'RS': return '\n';
        default: return name in this.vars ? this.vars[name] : '';
      }
    }
    setVar(name, v) {
      switch (name) {
        case 'NR': this.NR = this.num(v); return; case 'FNR': this.FNR = this.num(v); return;
        case 'NF': { const n = Math.max(0, Math.trunc(this.num(v))); const f = this.fields.slice(1, n + 1); while (f.length < n) f.push(''); this.fields = [f.join(this.OFS), ...f]; this.rec = this.fields[0]; return; }
        case 'FS': this.FS = this.str(v); return; case 'OFS': this.OFS = this.str(v); return; case 'ORS': this.ORS = this.str(v); return; case 'SUBSEP': this.SUBSEP = this.str(v); return;
        default:
          if (name in this.arrays) throw new AwkError(`can't use array ${name} in scalar context`);
          this.vars[name] = v;
      }
    }
    getField(i) { i = Math.trunc(this.num(i)); if (i < 0) throw new AwkError('attempt to access field ' + i); return i === 0 ? this.rec : (this.fields[i] ?? ''); }
    setField(i, v) {
      i = Math.trunc(this.num(i));
      if (i === 0) { this.setRec(this.str(v)); return; }
      while (this.fields.length <= i) this.fields.push('');
      this.fields[i] = this.str(v);
      this.rec = this.fields.slice(1).join(this.OFS);
      this.fields[0] = this.rec;
    }
    arr(name) { if (name in this.vars) throw new AwkError(`can't use scalar ${name} as array`); return this.arrays[name] || (this.arrays[name] = new Map()); }
    key(subs) { return subs.map((s) => this.str(this.eval(s))).join(this.SUBSEP); }
    lget(t) { if (t.k === 'var') return this.getVar(t.name); if (t.k === 'field') return this.getField(this.eval(t.e)); const a = this.arr(t.name), k = this.key(t.subs); if (!a.has(k)) a.set(k, ''); return a.get(k); }
    lset(t, v) { if (t.k === 'var') this.setVar(t.name, v); else if (t.k === 'field') this.setField(this.eval(t.e), v); else this.arr(t.name).set(this.key(t.subs), v); return v; }
    cmp(a, b) {
      if ((a === '' && typeof b === 'number') || (b === '' && typeof a === 'number')) { const x = this.num(a), y = this.num(b); return x < y ? -1 : x > y ? 1 : 0; }
      const na = typeof a === 'number' || NUMERIC_RE.test(a), nb = typeof b === 'number' || NUMERIC_RE.test(b);
      if (na && nb) { const x = this.num(a), y = this.num(b); return x < y ? -1 : x > y ? 1 : 0; }
      const x = this.str(a), y = this.str(b);
      return x < y ? -1 : x > y ? 1 : 0;
    }
    eval(e) {
      switch (e.k) {
        case 'num': return e.v;
        case 'str': return e.v;
        case 're': return this.regex(e.v).test(this.rec) ? 1 : 0;
        case 'paren': return this.eval(e.e);
        case 'group': throw new AwkError('unexpected list in parentheses');
        case 'var': if (e.name in this.arrays) throw new AwkError(`can't use array ${e.name} in scalar context`); return this.getVar(e.name);
        case 'field': return this.getField(this.eval(e.e));
        case 'idx': return this.lget(e);
        case 'assign': {
          let v = this.eval(e.e);
          if (e.op !== '=') { const cur = this.num(this.lget(e.target)), r = this.num(v); v = e.op === '+=' ? cur + r : e.op === '-=' ? cur - r : e.op === '*=' ? cur * r : e.op === '/=' ? this.div(cur, r) : e.op === '%=' ? cur % r : Math.pow(cur, r); }
          return this.lset(e.target, v);
        }
        case 'incdec': { const cur = this.num(this.lget(e.target)), nv = e.op === '++' ? cur + 1 : cur - 1; this.lset(e.target, nv); return e.prefix ? nv : cur; }
        case 'cond': return this.bool(this.eval(e.c)) ? this.eval(e.a) : this.eval(e.b);
        case 'or': return this.bool(this.eval(e.a)) || this.bool(this.eval(e.b)) ? 1 : 0;
        case 'and': return this.bool(this.eval(e.a)) && this.bool(this.eval(e.b)) ? 1 : 0;
        case 'not': return this.bool(this.eval(e.a)) ? 0 : 1;
        case 'neg': return -this.num(this.eval(e.a));
        case 'pos': return this.num(this.eval(e.a));
        case 'in': return this.arr(e.arr).has(e.key.k === 'group' ? e.key.list.map((s) => this.str(this.eval(s))).join(this.SUBSEP) : this.str(this.eval(e.key))) ? 1 : 0;
        case 'match': { const r = this.reOf(e.re).test(this.str(this.eval(e.a))); return (e.neg ? !r : r) ? 1 : 0; }
        case 'cmp': { const c = this.cmp(this.eval(e.a), this.eval(e.b)); return ({ '<': c < 0, '<=': c <= 0, '==': c === 0, '!=': c !== 0, '>=': c >= 0, '>': c > 0 })[e.op] ? 1 : 0; }
        case 'concat': return this.str(this.eval(e.a)) + this.str(this.eval(e.b));
        case 'bin': {
          const a = this.num(this.eval(e.a)), b = this.num(this.eval(e.b));
          switch (e.op) { case '+': return a + b; case '-': return a - b; case '*': return a * b; case '/': return this.div(a, b); case '%': if (b === 0) throw new AwkError('division by zero in %'); return a % b; default: return Math.pow(a, b); }
        }
        case 'call': return this.call(e);
        default: throw new AwkError('cannot evaluate expression');
      }
    }
    div(a, b) { if (b === 0) throw new AwkError('division by zero'); return a / b; }
    call(e) {
      const A = e.args, ev = (i) => this.eval(A[i]);
      switch (e.name) {
        case 'length':
          if (!A.length) return this.rec.length;
          if (A[0].k === 'var' && A[0].name in this.arrays) return this.arrays[A[0].name].size;
          return this.str(ev(0)).length;
        case 'substr': {
          const s = this.str(ev(0)), m = Math.round(this.num(ev(1)));
          if (A.length < 3) return s.slice(Math.max(m, 1) - 1);
          const end = m + Math.round(this.num(ev(2)));
          const from = Math.max(m, 1), to = Math.min(end, s.length + 1);
          return to > from ? s.slice(from - 1, to - 1) : '';
        }
        case 'index': return this.str(ev(0)).indexOf(this.str(ev(1))) + 1;
        case 'split': {
          if (!A[1] || A[1].k !== 'var') throw new AwkError('split needs an array name');
          const s = this.str(ev(0)), save = this.FS;
          if (A.length > 2) this.FS = A[2].k === 're' ? A[2].v : this.str(ev(2));
          const parts = this.splitRec(s);
          this.FS = save;
          const a = this.arr(A[1].name);
          a.clear();
          parts.forEach((p, i) => a.set(String(i + 1), p));
          return parts.length;
        }
        case 'sub': case 'gsub': {
          const re = this.reOf(A[0]), target = A[2] || { k: 'field', e: { k: 'num', v: 0 } };
          if (!['var', 'field', 'idx'].includes(target.k)) throw new AwkError(`${e.name} needs a variable or field as its third argument`);
          const repl = this.str(ev(1)), s = this.str(this.lget(target));
          const g = new RegExp(re.source, e.name === 'gsub' ? 'g' : '');
          let count = 0;
          const out = s.replace(g, (m) => { count++; return repl.replace(/\\\\|\\&|&/g, (t) => (t === '&' ? m : t === '\\&' ? '&' : '\\')); });
          if (count) this.lset(target, out);
          return count;
        }
        case 'match': {
          const m = this.reOf(A[1]).exec(this.str(ev(0)));
          this.RSTART = m ? m.index + 1 : 0;
          this.RLENGTH = m ? m[0].length : -1;
          return this.RSTART;
        }
        case 'sprintf': return formatPrintf(this.str(ev(0)), A.slice(1).map((x) => this.eval(x)), (v) => this.num(v), (v) => this.str(v)).text;
        case 'tolower': return this.str(ev(0)).toLowerCase();
        case 'toupper': return this.str(ev(0)).toUpperCase();
        case 'int': return Math.trunc(this.num(ev(0)));
        case 'sqrt': return Math.sqrt(this.num(ev(0)));
        case 'exp': return Math.exp(this.num(ev(0)));
        case 'log': return Math.log(this.num(ev(0)));
        case 'sin': return Math.sin(this.num(ev(0)));
        case 'cos': return Math.cos(this.num(ev(0)));
        case 'atan2': return Math.atan2(this.num(ev(0)), this.num(ev(1)));
        case 'rand': return Math.random();
        case 'srand': return 0;
        case 'close': return 0;
        case 'system': throw new AwkError('system() is switched off in this lab');
        default: throw new AwkError(`unknown function ${e.name}`);
      }
    }
    exec(stmts) {
      for (const s of stmts) {
        this.tick();
        switch (s.k) {
          case 'block': this.exec(s.body); break;
          case 'expr': this.eval(s.e); break;
          case 'print': {
            if (s.printf) {
              const vals = s.args.map((a) => this.eval(a));
              this.out.push(formatPrintf(this.str(vals[0]), vals.slice(1), (v) => this.num(v), (v) => this.str(v)).text);
            } else {
              this.out.push((s.args.length ? s.args.map((a) => this.str(this.eval(a))).join(this.OFS) : this.rec) + this.ORS);
            }
            break;
          }
          case 'if': if (this.bool(this.eval(s.c))) this.exec([s.a]); else if (s.b) this.exec([s.b]); break;
          case 'while': while (this.bool(this.eval(s.c))) { this.tick(); try { this.exec([s.body]); } catch (x) { if (x instanceof Brk) break; if (!(x instanceof Cont)) throw x; } } break;
          case 'for':
            for (s.init && this.eval(s.init); !s.cond || this.bool(this.eval(s.cond)); s.step && this.eval(s.step)) {
              this.tick();
              try { this.exec([s.body]); } catch (x) { if (x instanceof Brk) break; if (!(x instanceof Cont)) throw x; }
            }
            break;
          case 'forin': {
            const keys = [...this.arr(s.arr).keys()];
            for (const k of keys) {
              this.tick();
              this.setVar(s.v, NUMERIC_RE.test(k) ? k : k);
              try { this.exec([s.body]); } catch (x) { if (x instanceof Brk) break; if (!(x instanceof Cont)) throw x; }
            }
            break;
          }
          case 'delete': if (s.subs) this.arr(s.name).delete(this.key(s.subs)); else this.arr(s.name).clear(); break;
          case 'next': throw new NextRec();
          case 'break': throw new Brk();
          case 'continue': throw new Cont();
          case 'exit': throw new ExitProg(s.e ? Math.trunc(this.num(this.eval(s.e))) : 0);
          default: throw new AwkError('unknown statement');
        }
      }
    }
    run(inputs) {
      let code = 0;
      try {
        this.exec(this.prog.begin);
        if (this.prog.rules.length || this.prog.end.length) {
          for (const input of inputs) {
            if (input.assign) { this.setVar(input.assign[0], input.assign[1]); continue; }
            this.FILENAME = input.name;
            this.FNR = 0;
            for (const line of splitLines(input.text)) {
              this.NR++; this.FNR++;
              this.setRec(line);
              try {
                for (const r of this.prog.rules) {
                  if (r.pattern && !this.bool(this.eval(r.pattern))) continue;
                  if (r.action) this.exec(r.action); else this.out.push(this.rec + this.ORS);
                }
              } catch (x) { if (!(x instanceof NextRec)) throw x; }
            }
          }
        }
      } catch (x) {
        if (!(x instanceof ExitProg)) throw x;
        code = x.code;
      }
      try { this.exec(this.prog.end); } catch (x) { if (x instanceof ExitProg) code = x.code; else throw x; }
      return { out: this.out.join(''), code };
    }
  }

  // ======================================================================= sed
  function sedCompile(script, ere) {
    const cmds = [], s = script;
    let i = 0;
    const readUntil = (delim, what) => {
      let r = '';
      while (i < s.length && s[i] !== delim) {
        if (s[i] === '\\' && i + 1 < s.length) {
          if (s[i + 1] === delim) { r += '.*[]^$\\'.includes(delim) || (ere && '(){}|+?'.includes(delim)) ? '\\' + delim : delim; i += 2; continue; }
          r += s[i] + s[i + 1];
          i += 2;
          continue;
        }
        if (s[i] === '\n') break;
        r += s[i++];
      }
      if (s[i] !== delim) throw new CmdError(`-e expression #1, char ${i}: unterminated ${what}`);
      i++;
      return r;
    };
    const toRe = (src, flags) => makeRegex(posixToJs(src.replace(/\\n/g, '\n'), ere), flags);
    const addr = () => {
      if (/[0-9]/.test(s[i] || '')) { let n = ''; while (/[0-9]/.test(s[i] || '')) n += s[i++]; return { n: +n }; }
      if (s[i] === '$') { i++; return { last: true }; }
      if (s[i] === '/') { i++; return { re: toRe(readUntil('/', 'address regex'), '') }; }
      if (s[i] === '\\' && s[i + 1]) { const d = s[i + 1]; i += 2; return { re: toRe(readUntil(d, 'address regex'), '') }; }
      return null;
    };
    while (true) {
      while (i < s.length && /[\s;]/.test(s[i])) i++;
      if (i >= s.length) break;
      const c = { a1: addr(), a2: null, neg: false, active: false };
      if (c.a1 && s[i] === ',') { i++; c.a2 = addr(); if (!c.a2) throw new CmdError("unexpected `,'"); }
      while (s[i] === ' ') i++;
      if (s[i] === '!') { c.neg = true; i++; while (s[i] === ' ') i++; }
      c.op = s[i++];
      switch (c.op) {
        case 'p': case 'd': case 'q': case '=': break;
        case 's': {
          const d = s[i++];
          if (!d || d === '\n' || d === '\\') throw new CmdError("unterminated `s' command");
          const re = readUntil(d, "`s' command");
          const rep = readUntil(d, "`s' command");
          let flags = '';
          while (i < s.length && /[gpiI0-9]/.test(s[i])) flags += s[i++];
          c.global = flags.includes('g');
          c.print = flags.includes('p');
          c.nth = parseInt(flags.replace(/[^0-9]/g, ''), 10) || 0;
          c.re = toRe(re, (/[iI]/.test(flags) ? 'i' : '') + 'g');
          c.rep = rep;
          break;
        }
        case 'y': {
          const d = s[i++];
          const a = readUntil(d, "`y' command").replace(/\\n/g, '\n'), b = readUntil(d, "`y' command").replace(/\\n/g, '\n');
          if ([...a].length !== [...b].length) throw new CmdError("strings for `y' command are different lengths");
          c.map = new Map([...a].map((ch, k) => [ch, [...b][k]]));
          break;
        }
        case 'a': case 'i': case 'c': {
          if (s[i] === '\\') i++;
          while (s[i] === ' ') i++;
          let t = '';
          while (i < s.length && s[i] !== '\n') t += s[i++];
          c.text = t.replace(/\\n/g, '\n');
          break;
        }
        case '{': case '}': throw new CmdError('{ } blocks are not supported in this lab');
        case undefined: throw new CmdError('missing command');
        default: throw new CmdError(`unknown command: \`${c.op}'`);
      }
      cmds.push(c);
    }
    return cmds;
  }
  function sedReplacement(rep, m, groups) {
    let out = '';
    for (let i = 0; i < rep.length; i++) {
      const c = rep[i];
      if (c === '\\' && i + 1 < rep.length) {
        const n = rep[++i];
        if (/[0-9]/.test(n)) out += n === '0' ? m : (groups[+n - 1] ?? '');
        else out += n === 'n' ? '\n' : n === 't' ? '\t' : n;
      } else if (c === '&') out += m;
      else out += c;
    }
    return out;
  }
  function sedRun(cmds, text, quiet) {
    const lines = splitLines(text), out = [];
    const m1 = (a, ps, ln, last) => (a.n != null ? ln === a.n : a.last ? last : a.re.test(ps));
    for (let ln = 1; ln <= lines.length; ln++) {
      let ps = lines[ln - 1], del = false, quit = false;
      const last = ln === lines.length, after = [];
      for (const c of cmds) {
        let hit;
        if (!c.a1) hit = true;
        else if (!c.a2) hit = m1(c.a1, ps, ln, last);
        else if (c.active) { hit = true; if (c.a2.n != null ? ln >= c.a2.n : m1(c.a2, ps, ln, last)) c.active = false; }
        else if (m1(c.a1, ps, ln, last)) { hit = true; c.active = !(c.a2.n != null && c.a2.n <= ln) && !(c.a2.last && last); }
        else hit = false;
        if (c.neg) hit = !hit;
        if (!hit) continue;
        if (c.op === 'p') out.push(ps);
        else if (c.op === 'd') { del = true; break; }
        else if (c.op === 'q') { quit = true; break; }
        else if (c.op === '=') out.push(String(ln));
        else if (c.op === 's') {
          let count = 0, changed = false;
          const r = ps.replace(c.re, (...args) => {
            const m = args[0], groups = [];
            for (let g = 1; g < args.length && typeof args[g] !== 'number'; g++) groups.push(args[g]);
            count++;
            if ((c.nth && count === c.nth) || (!c.nth && (c.global || count === 1)) || (c.nth && c.global && count >= c.nth)) { changed = true; return sedReplacement(c.rep, m, groups.map((g) => g == null ? '' : g)); }
            return m;
          });
          if (changed) { ps = r; if (c.print) out.push(ps); }
        } else if (c.op === 'y') ps = [...ps].map((ch) => c.map.get(ch) ?? ch).join('');
        else if (c.op === 'a') after.push(c.text);
        else if (c.op === 'i') out.push(c.text);
        else if (c.op === 'c') { if (!c.a2 || !c.active) out.push(c.text); del = true; break; }
      }
      if (!del && !quiet) out.push(ps);
      out.push(...after);
      if (quit) break;
    }
    return joinLines(out);
  }

  // ======================================================================= tr
  const TR_CLASS = {
    lower: 'abcdefghijklmnopqrstuvwxyz', upper: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', digit: '0123456789', space: ' \t\n\r\v\f', blank: ' \t',
    punct: '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~', xdigit: '0123456789ABCDEFabcdef',
  };
  TR_CLASS.alpha = TR_CLASS.upper + TR_CLASS.lower;
  TR_CLASS.alnum = TR_CLASS.alpha + TR_CLASS.digit;
  function trSet(s) {
    const out = [];
    let i = 0;
    const one = () => {
      let c = s[i];
      if (c === '\\' && i + 1 < s.length) { const e = s[i + 1]; c = { n: '\n', t: '\t', r: '\r', '\\': '\\', 0: '\0' }[e] ?? e; i += 2; } else i++;
      return c;
    };
    while (i < s.length) {
      if (s[i] === '[' && s[i + 1] === ':') {
        const j = s.indexOf(':]', i + 2);
        if (j > 0 && TR_CLASS[s.slice(i + 2, j)]) { out.push(...TR_CLASS[s.slice(i + 2, j)]); i = j + 2; continue; }
      }
      const c = one();
      if (s[i] === '-' && i + 1 < s.length) {
        i++;
        const d = one();
        if (d.charCodeAt(0) < c.charCodeAt(0)) throw new CmdError(`range-endpoints of '${c}-${d}' are in reverse collating sequence order`);
        for (let k = c.charCodeAt(0); k <= d.charCodeAt(0); k++) out.push(String.fromCharCode(k));
        continue;
      }
      out.push(c);
    }
    return out;
  }

  // ======================================================================= the shell
  class Shell {
    constructor(scenario, opts) {
      opts = opts || {};
      const sc = scenario || {};
      this.sc = sc;
      this.key = String(sc.id || 'lab') + ':' + String(sc.version || 1);
      this.host = sc.hostname || 'lab';
      const started = Date.now();
      this.base = parseTime(sc.now, Date.now());
      this.clock = opts.clock || (() => this.base + (Date.now() - started));
      this.cols = opts.cols || 80;
      this.depth = 0;

      // Users and groups
      this.users = new Map();
      this.groups = new Map();
      const addUser = (u) => {
        const uid = u.uid != null ? +u.uid : (u.name === 'root' ? 0 : 1000 + [...this.users.values()].filter((x) => x.uid >= 1000).length);
        this.users.set(u.name, {
          name: u.name, uid, gid: u.gid != null ? +u.gid : uid, group: u.group || u.name, home: u.home || (u.name === 'root' ? '/root' : '/home/' + u.name),
          shell: u.shell || '/bin/bash', groups: (u.groups || []).slice(), gecos: u.gecos || '', hash: u.password_sha256 || null, salt: u.password_salt || '',
        });
      };
      if (!(sc.users || []).some((u) => u.name === 'root')) addUser({ name: 'root', uid: 0, gid: 0 });
      (sc.users || []).forEach(addUser);
      const me = sc.user || 'analyst';
      if (!this.users.has(me)) addUser({ name: me });
      for (const g of sc.groups || []) this.groups.set(g.name, { name: g.name, gid: g.gid != null ? +g.gid : 2000 + this.groups.size, members: new Set(g.members || []) });
      for (const u of this.users.values()) {
        if (!this.groups.has(u.group)) this.groups.set(u.group, { name: u.group, gid: u.gid, members: new Set() });
        for (const gn of u.groups) {
          if (!this.groups.has(gn)) this.groups.set(gn, { name: gn, gid: 2000 + this.groups.size, members: new Set() });
          this.groups.get(gn).members.add(u.name);
        }
      }

      // Filesystem
      const old = this.base - 30 * 86400000;
      const meta = (mode, owner, group, mtime) => ({ mode, owner: owner || 'root', group: group || 'root', mtime: mtime == null ? old : mtime });
      this.root = mkNode('d', meta(0o755));
      for (const d of ['/bin', '/boot', '/dev', '/etc', '/home', '/opt', '/srv', '/usr', '/usr/bin', '/usr/sbin', '/usr/local', '/usr/local/bin', '/var', '/var/log', '/var/tmp', '/var/spool', '/var/spool/cron', '/var/www']) this.forceDir(d, meta(0o755));
      this.forceDir('/root', meta(0o700));
      this.forceDir('/tmp', meta(0o1777));
      this.forceDir('/var/spool/cron/crontabs', meta(0o1730, 'root', 'crontab'));
      for (const u of this.users.values()) if (u.home && u.home !== '/') this.forceDir(u.home, meta(u.name === 'root' ? 0o700 : 0o750, u.name, u.group));
      this.forceFile('/dev/null', meta(0o666), '');
      for (const [p, spec] of Object.entries(sc.dirs || {})) {
        const s = spec || {};
        const n = this.forceDir(p, meta(0o755));
        n.mode = parseMode(s.mode, n.mode); n.owner = s.owner || n.owner; n.group = s.group || n.group; n.mtime = parseTime(s.mtime, n.mtime);
      }
      for (const [p, spec] of Object.entries(sc.files || {})) {
        const s = typeof spec === 'string' ? { content: spec } : (spec || {});
        let data = '';
        if (s.base64 != null) data = b64decode(s.base64) || new Uint8Array(0);
        else if (s.sealed != null) data = unseal(s.sealed, sc.id || 'lab');
        else if (Array.isArray(s.lines)) data = joinLines(s.lines.map(String));
        else if (s.content != null) data = String(s.content);
        const owner = s.owner || this.homeOwner(p) || 'root';
        const group = s.group || (this.users.get(owner) ? this.users.get(owner).group : 'root');
        this.forceFile(p, meta(parseMode(s.mode, 0o644), owner, group, parseTime(s.mtime, old)), data);
      }
      if (!this.peek('/etc/passwd')) {
        this.forceFile('/etc/passwd', meta(0o644), joinLines([...this.users.values()].map((u) => `${u.name}:x:${u.uid}:${u.gid}:${u.gecos}:${u.home}:${u.shell}`)));
      }
      if (!this.peek('/etc/group')) {
        this.forceFile('/etc/group', meta(0o644), joinLines([...this.groups.values()].map((g) => `${g.name}:x:${g.gid}:${[...g.members].join(',')}`)));
      }
      if (!this.peek('/etc/hostname')) this.forceFile('/etc/hostname', meta(0o644), this.host + '\n');

      // Session
      const u = this.users.get(me);
      this.env = Object.assign({ HOME: u.home, USER: me, LOGNAME: me, SHELL: '/bin/bash', PATH: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        LANG: 'C.UTF-8', TERM: 'xterm-256color', HOSTNAME: this.host }, sc.env || {});
      this.stack = [{ name: me }];
      const start = sc.cwd ? this.abs(sc.cwd) : u.home;
      this.cwd = this.peek(start) && this.peek(start).t === 'd' ? start : '/';
      this.env.PWD = this.cwd;
      this.oldpwd = null;
      this.history = [];
      this.status = 0;
      this.pending = null;
      this.dirty = new Set();
      this.fixtures = new Map(Object.entries(sc.fixtures || {}).map(([k, v]) => [k.trim().replace(/\s+/g, ' '), v]));
      this.sudoers = sc.sudoers || {};
    }

    // ------------------------------------------------------------------ users
    get user() { return this.stack[this.stack.length - 1].name; }
    userInfo(name) { return this.users.get(name || this.user); }
    inGroup(user, group) {
      const u = this.users.get(user);
      if (!u) return false;
      if (u.group === group) return true;
      const g = this.groups.get(group);
      return !!(g && g.members.has(user));
    }
    groupsOf(user) {
      const u = this.users.get(user);
      if (!u) return [];
      const out = [u.group];
      for (const g of this.groups.values()) if (g.name !== u.group && g.members.has(user)) out.push(g.name);
      return out;
    }
    homeOwner(p) {
      for (const u of this.users.values()) if (u.name !== 'root' && u.home && u.home !== '/' && (p === u.home || p.startsWith(u.home + '/'))) return u.name;
      return null;
    }
    now() { return this.clock(); }

    // ------------------------------------------------------------------ paths and nodes
    abs(p) {
      if (p == null || p === '') return this.cwd;
      if (p[0] !== '/') p = this.cwd + '/' + p;
      const out = [];
      for (const seg of p.split('/')) { if (!seg || seg === '.') continue; if (seg === '..') out.pop(); else out.push(seg); }
      return '/' + out.join('/');
    }
    peek(path) {
      const a = this.abs(path);
      if (a === '/') return this.root;
      let cur = this.root;
      for (const seg of a.slice(1).split('/')) { if (!cur || cur.t !== 'd') return null; cur = cur.kids.get(seg); }
      return cur || null;
    }
    forceDir(path, meta) {
      const a = this.abs(path);
      let cur = this.root;
      if (a === '/') return cur;
      for (const seg of a.slice(1).split('/')) {
        let next = cur.kids.get(seg);
        if (!next || next.t !== 'd') { next = mkNode('d', Object.assign({}, meta)); cur.kids.set(seg, next); }
        cur = next;
      }
      return cur;
    }
    forceFile(path, meta, data) {
      const a = this.abs(path), cut = a.lastIndexOf('/');
      const parent = this.forceDir(a.slice(0, cut) || '/', { mode: 0o755, owner: 'root', group: 'root', mtime: meta.mtime });
      const n = mkNode('f', meta, data);
      parent.kids.set(a.slice(cut + 1), n);
      return n;
    }
    can(node, bit) {
      const u = this.user;
      if (u === 'root') return bit !== 1 || node.t === 'd' || (node.mode & 0o111) !== 0;
      if (node.owner === u) return ((node.mode >> 6) & bit) !== 0;
      if (this.inGroup(u, node.group)) return ((node.mode >> 3) & bit) !== 0;
      return (node.mode & bit) !== 0;
    }
    walk(path, opts) {
      const a = this.abs(path);
      if (a === '/') return { node: this.root, parent: null, name: '/', path: '/' };
      const parts = a.slice(1).split('/');
      let cur = this.root;
      for (let i = 0; i < parts.length; i++) {
        if (cur.t !== 'd') throw new FsError('ENOTDIR', a);
        if (!this.can(cur, 1)) throw new FsError('EACCES', a);
        const next = cur.kids.get(parts[i]);
        const last = i === parts.length - 1;
        if (!next) { if (last && opts && opts.parentOk) return { node: null, parent: cur, name: parts[i], path: a }; throw new FsError('ENOENT', a); }
        if (last) return { node: next, parent: cur, name: parts[i], path: a };
        cur = next;
      }
      throw new FsError('ENOENT', a);
    }
    readFile(path) {
      const { node } = this.walk(path);
      if (node.t === 'd') throw new FsError('EISDIR', path);
      if (!this.can(node, 4)) throw new FsError('EACCES', path);
      return node.data;
    }
    mark(path) { this.dirty.add(this.abs(path)); }
    markTree(path, node) {
      this.mark(path);
      if (node && node.t === 'd') for (const [name, kid] of node.kids) this.markTree(path === '/' ? '/' + name : path + '/' + name, kid);
    }
    newFileMeta() { const u = this.userInfo(); return { mode: 0o644, owner: u.name, group: u.group, mtime: this.now() }; }
    writeFile(path, data, append) {
      if (this.abs(path) === '/dev/null') return;
      const r = this.walk(path, { parentOk: true });
      if (r.node) {
        if (r.node.t === 'd') throw new FsError('EISDIR', path);
        if (!this.can(r.node, 2)) throw new FsError('EACCES', path);
        setData(r.node, append ? concatData(r.node.data, data) : data);
        r.node.mtime = this.now();
      } else {
        if (!this.can(r.parent, 2) || !this.can(r.parent, 1)) throw new FsError('EACCES', path);
        r.parent.kids.set(r.name, mkNode('f', this.newFileMeta(), data));
        r.parent.mtime = this.now();
      }
      this.mark(r.path);
    }
    /** May the current user delete (or rename away) the entry `name` of directory `parent`? */
    canUnlink(parent, node) {
      if (this.user === 'root') return true;
      if (!this.can(parent, 2) || !this.can(parent, 1)) return false;
      if (parent.mode & 0o1000) return node.owner === this.user || parent.owner === this.user;
      return true;
    }
    displayCwd() {
      const home = this.env.HOME;
      if (home && home !== '/' && (this.cwd === home || this.cwd.startsWith(home + '/'))) return '~' + this.cwd.slice(home.length);
      return this.cwd;
    }
    prompt() { return `${this.user}@${this.host}:${this.displayCwd()}${this.user === 'root' ? '#' : '$'} `; }

    // ------------------------------------------------------------------ expansion
    getVar(name) {
      if (name === '?') return String(this.status);
      if (name === '$') return '4242';
      if (name === '#' || name === '!' || /^[0-9]$/.test(name)) return name === '0' ? 'bash' : '';
      if (name === 'PWD') return this.cwd;
      if (name === 'RANDOM') return String(Math.floor(Math.random() * 32768));
      if (!/^[A-Za-z_][A-Za-z0-9_]*$/.test(name)) throw new ShellError('bash: ${' + name + '}: bad substitution');
      return this.env[name] != null ? String(this.env[name]) : '';
    }
    substitute(cmd) {
      if (this.depth > 4) throw new ShellError('bash: command substitution nested too deeply');
      this.depth++;
      try {
        const io = { chunks: [] };
        const code = this.execSeq(parse(tokenize(cmd)), io, true);
        this.status = code;
        return io.chunks.filter((c) => !c.err).map((c) => c.text).join('').replace(/\n+$/, '');
      } finally { this.depth--; }
    }
    expandWord(word) {
      let s = '', globbable = false;
      const parts = word.parts;
      const single = parts.length === 1 && parts[0].k !== 'lit' && !parts[0].q;
      parts.forEach((p, idx) => {
        if (p.k === 'lit') {
          let t = p.s;
          if (idx === 0 && !p.q && t[0] === '~') {
            const m = /^~([A-Za-z0-9_.-]*)(?=\/|$)/.exec(t);
            if (m) {
              const home = m[1] ? (this.users.get(m[1]) || {}).home : this.env.HOME;
              if (home) t = home + t.slice(m[0].length);
            }
          }
          if (!p.q && /[*?[]/.test(t)) globbable = true;
          s += t;
        } else if (p.k === 'var') s += this.getVar(p.name);
        else s += this.substitute(p.cmd);
      });
      if (single) return s.split(/\s+/).filter(Boolean);
      if (globbable) { const g = this.glob(s); if (g.length) return g; }
      return [s];
    }
    glob(pattern) {
      const absolute = pattern.startsWith('/');
      const segs = (absolute ? pattern.slice(1) : pattern).split('/');
      let results = [{ disp: absolute ? '' : null, path: absolute ? '/' : this.cwd }];
      const join = (d, seg) => (d === null ? seg : d.endsWith('/') ? d + seg : d + '/' + seg);
      for (let si = 0; si < segs.length; si++) {
        const seg = segs[si];
        if (seg === '') { if (si === segs.length - 1) results = results.filter((r) => { const n = this.peek(r.path); return n && n.t === 'd'; }).map((r) => ({ disp: (r.disp || '') + '/', path: r.path })); continue; }
        const next = [];
        if (!/[*?[]/.test(seg)) {
          for (const r of results) next.push({ disp: join(r.disp, seg), path: this.abs(r.path + '/' + seg) });
        } else {
          const re = globToRe(seg);
          for (const r of results) {
            let node;
            try { node = this.walk(r.path).node; } catch (e) { continue; }
            if (node.t !== 'd' || !this.can(node, 4)) continue;
            for (const name of [...node.kids.keys()].sort()) {
              if (name[0] === '.' && seg[0] !== '.') continue;
              if (re.test(name)) next.push({ disp: join(r.disp, name), path: this.abs(r.path + '/' + name) });
            }
          }
        }
        results = next;
        if (!results.length) return [];
      }
      return results.filter((r) => this.peek(r.path)).map((r) => r.disp);
    }

    // ------------------------------------------------------------------ running command lines
    run(line) {
      const io = { chunks: [] };
      let clear = false;
      line = String(line == null ? '' : line);
      if (this.pending) {
        const p = this.pending;
        this.pending = null;
        const r = p.resume(line) || {};
        if (r.out) io.chunks.push({ text: r.out, err: false });
        if (r.err) io.chunks.push({ text: r.err, err: true });
        this.status = r.code || 0;
        return this.result(io, false);
      }
      if (line.length > 4000) { io.chunks.push({ text: 'bash: that command line is too long for this lab terminal\n', err: true }); this.status = 2; return this.result(io, false); }
      if (line.trim() && !/^\s/.test(line)) {
        this.history.push(line);
        if (this.history.length > MAX_HISTORY) this.history.splice(0, this.history.length - MAX_HISTORY);
      }
      if (!line.trim()) return this.result(io, false);
      try {
        const seq = parse(tokenize(line));
        this.status = this.execSeq(seq, io, false);
        clear = !!io.clear;
      } catch (e) {
        if (e instanceof ShellError || e instanceof CmdError) { io.chunks.push({ text: e.message + '\n', err: true }); this.status = 2; }
        else { io.chunks.push({ text: 'bash: internal error: ' + (e && e.message ? e.message : String(e)) + '\n', err: true }); this.status = 1; }
      }
      return this.result(io, clear);
    }
    result(io, clear) {
      const stdout = io.chunks.filter((c) => !c.err).map((c) => c.text).join('');
      const stderr = io.chunks.filter((c) => c.err).map((c) => c.text).join('');
      return { stdout, stderr, code: this.status, chunks: io.chunks, clear, prompt: this.pending ? { text: this.pending.text, secret: !!this.pending.secret } : null };
    }
    execSeq(seq, io, sub) {
      let status = this.status;
      for (const item of seq) {
        if (item.op === '&&' && status !== 0) continue;
        if (item.op === '||' && status === 0) continue;
        status = this.execPipeline(item.pipeline, io);
        this.status = status;
        if (this.pending && !sub) break;
      }
      return status;
    }
    execPipeline(cmds, io) {
      let input = null, status = 0;
      for (let k = 0; k < cmds.length; k++) {
        const last = k === cmds.length - 1;
        const r = this.execCmd(cmds[k], input, !last, io);
        input = r.out;
        status = r.code;
      }
      if (input !== null && input !== '' && !(isBytes(input) && !input.length)) io.chunks.push({ text: isBinary(input) ? toText(input).replace(/[\x00-\x08\x0e-\x1f]/g, '.') : toText(input), err: false });
      return status;
    }
    execCmd(cmd, stdin, piped, io) {
      let argv = [];
      for (const w of cmd.words) argv.push(...this.expandWord(w));
      const outs = [];
      let errTo = null, errToOut = false;
      for (const r of cmd.redirs) {
        if (r.op === 'dup') { if (r.fd === 2 && r.to === 1) errToOut = true; continue; }
        const t = this.expandWord(r.target);
        if (t.length !== 1) return this.fail(io, `bash: ${r.target.parts.map((p) => p.s || '').join('')}: ambiguous redirect`);
        if (r.op === '<') {
          try { stdin = this.readFile(t[0]); } catch (e) { return this.fail(io, `bash: ${t[0]}: ${e.message}`); }
        } else if (r.fd === 2) errTo = { path: t[0], append: r.op === '>>' };
        else if (r.fd === 'both') { outs.push({ path: t[0], append: r.op === '>>' }); errToOut = true; }
        else outs.push({ path: t[0], append: r.op === '>>' });
      }
      // Open (create or truncate) every output file before running, like a real shell.
      for (const o of outs) {
        try { if (!o.append) this.writeFile(o.path, ''); else this.writeFile(o.path, '', true); } catch (e) { return this.fail(io, `bash: ${o.path}: ${e.message}`); }
      }
      if (errTo) { try { this.writeFile(errTo.path, '', errTo.append); } catch (e) { return this.fail(io, `bash: ${errTo.path}: ${e.message}`); } }

      // Assignments: VAR=value (alone) sets a shell variable.
      while (argv.length && /^[A-Za-z_][A-Za-z0-9_]*=/.test(argv[0]) && cmd.words.length) {
        const a = argv.shift(), eq = a.indexOf('=');
        if (!argv.length) this.env[a.slice(0, eq)] = a.slice(eq + 1);
      }
      if (!argv.length) return { out: piped ? '' : null, code: 0 };

      const tty = !piped && !outs.length;
      let r;
      try { r = this.invoke(argv, stdin, { tty, io }); } catch (e) {
        if (e instanceof ShellError) throw e;
        r = { err: (e instanceof CmdError || e instanceof FsError ? e.message : 'internal error: ' + e.message) + '\n', code: 2 };
      }
      let out = r.out == null ? '' : r.out, err = r.err || '';
      if (err && errToOut) { out = concatData(out, err); err = ''; }
      if (err) {
        if (errTo) { try { this.writeFile(errTo.path, err, true); } catch (e) { io.chunks.push({ text: `bash: ${errTo.path}: ${e.message}\n`, err: true }); } }
        else io.chunks.push({ text: err, err: true });
      }
      if (outs.length) {
        for (const o of outs) { try { this.writeFile(o.path, out, true); } catch (e) { io.chunks.push({ text: `bash: ${o.path}: ${e.message}\n`, err: true }); } }
        out = piped ? '' : null;
      }
      return { out, code: r.code || 0 };
    }
    fail(io, msg) { io.chunks.push({ text: msg + '\n', err: true }); return { out: null, code: 1 }; }
    fixture(argv) {
      const line = argv.join(' ');
      let f = this.fixtures.get(line);
      if (f === undefined && !(argv[0] in COMMANDS && !LIVE.has(argv[0]))) f = this.fixtures.get(argv[0]);
      if (f === undefined) return undefined;
      if (typeof f === 'string') return { out: f.endsWith('\n') || f === '' ? f : f + '\n', code: 0 };
      if (f.root && this.user !== 'root') return { err: f.denied ? f.denied + '\n' : `${argv[0]}: Permission denied (this needs root: try sudo ${line})\n`, code: 1 };
      const text = f.output != null ? f.output : f.out != null ? f.out : (Array.isArray(f.lines) ? joinLines(f.lines) : '');
      return { out: text && !text.endsWith('\n') ? text + '\n' : text, err: f.err ? f.err + '\n' : '', code: f.code || 0 };
    }
    invoke(argv, stdin, ctx) {
      const name = argv[0];
      if (argv[1] === '--help' && MAN[name]) return { out: 'Usage: ' + MAN[name] + '\n', code: 0 };
      const fx = this.fixture(argv);
      if (fx !== undefined) return fx;
      const fn = COMMANDS[name];
      if (fn) {
        try { return fn.call(this, argv.slice(1), stdin, ctx) || { code: 0 }; } catch (e) {
          if (e instanceof CmdError) return { err: `${name}: ${e.message}\n`, code: e.code };
          if (e instanceof FsError) return { err: `${name}: ${e.path}: ${e.message}\n`, code: 1 };
          if (e instanceof AwkError) return { err: `awk: ${e.message}\n`, code: 2 };
          throw e;
        }
      }
      const sys = /^\/(?:usr\/)?s?bin\/([a-z0-9]+)$/.exec(name);
      if (sys && COMMANDS[sys[1]]) return this.invoke([sys[1], ...argv.slice(1)], stdin, ctx);
      if (name.includes('/')) {
        let node = null;
        try { node = this.walk(name).node; } catch (e) { return { err: `bash: ${name}: ${e.message}\n`, code: 127 }; }
        if (node.t === 'd') return { err: `bash: ${name}: Is a directory\n`, code: 126 };
        return { err: `bash: ${name}: running programs and scripts is switched off in this lab. Read it instead: cat ${name}\n`, code: 126 };
      }
      if (UNAVAILABLE.includes(name)) return { err: `${name}: not available in this browser lab. This terminal imitates Linux for investigation: it does not run real programs or reach the network. Type 'help' to see what you can use.\n`, code: 127 };
      return { err: `${name}: command not found\nHint: type 'help' to see the commands this lab terminal knows.\n`, code: 127 };
    }
    asRoot(fn) {
      this.stack.push({ name: 'root', temp: true });
      try { return fn(); } finally { this.stack.pop(); }
    }

    // ------------------------------------------------------------------ helpers for commands
    inputs(files, stdin, cmd, opts) {
      const out = [];
      let err = '';
      if (!files.length) out.push({ name: '-', data: stdin == null ? '' : stdin });
      for (const f of files) {
        if (f === '-') { out.push({ name: '-', data: stdin == null ? '' : stdin }); continue; }
        try { out.push({ name: f, data: this.readFile(f) }); } catch (e) {
          if (e.fs === 'EISDIR' && opts && opts.dirOk) continue;
          err += `${cmd}: ${f}: ${e.message}\n`;
        }
      }
      return { list: out, err };
    }
    sortedKids(node) { return [...node.kids.keys()].sort((a, b) => (a < b ? -1 : a > b ? 1 : 0)); }
    complete(line) {
      const m = /(\S*)$/.exec(line), word = m[1], before = line.slice(0, line.length - word.length);
      const first = !before.trim() || /(\||&&|;|\|\|)\s*$/.test(before) || /^\s*sudo\s+$/.test(before);
      let options;
      if (first && !word.includes('/')) {
        const names = new Set([...Object.keys(COMMANDS), ...[...this.fixtures.keys()].map((k) => k.split(' ')[0])]);
        options = [...names].filter((n) => n.startsWith(word)).sort();
      } else {
        const exp = word.startsWith('~') ? (this.env.HOME || '') + word.slice(1) : word;
        const cut = exp.lastIndexOf('/');
        const dirPart = cut >= 0 ? exp.slice(0, cut + 1) : '', prefix = cut >= 0 ? exp.slice(cut + 1) : exp;
        let node = null;
        try { node = this.walk(dirPart || '.').node; } catch (e) { node = null; }
        options = [];
        if (node && node.t === 'd' && this.can(node, 4)) {
          for (const name of this.sortedKids(node)) {
            if (!name.startsWith(prefix) || (name[0] === '.' && prefix[0] !== '.')) continue;
            const kid = node.kids.get(name);
            options.push((cut >= 0 ? word.slice(0, word.lastIndexOf('/') + 1) : '') + name + (kid.t === 'd' ? '/' : ''));
          }
        }
      }
      if (!options.length) return { line, options: [] };
      let common = options[0];
      for (const o of options) while (!o.startsWith(common)) common = common.slice(0, -1);
      const done = options.length === 1 && !options[0].endsWith('/');
      return { line: before + (common.length > word.length ? common : word) + (done ? ' ' : ''), options: options.length > 1 ? options : [] };
    }

    // ------------------------------------------------------------------ saving and restoring
    serialize(node) {
      const base = { t: node.t, mode: node.mode, owner: node.owner, group: node.group, mtime: node.mtime };
      if (node.t === 'f') { if (isBytes(node.data)) base.b64 = b64encode(node.data); else base.data = node.data; }
      return base;
    }
    snapshot() {
      const files = {};
      for (const p of [...this.dirty].sort()) { const n = this.peek(p); files[p] = n ? this.serialize(n) : null; }
      return { v: SNAPSHOT_VERSION, key: this.key, cwd: this.cwd, oldpwd: this.oldpwd, stack: this.stack.filter((f) => !f.temp), env: this.env, history: this.history, files };
    }
    restore(snap) {
      if (!snap || snap.v !== SNAPSHOT_VERSION || snap.key !== this.key) return false;
      const paths = Object.keys(snap.files || {}).sort((a, b) => a.split('/').length - b.split('/').length || (a < b ? -1 : 1));
      for (const p of paths) {
        const s = snap.files[p], a = this.abs(p), cut = a.lastIndexOf('/');
        const parent = this.peek(a.slice(0, cut) || '/');
        this.dirty.add(a);
        if (!s) { if (parent && parent.t === 'd') parent.kids.delete(a.slice(cut + 1)); continue; }
        if (!parent || parent.t !== 'd') continue;
        const existing = parent.kids.get(a.slice(cut + 1));
        if (s.t === 'd' && existing && existing.t === 'd') Object.assign(existing, { mode: s.mode, owner: s.owner, group: s.group, mtime: s.mtime });
        else parent.kids.set(a.slice(cut + 1), mkNode(s.t, s, s.t === 'f' ? (s.b64 != null ? b64decode(s.b64) : s.data) : null));
      }
      if (Array.isArray(snap.stack) && snap.stack.length && snap.stack.every((f) => this.users.has(f.name))) this.stack = snap.stack.map((f) => ({ name: f.name, env: f.env }));
      if (snap.env && typeof snap.env === 'object') this.env = Object.assign({}, snap.env);
      const cwd = this.peek(snap.cwd || '/');
      this.cwd = cwd && cwd.t === 'd' ? this.abs(snap.cwd) : this.cwd;
      this.oldpwd = snap.oldpwd || null;
      this.history = Array.isArray(snap.history) ? snap.history.slice(-MAX_HISTORY).map(String) : [];
      return true;
    }
  }

  // ======================================================================= ls helpers
  function humanSize(n) {
    if (n < 1024) return String(n);
    const units = ['K', 'M', 'G', 'T'];
    let v = n, u = -1;
    do { v /= 1024; u++; } while (v >= 1024 && u < units.length - 1);
    return (v < 10 ? (Math.ceil(v * 10) / 10).toFixed(1) : String(Math.ceil(v))) + units[u];
  }
  function lsTime(ms, now) {
    const d = new Date(ms), recent = Math.abs(now - ms) < 182.5 * 86400000;
    return `${MONTHS[d.getUTCMonth()]} ${String(d.getUTCDate()).padStart(2, ' ')} ${recent ? p2(d.getUTCHours()) + ':' + p2(d.getUTCMinutes()) : ' ' + d.getUTCFullYear()}`;
  }
  function columns(names, width) {
    if (!names.length) return [];
    const w = Math.max(...names.map((n) => n.length)) + 2;
    const cols = Math.max(1, Math.floor((width + 2) / w));
    const rows = Math.ceil(names.length / cols);
    const out = [];
    for (let r = 0; r < rows; r++) {
      let line = '';
      for (let c = 0; c < cols; c++) { const n = names[c * rows + r]; if (n === undefined) continue; line += (c * rows + r + rows < names.length ? n.padEnd(w) : n); }
      out.push(line.trimEnd());
    }
    return out;
  }

  // ======================================================================= hashing commands
  function hashCommand(name, fn) {
    return function (args, stdin) {
      const { o, rest } = getopts(args, { flags: 'cb', long: { check: 'c', binary: 'b' } });
      let out = '', err = '', code = 0;
      if (o.c) {
        const { list, err: e } = this.inputs(rest, stdin, name);
        err += e;
        let bad = 0;
        for (const inp of list) {
          for (const line of splitLines(toText(inp.data))) {
            const m = /^([0-9a-fA-F]+)\s+\*?(.+)$/.exec(line.trim());
            if (!m) continue;
            let actual = null;
            try { actual = fn(this.readFile(m[2])); } catch (x) { err += `${name}: ${m[2]}: ${x.message}\n`; out += `${m[2]}: FAILED open or read\n`; bad++; continue; }
            if (actual === m[1].toLowerCase()) out += `${m[2]}: OK\n`; else { out += `${m[2]}: FAILED\n`; bad++; }
          }
        }
        if (bad) err += `${name}: WARNING: ${bad} computed checksum${bad > 1 ? 's' : ''} did NOT match\n`;
        return { out, err, code: bad || e ? 1 : 0 };
      }
      const { list, err: e } = this.inputs(rest, stdin, name);
      for (const inp of list) out += `${fn(inp.data)}  ${inp.name}\n`;
      if (e) code = 1;
      return { out, err: err + e, code };
    };
  }

  // ======================================================================= find
  function findCommand(args) {
    const sh = this;
    let i = 0;
    const paths = [];
    while (i < args.length && !/^[-!(]/.test(args[i]) && args[i] !== ')') paths.push(args[i++]);
    if (!paths.length) paths.push('.');
    const toks = args.slice(i);
    let k = 0, maxdepth = Infinity, mindepth = 0, hasAction = false;
    const out = [], execPlus = [];
    let err = '';
    const now = sh.now();
    const need = (t) => { if (k >= toks.length) throw new CmdError(`missing argument to \`${t}'`); return toks[k++]; };
    const cmpNum = (spec, value) => { const m = /^([+-]?)(\d+)$/.exec(spec); if (!m) throw new CmdError(`invalid argument \`${spec}'`); const n = +m[2]; return m[1] === '+' ? value > n : m[1] === '-' ? value < n : value === n; };
    function primary() {
      const t = toks[k++];
      switch (t) {
        case '-name': { const re = globToRe(need(t)); return (e) => re.test(e.name); }
        case '-iname': { const re = globToRe(need(t), 'i'); return (e) => re.test(e.name); }
        case '-path': case '-wholename': { const re = globToRe(need(t)); return (e) => re.test(e.disp); }
        case '-type': { const v = need(t); if (!'fdl'.includes(v)) throw new CmdError(`Unknown argument to -type: ${v}`); return (e) => (v === 'f' ? e.node.t === 'f' : v === 'd' ? e.node.t === 'd' : false); }
        case '-perm': {
          const v = need(t), kind = v[0] === '-' ? 'all' : v[0] === '/' ? 'any' : 'exact', spec = kind === 'exact' ? v : v.slice(1);
          const want = applyMode(spec, 0, false);
          return (e) => (kind === 'all' ? (e.node.mode & want) === want : kind === 'any' ? (want === 0 || (e.node.mode & want) !== 0) : (e.node.mode & 0o7777) === want);
        }
        case '-user': { const v = need(t); if (!sh.users.has(v) && !/^\d+$/.test(v)) throw new CmdError(`'${v}' is not the name of a known user`); return (e) => e.node.owner === v || String((sh.users.get(e.node.owner) || {}).uid) === v; }
        case '-group': { const v = need(t); return (e) => e.node.group === v; }
        case '-nouser': return (e) => !sh.users.has(e.node.owner);
        case '-size': {
          const v = need(t), m = /^([+-]?)(\d+)([cwbkMG]?)$/.exec(v);
          if (!m) throw new CmdError(`invalid -size argument \`${v}'`);
          const unit = { c: 1, w: 2, b: 512, k: 1024, M: 1048576, G: 1073741824, '': 512 }[m[3]];
          return (e) => cmpNum(m[1] + m[2], Math.ceil(nodeSize(e.node) / unit));
        }
        case '-empty': return (e) => (e.node.t === 'd' ? e.node.kids.size === 0 : nodeSize(e.node) === 0);
        case '-newer': { const f = need(t); let ref; try { ref = sh.walk(f).node; } catch (x) { throw new CmdError(`'${f}': ${x.message}`); } return (e) => e.node.mtime > ref.mtime; }
        case '-mtime': { const v = need(t); return (e) => cmpNum(v, Math.floor((now - e.node.mtime) / 86400000)); }
        case '-mmin': { const v = need(t); return (e) => cmpNum(v, Math.ceil((now - e.node.mtime) / 60000)); }
        case '-readable': return (e) => sh.can(e.node, 4);
        case '-writable': return (e) => sh.can(e.node, 2);
        case '-executable': return (e) => sh.can(e.node, 1);
        case '-maxdepth': maxdepth = +need(t); return () => true;
        case '-mindepth': mindepth = +need(t); return () => true;
        case '-true': return () => true;
        case '-false': return () => false;
        case '-print': hasAction = true; return (e) => { out.push(e.disp); return true; };
        case '-ls': hasAction = true; return (e) => { out.push(`${String(e.node.ino).padStart(7)} ${String(Math.ceil(nodeSize(e.node) / 1024)).padStart(4)} ${modeString(e.node)}   1 ${e.node.owner.padEnd(8)} ${e.node.group.padEnd(8)} ${String(nodeSize(e.node)).padStart(8)} ${lsTime(e.node.mtime, now)} ${e.disp}`); return true; };
        case '-delete': throw new CmdError('-delete is switched off in this lab');
        case '-exec': case '-ok': {
          hasAction = true;
          const cmd = [];
          while (k < toks.length && toks[k] !== ';' && toks[k] !== '+') cmd.push(toks[k++]);
          if (k >= toks.length) throw new CmdError(`missing argument to \`${t}'`);
          const plus = toks[k++] === '+';
          if (!cmd.length) throw new CmdError(`missing argument to \`${t}'`);
          if (cmd[0] === 'find') throw new CmdError('find inside -exec is not supported here');
          if (plus) { const entry = { cmd, files: [] }; execPlus.push(entry); return (e) => { entry.files.push(e.disp); return true; }; }
          return (e) => {
            const r = sh.invoke(cmd.map((a) => a.replace(/\{\}/g, e.disp)), null, { tty: false });
            if (r.out) out.push(toText(r.out).replace(/\n$/, ''));
            if (r.err) err += r.err;
            return !r.code;
          };
        }
        case '!': case '-not': { const f = notExpr(); return (e) => !f(e); }
        case '(': { const f = orExpr(); if (toks[k++] !== ')') throw new CmdError("invalid expression; I was expecting to find a ')' somewhere"); return f; }
        default: throw new CmdError(t === undefined ? 'expected an expression' : `unknown predicate \`${t}'`);
      }
    }
    function notExpr() { return primary(); }
    function andExpr() {
      let f = primary();
      while (k < toks.length && toks[k] !== ')' && toks[k] !== '-o' && toks[k] !== '-or') {
        if (toks[k] === '-a' || toks[k] === '-and') k++;
        const g = primary(), prev = f;
        f = (e) => prev(e) && g(e);
      }
      return f;
    }
    function orExpr() {
      let f = andExpr();
      while (toks[k] === '-o' || toks[k] === '-or') { k++; const g = andExpr(), prev = f; f = (e) => prev(e) || g(e); }
      return f;
    }
    let pred = toks.length ? orExpr() : () => true;
    if (k < toks.length) throw new CmdError(`paths must precede expression: \`${toks[k]}'`);
    if (!hasAction) { const p = pred; pred = (e) => { if (p(e)) out.push(e.disp); return true; }; }
    let code = 0;
    const visit = (node, disp, name, depth) => {
      if (depth >= mindepth) pred({ node, disp, name });
      if (node.t !== 'd' || depth >= maxdepth) return;
      if (!sh.can(node, 4) || !sh.can(node, 1)) { err += `find: '${disp}': Permission denied\n`; code = 1; return; }
      for (const kid of sh.sortedKids(node)) visit(node.kids.get(kid), disp.endsWith('/') ? disp + kid : disp + '/' + kid, kid, depth + 1);
    };
    for (const p of paths) {
      let node;
      try { node = sh.walk(p).node; } catch (e) { err += `find: '${p}': ${e.message}\n`; code = 1; continue; }
      visit(node, p, p.split('/').filter(Boolean).pop() || p, 0);
    }
    for (const x of execPlus) {
      if (!x.files.length) continue;
      const argv = [];
      for (const a of x.cmd) { if (a === '{}') argv.push(...x.files); else argv.push(a); }
      const r = sh.invoke(argv, null, { tty: false });
      if (r.out) out.push(toText(r.out).replace(/\n$/, ''));
      if (r.err) err += r.err;
    }
    return { out: joinLines(out), err, code };
  }

  // ======================================================================= grep
  function grepCommand(args, stdin) {
    const { o, rest } = getopts(args, {
      flags: 'ivcnrRElLhHoqswxFIa', withArg: 'emABCf', multi: 'e',
      long: { 'ignore-case': 'i', 'invert-match': 'v', count: 'c', 'line-number': 'n', recursive: 'r', 'extended-regexp': 'E', 'files-with-matches': 'l',
        'files-without-match': 'L', 'only-matching': 'o', 'word-regexp': 'w', 'line-regexp': 'x', 'fixed-strings': 'F', quiet: 'q', silent: 'q', 'no-filename': 'h',
        'with-filename': 'H', 'max-count': 'm', regexp: 'e', 'after-context': 'A', 'before-context': 'B', context: 'C', 'no-messages': 's', text: 'a' },
    });
    if (o.f) throw new CmdError('-f (patterns from a file) is not supported here', 2);
    const patterns = o.e || (rest.length ? [rest.shift()] : null);
    if (!patterns) throw new CmdError("usage: grep [OPTION]... PATTERNS [FILE]...\nTry 'man grep' for more information.", 2);
    let src = patterns.map((p) => (o.F ? escapeRe(p) : posixToJs(p, o.E))).map((s) => (patterns.length > 1 ? '(?:' + s + ')' : s)).join('|');
    if (o.w) src = '(?<![A-Za-z0-9_])(?:' + src + ')(?![A-Za-z0-9_])';
    if (o.x) src = '^(?:' + src + ')$';
    const re = makeRegex(src, (o.i ? 'i' : '') + 'g');
    const recursive = o.r || o.R;
    const after = +(o.A || o.C || 0), before = +(o.B || o.C || 0), maxCount = o.m != null ? +o.m : Infinity;
    const targets = [];
    let err = '';
    const walkDir = (node, disp) => {
      if (!this.can(node, 4) || !this.can(node, 1)) { if (!o.s) err += `grep: ${disp}: Permission denied\n`; return; }
      for (const name of this.sortedKids(node)) {
        const kid = node.kids.get(name), d = disp === '' ? name : disp.endsWith('/') ? disp + name : disp + '/' + name;
        if (kid.t === 'd') walkDir(kid, d);
        else if (this.can(kid, 4)) targets.push({ name: d, data: kid.data });
        else if (!o.s) err += `grep: ${d}: Permission denied\n`;
      }
    };
    if (!rest.length) {
      if (recursive) walkDir(this.walk('.').node, '');
      else targets.push({ name: '(standard input)', data: stdin == null ? '' : stdin });
    }
    for (const f of rest) {
      if (f === '-') { targets.push({ name: '(standard input)', data: stdin == null ? '' : stdin }); continue; }
      let node;
      try { node = this.walk(f).node; } catch (e) { if (!o.s) err += `grep: ${f}: ${e.message}\n`; continue; }
      if (node.t === 'd') { if (recursive) walkDir(node, f); else if (!o.s) err += `grep: ${f}: Is a directory\n`; continue; }
      if (!this.can(node, 4)) { if (!o.s) err += `grep: ${f}: Permission denied\n`; continue; }
      targets.push({ name: f, data: node.data });
    }
    const showName = o.H || ((targets.length > 1 || recursive) && !o.h);
    const out = [];
    let any = false;
    for (const t of targets) {
      const binary = isBinary(t.data) && !o.a;
      const lines = splitLines(binary ? toText(t.data).replace(/�/g, '\x00') : toText(t.data));
      const hits = [];
      for (let i = 0; i < lines.length && hits.length < maxCount; i++) { re.lastIndex = 0; if (re.test(lines[i]) !== !!o.v) hits.push(i); }
      if (hits.length) any = true;
      if (o.q) { if (any) return { out: '', err: '', code: 0 }; continue; }
      if (o.l) { if (hits.length) out.push(t.name); continue; }
      if (o.L) { if (!hits.length) out.push(t.name); continue; }
      if (o.c) { out.push((showName ? t.name + ':' : '') + hits.length); continue; }
      if (binary) { if (hits.length) out.push(`grep: ${t.name}: binary file matches`); continue; }
      const prefix = (i, sep) => (showName ? t.name + sep : '') + (o.n ? (i + 1) + sep : '');
      if (after || before) {
        const show = new Map();
        for (const h of hits) { for (let j = Math.max(0, h - before); j <= Math.min(lines.length - 1, h + after); j++) if (!show.has(j)) show.set(j, false); show.set(h, true); }
        let prev = -2;
        for (const j of [...show.keys()].sort((a, b) => a - b)) { if (prev >= 0 && j > prev + 1) out.push('--'); out.push(prefix(j, show.get(j) ? ':' : '-') + lines[j]); prev = j; }
        continue;
      }
      for (const i of hits) {
        if (o.o && !o.v) {
          re.lastIndex = 0;
          let m;
          while ((m = re.exec(lines[i]))) { if (m[0] === '') { re.lastIndex++; continue; } out.push(prefix(i, ':') + m[0]); }
        } else out.push(prefix(i, ':') + lines[i]);
      }
    }
    return { out: joinLines(out), err, code: err && !any ? 2 : any ? 0 : 1 };
  }

  // ======================================================================= sort / uniq / cut / wc / awk / sed / tr
  function parseKey(spec) {
    const m = /^(\d+)(?:\.\d+)?([bdfgiMhnRrV]*)(?:,(\d+)(?:\.\d+)?([bdfgiMhnRrV]*))?$/.exec(spec);
    if (!m) throw new CmdError(`invalid number at field start: invalid count at start of '${spec}'`, 2);
    return { start: +m[1], end: m[3] ? +m[3] : null, mods: (m[2] || '') + (m[4] || '') };
  }
  function sortCommand(args, stdin) {
    const { o, rest } = getopts(args, { flags: 'nrufbhVcsM', withArg: 'kto', multi: 'k', long: { 'numeric-sort': 'n', reverse: 'r', unique: 'u', 'ignore-case': 'f', key: 'k', 'field-separator': 't', 'human-numeric-sort': 'h', output: 'o' } });
    const { list, err } = this.inputs(rest, stdin, 'sort');
    const lines = list.flatMap((x) => splitLines(toText(x.data)));
    const keys = (o.k || []).map(parseKey);
    const sep = o.t;
    if (sep != null && sep.length !== 1) throw new CmdError('multi-character tab', 2);
    const fieldsOf = (line) => (sep != null ? line.split(sep) : line.replace(/^\s+/, '').split(/\s+/));
    const keyText = (line, k) => { const f = fieldsOf(line); return f.slice(k.start - 1, k.end ? k.end : f.length).join(sep != null ? sep : ' '); };
    const HUM = { K: 1e3, M: 1e6, G: 1e9, T: 1e12, k: 1e3 };
    const numOf = (s, human) => { const m = /^\s*([-+]?(?:\d+\.?\d*|\.\d+))([KMGTk]?)/.exec(s); return m ? parseFloat(m[1]) * (human && m[2] ? HUM[m[2]] : 1) : 0; };
    const cmpText = (a, b, mods) => {
      if (mods.includes('n') || mods.includes('h') || mods.includes('g')) return numOf(a, mods.includes('h')) - numOf(b, mods.includes('h'));
      if (mods.includes('f')) { a = a.toUpperCase(); b = b.toUpperCase(); }
      if (mods.includes('b')) { a = a.trim(); b = b.trim(); }
      return a < b ? -1 : a > b ? 1 : 0;
    };
    const globalMods = (o.n ? 'n' : '') + (o.h ? 'h' : '') + (o.f ? 'f' : '') + (o.b ? 'b' : '');
    const compare = (a, b) => {
      for (const k of keys) {
        const mods = k.mods.replace('r', '') || globalMods;
        let c = cmpText(keyText(a, k), keyText(b, k), mods);
        if (k.mods.includes('r')) c = -c;
        if (c) return o.r && !k.mods.includes('r') ? -c : c;
      }
      if (!keys.length) { const c = cmpText(a, b, globalMods); if (c) return o.r ? -c : c; }
      if (o.u) return 0;
      const c = a < b ? -1 : a > b ? 1 : 0;
      return o.r ? -c : c;
    };
    const sorted = lines.map((l, i) => [l, i]).sort((x, y) => compare(x[0], y[0]) || x[1] - y[1]).map((x) => x[0]);
    let result = sorted;
    if (o.u) { result = []; for (const l of sorted) if (!result.length || compare(result[result.length - 1], l) !== 0) result.push(l); }
    if (o.o) { this.writeFile(o.o, joinLines(result)); return { out: '', err, code: err ? 2 : 0 }; }
    return { out: joinLines(result), err, code: err ? 2 : 0 };
  }
  function parseList(spec) {
    const ranges = [];
    for (const part of String(spec).split(',')) {
      const m = /^(\d*)(-?)(\d*)$/.exec(part);
      if (!m || (!m[1] && !m[3])) throw new CmdError(`invalid field value '${part}'`);
      const a = m[1] ? +m[1] : 1, b = m[2] ? (m[3] ? +m[3] : Infinity) : a;
      if (a < 1) throw new CmdError('fields and positions are numbered from 1');
      ranges.push([a, b]);
    }
    return (n) => ranges.some(([a, b]) => n >= a && n <= b);
  }

  // ======================================================================= the command table
  const COMMANDS = {
    help() {
      const groups = [
        ['Moving around', 'pwd cd ls tree'],
        ['Reading files', 'cat head tail less more file stat strings xxd hexdump nl'],
        ['Searching and counting', 'grep find wc sort uniq cut awk sed tr rev'],
        ['Files', 'touch mkdir rmdir cp mv rm chmod chown chgrp tee'],
        ['Hashes and encoding', 'sha256sum sha1sum md5sum base64'],
        ['Users and privileges', 'whoami id groups sudo su exit getent'],
        ['The system (lab data)', 'ps ss netstat who w last lastlog journalctl systemctl crontab ip ifconfig uname uptime df free lsof dmesg'],
        ['Shell', 'echo printf date hostname env export history clear man help'],
      ];
      const out = ['Commands in this lab terminal (it imitates Linux in your browser: nothing runs on a real server):', ''];
      for (const [t, c] of groups) out.push(`  ${t}:`, '    ' + c.split(' ').filter((n) => n in COMMANDS || this.fixtures.has(n)).join('  '));
      out.push('', "Pipes |, redirects > >> 2>&1, && ; and * work. 'man <command>' gives one-line help. Up/Down = history, Tab = complete.");
      return { out: joinLines(out) };
    },
    man(args) {
      if (!args.length) throw new CmdError('What manual page do you want?\nFor example, try \'man grep\'.');
      const out = [], miss = [];
      for (const a of args) (MAN[a] ? out.push(MAN[a]) : miss.push(`No manual entry for ${a}`));
      return { out: joinLines(out), err: miss.length ? joinLines(miss) : '', code: miss.length ? 16 : 0 };
    },
    clear(args, stdin, ctx) { if (ctx.io) ctx.io.clear = true; return { out: '' }; },
    true() { return { code: 0 }; },
    false() { return { code: 1 }; },
    sleep() { return { code: 0 }; },
    pwd() { return { out: this.cwd + '\n' }; },
    cd(args) {
      let target = args[0];
      if (args.length > 1) throw new CmdError('too many arguments');
      if (target === undefined || target === '') target = this.env.HOME || '/';
      if (target === '-') { if (!this.oldpwd) throw new CmdError('OLDPWD not set'); target = this.oldpwd; }
      let node;
      try { node = this.walk(target).node; } catch (e) { return { err: `bash: cd: ${args[0] || target}: ${e.message}\n`, code: 1 }; }
      if (node.t !== 'd') return { err: `bash: cd: ${target}: Not a directory\n`, code: 1 };
      if (!this.can(node, 1)) return { err: `bash: cd: ${target}: Permission denied\n`, code: 1 };
      this.oldpwd = this.cwd;
      this.cwd = this.abs(target);
      this.env.PWD = this.cwd;
      this.env.OLDPWD = this.oldpwd;
      return { out: args[0] === '-' ? this.cwd + '\n' : '' };
    },
    ls(args, stdin, ctx) {
      const { o, rest } = getopts(args, { flags: 'laAhRtrS1dFi', long: { all: 'a', 'almost-all': 'A', 'human-readable': 'h', recursive: 'R', directory: 'd', classify: 'F' } });
      const targets = rest.length ? rest : ['.'];
      const now = this.now();
      let err = '', code = 0;
      const out = [];
      const sortEntries = (list) => {
        list.sort((a, b) => (o.t ? b.node.mtime - a.node.mtime : 0) || (o.S ? nodeSize(b.node) - nodeSize(a.node) : 0) || (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
        if (o.r) list.reverse();
        return list;
      };
      const suffix = (n) => (o.F ? (n.t === 'd' ? '/' : (n.mode & 0o111) ? '*' : '') : '');
      const format = (list) => {
        if (o.l) {
          const rows = list.map((e) => [(o.i ? String(e.node.ino) + ' ' : '') + modeString(e.node), String(e.node.t === 'd' ? 2 + [...e.node.kids.values()].filter((k) => k.t === 'd').length : 1), e.node.owner, e.node.group, o.h ? humanSize(nodeSize(e.node)) : String(nodeSize(e.node)), lsTime(e.node.mtime, now), e.name + suffix(e.node)]);
          const w = [0, 1, 2, 3, 4].map((c) => Math.max(...rows.map((r) => r[c].length)));
          return rows.map((r) => `${r[0]} ${r[1].padStart(w[1])} ${r[2].padEnd(w[2])} ${r[3].padEnd(w[3])} ${r[4].padStart(w[4])} ${r[5]} ${r[6]}`);
        }
        const names = list.map((e) => (o.i ? e.node.ino + ' ' : '') + e.name + suffix(e.node));
        return ctx.tty && !o['1'] ? columns(names, this.cols) : names;
      };
      const files = [], dirs = [];
      for (const t of targets) {
        try {
          const r = this.walk(t);
          (r.node.t === 'd' && !o.d ? dirs : files).push({ name: t, node: r.node, path: r.path });
        } catch (e) { err += `ls: cannot access '${t}': ${e.message}\n`; code = 2; }
      }
      if (files.length) out.push(...format(sortEntries(files)));
      const multi = targets.length > 1 || o.R;
      const doDir = (d, label) => {
        if (multi) { if (out.length) out.push(''); out.push(label + ':'); }
        if (!this.can(d.node, 4)) { err += `ls: cannot open directory '${label}': Permission denied\n`; code = 2; return; }
        let entries = [...d.node.kids].filter(([n]) => o.a || o.A || n[0] !== '.').map(([n, node]) => ({ name: n, node, path: d.path === '/' ? '/' + n : d.path + '/' + n }));
        entries = sortEntries(entries);
        if (o.a) entries.unshift({ name: '.', node: d.node, path: d.path }, { name: '..', node: this.peek(d.path + '/..'), path: this.abs(d.path + '/..') });
        if (o.l) out.push('total ' + entries.reduce((s, e) => s + (e.node.t === 'd' ? 4 : Math.ceil(nodeSize(e.node) / 4096) * 4), 0));
        out.push(...format(entries));
        if (o.R) for (const e of entries) if (e.node.t === 'd' && e.name !== '.' && e.name !== '..') doDir(e, label.endsWith('/') ? label + e.name : label + '/' + e.name);
      };
      for (const d of sortEntries(dirs)) doDir(d, d.name);
      return { out: joinLines(out), err, code };
    },
    tree(args) {
      const target = args.filter((a) => a[0] !== '-')[0] || '.', all = args.includes('-a');
      const { node } = this.walk(target);
      const out = [target];
      let dirs = 0, files = 0;
      const rec = (n, prefix) => {
        if (!this.can(n, 4)) { out.push(prefix + '[error opening dir]'); return; }
        const names = this.sortedKids(n).filter((k) => all || k[0] !== '.');
        names.forEach((name, i) => {
          const kid = n.kids.get(name), last = i === names.length - 1;
          out.push(prefix + (last ? '└── ' : '├── ') + name);
          if (kid.t === 'd') { dirs++; rec(kid, prefix + (last ? '    ' : '│   ')); } else files++;
        });
      };
      if (node.t === 'd') rec(node, '');
      out.push('', `${dirs} director${dirs === 1 ? 'y' : 'ies'}, ${files} file${files === 1 ? '' : 's'}`);
      return { out: joinLines(out) };
    },
    cat(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'nAvbsE', long: { number: 'n' } });
      const { list, err } = this.inputs(rest, stdin, 'cat');
      let data = list.length === 1 ? list[0].data : list.reduce((acc, x) => concatData(acc, x.data), '');
      if (o.n) { let n = 0; data = joinLines(splitLines(toText(data)).map((l) => String(++n).padStart(6) + '\t' + l)); }
      if (o.A || o.E) data = joinLines(splitLines(toText(data)).map((l) => (o.A ? l.replace(/\t/g, '^I') : l) + '$'));
      return { out: data, err, code: err ? 1 : 0 };
    },
    head(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'qv', withArg: 'nc', numeric: true, long: { lines: 'n', bytes: 'c' } });
      const n = o.num != null ? o.num : o.n != null ? parseInt(o.n, 10) : 10;
      if (isNaN(n)) throw new CmdError(`invalid number of lines: '${o.n}'`);
      const { list, err } = this.inputs(rest, stdin, 'head');
      const parts = list.map((x, i) => {
        const body = o.c != null ? toBytes(x.data).subarray(0, +o.c) : joinLines(n < 0 ? splitLines(toText(x.data)).slice(0, n) : splitLines(toText(x.data)).slice(0, n));
        return list.length > 1 ? concatData((i ? '\n' : '') + `==> ${x.name} <==\n`, body) : body;
      });
      return { out: parts.reduce((a, b) => concatData(a, b), ''), err, code: err ? 1 : 0 };
    },
    tail(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'fFqv', withArg: 'nc', numeric: true, long: { lines: 'n', bytes: 'c', follow: 'f' } });
      const spec = o.num != null ? String(o.num) : o.n != null ? String(o.n) : '10';
      const fromStart = spec.startsWith('+'), n = parseInt(spec.replace('+', ''), 10);
      if (isNaN(n)) throw new CmdError(`invalid number of lines: '${spec}'`);
      const { list, err } = this.inputs(rest, stdin, 'tail');
      const parts = list.map((x, i) => {
        let body;
        if (o.c != null) { const b = toBytes(x.data); body = b.subarray(Math.max(0, b.length - +o.c)); }
        else { const lines = splitLines(toText(x.data)); body = joinLines(fromStart ? lines.slice(Math.max(0, n - 1)) : n === 0 ? [] : lines.slice(-n)); }
        return list.length > 1 ? concatData((i ? '\n' : '') + `==> ${x.name} <==\n`, body) : body;
      });
      const note = o.f || o.F ? 'tail: -f follows a file as it grows; in this lab the file does not change, so this is its end.\n' : '';
      return { out: parts.reduce((a, b) => concatData(a, b), ''), err: err + note, code: err ? 1 : 0 };
    },
    less(args, stdin) { return COMMANDS.cat.call(this, args.filter((a) => a[0] !== '-' && a[0] !== '+'), stdin); },
    more(args, stdin) { return COMMANDS.cat.call(this, args.filter((a) => a[0] !== '-' && a[0] !== '+'), stdin); },
    grep: grepCommand,
    egrep(args, stdin) { return grepCommand.call(this, ['-E', ...args], stdin); },
    fgrep(args, stdin) { return grepCommand.call(this, ['-F', ...args], stdin); },
    find: findCommand,
    wc(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'lwcmL', long: { lines: 'l', words: 'w', bytes: 'c', chars: 'm' } });
      const sel = o.l || o.w || o.c || o.m ? ['l', 'w', 'm', 'c'].filter((k) => o[k]) : ['l', 'w', 'c'];
      const { list, err } = this.inputs(rest, stdin, 'wc', {});
      const rows = list.map((x) => {
        const t = toText(x.data);
        const v = { l: (t.match(/\n/g) || []).length, w: (t.match(/\S+/g) || []).length, c: toBytes(x.data).length, m: [...t].length };
        return { name: rest.length ? x.name : '', vals: sel.map((k) => v[k]) };
      });
      if (rows.length > 1) rows.push({ name: 'total', vals: sel.map((_, i) => rows.reduce((s, r) => s + r.vals[i], 0)) });
      const single = rows.length === 1 && sel.length === 1;
      const w = single ? 0 : (!rest.length ? 7 : Math.max(1, ...rows.flatMap((r) => r.vals.map((v) => String(v).length))));
      const out = rows.map((r) => r.vals.map((v) => String(v).padStart(w)).join(' ') + (r.name ? ' ' + r.name : ''));
      return { out: joinLines(out), err, code: err ? 1 : 0 };
    },
    sort: sortCommand,
    uniq(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'cdui', long: { count: 'c', repeated: 'd', unique: 'u', 'ignore-case': 'i' } });
      const { list, err } = this.inputs(rest.slice(0, 1), stdin, 'uniq');
      const lines = list.flatMap((x) => splitLines(toText(x.data)));
      const out = [];
      const same = (a, b) => (o.i ? a.toLowerCase() === b.toLowerCase() : a === b);
      for (let i = 0; i < lines.length;) {
        let j = i + 1;
        while (j < lines.length && same(lines[j], lines[i])) j++;
        const n = j - i;
        if ((!o.d || n > 1) && (!o.u || n === 1)) out.push(o.c ? String(n).padStart(7) + ' ' + lines[i] : lines[i]);
        i = j;
      }
      if (rest[1]) { this.writeFile(rest[1], joinLines(out)); return { out: '', err }; }
      return { out: joinLines(out), err, code: err ? 1 : 0 };
    },
    cut(args, stdin) {
      const { o, rest } = getopts(args, { flags: 's', withArg: 'dfcb', long: { delimiter: 'd', fields: 'f', characters: 'c', bytes: 'b', 'only-delimited': 's' } });
      if (!o.f && !o.c && !o.b) throw new CmdError('you must specify a list of bytes, characters, or fields');
      const d = o.d != null ? o.d : '\t';
      if (o.d != null && [...d].length !== 1) throw new CmdError('the delimiter must be a single character');
      const { list, err } = this.inputs(rest, stdin, 'cut');
      const pick = parseList(o.f || o.c || o.b);
      const out = [];
      for (const x of list) for (const line of splitLines(toText(x.data))) {
        if (o.f) {
          if (!line.includes(d)) { if (!o.s) out.push(line); continue; }
          out.push(line.split(d).filter((_, i) => pick(i + 1)).join(d));
        } else out.push([...line].filter((_, i) => pick(i + 1)).join(''));
      }
      return { out: joinLines(out), err, code: err ? 1 : 0 };
    },
    awk(args, stdin) {
      let fs = null, program = null;
      const vars = {}, operands = [];
      for (let i = 0; i < args.length; i++) {
        const a = args[i];
        if (program === null && a === '-F') { fs = args[++i]; continue; }
        if (program === null && a.startsWith('-F')) { fs = a.slice(2); continue; }
        if (program === null && a === '-v') { const v = args[++i] || ''; const eq = v.indexOf('='); if (eq < 1) throw new CmdError('-v needs var=value'); vars[v.slice(0, eq)] = unescapeC(v.slice(eq + 1)); continue; }
        if (program === null && a === '-f') throw new AwkError('-f (program from a file) is not supported here: put the program in quotes');
        if (program === null && a === '--') continue;
        if (program === null) { program = a; continue; }
        operands.push(a);
      }
      if (program === null) throw new CmdError("usage: awk [-F sep] [-v var=value] 'program' [file ...]", 2);
      if (fs != null) fs = fs === 't' || fs === '\\t' ? '\t' : unescapeC(fs);
      const prog = new AwkParser(awkLex(program)).program();
      const inputs = [];
      let err = '';
      const files = operands.filter((x) => !/^[A-Za-z_][A-Za-z0-9_]*=/.test(x));
      for (const x of operands) {
        if (/^[A-Za-z_][A-Za-z0-9_]*=/.test(x)) { const eq = x.indexOf('='); inputs.push({ assign: [x.slice(0, eq), unescapeC(x.slice(eq + 1))] }); continue; }
        if (x === '-') { inputs.push({ name: '-', text: toText(stdin) }); continue; }
        try { inputs.push({ name: x, text: toText(this.readFile(x)) }); } catch (e) { err += `awk: cannot open "${x}" (${e.message})\n`; }
      }
      if (!files.length) inputs.push({ name: '', text: toText(stdin) });
      const vm = new AwkVM(prog, { fs, vars });
      const r = vm.run(inputs);
      return { out: r.out, err, code: err ? 2 : r.code };
    },
    sed(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'nErsi', withArg: 'e', multi: 'e', long: { quiet: 'n', silent: 'n', 'regexp-extended': 'E', expression: 'e', 'in-place': 'i' } });
      const scripts = o.e || (rest.length ? [rest.shift()] : null);
      if (!scripts) throw new CmdError('usage: sed [-n] [-E] [-i] script [file...]', 1);
      const cmds = sedCompile(scripts.join('\n'), o.E || o.r);
      if (o.i) {
        if (!rest.length) throw new CmdError('no input files');
        for (const f of rest) { const text = toText(this.readFile(f)); cmds.forEach((c) => { c.active = false; }); this.writeFile(f, sedRun(cmds, text, o.n)); }
        return { out: '' };
      }
      const { list, err } = this.inputs(rest, stdin, 'sed');
      const text = list.map((x) => toText(x.data)).map((t) => (t && !t.endsWith('\n') ? t + '\n' : t)).join('');
      return { out: sedRun(cmds, text, o.n), err, code: err ? 2 : 0 };
    },
    tr(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'dscC', long: { delete: 'd', 'squeeze-repeats': 's', complement: 'c' } });
      if (!rest.length) throw new CmdError('missing operand');
      const s1 = trSet(rest[0]), s2 = rest[1] != null ? trSet(rest[1]) : [];
      const set1 = new Set(s1);
      const inSet1 = (ch) => ((o.c || o.C) ? !set1.has(ch) : set1.has(ch));
      const text = toText(stdin);
      let out = '';
      if (o.d) {
        for (const ch of text) if (!inSet1(ch)) out += ch;
        if (o.s && s2.length) { const sq = new Set(s2); let prev = null, r = ''; for (const ch of out) { if (!(ch === prev && sq.has(ch))) r += ch; prev = ch; } out = r; }
        return { out };
      }
      if (rest[1] == null && !o.s) throw new CmdError(`missing operand after '${rest[0]}'`);
      const map = new Map();
      if (rest[1] != null && !(o.c || o.C)) s1.forEach((ch, i) => map.set(ch, s2.length ? s2[Math.min(i, s2.length - 1)] : ch));
      const squeeze = new Set(rest[1] != null ? s2 : s1);
      let prev = null;
      for (const ch of text) {
        let c = ch;
        if (map.size) c = map.has(ch) ? map.get(ch) : ch;
        else if ((o.c || o.C) && rest[1] != null && inSet1(ch)) c = s2[s2.length - 1];
        if (o.s && c === prev && squeeze.has(c)) continue;
        out += c;
        prev = c;
      }
      return { out };
    },
    rev(args, stdin) {
      const { list, err } = this.inputs(args, stdin, 'rev');
      return { out: joinLines(list.flatMap((x) => splitLines(toText(x.data))).map((l) => [...l].reverse().join(''))), err };
    },
    nl(args, stdin) {
      const { list, err } = this.inputs(args.filter((a) => a[0] !== '-'), stdin, 'nl');
      let n = 0;
      return { out: joinLines(list.flatMap((x) => splitLines(toText(x.data))).map((l) => (l.trim() === '' ? '' : String(++n).padStart(6) + '\t' + l))), err };
    },
    tee(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'a', long: { append: 'a' } });
      let err = '';
      for (const f of rest) { try { this.writeFile(f, stdin == null ? '' : stdin, o.a); } catch (e) { err += `tee: ${f}: ${e.message}\n`; } }
      return { out: stdin == null ? '' : stdin, err, code: err ? 1 : 0 };
    },
    echo(args) {
      let n = false, e = false, i = 0;
      while (i < args.length && /^-[neE]+$/.test(args[i])) { if (args[i].includes('n')) n = true; if (args[i].includes('e')) e = true; i++; }
      let s = args.slice(i).join(' ');
      if (e) s = unescapeC(s);
      return { out: s + (n ? '' : '\n') };
    },
    printf(args) {
      if (!args.length) throw new CmdError('usage: printf format [arguments]', 2);
      const fmt = unescapeC(args[0]), rest = args.slice(1);
      const num = (v) => { const x = parseFloat(v); return isNaN(x) ? 0 : x; }, str = (v) => String(v);
      let out = '', pos = 0;
      do {
        const r = formatPrintf(fmt, rest.slice(pos), num, str);
        out += r.text;
        if (!r.used) break;
        pos += r.used;
      } while (pos < rest.length);
      return { out };
    },
    whoami() { return { out: this.user + '\n' }; },
    id(args) {
      const name = args.filter((a) => a[0] !== '-')[0] || this.user;
      const u = this.users.get(name);
      if (!u) throw new CmdError(`'${name}': no such user`);
      if (args.includes('-u')) return { out: u.uid + '\n' };
      if (args.includes('-un')) return { out: u.name + '\n' };
      if (args.includes('-g')) return { out: u.gid + '\n' };
      if (args.includes('-Gn')) return { out: this.groupsOf(name).join(' ') + '\n' };
      const gs = this.groupsOf(name).map((g) => `${(this.groups.get(g) || {}).gid}(${g})`);
      return { out: `uid=${u.uid}(${u.name}) gid=${u.gid}(${u.group}) groups=${gs.join(',')}\n` };
    },
    groups(args) {
      const names = args.length ? args : [this.user];
      const out = [];
      for (const n of names) { if (!this.users.has(n)) throw new CmdError(`'${n}': no such user`); out.push((args.length ? n + ' : ' : '') + this.groupsOf(n).join(' ')); }
      return { out: joinLines(out) };
    },
    hostname() { return { out: this.host + '\n' }; },
    uname(args) {
      const u = Object.assign({ s: 'Linux', n: this.host, r: '5.15.0-97-generic', v: '#107-Ubuntu SMP Wed Feb 7 13:26:48 UTC 2024', m: 'x86_64', o: 'GNU/Linux' }, this.sc.uname || {});
      const flags = args.join('').replace(/-/g, '');
      if (!flags) return { out: u.s + '\n' };
      if (flags.includes('a')) return { out: `${u.s} ${u.n} ${u.r} ${u.v} ${u.m} ${u.m} ${u.m} ${u.o}\n` };
      return { out: [...flags].map((f) => u[f === 'p' || f === 'i' ? 'm' : f] || '').filter(Boolean).join(' ') + '\n' };
    },
    date(args) {
      const f = args.find((a) => a[0] === '+');
      const now = this.now();
      return { out: (f ? fmtDate(now, f.slice(1)) : defaultDate(now)) + '\n' };
    },
    uptime() {
      const up = Math.floor((this.now() - (this.base - 9 * 86400000 - 4 * 3600000)) / 60000);
      return { out: ` ${fmtDate(this.now(), '%H:%M:%S')} up ${Math.floor(up / 1440)} days, ${Math.floor((up % 1440) / 60)}:${p2(up % 60)},  1 user,  load average: 0.08, 0.05, 0.01\n` };
    },
    who() { return { out: `${this.stack[0].name.padEnd(8)} pts/0        ${fmtDate(this.base, '%Y-%m-%d %H:%M')} (10.10.20.5)\n` }; },
    w() {
      return { out: ` ${fmtDate(this.now(), '%H:%M:%S')} up 9 days,  1 user,  load average: 0.08, 0.05, 0.01\nUSER     TTY      FROM             LOGIN@   IDLE   JCPU   PCPU WHAT\n${this.stack[0].name.padEnd(8)} pts/0    10.10.20.5       ${fmtDate(this.base, '%H:%M')}    0.00s  0.02s  0.00s w\n` };
    },
    ps(args) {
      return { out: `    PID TTY          TIME CMD\n   4242 pts/0    00:00:00 bash\n   4310 pts/0    00:00:00 ps\n` + (args.length ? 'Hint: this lab scenario has no full process list.\n' : '') };
    },
    crontab(args) {
      const { o } = getopts(args, { flags: 'lerl', withArg: 'u' });
      const who = o.u || this.user;
      if (o.u && o.u !== this.user && this.user !== 'root') throw new CmdError('must be privileged to use -u');
      if (o.e || o.r) throw new CmdError('editing crontabs is switched off in this lab (it is an investigation machine)');
      const node = this.peek('/var/spool/cron/crontabs/' + who);
      if (!node) return { err: `no crontab for ${who}\n`, code: 1 };
      return { out: node.data };
    },
    getent(args) {
      const db = args[0], key = args[1];
      if (db !== 'passwd' && db !== 'group' && db !== 'hosts') throw new CmdError(`Unknown database: ${db || ''}`, 1);
      let text = '';
      try { text = toText(this.readFile(db === 'hosts' ? '/etc/hosts' : '/etc/' + db)); } catch (e) { return { code: 2 }; }
      const lines = splitLines(text).filter((l) => l.trim() && !l.startsWith('#'));
      const hit = key ? lines.filter((l) => (db === 'hosts' ? l.split(/\s+/).includes(key) : l.split(':')[0] === key)) : lines;
      return { out: joinLines(hit), code: hit.length ? 0 : 2 };
    },
    journalctl() { return { out: '-- No entries --\n' }; },
    file(args) {
      const names = args.filter((a) => a[0] !== '-');
      if (!names.length) throw new CmdError('Usage: file [-bchikLlNnprsSvzZ0] [--apple] [--extension] [--mime-encoding] [--mime-type] file...');
      const out = [];
      for (const f of names) {
        let desc;
        try {
          const { node } = this.walk(f);
          if (node.t === 'd') desc = 'directory';
          else if (!this.can(node, 4)) desc = `cannot open \`${f}' (Permission denied)`;
          else desc = describeData(node.data, (node.mode & 0o111) !== 0);
        } catch (e) { desc = `cannot open \`${f}' (${e.message})`; }
        out.push(`${f}: ${desc}`);
      }
      return { out: joinLines(out) };
    },
    stat(args) {
      const { o, rest } = getopts(args, { flags: 'L', withArg: 'c', long: { format: 'c' } });
      let err = '';
      const out = [];
      for (const f of rest) {
        let node;
        try { node = this.walk(f).node; } catch (e) { err += `stat: cannot statx '${f}': ${e.message}\n`; continue; }
        const u = this.users.get(node.owner) || { uid: 0 }, g = this.groups.get(node.group) || { gid: 0 };
        const size = nodeSize(node), mode = (node.mode & 0o7777).toString(8).padStart(4, '0');
        if (o.c) {
          out.push(o.c.replace(/%([aAUuGgsnFyYxXzZi%])/g, (all, k) => ({ a: (node.mode & 0o7777).toString(8), A: modeString(node), U: node.owner, u: u.uid, G: node.group, g: g.gid, s: size, n: f,
            F: node.t === 'd' ? 'directory' : size ? 'regular file' : 'regular empty file', y: isoTime(node.mtime), Y: Math.floor(node.mtime / 1000), x: isoTime(node.mtime),
            X: Math.floor(node.mtime / 1000), z: isoTime(node.mtime), Z: Math.floor(node.mtime / 1000), i: node.ino, '%': '%' })[k]));
          continue;
        }
        out.push(`  File: ${f}`,
          `  Size: ${String(size).padEnd(10)}\tBlocks: ${String(Math.ceil(size / 4096) * 8).padEnd(10)} IO Block: 4096   ${node.t === 'd' ? 'directory' : size ? 'regular file' : 'regular empty file'}`,
          `Device: 801h/2049d\tInode: ${String(node.ino).padEnd(11)} Links: ${node.t === 'd' ? 2 : 1}`,
          `Access: (${mode}/${modeString(node)})  Uid: (${String(u.uid).padStart(5)}/${node.owner.padStart(8)})   Gid: (${String(g.gid).padStart(5)}/${node.group.padStart(8)})`,
          `Access: ${isoTime(node.mtime)}`, `Modify: ${isoTime(node.mtime)}`, `Change: ${isoTime(node.mtime)}`, ' Birth: -');
      }
      if (!rest.length) throw new CmdError('missing operand');
      return { out: joinLines(out), err, code: err ? 1 : 0 };
    },
    chmod(args) {
      const { o, rest } = getopts(args.map((a) => (/^-[rwxXst]+$/.test(a) && !/^-[R]+$/.test(a) ? '\u0000' + a : a)), { flags: 'Rfvc', long: { recursive: 'R' } });
      const list = rest.map((a) => a.replace(/^\u0000/, ''));
      if (list.length < 2) throw new CmdError(list.length ? `missing operand after '${list[0]}'` : 'missing operand');
      const spec = list[0];
      let err = '';
      const apply = (node, path) => {
        if (this.user !== 'root' && node.owner !== this.user) { err += `chmod: changing permissions of '${path}': Operation not permitted\n`; return; }
        node.mode = applyMode(spec, node.mode, node.t === 'd');
        this.mark(this.abs(path));
        if (o.R && node.t === 'd') for (const k of this.sortedKids(node)) apply(node.kids.get(k), path.replace(/\/$/, '') + '/' + k);
      };
      for (const f of list.slice(1)) {
        let node;
        try { node = this.walk(f).node; } catch (e) { err += `chmod: cannot access '${f}': ${e.message}\n`; continue; }
        apply(node, f);
      }
      return { err, code: err ? 1 : 0 };
    },
    chown(args) { return chownLike.call(this, 'chown', args); },
    chgrp(args) { return chownLike.call(this, 'chgrp', args); },
    touch(args) {
      const files = args.filter((a) => a[0] !== '-');
      if (!files.length) throw new CmdError('missing file operand');
      let err = '';
      for (const f of files) {
        try {
          const r = this.walk(f, { parentOk: true });
          if (r.node) { if (!this.can(r.node, 2) && r.node.owner !== this.user && this.user !== 'root') throw new FsError('EACCES', f); r.node.mtime = this.now(); this.mark(r.path); }
          else this.writeFile(f, '');
        } catch (e) { err += `touch: cannot touch '${f}': ${e.message}\n`; }
      }
      return { err, code: err ? 1 : 0 };
    },
    mkdir(args) {
      const { o, rest } = getopts(args, { flags: 'pv', withArg: 'm', long: { parents: 'p', mode: 'm' } });
      if (!rest.length) throw new CmdError('missing operand');
      let err = '';
      for (const d of rest) {
        try {
          const a = this.abs(d);
          const parts = a.slice(1).split('/');
          for (let i = o.p ? 1 : parts.length; i <= parts.length; i++) {
            const p = '/' + parts.slice(0, i).join('/');
            const r = this.walk(p, { parentOk: true });
            if (r.node) { if (i === parts.length && !o.p) throw new FsError('EEXIST', d); if (r.node.t !== 'd') throw new FsError('ENOTDIR', d); continue; }
            if (!this.can(r.parent, 2) || !this.can(r.parent, 1)) throw new FsError('EACCES', d);
            const u = this.userInfo();
            r.parent.kids.set(r.name, mkNode('d', { mode: o.m ? applyMode(o.m, 0o755, true) : 0o755, owner: u.name, group: u.group, mtime: this.now() }));
            r.parent.mtime = this.now();
            this.mark(p);
          }
        } catch (e) { err += `mkdir: cannot create directory '${d}': ${e.message}\n`; }
      }
      return { err, code: err ? 1 : 0 };
    },
    rmdir(args) {
      let err = '';
      for (const d of args.filter((a) => a[0] !== '-')) {
        try {
          const r = this.walk(d);
          if (r.node.t !== 'd') throw new FsError('ENOTDIR', d);
          if (r.node.kids.size) throw new FsError('ENOTEMPTY', d);
          if (!this.canUnlink(r.parent, r.node)) throw new FsError('EACCES', d);
          r.parent.kids.delete(r.name);
          this.mark(r.path);
        } catch (e) { err += `rmdir: failed to remove '${d}': ${e.message}\n`; }
      }
      return { err, code: err ? 1 : 0 };
    },
    rm(args) {
      const { o, rest } = getopts(args, { flags: 'rRfiIdv', long: { recursive: 'r', force: 'f', 'no-preserve-root': 'X' } });
      if (!rest.length) { if (o.f) return { code: 0 }; throw new CmdError('missing operand'); }
      let err = '';
      for (const f of rest) {
        if (this.abs(f) === '/' && (o.r || o.R)) { err += "rm: it is dangerous to operate recursively on '/'\nrm: use --no-preserve-root to override this failsafe\n"; continue; }
        try {
          const r = this.walk(f);
          if (r.node.t === 'd' && !(o.r || o.R || o.d)) throw new FsError('EISDIR', f);
          if (r.node.t === 'd' && o.d && r.node.kids.size) throw new FsError('ENOTEMPTY', f);
          if (!this.canUnlink(r.parent, r.node)) throw new FsError('EACCES', f);
          if (r.node.t === 'd' && this.user !== 'root') {
            const bad = (n) => [...n.kids.values()].some((k) => k.t === 'd' && (!this.can(k, 2) || !this.can(k, 1) || bad(k)));
            if (!this.can(r.node, 2) || bad(r.node)) throw new FsError('EACCES', f);
          }
          this.markTree(r.path, r.node);
          r.parent.kids.delete(r.name);
          r.parent.mtime = this.now();
        } catch (e) {
          if (o.f && e.fs === 'ENOENT') continue;
          err += `rm: cannot remove '${f}': ${e.message}\n`;
        }
      }
      return { err, code: err ? 1 : 0 };
    },
    cp(args) {
      const { o, rest } = getopts(args, { flags: 'rRpafvi', long: { recursive: 'r', preserve: 'p', archive: 'a' } });
      if (rest.length < 2) throw new CmdError(rest.length ? `missing destination file operand after '${rest[0]}'` : 'missing file operand');
      const dest = rest.pop();
      const destNode = this.peek(dest);
      const intoDir = destNode && destNode.t === 'd';
      if (rest.length > 1 && !intoDir) throw new CmdError(`target '${dest}' is not a directory`);
      let err = '';
      const copy = (src, node, target) => {
        if (node.t === 'd') {
          const r = this.walk(target, { parentOk: true });
          if (!r.node) {
            if (!this.can(r.parent, 2)) throw new FsError('EACCES', target);
            const u = this.userInfo();
            r.parent.kids.set(r.name, mkNode('d', o.p || o.a ? node : { mode: node.mode, owner: u.name, group: u.group, mtime: this.now() }));
            this.mark(r.path);
          }
          if (!this.can(node, 4)) throw new FsError('EACCES', src);
          for (const k of this.sortedKids(node)) copy(src + '/' + k, node.kids.get(k), this.abs(target) + '/' + k);
          return;
        }
        if (!this.can(node, 4)) throw new FsError('EACCES', src);
        this.writeFile(target, isBytes(node.data) ? node.data.slice() : node.data);
        const n = this.peek(target);
        if (o.p || o.a) { n.mode = node.mode; n.mtime = node.mtime; if (this.user === 'root') { n.owner = node.owner; n.group = node.group; } }
        else if (n.mode === 0o644) n.mode = node.mode & 0o777 & ~0o022;
      };
      for (const src of rest) {
        try {
          const { node } = this.walk(src);
          if (node.t === 'd' && !(o.r || o.R || o.a)) { err += `cp: -r not specified; omitting directory '${src}'\n`; continue; }
          const target = intoDir ? this.abs(dest) + '/' + this.abs(src).split('/').pop() : dest;
          if (node.t === 'd' && (this.abs(target) + '/').startsWith(this.abs(src) + '/')) { err += `cp: cannot copy a directory, '${src}', into itself, '${target}'\n`; continue; }
          copy(src, node, target);
        } catch (e) { err += `cp: cannot copy '${src}': ${e.message}\n`; }
      }
      return { err, code: err ? 1 : 0 };
    },
    mv(args) {
      const { rest } = getopts(args, { flags: 'fivn', long: { force: 'f' } });
      if (rest.length < 2) throw new CmdError(rest.length ? `missing destination file operand after '${rest[0]}'` : 'missing file operand');
      const dest = rest.pop();
      const destNode = this.peek(dest);
      const intoDir = destNode && destNode.t === 'd';
      if (rest.length > 1 && !intoDir) throw new CmdError(`target '${dest}' is not a directory`);
      let err = '';
      for (const src of rest) {
        try {
          const s = this.walk(src);
          if (s.path === '/') throw new FsError('EINVAL', src);
          const target = intoDir ? this.abs(dest) + '/' + s.name : this.abs(dest);
          if ((target + '/').startsWith(s.path + '/')) throw new FsError('EINVAL', src);
          const t = this.walk(target, { parentOk: true });
          if (!this.canUnlink(s.parent, s.node) || !this.can(t.parent, 2) || !this.can(t.parent, 1)) throw new FsError('EACCES', src);
          if (t.node && t.node.t === 'd') throw new FsError('EISDIR', target);
          this.markTree(s.path, s.node);
          s.parent.kids.delete(s.name);
          t.parent.kids.set(t.name, s.node);
          this.markTree(t.path, s.node);
        } catch (e) { err += `mv: cannot move '${src}' to '${dest}': ${e.message}\n`; }
      }
      return { err, code: err ? 1 : 0 };
    },
    basename(args) {
      if (!args.length) throw new CmdError('missing operand');
      let b = args[0].replace(/\/+$/, '').split('/').pop() || '/';
      if (args[1] && b.endsWith(args[1]) && b !== args[1]) b = b.slice(0, -args[1].length);
      return { out: b + '\n' };
    },
    dirname(args) {
      if (!args.length) throw new CmdError('missing operand');
      const p = args[0].replace(/\/+$/, ''), i = p.lastIndexOf('/');
      return { out: (i < 0 ? '.' : i === 0 ? '/' : p.slice(0, i)) + '\n' };
    },
    realpath(args) { return { out: joinLines(args.filter((a) => a[0] !== '-').map((a) => this.abs(a))) }; },
    readlink(args) { return { out: joinLines(args.filter((a) => a[0] !== '-').map((a) => this.abs(a))) }; },
    seq(args) {
      const n = args.map(Number);
      if (!n.length || n.some(isNaN)) throw new CmdError('missing or invalid operand');
      const [first, step, last] = n.length === 1 ? [1, 1, n[0]] : n.length === 2 ? [n[0], 1, n[1]] : n;
      if (step === 0) throw new CmdError('invalid Zero increment value');
      const out = [];
      for (let x = first; step > 0 ? x <= last : x >= last; x += step) { out.push(String(x)); if (out.length > 100000) break; }
      return { out: joinLines(out) };
    },
    sha256sum: hashCommand('sha256sum', sha256),
    sha1sum: hashCommand('sha1sum', sha1),
    md5sum: hashCommand('md5sum', md5),
    base64(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'di', withArg: 'w', long: { decode: 'd', wrap: 'w', 'ignore-garbage': 'i' } });
      const { list, err } = this.inputs(rest.slice(0, 1), stdin, 'base64');
      const data = list.length ? list[0].data : '';
      if (o.d) {
        const b = b64decode(toText(data));
        if (!b) return { err: 'base64: invalid input\n', code: 1 };
        return { out: looksText(b) ? dec.decode(b) : b };
      }
      const s = b64encode(toBytes(data)), w = o.w != null ? +o.w : 76;
      return { out: w > 0 ? joinLines(s.match(new RegExp('.{1,' + w + '}', 'g')) || []) : s + '\n', err };
    },
    xxd(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'pu', withArg: 'lsc', long: { plain: 'p' } });
      const { list, err } = this.inputs(rest.slice(0, 1), stdin, 'xxd');
      let b = toBytes(list.length ? list[0].data : '');
      const start = o.s ? parseInt(o.s, 0) || 0 : 0;
      b = b.subarray(start, o.l ? start + parseInt(o.l, 0) : undefined);
      if (o.p) { const h = hexOf(b); return { out: joinLines(h.match(/.{1,60}/g) || []), err }; }
      const cols = o.c ? +o.c : 16, out = [];
      for (let off = 0; off < b.length; off += cols) {
        const row = b.subarray(off, off + cols);
        let hx = '';
        for (let i = 0; i < row.length; i++) hx += (row[i] < 16 ? '0' : '') + row[i].toString(16) + (i % 2 ? ' ' : '');
        const width = cols * 2 + Math.ceil(cols / 2);
        out.push((start + off).toString(16).padStart(8, '0') + ': ' + (o.u ? hx.toUpperCase() : hx).padEnd(width) + ' ' + Array.from(row, (c) => (c >= 32 && c < 127 ? String.fromCharCode(c) : '.')).join(''));
      }
      return { out: joinLines(out), err };
    },
    hexdump(args, stdin) {
      const { rest } = getopts(args, { flags: 'Cvb' });
      const { list, err } = this.inputs(rest.slice(0, 1), stdin, 'hexdump');
      const b = toBytes(list.length ? list[0].data : '');
      const out = [];
      for (let off = 0; off < b.length; off += 16) {
        const row = b.subarray(off, off + 16);
        let hx = '';
        for (let i = 0; i < row.length; i++) hx += (row[i] < 16 ? '0' : '') + row[i].toString(16) + ' ' + (i === 7 ? ' ' : '');
        out.push(off.toString(16).padStart(8, '0') + '  ' + hx.padEnd(49) + ' |' + Array.from(row, (c) => (c >= 32 && c < 127 ? String.fromCharCode(c) : '.')).join('') + '|');
      }
      out.push(b.length.toString(16).padStart(8, '0'));
      return { out: joinLines(out), err };
    },
    strings(args, stdin) {
      const { o, rest } = getopts(args, { flags: 'a', withArg: 'n', numeric: true, long: { bytes: 'n' } });
      const min = o.num || (o.n ? +o.n : 4);
      const { list, err } = this.inputs(rest, stdin, 'strings');
      const out = [];
      for (const x of list) {
        const b = toBytes(x.data);
        let cur = '';
        for (let i = 0; i <= b.length; i++) {
          const c = b[i];
          if (c !== undefined && ((c >= 32 && c < 127) || c === 9)) { cur += String.fromCharCode(c); continue; }
          if (cur.length >= min) out.push(cur);
          cur = '';
        }
      }
      return { out: joinLines(out), err };
    },
    history(args) {
      if (args[0] === '-c') { this.history = []; return { out: '' }; }
      const n = args[0] && /^\d+$/.test(args[0]) ? +args[0] : this.history.length;
      const start = this.history.length - Math.min(n, this.history.length);
      return { out: joinLines(this.history.slice(start).map((h, i) => String(start + i + 1).padStart(5) + '  ' + h)) };
    },
    env() { return { out: joinLines(Object.entries(this.env).map(([k, v]) => `${k}=${v}`)) }; },
    printenv(args) {
      if (!args.length) return COMMANDS.env.call(this);
      const out = args.filter((a) => this.env[a] != null).map((a) => this.env[a]);
      return { out: joinLines(out), code: out.length === args.length ? 0 : 1 };
    },
    export(args) {
      for (const a of args) { const eq = a.indexOf('='); if (eq > 0) this.env[a.slice(0, eq)] = a.slice(eq + 1); else if (!/^[A-Za-z_]\w*$/.test(a)) throw new CmdError(`\`${a}': not a valid identifier`); }
      if (!args.length) return { out: joinLines(Object.entries(this.env).map(([k, v]) => `declare -x ${k}="${v}"`)) };
      return { code: 0 };
    },
    unset(args) { for (const a of args) delete this.env[a]; return { code: 0 }; },
    which(args) {
      const out = [];
      for (const a of args) if (COMMANDS[a] && !BUILTINS.has(a)) out.push((['sudo', 'su', 'chown', 'chgrp'].includes(a) ? '/usr/bin/' : ['ss', 'ip', 'ifconfig', 'iptables', 'ufw'].includes(a) ? '/usr/sbin/' : '/usr/bin/') + a);
      return { out: joinLines(out), code: out.length === args.length ? 0 : 1 };
    },
    type(args) {
      const out = [];
      let err = '';
      for (const a of args) {
        if (BUILTINS.has(a)) out.push(`${a} is a shell builtin`);
        else if (COMMANDS[a]) out.push(`${a} is /usr/bin/${a}`);
        else err += `bash: type: ${a}: not found\n`;
      }
      return { out: joinLines(out), err, code: err ? 1 : 0 };
    },
    exit() {
      const frames = this.stack.filter((f) => !f.temp);
      if (frames.length > 1) {
        const f = this.stack.pop();
        if (f.env) this.env = f.env;
        if (f.cwd && this.peek(f.cwd)) this.cwd = f.cwd;
        return { out: 'exit\n' };
      }
      return { err: 'exit: this is your lab machine, there is nowhere to log out to. (The Reset button starts the lab again.)\n', code: 0 };
    },
    logout() { return COMMANDS.exit.call(this); },
    sudo(args, stdin, ctx) {
      const { o, rest } = getopts(args, { flags: 'liksnSEH', withArg: 'u', stopAtFirst: true, long: { list: 'l', login: 'i' } });
      const me = this.stack[this.stack.length - 1].name;
      const rules = this.user === 'root' ? ['ALL'] : (this.sudoers[me] || []);
      const host = this.host;
      if (o.l) {
        if (!rules.length) return { err: `Sorry, user ${me} may not run sudo on ${host}.\n`, code: 1 };
        return { out: `Matching Defaults entries for ${me} on ${host}:\n    env_reset, mail_badpass, secure_path=/usr/local/sbin\\:/usr/local/bin\\:/usr/sbin\\:/usr/bin\\:/sbin\\:/bin\n\nUser ${me} may run the following commands on ${host}:\n` + rules.map((r) => `    (root) NOPASSWD: ${r}`).join('\n') + '\n' };
      }
      if (o.u && o.u !== 'root') throw new CmdError('only "sudo" to root is available in this lab');
      if (!rules.length) return { err: `${me} is not in the sudoers file.  This incident will be reported.\n`, code: 1 };
      const allowed = (argv) => rules.some((r) => {
        if (r === 'ALL') return true;
        const parts = r.trim().split(/\s+/), base = parts[0].split('/').pop();
        if (base !== argv[0]) return false;
        if (parts.length === 1) return true;
        const want = parts.slice(1).join(' '), got = argv.slice(1).join(' ');
        return want.endsWith('*') ? got.startsWith(want.slice(0, -1)) : want === got;
      });
      const shellLike = o.i || o.s || (rest.length && ['su', 'bash', 'sh', '-i'].includes(rest[0]) && rest.length <= 2);
      if (shellLike) {
        if (!allowed(o.i || o.s ? ['bash'] : rest)) return { err: `Sorry, user ${me} is not allowed to execute '/bin/bash' as root on ${host}.\n`, code: 1 };
        this.stack.push({ name: 'root', env: Object.assign({}, this.env), cwd: this.cwd });
        Object.assign(this.env, { USER: 'root', LOGNAME: 'root', HOME: '/root' });
        if (o.i || rest[1] === '-') this.cwd = '/root';
        return { out: '' };
      }
      if (!rest.length) throw new CmdError('usage: sudo [-l] command');
      if (!allowed(rest)) return { err: `Sorry, user ${me} is not allowed to execute '/usr/bin/${rest.join(' ')}' as root on ${host}.\n`, code: 1 };
      return this.asRoot(() => this.invoke(rest, stdin, ctx));
    },
    su(args) {
      const login = args.includes('-') || args.includes('-l') || args.includes('--login');
      const target = args.filter((a) => a[0] !== '-')[0] || 'root';
      const u = this.users.get(target);
      if (!u) throw new CmdError(`user ${target} does not exist or the user entry does not contain all the required fields`);
      const become = () => {
        this.stack.push({ name: target, env: Object.assign({}, this.env), cwd: this.cwd });
        Object.assign(this.env, { USER: target, LOGNAME: target, HOME: u.home });
        if (login && this.peek(u.home)) { this.cwd = u.home; this.env.PWD = u.home; }
        return { out: '' };
      };
      if (this.user === 'root') return become();
      this.pending = {
        text: 'Password: ', secret: true,
        resume: (pw) => {
          if (u.hash && sha256(u.salt + pw) === String(u.hash).toLowerCase()) return become();
          return { err: 'su: Authentication failure\n', code: 1 };
        },
      };
      return { out: '' };
    },
  };
  for (const name of LIVE) {
    if (!COMMANDS[name]) COMMANDS[name] = function () { return { err: `${name}: this lab scenario has no live data for this command.\n`, code: 1 }; };
  }
  function chownLike(cmd, args) {
    const { o, rest } = getopts(args, { flags: 'Rfvh', long: { recursive: 'R' } });
    if (rest.length < 2) throw new CmdError(rest.length ? `missing operand after '${rest[0]}'` : 'missing operand');
    let owner = null, group = null;
    if (cmd === 'chgrp') group = rest[0];
    else { const m = /^([^:.]*)(?:[:.](.*))?$/.exec(rest[0]); owner = m[1] || null; group = m[2] || null; }
    if (owner && !this.users.has(owner)) throw new CmdError(`invalid user: '${rest[0]}'`);
    if (group && !this.groups.has(group)) throw new CmdError(`invalid group: '${rest[0]}'`);
    let err = '';
    const apply = (node, path) => {
      if (this.user !== 'root') { err += `${cmd}: changing ${owner ? 'ownership' : 'group'} of '${path}': Operation not permitted\n`; return; }
      if (owner) node.owner = owner;
      if (group) node.group = group;
      this.mark(this.abs(path));
      if (o.R && node.t === 'd') for (const k of this.sortedKids(node)) apply(node.kids.get(k), path.replace(/\/$/, '') + '/' + k);
    };
    for (const f of rest.slice(1)) {
      let node;
      try { node = this.walk(f).node; } catch (e) { err += `${cmd}: cannot access '${f}': ${e.message}\n`; continue; }
      apply(node, f);
    }
    return { err, code: err ? 1 : 0 };
  }
  function describeData(data, executable) {
    const b = toBytes(data);
    if (!b.length) return 'empty';
    const starts = (...sig) => sig.every((v, i) => b[i] === v);
    if (starts(0x7f, 0x45, 0x4c, 0x46)) return `ELF ${b[4] === 2 ? '64' : '32'}-bit LSB ${b[16] === 3 ? 'pie executable' : 'executable'}, x86-64, version 1 (SYSV), dynamically linked, stripped`;
    if (starts(0x89, 0x50, 0x4e, 0x47)) return 'PNG image data';
    if (starts(0xff, 0xd8, 0xff)) return 'JPEG image data';
    if (starts(0x1f, 0x8b)) return 'gzip compressed data';
    if (starts(0x50, 0x4b, 0x03, 0x04)) return 'Zip archive data, at least v2.0 to extract';
    if (starts(0x25, 0x50, 0x44, 0x46)) return 'PDF document';
    if (starts(0x4d, 0x5a)) return 'PE32 executable (GUI) Intel 80386, for MS Windows';
    if (starts(0xd4, 0xc3, 0xb2, 0xa1) || starts(0xa1, 0xb2, 0xc3, 0xd4)) return 'pcap capture file, microsecond ts';
    if (!looksText(b)) return 'data';
    const t = dec.decode(b.subarray(0, 4096));
    const ascii = !/[^\x00-\x7f]/.test(t);
    const kind = (ascii ? 'ASCII text' : 'Unicode text, UTF-8 text') + (t.includes('\r\n') ? ', with CRLF line terminators' : '');
    const first = t.split('\n')[0];
    if (/^#!.*\b(bash)\b/.test(first)) return `Bourne-Again shell script, ${kind} executable`;
    if (/^#!.*\b(sh|dash)\b/.test(first)) return `POSIX shell script, ${kind} executable`;
    if (/^#!.*python/.test(first)) return `Python script, ${kind} executable`;
    if (/^#!.*perl/.test(first)) return `Perl script text executable`;
    if (/^\s*[{[]/.test(t) && /[}\]]\s*$/.test(t.trim())) { try { JSON.parse(toText(data)); return 'JSON text data'; } catch (e) { /* not JSON */ } }
    if (/^-----BEGIN (OPENSSH|RSA|EC) PRIVATE KEY-----/.test(t)) return 'OpenSSH private key';
    if (/^(ssh-(rsa|ed25519)|ecdsa-sha2)/.test(t)) return 'OpenSSH public key';
    return kind + (executable ? ' executable' : '');
  }

  // ======================================================================= UI (browser only)
  const STYLE = `
.iks-term{background:#0b0f16;border:1px solid rgba(148,163,184,.25);border-radius:10px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;color:#e2e8f0;display:flex;flex-direction:column;height:min(60vh,460px);min-height:260px;overflow:hidden}
.iks-term:focus-within{border-color:var(--color-primary-500,#14b8a6)}
.iks-term-out{flex:1;overflow-y:auto;overflow-x:hidden;padding:10px 12px 4px;font-size:13px;line-height:1.45;white-space:pre-wrap;overflow-wrap:anywhere;-webkit-overflow-scrolling:touch}
.iks-term-out .e{color:#fca5a5}.iks-term-out .h{color:#94a3b8}.iks-term-out .c{color:#a5f3fc}.iks-term-out .n{color:#fcd34d}
.iks-term-line{display:flex;align-items:center;gap:6px;padding:4px 12px 10px;border-top:1px solid rgba(148,163,184,.08)}
.iks-term-prompt{color:#86efac;font-size:13px;white-space:nowrap;max-width:55%;overflow:hidden;text-overflow:ellipsis;flex-shrink:0}
.iks-term-in{flex:1;min-width:0;background:transparent;border:0;outline:0;color:#f8fafc;font:inherit;font-size:16px;padding:4px 0;caret-color:#86efac}
.iks-term-bar{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.iks-term-bar button{font-size:12px;color:#cbd5e1;border:1px solid rgba(148,163,184,.3);border-radius:99px;padding:4px 11px;background:rgba(15,20,29,.6);font-family:inherit}
.iks-term-bar button:hover{color:#fff;border-color:var(--color-primary-400,#2dd4bf)}
@media (min-width:640px){.iks-term-in{font-size:13.5px}}`;
  function injectStyles() {
    if (typeof document === 'undefined' || document.getElementById('iks-term-style')) return;
    const s = document.createElement('style');
    s.id = 'iks-term-style';
    s.textContent = STYLE;
    document.head.appendChild(s);
  }
  async function loadScenario(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error('the lab scenario could not be downloaded (' + res.status + ')');
    const sc = await res.json();
    const jobs = [];
    for (const [p, spec] of Object.entries(sc.files || {})) {
      if (spec && typeof spec === 'object' && spec.src) {
        jobs.push(fetch(new URL(spec.src, new URL(url, location.href)).href).then(async (r) => {
          if (!r.ok) throw new Error('could not download ' + spec.src);
          if (spec.binary) spec.base64 = b64encode(new Uint8Array(await r.arrayBuffer())); else spec.content = await r.text();
        }).catch(() => { spec.content = ''; sc.__missing = (sc.__missing || []).concat(p); }));
      }
    }
    await Promise.all(jobs);
    return sc;
  }
  function readStore(key) { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; } }
  function storedHistory(key) { const s = readStore(key); return s && Array.isArray(s.history) ? s.history.map(String) : []; }
  function mount(el, opts) {
    injectStyles();
    opts = opts || {};
    const make = (tag, cls, attrs) => { const n = document.createElement(tag); if (cls) n.className = cls; Object.assign(n, attrs || {}); return n; };
    el.textContent = '';
    const wrap = make('div', 'iks-term');
    const out = make('div', 'iks-term-out');
    out.setAttribute('role', 'log');
    out.setAttribute('aria-live', 'polite');
    out.setAttribute('aria-label', 'Terminal output');
    const form = make('form', 'iks-term-line');
    const promptEl = make('span', 'iks-term-prompt');
    const input = make('input', 'iks-term-in', { type: 'text', autocomplete: 'off', spellcheck: false, disabled: true });
    input.setAttribute('autocapitalize', 'off');
    input.setAttribute('autocorrect', 'off');
    input.setAttribute('enterkeyhint', 'send');
    input.setAttribute('aria-label', 'Type a command');
    form.append(promptEl, input);
    wrap.append(out, form);
    const bar = make('div', 'iks-term-bar');
    const btn = (label, title, fn) => { const b = make('button', '', { type: 'button', textContent: label, title }); b.addEventListener('click', (e) => { e.preventDefault(); fn(); input.focus(); }); bar.appendChild(b); return b; };
    el.append(wrap, bar);

    let shell = null, hIndex = null, draft = '', saveTimer = null, chunks = 0;
    const print = (text, cls) => {
      if (text === '') return;
      let lines = text.split('\n');
      const trailing = lines[lines.length - 1] === '';
      if (trailing) lines.pop();
      let note = '';
      if (lines.length > MAX_OUTPUT_LINES) { note = `\n… ${lines.length - MAX_OUTPUT_LINES} more lines not shown. Narrow it down with head, tail, grep or wc -l.`; lines = lines.slice(0, MAX_OUTPUT_LINES); }
      const d = make('div', cls || '');
      d.textContent = lines.join('\n') + note;
      out.appendChild(d);
      if (++chunks > 600) { out.removeChild(out.firstChild); chunks--; }
    };
    const scroll = () => { out.scrollTop = out.scrollHeight; };
    const setPrompt = () => { promptEl.textContent = shell ? (shell.pending ? shell.pending.text : shell.prompt()) : ''; };
    const save = () => {
      clearTimeout(saveTimer);
      saveTimer = setTimeout(() => {
        if (!shell || !opts.storageKey) return;
        try { localStorage.setItem(opts.storageKey, JSON.stringify(shell.snapshot())); } catch (e) {
          try { const s = shell.snapshot(); s.files = {}; localStorage.setItem(opts.storageKey, JSON.stringify(s)); print('(Your file changes are too big to keep in this browser; your command history is saved.)', 'n'); } catch (x) { /* storage full */ }
        }
        if (opts.onChange) opts.onChange(shell.history.slice());
      }, 250);
    };
    const fitCols = () => {
      if (!shell) return;
      const probe = make('span', '', { textContent: 'MMMMMMMMMM' });
      probe.style.cssText = 'visibility:hidden;position:absolute;font-size:13px';
      out.appendChild(probe);
      const w = probe.getBoundingClientRect().width / 10 || 7.8;
      out.removeChild(probe);
      shell.cols = Math.max(30, Math.floor((out.clientWidth - 24) / w));
    };
    const boot = (sc) => {
      shell = new root.IksTerminal.Shell(sc, {});
      const restored = opts.storageKey ? shell.restore(readStore(opts.storageKey)) : false;
      out.textContent = '';
      chunks = 0;
      if (sc.motd && !restored) print(sc.motd, 'c');
      if (restored) print(`(Your lab session was restored: ${shell.history.length} commands, files as you left them. Use Reset to start again.)`, 'h');
      print("Type 'help' for the commands, 'man <command>' for one-line help. Tab completes, Up/Down recalls.", 'h');
      if (sc.__missing) print('Some lab files could not be downloaded: ' + sc.__missing.join(', '), 'e');
      input.disabled = false;
      fitCols();
      setPrompt();
      scroll();
    };
    let scenario = null;
    const start = () => loadScenario(opts.scenarioUrl).then((sc) => { scenario = JSON.stringify(sc); boot(sc); }).catch((e) => { print('Could not start the lab terminal: ' + e.message + '. Check your connection and reload the page.', 'e'); });
    const exec = (line) => {
      if (!shell) return;
      const secret = shell.pending && shell.pending.secret;
      print(promptEl.textContent + (secret ? '' : line), '');
      input.value = '';
      const r = shell.run(line);
      if (r.clear) { out.textContent = ''; chunks = 0; }
      for (const c of r.chunks) print(c.text, c.err ? 'e' : '');
      input.type = r.prompt && r.prompt.secret ? 'password' : 'text';
      setPrompt();
      hIndex = null;
      save();
      scroll();
      if (opts.onCommand && !secret) opts.onCommand(line, r);
    };
    const historyNav = (dir) => {
      if (!shell || shell.pending) return;
      const h = shell.history;
      if (!h.length) return;
      if (hIndex === null) { if (dir > 0) return; draft = input.value; hIndex = h.length; }
      hIndex = Math.max(0, Math.min(h.length, hIndex + dir));
      input.value = hIndex === h.length ? draft : h[hIndex];
      if (hIndex === h.length) hIndex = null;
      requestAnimationFrame(() => input.setSelectionRange(input.value.length, input.value.length));
    };
    const complete = () => {
      if (!shell || shell.pending) return;
      const r = shell.complete(input.value);
      if (r.options.length) { print(promptEl.textContent + input.value, ''); print(r.options.join('  '), 'h'); scroll(); }
      input.value = r.line;
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); exec(input.value); });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowUp') { e.preventDefault(); historyNav(-1); }
      else if (e.key === 'ArrowDown') { e.preventDefault(); historyNav(1); }
      else if (e.key === 'Tab') { e.preventDefault(); complete(); }
      else if (e.ctrlKey && (e.key === 'l' || e.key === 'L')) { e.preventDefault(); out.textContent = ''; chunks = 0; }
      else if (e.ctrlKey && (e.key === 'c' || e.key === 'C') && !window.getSelection().toString()) { e.preventDefault(); print(promptEl.textContent + input.value + '^C', ''); input.value = ''; if (shell) shell.pending = null; input.type = 'text'; setPrompt(); scroll(); }
      else if (e.ctrlKey && (e.key === 'u' || e.key === 'U')) { e.preventDefault(); input.value = ''; }
    });
    wrap.addEventListener('pointerup', (e) => { if (e.pointerType === 'mouse' && !window.getSelection().toString()) input.focus(); });
    form.addEventListener('click', () => input.focus());
    btn('Tab', 'Complete the command or file name', complete);
    btn('↑', 'Previous command', () => historyNav(-1));
    btn('↓', 'Next command', () => historyNav(1));
    btn('Ctrl+C', 'Cancel the current line', () => { print(promptEl.textContent + input.value + '^C', ''); input.value = ''; if (shell) shell.pending = null; input.type = 'text'; setPrompt(); scroll(); });
    btn('Clear', 'Clear the screen', () => { out.textContent = ''; chunks = 0; });
    btn('↺ Reset lab', 'Start the lab machine again from the beginning', () => {
      if (!window.confirm('Reset the lab machine? Your files and command history in this lab are forgotten.')) return;
      if (opts.storageKey) localStorage.removeItem(opts.storageKey);
      if (scenario) boot(JSON.parse(scenario)); else start();
      if (opts.onChange) opts.onChange([]);
    });
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(fitCols).observe(out);
    start();
    return {
      focus: () => input.focus(),
      history: () => (shell ? shell.history.slice() : []),
      type: (text) => { input.value = text; input.focus(); },
      run: (text) => exec(text),
      shell: () => shell,
    };
  }

  root.IksTerminal = { Shell, mount, loadScenario, storedHistory, seal, unseal, sha256, sha1, md5, b64encode, b64decode, tokenize, parse, MAN };
})(typeof globalThis !== 'undefined' ? globalThis : window);

/*
 * SCENARIO FORMAT (public/course-files/<track>/labs/<scenario>.json)
 * {
 *   "id": "example-ssh-bruteforce",        // required, also the key for "sealed" files
 *   "version": 1,                          // bump to discard fellows' saved sessions after a change
 *   "title": "...", "description": "...",
 *   "hostname": "web-01", "user": "analyst", "cwd": "/home/analyst", "now": "2026-03-14T09:30:00Z",
 *   "motd": "Printed when the terminal starts",
 *   "env": {"VAR": "value"},
 *   "users": [{"name": "analyst", "uid": 1001, "gid": 1001, "group": "analyst", "groups": ["adm"], "home": "/home/analyst",
 *              "shell": "/bin/bash", "password_sha256": "<sha256(salt + password)>", "password_salt": "x"}],
 *   "groups": [{"name": "adm", "gid": 4, "members": ["syslog"]}],
 *   "sudoers": {"analyst": ["/usr/bin/journalctl", "/usr/bin/cat /etc/shadow", "ALL"]},
 *   "dirs": {"/opt/scripts": {"mode": "755", "owner": "root", "group": "root", "mtime": "2026-03-01T10:00:00Z"}},
 *   "files": {"/var/log/auth.log": {"content": "...", "owner": "syslog", "group": "adm", "mode": "640", "mtime": "..."},
 *             "/etc/motd": "plain string = content",
 *             "/tmp/a.bin": {"base64": "f0VMRg..."}, "/root/flag.txt": {"sealed": "<IksTerminal.seal(text, id)>"},
 *             "/var/log/big.log": {"src": "example/big.log"}, "/x": {"lines": ["line 1", "line 2"]}},
 *   "fixtures": {"ps aux": "USER PID ...", "ss -tnp": {"output": "...", "root": true}, "who": "..."}
 * }
 * Fixtures: an exact command line wins; otherwise a fixture named after the command (e.g. "ps") is used for
 * commands that inspect a live system (ps, ss, netstat, last, who, journalctl, ip, systemctl...).
 */
