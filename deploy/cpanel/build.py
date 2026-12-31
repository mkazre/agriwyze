"""Makes the two files to upload to cPanel hosting. Run from anywhere:

    python deploy/cpanel/build.py <empty output folder> [--update]

--update leaves out .env, so the settings on the server stay as they are.
"""
import os, shutil, subprocess, sys, zipfile

here = os.path.dirname(os.path.abspath(__file__))
back = os.path.join(here, '..', '..', 'backend')
out = os.path.abspath(sys.argv[1])
update = '--update' in sys.argv
app = os.path.join(out, 'agriwyze-app')
if os.path.exists(app):
    sys.exit(f'{app} is already there. Choose an empty folder.')
os.makedirs(app)

for d in ('app', 'bootstrap', 'config', 'database', 'resources', 'routes'):
    shutil.copytree(os.path.join(back, d), os.path.join(app, d), ignore=shutil.ignore_patterns('*.sqlite*', '*.bak', '.gitignore', 'seeders'))
os.makedirs(os.path.join(app, 'database', 'seeders'))
shutil.rmtree(os.path.join(app, 'bootstrap', 'cache'), ignore_errors=True)
for f in ('artisan', 'cron.php', 'composer.json', 'composer.lock'):
    shutil.copy(os.path.join(back, f), app)
for d in ('bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'):
    os.makedirs(os.path.join(app, d))
    open(os.path.join(app, d, '.keep'), 'w').close()
subprocess.run('composer install --no-dev --optimize-autoloader --no-interaction --quiet', cwd=app, shell=True, check=True)
for f in os.listdir(os.path.join(app, 'bootstrap', 'cache')):
    if f != '.keep':
        os.remove(os.path.join(app, 'bootstrap', 'cache', f))
open(os.path.join(app, 'setup-needed'), 'w').close()
if not update:
    shutil.copy(os.path.join(here, 'env.txt'), os.path.join(app, '.env'))


def pack(name, folder, top):
    with zipfile.ZipFile(os.path.join(out, name), 'w', zipfile.ZIP_DEFLATED) as z:
        for root, _, files in os.walk(folder):
            for f in files:
                p = os.path.join(root, f)
                i = zipfile.ZipInfo.from_file(p, os.path.join(top, os.path.relpath(p, folder)).replace(os.sep, '/'))
                i.compress_type, i.create_system, i.external_attr = zipfile.ZIP_DEFLATED, 3, (0o600 if f == '.env' else 0o644) << 16
                with open(p, 'rb') as src:
                    z.writestr(i, src.read())


pack('1-agriwyze-app.zip', app, 'agriwyze-app')
web = os.path.join(out, 'public_html', 'agriwyze')
shutil.copytree(os.path.join(back, 'public'), web, ignore=shutil.ignore_patterns('storage', 'hot'))
shutil.copy(os.path.join(here, 'index.php'), web)
p = os.path.join(web, '.htaccess')
rules = open(p, encoding='utf8').read()
mark = '    RewriteEngine On\n'
assert rules.count(mark) == 1
rules = rules.replace(mark, mark + '''
    # One address, always secure. Checks for the certificate are left alone.
    RewriteCond %{REQUEST_URI} !^/\\.well-known/
    RewriteCond %{HTTPS} !=on [OR]
    RewriteCond %{HTTP_HOST} ^www\\. [NC]
    RewriteCond %{HTTP_HOST} ^(?:www\\.)?(.+)$ [NC]
    RewriteRule ^ https://%1%{REQUEST_URI} [L,R=301,NE]
''')
open(p, 'w', encoding='utf8', newline='\n').write(rules)
pack('2-agriwyze-public.zip', web, '')
for f in sorted(os.listdir(out)):
    if f.endswith('.zip'):
        print(f, round(os.path.getsize(os.path.join(out, f)) / 1e6, 1), 'MB')
