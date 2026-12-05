"""Filter the tylilo.com admin store down to UDLR game ideas and game feedback only.
Reads the downloaded raw files from ./raw, writes ./out/ (JSON + attachment files + manifest).
Never prints content: only counts. Users, invites, notes, todos, activity, password hashes and
2FA secrets are never copied. Only display names (usernames) of authors are kept as text labels."""
import hashlib, json, os, re, shutil, sqlite3, sys

raw, out = 'raw', 'out'
os.makedirs(out + '/feedback-files', exist_ok=True)
os.makedirs(out + '/idea-images', exist_ok=True)

data, users = None, {}
p = raw + '/admin.sqlite'
if os.path.exists(p):
    work = 'sqlwork'; os.makedirs(work, exist_ok=True)
    for suffix in ('', '-wal', '-shm', '-journal'):
        if os.path.exists(raw + '/admin.sqlite' + suffix):
            shutil.copy(raw + '/admin.sqlite' + suffix, work + '/admin.sqlite' + suffix)
    con = sqlite3.connect(work + '/admin.sqlite')
    row = con.execute('SELECT json FROM admin_state WHERE id = 1').fetchone()
    data = json.loads(row[0]) if row and row[0] else {}
    try:
        for uid, name in con.execute('SELECT id, username FROM users'):
            users[int(uid)] = str(name)
    except sqlite3.Error:
        pass
    store = 'sqlite'
elif os.path.exists(raw + '/admin.json'):
    data = json.load(open(raw + '/admin.json', encoding='utf-8'))
    for u in data.get('users', []) or []:
        users[int(u.get('id', 0))] = str(u.get('username', ''))
    store = 'json'
else:
    print('no admin store found'); sys.exit(1)

ideas = list(data.get('ideas') or [])
idea_ids = {int(i.get('id', 0)) for i in ideas}
comments = [c for c in (data.get('comments') or []) if int(c.get('idea_id', 0)) in idea_ids]
other_comments = len(data.get('comments') or []) - len(comments)
feedback = list(data.get('feedback') or [])

wanted = set()
for it in ideas:
    wanted.add(int(it.get('user_id', 0)))
    for v in it.get('votes') or []:
        wanted.add(int(v))
for c in comments:
    wanted.add(int(c.get('user_id', 0)))
for f in feedback:
    wanted.add(int(f.get('user_id', 0)))
names = {str(i): users.get(i, '') for i in sorted(wanted) if i}

def sha(path):
    h = hashlib.sha256()
    with open(path, 'rb') as fh:
        for chunk in iter(lambda: fh.read(1 << 20), b''):
            h.update(chunk)
    return h.hexdigest()

files = []
for sub in ('feedback-files', 'idea-images'):
    d = raw + '/' + sub
    if os.path.isdir(d):
        for name in sorted(os.listdir(d)):
            if name.startswith('.'):
                continue
            shutil.copy(d + '/' + name, out + '/' + sub + '/' + name)
            files.append({'dir': sub, 'name': name, 'size': os.path.getsize(d + '/' + name), 'sha256': sha(d + '/' + name)})

have = {(f['dir'], f['name']) for f in files}
refs_fb = [a.get('stored') for f in feedback for a in (f.get('attachments') or []) if isinstance(a, dict)]
refs_img = [i.get('image') for i in ideas if i.get('image')]
missing = [r for r in refs_fb if ('feedback-files', r) not in have] + [r for r in refs_img if ('idea-images', r) not in have]
referenced = {('feedback-files', r) for r in refs_fb} | {('idea-images', r) for r in refs_img}
orphans = [f for f in files if (f['dir'], f['name']) not in referenced]

bundle = {'store': store, 'ideas': ideas, 'idea_comments': comments, 'feedback': feedback, 'names': names}
with open(out + '/records.json', 'w', encoding='utf-8') as fh:
    json.dump(bundle, fh, ensure_ascii=False, sort_keys=True)
manifest = {
    'store': store,
    'counts': {'ideas': len(ideas), 'idea_comments': len(comments), 'feedback': len(feedback),
               'feedback_attachments_referenced': len(refs_fb), 'idea_images_referenced': len(refs_img),
               'files_downloaded': len(files), 'orphan_files': len(orphans), 'missing_files': len(missing),
               'comments_not_on_ideas_skipped': other_comments},
    'files': files,
    'records_sha256': sha(out + '/records.json'),
}
with open(out + '/manifest.json', 'w') as fh:
    json.dump(manifest, fh, indent=1, sort_keys=True)
print('store=%s' % store)
for k, v in manifest['counts'].items():
    print('%s=%s' % (k, v))
