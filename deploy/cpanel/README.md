# Putting Agriwyze on cPanel hosting (no terminal needed)

The app sits outside the web folder, so only the public files can be opened from the internet:

    /home/zvinoonl/agriwyze-app/            the app, its settings (.env) and private photos
    /home/zvinoonl/public_html/agriwyze/    the public files of agriwyze.online

`python deploy/cpanel/build.py <empty folder>` makes two zip files.

## First time

1. File Manager: upload `1-agriwyze-app.zip` to `/home/zvinoonl` and extract it there.
2. Upload `2-agriwyze-public.zip` to `/home/zvinoonl/public_html/agriwyze` and extract it there.
3. File Manager, Settings, tick "Show Hidden Files". Edit `agriwyze-app/.env`: fill in the lines at the top.
4. Cron Jobs: add one job, once per minute:

       /opt/cpanel/ea-php84/root/usr/bin/php /home/zvinoonl/agriwyze-app/cron.php >/dev/null 2>&1

5. After two minutes, open `agriwyze-app/storage/logs/setup.txt`. It says READY, or what to correct. It tries again every minute.
6. Sign in with ADMIN_EMAIL, then empty ADMIN_PASSWORD in `.env`.

## Updates

1. Make a copy first (Administration, Backups, or cPanel, Backup).
2. Build with `--update`, which leaves the settings out. Upload and extract both files over the old ones. The site shows "being updated" until the cron job has finished.

## Emails

1. cPanel, Email Accounts: create `no-reply@<domain>` with a long password.
2. Administration, Settings, "Email address we send from": the address, the password, the server name from "Connect Devices", port 465. Save, then send a test.
3. cPanel, Email Deliverability: copy the SPF and DKIM records to wherever the domain's DNS is kept.

## Connections (Administration, Settings, Connections)

Each one is optional. The site works without them. Type the keys there, never in a message or an email. Every card has a test button.

| Card | What to open first | Without it |
|---|---|---|
| Photo storage | A Bunny account with a storage zone, and a pull zone with token authentication | Photos are still made small, and stay on the hosting |
| Notifications | Nothing for browsers. For the Android app: a Firebase project linked to the app in Expo, and a new build | Browsers work, the app shows its list only |
| WhatsApp | A WhatsApp Business app at Meta, a phone number, a permanent token, and an approved message template | The WhatsApp card stays hidden |
| Speech to text | A speech service with an "audio/transcriptions" address | People type, or use the microphone on their keyboard |

Reading receipts and turning words into records uses the same AI key as Doctor.

After the first upload of this version, also look at Packages: receipts, voice, WhatsApp, the market and the Together tools each have their own switch and limit.

## Courses and drawings

Courses are sold apart from the packages. Set the prices under Administration, Courses, before you tell people about them.

The drawings are made by `python art/build.py` and kept in `backend/public/img/art`. The lessons are in `backend/resources/lessons`, and the guide is in `backend/resources/manual/guide.txt`.

## Putting a backup back

Administration, Backups has the steps: a file called `restore-needed` in `agriwyze-app`, with the name of the copy on the first line and, on a new server, the recovery key on the second. `cron.php` does the rest.
