# Daily MySQL backup → `storage/backups/` → optional private GitHub (SSH)

Production-oriented automation: `mysqldump` → `.tar.gz` → SHA256 sidecar → local retention → optional push to a **private** repository using **SSH** (no tokens in the script).

---

## FILES CREATED

| Path | Purpose |
|------|---------|
| `deployment/backup/daily-backup.sh` | Main backup script (DB dump, compress, checksum, retention, Git sync) |
| `deployment/backup/crontab.example` | Example cron line (02:00 daily) |
| `deployment/backup/logrotate-dar-elkhebra-backup.example` | Optional log rotation for backup log |
| `.env.example` | Documented variables: `BACKUPS_GIT_REMOTE`, retention, webhook alert |
| Root `.gitignore` | Ignores `storage/backups/` and `storage/backups-repo/` |

Runtime directories (created by the script, **not** committed):

- `storage/backups/` — local compressed archives + `.sha256`
- `storage/backups-repo/` — clone of the private backup Git repository

---

## HOW TO SET UP

### 1) Prerequisites (VPS / production host)

- `mysqldump`, `mysql` client (same family as server)
- `git`, `ssh`, `tar`, `gzip`
- `sha256sum` (GNU) or `shasum -a 256` (macOS)

### 2) Application `.env` on the server

Set MySQL variables as usual (`DB_*`). Optionally add:

```bash
BACKUPS_GIT_REMOTE=git@github.com:YOUR_ORG/dar-elkhebra-db-backups.git
BACKUP_RETENTION_LOCAL=30
BACKUP_RETENTION_GIT_DAYS=30
BACKUP_GIT_EMAIL=backups@yourdomain.com
BACKUP_GIT_NAME=Dar El Khebra Backup
# Optional: Slack/Discord-compatible webhook for failure alerts
# BACKUP_ALERT_WEBHOOK_URL=https://hooks.slack.com/services/...
```

**Never** commit `.env`. The script reads it at runtime only.

### 3) Private GitHub repository

1. Create an empty **private** repository (e.g. `dar-elkhebra-db-backups`).
2. Do **not** store database credentials in that repo—only compressed dumps and checksums.

### 4) SSH deploy key (this repo only — must allow **write**)

`git push` requires **write** access on the backup repository. A *read-only* deploy key is **not** sufficient. Use a **dedicated** ed25519 key that is added only to this private backup repo (principle of least privilege).

On the **server**:

```bash
sudo -u www-data ssh-keygen -t ed25519 -C "db-backup-$(hostname)" -f /var/www/dar-elkhebra/storage/app/.ssh_backup_deploy_ed25519 -N ""
```

Add the **public** key in GitHub → repo **Settings → Deploy keys → Add deploy key**  
✅ **Allow write access** (required for `git push`).

Point Git at the key (example):

```bash
export GIT_SSH_COMMAND='ssh -i /var/www/dar-elkhebra/storage/app/.ssh_backup_deploy_ed25519 -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new'
```

Persist that in the **cron** environment or a tiny wrapper script that exports `GIT_SSH_COMMAND` before calling `daily-backup.sh`.

Ensure the private key file is `chmod 600` and owned by the user that runs cron (`www-data` or `root` per your setup).

### 5) Script permissions and path

From project root (adjust `/var/www/dar-elkhebra` to your `APP_ROOT`):

```bash
chmod 750 deployment/backup/daily-backup.sh
chown root:www-data deployment/backup/daily-backup.sh   # example
```

Test once manually:

```bash
cd /var/www/dar-elkhebra
sudo -u www-data env GIT_SSH_COMMAND='ssh -i ...' bash deployment/backup/daily-backup.sh
```

### 6) Cron (daily 02:00)

See `deployment/backup/crontab.example`. Typical entry:

```cron
0 2 * * * www-data cd /var/www/dar-elkhebra && /usr/bin/env GIT_SSH_COMMAND='ssh -i /var/www/dar-elkhebra/storage/app/.ssh_backup_deploy_ed25519 -o IdentitiesOnly=yes' bash /var/www/dar-elkhebra/deployment/backup/daily-backup.sh >> /var/log/dar-elkhebra-backup.log 2>&1
```

Use `logrotate` with the provided example file to avoid unbounded log growth.

---

## SECURITY NOTES

| Topic | Mitigation |
|-------|------------|
| DB password in `ps` | **Avoided**: `mysqldump` uses a temporary `--defaults-extra-file` with `chmod 600`, deleted on exit. |
| Secrets in Git | `.env` is gitignored; backup repo should stay **private**; main app repo ignores `storage/backups*` paths. |
| SSH | Prefer **deploy key** scoped to the backup repo only; never embed HTTPS tokens in the script. |
| File permissions | Archives and checksums are `chmod 600`; backup dir `chmod 700` where possible. |
| Alerts | Optional `BACKUP_ALERT_WEBHOOK_URL` — store URL in `.env`, not in code. |

**Large databases:** Git is not ideal for multi‑GB blobs. For very large DBs, consider object storage (S3-compatible) or Git LFS; this script stays Git-friendly for small/medium SaaS DBs.

---

## OPTIONAL HARDENING (implemented / documented)

- **Checksum:** Each `backup-*.tar.gz` has a `.sha256` file (also copied into `mysql/` in the backup repo).
- **Log rotation:** Use `logrotate-dar-elkhebra-backup.example`.
- **Failure alert:** Set `BACKUP_ALERT_WEBHOOK_URL` (expects JSON `{"text":"..."}` style payloads; compatible with many incoming webhooks).

---

## RESTORE (manual)

```bash
tar -xzf backup-YYYY-MM-DD_HH-MM.tar.gz
# import backup-YYYY-MM-DD_HH-MM.sql with mysql client according to your runbook
```

Verify checksum:

```bash
sha256sum -c backup-YYYY-MM-DD_HH-MM.tar.gz.sha256
```
