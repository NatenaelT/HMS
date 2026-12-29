# cPanel deployment notes (NOT YET EXECUTED)

> Phase 1 is local-only. Nothing here has been run against any host. Deployment
> requires separate explicit authorisation and verified credentials (Master
> Prompt §1.6/§2). This document is the planned approach, not a completed step.

## Hosting preflight (verify before choosing a plan)

Confirm on the actual cPanel/VPS account — do not assume:
- PHP **8.3+** for both web and CLI, with `pdo_mysql`, `mbstring`, `openssl`,
  `curl`, `intl`, `zip`.
- MySQL/MariaDB version, utf8mb4, and a least-privilege DB user.
- Composer or artifact-upload capability; per-minute cron; outbound HTTPS; SMTP;
  DNS/TLS control; disk/inode and PHP process limits.
- Backup interval and restore capability (do **not** assume PITR or an SLA).

## Public root & secrets

- Document root points **only** at Laravel's `public/` directory.
- `.env`, `vendor/`, `storage/`, logs and backups live **outside** any public
  path. Probes for `.env`, backups, logs and private uploads must 404.
- `APP_ENV=production`, `APP_DEBUG=false`, app key set via the environment.
- Separate staging credentials; secrets only in the server environment / secret
  manager.

## Database drivers (no daemons)

Cache, queue and sessions use the database. One cron runs the scheduler:

```
* * * * * /path/to/php /home/account/betanor/artisan schedule:run
```

The scheduler (see `routes/console.php`) runs:
- `betanor:heartbeat` every minute (overlap-protected) → detect a missing cron.
- `betanor:reconcile-billing` every five minutes → recover missed Chapa callbacks.

All jobs are bounded and overlap-protected; no forever-worker is required.

## Release

1. Build CSS/JS off-host (`npm run build`); never run a Node server in production.
2. Package Laravel + Composer deps for the target PHP.
3. Run reviewed migrations (expand/contract; no destructive migration on first
   release); cache config/routes/views where appropriate.
4. Smoke test: host health, DB queue/cache/session, scheduler, Chapa sandbox,
   locale/tenant isolation, private-path probes, rollback.

## Backup & restore

- Scheduled off-host **encrypted** backup + retention; rotate logs/expired tokens.
- Restore drill to an isolated environment; verify DB consistency and
  tenant-scoped export. Only claim an RPO/RTO once demonstrated on the chosen
  host; upgrade to VPS/managed DB when shared-hosting limits demand.
