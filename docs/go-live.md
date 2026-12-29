# Going live

For the person who sets up the server. None of this has been run on a real server yet, only on a Windows computer with SQLite.

## 1. Domain and certificate

Every customer gets an address such as `moyo-farm.yourdomain.com`. One DNS record and one certificate cover them all.

1. Point two records at the server: `A yourdomain.com` and `A *.yourdomain.com`.
2. Get a wildcard certificate. It can only be proven through DNS, so your DNS company must have an API. `docs/server/Caddyfile` does this and renews by itself.
3. Set these in `backend/.env`:

       APP_URL=https://yourdomain.com
       APP_DOMAIN=yourdomain.com
       FARM_SUBDOMAINS=true
       SESSION_SECURE_COOKIE=true

Leave `SESSION_DOMAIN` empty. Each customer then has a separate sign-in, so one address can never read another's.

New customers need no server work: the address works as soon as they sign up.

## 2. Settings

    APP_ENV=production
    APP_DEBUG=false
    DB_CONNECTION=mysql          # and DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD
    MAIL_MAILER=smtp             # and MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD
    MAIL_FROM_ADDRESS=hello@yourdomain.com
    ANTHROPIC_API_KEY=           # Doctor, adviser and help chat
    PAYNOW_ID=                   # from your Paynow merchant account
    PAYNOW_KEY=

Without mail, nobody can receive a sign-in code, a receipt or a ticket answer.
Without Paynow keys, customers see the bank and EcoCash details you type under Settings, and you confirm each payment by hand.

## 3. Install

    composer install --no-dev --optimize-autoloader
    php artisan key:generate      # once only, never again
    php artisan migrate --force   # do not add --seed: that makes the demo
    php artisan config:cache && php artisan route:cache && php artisan view:cache
    php artisan agriwyze:admin you@yourdomain.com

The last line makes that person a super admin. If the email is new, it asks for a name and a password.

## 4. Background work

- Worker: `docs/server/agriwyze-worker.service`. Restart it after every update with `php artisan queue:restart`.
- Daily jobs: one line in cron. They send renewal reminders, move subscriptions on, post repeating invoices and move prepaid income into the right month.

      * * * * * cd /var/www/agriwyze/backend && php artisan schedule:run >> /dev/null 2>&1

- Back up the database and `backend/storage/app` every day, to another place. Practise restoring once.

## 5. Try it before you invite anyone

1. Sign up as a new customer. Check that you land on your own address with a padlock.
2. Open the phone app and sign in with only the email code.
3. Pay a small real amount through Paynow. Check the receipt, and that it shows in your company books.
4. Send a help ticket and answer it.
5. End a trial from the super admin panel. Check that the customer can read but not change.
6. Order from the store, and follow it to "delivered".

## 6. Phone app

Set `EXPO_PUBLIC_API_URL=https://yourdomain.com` before you build. The app always talks to the main address and finds the farm from the email.

## Not decided by software

- **Medicines and farm chemicals.** Selling them usually needs a licence and a responsible person. In Zimbabwe ask MCAZ, the Department of Veterinary Services and the plant protection office before you list any. The store can require a prescription for each product.
- **Tax.** Ask an accountant about VAT on subscriptions and store sales, about fiscal invoices for ZIMRA, and to check how the company books treat supplier goods, commissions and prepaid income.
- **Agreements.** You need terms of service, a privacy notice, a refund rule and a contract for partner suppliers.
- **Privacy notice.** It should say that photos, questions and farm summaries go to an outside AI service. The app says so without naming the company. Ask a lawyer if the law requires the name in the notice.
- **App shops.** Apple and Google have their own rules about selling subscriptions inside apps. The app shows no prices or payment for packages: customers manage these in a browser.
