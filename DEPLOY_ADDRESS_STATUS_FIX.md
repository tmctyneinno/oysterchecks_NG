# Deploy: Address Status Fix

Run these from the project root, in order. On Heroku, put `heroku run` in front of each `php` command.

## Before you start

- `.env` must have `QUEUE_CONNECTION=database` (or `redis`), **not** `sync`.
- Back up the two affected tables:
  ```bash
  mysqldump -u <user> -p <db> address_verification_details webhook_calls > address_backup.sql
  ```

## Files to upload

**New**
```
app/Console/Commands/ReprocessFailedAddressWebhooks.php
app/Console/Commands/ResendStuckAddressWebhooks.php
app/Support/AddressStatus.php
database/migrations/2026_11_30_000000_widen_free_text_columns_on_address_verification_details.php
```

**Changed**
```
app/Http/Controllers/AddressController.php
app/Http/Controllers/Admin/AdminAddressController.php
app/Http/Controllers/AdminController.php
app/Http/Controllers/UpdateVerificationStatus.php
app/Jobs/HandleAddressVerifications.php
app/Jobs/ResendAddressWebhookJob.php
app/Listeners/InsertAddressVerificationPayload.php
app/Models/AddressVerification.php
app/Models/AddressVerificationDetail.php
app/Services/Base.php
app/Services/verifyMeAddress.php
app/Traits/generateHeaderReports.php
resources/views/admin/address/details.blade.php
resources/views/admin/address/index.blade.php
resources/views/users/address/addressReport.blade.php
resources/views/users/address/index.blade.php
resources/views/users/address/verifications.blade.php
routes/admin.php
routes/web.php
```

Optional (not needed on the server): `tests/Unit/AddressStatusTest.php`.

## 1. Deploy the code

Upload or pull the files above, then:

```bash
composer dump-autoload -o
php artisan migrate --force
php artisan optimize:clear
php artisan queue:restart
```

> The migration is **required**. Without it, webhooks keep failing and nothing is fixed.
> Rollback: `php artisan migrate:rollback --step=1`

## 2. Make sure a queue worker is running

```bash
php artisan queue:work --tries=3
```

Heroku: `heroku ps:scale worker=1`

## 3. Recover the stuck records

```bash
php artisan address:reprocess-webhooks --dry-run
php artisan address:reprocess-webhooks
```

Then, logged in as admin, open `https://<your-domain>/admin/resend/webhook`.

## 4. Schedule the daily catch-up

Cron:
```cron
0 6 * * * cd /path/to/project && php artisan address:resend-stuck >> /dev/null 2>&1
```
Heroku: add `php artisan address:resend-stuck` as a daily job in Heroku Scheduler.

## 5. Check it worked

| Check | Command | Expected |
|---|---|---|
| Webhooks are arriving | `php artisan tinker --execute="echo DB::table('webhook_calls')->max('created_at');"` | A recent date. If it's old, QoreID isn't reaching the server: check the webhook URL in the QoreID dashboard. |
| Stuck count is dropping | `php artisan tinker --execute="echo DB::table('address_verification_details')->where('status','IN_PROGRESS')->count();"` | Lower over the next day. |
| Resends succeeded | `php artisan queue:failed` | No new `401` errors. |

## What users will notice

- Statuses show the real outcome, e.g. "Completed – Wrong Address" instead of a green "Completed".
- The stat cards add up to the total.
- Opening another client's candidate or report URL now returns 404.
- The resend URL moved to `/admin/resend/webhook` and needs an admin login.

## Still to do (not in this deploy)

- **Webhook signature check is off.** Anyone with a reference can post a fake status. QoreID signs
  with SHA-512 in `x-verifyme-signature`. Get the signing secret from QoreID before turning it on.
  Turning it on with the current SHA-256 code would reject every webhook.
- **YouVerify API keys are hardcoded** in `app/Traits/sandbox.php`. Move them to `.env` and rotate them.
