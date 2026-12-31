# Agriwyze

Farm records, accounts, an AI Doctor, a store and sensor readings, sold as a subscription. For families who farm to eat and for commercial farmers.

- `backend/` Laravel 12: public website, admin panel and the API
- `mobile/` Expo SDK 58: phone app
- `docs/design-brief.md` every screen, for the redesign
- `docs/go-live.md` server, wildcard certificate, payments and first checks
- `docs/hardware-sourcing.md` devices to buy from China under our brand

## Run it on this computer (Windows)

Double-click `start-local.bat`. It opens the site, the background worker, the daily jobs and a browser preview of the phone app.

| What | Address |
|---|---|
| Website and admin | http://localhost:8000 |
| Phone app preview | http://localhost:8081 |

| Who | Email | Password |
|---|---|---|
| A farmer (site and phone) | `demo@farm.test` | `demo-farm-2026` |
| Our own team, super admin (site) | `admin@farm.test` | `agriwyze-admin-2026` |

All demo figures, suppliers and products are made up. Emails, such as sign-in codes, are written to `backend/storage/logs/laravel.log`.

On this computer each farm opens at an address such as `demo-farm.localhost:8000`. Chrome and Edge find these by themselves. If yours does not, set `FARM_SUBDOMAINS=false` in `backend/.env`.
Reset the demo with `php artisan migrate:fresh --seed` in `backend/`. This deletes everything in the local database.

First time on another computer:

    cd backend
    composer install
    copy .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    cd ../mobile
    npm install

## How the business side works

- **Packages.** Super admin, Packages. Every feature is a switch and every amount has a limit. An empty limit means no limit, 0 means none. One customer can have their own exceptions.
- **One place decides.** `backend/app/Support/Catalog.php` lists the features, limits and which page needs which. `Access.php` enforces them for the site and the phone. A new page that is not in the list is refused, so nothing is given away by accident.
- **States.** Trial, active, late, ended, paused. After the end, people can read everything but change nothing.
- **Our own books.** Subscriptions, store sales, commissions and partner fees post themselves into our company accounts. Yearly payments become income month by month.
- **Store.** We or a supplier send the goods. When an order is delivered, it lands in the farmer's stock and accounts. Preferred partners show first and are always marked "Paid partner".
- **Growing with the farmer.** `Support/Journey.php` holds the setup steps, the tour and the rules for when a new tool is introduced.
- **Help.** Written explanations are in `backend/config/help.php`. After changing them, the phone gets them at its next start.
- **Ask Agriwyze AI.** It has our name, gives no links and offers a help ticket when it cannot answer. The rules are in `Claude::HOUSE`.

## Turn on the AI

The Doctor and the profit adviser need `ANTHROPIC_API_KEY` in `backend/.env` (keys: https://platform.claude.com). Restart the worker afterwards.
Requests go to Claude Opus 5.6, which needs 30-day data retention. If it declines a request, the server falls back to another Claude model. `AI_MONTHLY_TOKEN_LIMIT` caps use.
The worker (`php artisan queue:work`) must be running or scans stay queued.

**"Could not reach the AI service" on Windows** usually means PHP has no list of trusted certificates. Put a `cacert.pem` (Git has one: `mingw64/etc/ssl/certs/ca-bundle.crt`) in `backend/storage/php/`, with a `local.ini` beside it that sets `curl.cainfo` and `openssl.cafile` to its full path. `start-local.bat` picks it up.

## Run it on a real phone

1. Put the phone on the same Wi-Fi.
2. In `backend/`, run `php artisan serve --host=0.0.0.0`. Anyone on that Wi-Fi can now reach the site, so use a network you trust.
3. In `mobile/`, copy `.env.example` to `.env` and set `EXPO_PUBLIC_API_URL` to this computer's address, for example `http://192.168.1.20:8000`.
4. Run `npx expo start` and scan the code with Expo Go.

Bluetooth does not work in Expo Go. It needs a development build: https://docs.expo.dev/develop/development-builds/introduction/

## The guided plan

When a batch or field starts, the farmer gets a full programme without typing anything: calendar, treatments and feeding.

| What | Where to change it |
| --- | --- |
| What to do for each animal and crop, and when | `backend/config/health.php` |
| Doses and waiting times | `backend/config/medicines.php` |
| Normal weight, feed, water and eggs by age | `backend/config/growth.php` |
| Rainfall regions and what suits them | `backend/config/places.php` |
| Farm builder prices and space rules | `backend/config/builder.php` |
| The list of information sources (the only place that shows it) | `backend/config/sources.php` |

The Doctor's AI only picks a medicine from our table. The app adds the dose, so the AI never makes one up. Requests to build something arrive under Administration, Build requests, and by email.

## Communities

Each farm type has its own community, and people can start more. Three different people reporting something hides it until a moderator looks.
Whoever starts a community moderates it. To let someone moderate every community, set `is_staff` to 1 on their row in `users`.
Reminders ring on phones through the phone's own alarms. Each time the app opens it sets up to 60 alarms from the next 14 days.

## Checks

    cd backend && vendor/bin/phpunit
    cd mobile && npm run typecheck && npx expo lint && npm test

## Before going online

Follow `docs/go-live.md`. Also:

- Use MySQL or PostgreSQL, HTTPS, `APP_ENV=production` and `APP_DEBUG=false`. The full test suite passes on SQLite and MariaDB 10.11. For cPanel hosting, see `deploy/cpanel/README.md`.
- Do not seed the demo account.
- Keep two queue workers running under a supervisor: `--queue=default,mail` and `--queue=doctor`. Scans take minutes and have their own line.
- Emails: fill in the mailbox under Administration, Settings. Farm emails (`app/Services/Updates.php`) start only once it is set.
- Backups: a locked copy is made each night (`app/Services/Backup.php`). Set storage outside the server under Administration, Backups, and write the recovery key down.
- Release builds of the phone app need an `https://` API address.
- Have an accountant check tax rates, wage deductions and invoice rules. PAYE, NSSA and ZIMRA fiscal devices are not built.
- Have a vet and an agronomist check every dose in `backend/config/medicines.php` and the programme in `backend/config/health.php`. This must happen before real customers use them.
- Put your own building prices in `backend/config/builder.php`.
- Have a vet, a livestock officer and an agronomist review the Doctor's rules, the feeding guides (`backend/config/feeding.php`), the farming year (`backend/config/seasons.php`) and the target figures. They are planning defaults.
- Decide who moderates the built-in communities, and publish community rules and a privacy notice.
- To rename it, set `FARM_BRAND` in `backend/.env`, then change the name in `mobile/app.json` and `mobile/src/app/login.tsx`.
