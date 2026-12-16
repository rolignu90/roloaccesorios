#!/usr/bin/env python3
"""Check that a Blade view kept its behavior hooks compared with a git ref (default HEAD).
Usage: check-hooks.py [--ref REF] <paths relative to resources/views ...>   (no paths = every changed view)
Reports ids, names, data-* attributes, route() names, @can, @csrf/@method, JS selectors, confirm() texts,
@include, input types, formaction and form methods that disappeared. Exit 1 if anything is missing."""
import collections, os, re, subprocess, sys
REPO = os.environ.get('ROLO_REPO') or os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
PATTERNS = {
    'id': r'\bid="([^"]+)"', 'name': r'\bname="([^"]+)"', 'data-attr': r'\b(data-[a-z0-9-]+)',
    'route': r"route\(\s*'([^']+)'", 'can': r"@(?:can|cannot|canany)\(\s*'([^']+)'",
    'directive': r'(@csrf|@method\([^)]*\))',
    'js-selector': r"(?:getElementById|querySelector(?:All)?|closest|matches)\(\s*['\"`]([^'\"`]+)['\"`]",
    'confirm': r"confirm\(\s*'([^']{0,60})", 'include': r"@include(?:If|When)?\(\s*'([^']+)'",
    'type': r'\btype="(hidden|submit|file|checkbox|radio)"', 'formaction': r'\bformaction="([^"]+)"',
    'method': r'\bmethod="([^"]+)"',
}
STRICT = {'directive', 'name', 'id', 'type', 'formaction', 'method'}
def hooks(text):
    out = {k: collections.Counter(re.findall(p, text, flags=re.I if k == 'method' else 0)) for k, p in PATTERNS.items()}
    out['method'] = collections.Counter(m.upper() for m in out['method'].elements())
    return out
def git(*a):
    return subprocess.run(['git', '-C', REPO, *a], capture_output=True, text=True)
args, ref = sys.argv[1:], 'HEAD'
if args[:1] == ['--ref']:
    ref, args = args[1], args[2:]
if not args:
    args = [l[len('resources/views/'):] for l in git('diff', '--name-only', ref, '--', 'resources/views').stdout.split() if l.endswith('.blade.php')]
total = 0
for rel in sorted(args):
    rel = rel.replace('resources/views/', '')
    path = f'resources/views/{rel}'
    base = git('show', f'{ref}:{path}')
    if base.returncode != 0:
        print(f'{rel}: new file (no baseline)'); continue
    cur_path = os.path.join(REPO, path)
    if not os.path.exists(cur_path):
        print(f'{rel}: FILE DELETED'); total += 1; continue
    hb, hc = hooks(base.stdout), hooks(open(cur_path, encoding='utf-8').read())
    for k in PATTERNS:
        for v, n in (hb[k] - hc[k]).items():
            if hc[k][v] == 0:
                print(f'{rel}: MISSING {k} {v!r} (was {n}x)'); total += 1
            elif k in STRICT:
                print(f'{rel}: FEWER {k} {v!r} ({hb[k][v]} -> {hc[k][v]})'); total += 1
print(f'checked {len(args)} file(s) against {ref}: {total} problem(s)')
sys.exit(1 if total else 0)
