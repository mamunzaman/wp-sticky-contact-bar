const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const DOMAIN = 'mm-plg-sticky-contact';
const OUT = path.join(ROOT, 'languages', `${DOMAIN}.pot`);

const PHP_FILE_RE = /\.php$/i;
const SKIP_DIRS = new Set(['.git', 'node_modules', 'vendor', '.cursor', 'tools', 'languages']);

function walk(dir) {
  const out = [];
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const e of entries) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) {
      if (SKIP_DIRS.has(e.name)) continue;
      out.push(...walk(p));
      continue;
    }
    if (e.isFile() && PHP_FILE_RE.test(e.name)) out.push(p);
  }
  return out;
}

function normNewlines(s) {
  return s.replace(/\r\n/g, '\n');
}

function potEscape(s) {
  return s.replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/\n/g, '\\n"\n"');
}

function addRef(entry, ref) {
  entry.refs.add(ref);
}

function getLineForIndex(text, idx) {
  // 1-based line number
  let line = 1;
  for (let i = 0; i < idx && i < text.length; i++) {
    if (text.charCodeAt(i) === 10) line++;
  }
  return line;
}

function parsePhpStrings(filePath) {
  const raw = normNewlines(fs.readFileSync(filePath, 'utf8'));
  const rel = path.relative(ROOT, filePath).replace(/\\/g, '/');

  // Very small, safe extractor: single or double quoted literals only.
  // Supports: __, _e, esc_html__, esc_attr__, esc_html_e, esc_attr_e, _x, _ex, _n, _nx.
  const patterns = [
    { name: '__', re: /\b__\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: '_e', re: /\b_e\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: 'esc_html__', re: /\besc_html__\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: 'esc_attr__', re: /\besc_attr__\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: 'esc_html_e', re: /\besc_html_e\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: 'esc_attr_e', re: /\besc_attr_e\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])mm-plg-sticky-contact\3\s*\)/g },
    { name: '_x', re: /\b_x\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])([\s\S]*?)\3\s*,\s*(["'])mm-plg-sticky-contact\5\s*\)/g, ctx: true },
    { name: '_ex', re: /\b_ex\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])([\s\S]*?)\3\s*,\s*(["'])mm-plg-sticky-contact\5\s*\)/g, ctx: true },
    { name: '_n', re: /\b_n\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])([\s\S]*?)\3\s*,[\s\S]*?,\s*(["'])mm-plg-sticky-contact\5\s*\)/g, plural: true },
    { name: '_nx', re: /\b_nx\(\s*(["'])([\s\S]*?)\1\s*,\s*(["'])([\s\S]*?)\3\s*,[\s\S]*?,\s*(["'])([\s\S]*?)\5\s*,\s*(["'])mm-plg-sticky-contact\7\s*\)/g, plural: true, ctxPlural: true },
  ];

  const found = [];
  for (const ptn of patterns) {
    ptn.re.lastIndex = 0;
    let m;
    while ((m = ptn.re.exec(raw))) {
      const idx = m.index;
      const line = getLineForIndex(raw, idx);
      const ref = `${rel}:${line}`;

      if (ptn.plural && ptn.ctxPlural) {
        found.push({ msgid: m[2], msgid_plural: m[4], msgctxt: m[6], ref });
      } else if (ptn.plural) {
        found.push({ msgid: m[2], msgid_plural: m[4], ref });
      } else if (ptn.ctx) {
        found.push({ msgid: m[2], msgctxt: m[4], ref });
      } else {
        found.push({ msgid: m[2], ref });
      }
    }
  }
  return found;
}

function buildPot(entries) {
  const now = new Date().toISOString().replace(/\.\d+Z$/, '+0000').replace('T', ' ');
  const header =
`msgid ""
msgstr ""
"Project-Id-Version: MM Sticky Contact Bar 1.0.0\\n"
"Report-Msgid-Bugs-To: \\n"
"POT-Creation-Date: ${now}\\n"
"MIME-Version: 1.0\\n"
"Content-Type: text/plain; charset=UTF-8\\n"
"Content-Transfer-Encoding: 8bit\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"
"X-Domain: ${DOMAIN}\\n"
`;

  const blocks = [];
  for (const e of entries) {
    const refs = Array.from(e.refs).sort();
    const lines = [];
    if (refs.length) lines.push(`#: ${refs.join(' ')}`);
    if (e.msgctxt) lines.push(`msgctxt "${potEscape(e.msgctxt)}"`);
    lines.push(`msgid "${potEscape(e.msgid)}"`);
    if (e.msgid_plural) {
      lines.push(`msgid_plural "${potEscape(e.msgid_plural)}"`);
      lines.push('msgstr[0] ""');
      lines.push('msgstr[1] ""');
    } else {
      lines.push('msgstr ""');
    }
    blocks.push(lines.join('\n'));
  }

  return header + '\n' + blocks.join('\n\n') + '\n';
}

function main() {
  const files = walk(ROOT);
  const map = new Map();

  for (const f of files) {
    const strings = parsePhpStrings(f);
    for (const s of strings) {
      const key = `${s.msgctxt || ''}\u0004${s.msgid}\u0004${s.msgid_plural || ''}`;
      if (!map.has(key)) {
        map.set(key, {
          msgid: s.msgid,
          msgid_plural: s.msgid_plural || '',
          msgctxt: s.msgctxt || '',
          refs: new Set(),
        });
      }
      addRef(map.get(key), s.ref);
    }
  }

  const entries = Array.from(map.values())
    .map(e => ({
      msgid: e.msgid,
      msgid_plural: e.msgid_plural || undefined,
      msgctxt: e.msgctxt || undefined,
      refs: e.refs,
    }))
    .sort((a, b) => {
      const ac = a.msgctxt || '';
      const bc = b.msgctxt || '';
      if (ac !== bc) return ac.localeCompare(bc);
      if (a.msgid !== b.msgid) return a.msgid.localeCompare(b.msgid);
      return (a.msgid_plural || '').localeCompare(b.msgid_plural || '');
    });

  fs.mkdirSync(path.dirname(OUT), { recursive: true });
  fs.writeFileSync(OUT, buildPot(entries), 'utf8');
  process.stdout.write(`Wrote POT: ${path.relative(ROOT, OUT)} (${entries.length} entries)\n`);
}

main();

