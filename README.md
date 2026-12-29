# Agriwyze

Farm planning, accounts, an AI Doctor and sensor readings.

- `backend/` Laravel 12: public website, admin panel and the API
- `mobile/` Expo SDK 58: phone app
- `docs/design-brief.md` every screen, for the redesign
- `docs/hardware-sourcing.md` devices to buy from China, prices and what is unproven

## Run it on this computer (Windows)

Double-click `start-local.bat`. It opens the site, the background worker and a browser preview of the phone app.

| What | Address |
|---|---|
| Website and admin | http://localhost:8000 |
| Phone app preview | http://localhost:8081 |

Demo sign-in for both: `demo@farm.test` / `demo-farm-2026`. All demo figures are made up.
Reset the demo with `php artisan migrate:fresh --seed` in `backend/`. This deletes everything in the local database.

First time on another computer:

    cd backend
    composer install
    copy .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    cd ../mobile
    npm install

## Turn on the AI

The Doctor and the profit adviser need `ANTHROPIC_API_KEY` in `backend/.env` (keys: https://platform.claude.com). Restart the worker afterwards.
Requests go to Claude Opus 5.6, which needs 30-day data retention. If it declines a request, the server falls back to another Claude model. `AI_MONTHLY_TOKEN_LIMIT` caps use.
The worker (`php artisan queue:work`) must be running or scans stay queued.

## Run it on a real phone

1. Put the phone on the same Wi-Fi.
2. In `backend/`, run `php artisan serve --host=0.0.0.0`. Anyone on that Wi-Fi can now reach the site, so use a network you trust.
3. In `mobile/`, copy `.env.example` to `.env` and set `EXPO_PUBLIC_API_URL` to this computer's address, for example `http://192.168.1.20:8000`.
4. Run `npx expo start` and scan the code with Expo Go.

Bluetooth does not work in Expo Go. It needs a development build: https://docs.expo.dev/develop/development-builds/introduction/

## Communities

Each farm type has its own community, and people can start more. Three different people reporting something hides it until a moderator looks.
Whoever starts a community moderates it. To let someone moderate every community, set `is_staff` to 1 on their row in `users`.
Reminders ring on phones through the phone's own alarms. Each time the app opens it sets up to 60 alarms from the next 14 days.

## Checks

    cd backend && vendor/bin/phpunit
    cd mobile && npm run typecheck && npx expo lint && npm test

## Before going online

- Use MySQL or PostgreSQL, HTTPS, `APP_ENV=production` and `APP_DEBUG=false`. Only SQLite has been tested.
- Do not seed the demo account.
- Keep the queue worker running under a supervisor, and set up database backups.
- Release builds of the phone app need an `https://` API address.
- Have an accountant check tax rates, wage deductions and invoice rules. PAYE, NSSA and ZIMRA fiscal devices are not built.
- Have a vet, a livestock officer and an agronomist review the Doctor's rules, the feeding guides (`backend/config/feeding.php`), the farming year (`backend/config/seasons.php`) and the target figures. They are planning defaults.
- Decide who moderates the built-in communities, and publish community rules and a privacy notice.
- To rename it, set `FARM_BRAND` in `backend/.env`, then change the name in `mobile/app.json` and `mobile/src/app/login.tsx`.
