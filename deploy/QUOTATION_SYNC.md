# Daily quotation import from the Job Order system

```
cstjo (Job Order)  --  GET /api/quotations, secret key per company  -->  incentive (daily cron)
```

Copied: quotation no, client name, invoice no, created date, value, subject, stage. One way only.
Deals link to a quotation by **Quotation No**. No deal, rule or payout is changed.

## Go live (in this order)

### 1. Job Order system (cstjo)
1. Deploy the version whose feed sends `invoice_no` and `created_date`.
2. cPanel > Terminal, make one key per company you want imported:
   ```
   cd /home2/cresente/public_html/cstjo
   php database/make_api_key.php cst-tom
   php database/make_api_key.php cst-chong
   php database/make_api_key.php amarad
   php database/make_api_key.php partner
   ```
   Each company has its own database and its own key. A company you leave out is not imported.
3. Copy `config/api_keys.example.php` to `config/api_keys.php` and paste each printed line in (skip if already there).

### 2. Incentive system
1. phpMyAdmin > the incentive database > Import, in this order, from `database/migrations/`:
   `001_job_quotations.sql`, `002_agent_details.sql`, `003_teams_tom_chong.sql`. Do this **before** uploading.
   Later files (`004` to `011`) are imported the same way, in number order; each says what it does in its first lines.
   `011_quotation_delete.sql` is what lets the Quotations page delete a quotation for good.
2. Upload the new and changed files (keep the server's `config.local.php`).
3. Add to the server's `config.local.php`, one line per company, with the matching key:
   ```php
   define('JOBORDER_SOURCES', [
       ['name' => 'CST-Tom',   'url' => 'https://cstjo.cresentech.com.my', 'key' => 'KEY_FOR_CST_TOM'],
       ['name' => 'CST-Chong', 'url' => 'https://cstjo.cresentech.com.my', 'key' => 'KEY_FOR_CST_CHONG'],
       ['name' => 'Amarad',    'url' => 'https://cstjo.cresentech.com.my', 'key' => 'KEY_FOR_AMARAD'],
       ['name' => 'Partner',   'url' => 'https://cstjo.cresentech.com.my', 'key' => 'KEY_FOR_PARTNER'],
   ]);
   ```
   Keys are passwords: never e-mail or chat them. Do not rename a company later (the name identifies its rows).
4. Sign in as Admin > **Quotations** > **Update now**. Every company should report a count.

### 3. Schedule it
cPanel > Cron Jobs > add, once a day at 1:00 am (`0 1 * * *`):

```
/usr/local/bin/php /home2/cresente/public_html/incentive/cron/sync_quotations.php
```

Check the folder path and PHP path on your server first (Terminal: `pwd` inside the incentive folder, `which php`).
To run it by hand: `php cron/sync_quotations.php` from the incentive folder.

## Duplicate quotation alerts

E-mailed to `andyyoon@cresentech.com.my` (change or switch off with `ALERT_EMAIL` in `config.local.php`):

- at once, when someone is stopped from logging, changing or approving a number another deal already has;
- from the daily job, for duplicates already in the data, or a number used by two Job Order companies (one e-mail
  per new finding, not every day).

Check that mail arrives, from the incentive folder on the server: `php cron/sync_quotations.php --test-email`
(look in Junk too). It uses the server's own mail service, sender `no-reply@<your site>`.

## If something is wrong

| Message | Cause |
|---|---|
| the API key was refused | key differs from `config/api_keys.php` on cstjo |
| the quotation feed is switched off | `config/api_keys.php` is missing or empty on cstjo |
| does not send invoice no / created date yet | cstjo has not been updated (step 1.1) |
| Table job_quotations is missing | step 2.1 not done |

The Quotations page shows the last update time per company, in red after 2 days. Details are in `storage/error.log`.
