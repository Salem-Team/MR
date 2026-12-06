# CI/CD and VPS Deployment — dar-elkhebra

## Overview

- **Repository:** https://github.com/Salem-Team/dar-elkhebra  
- **Server:** VPS (e.g. Hostinger) — IP: 62.72.23.5  
- **Deploy path:** `/var/www/dar-elkhebra`  
- **Stack:** Laravel (PHP 8.2), Nginx, PHP-FPM, MySQL, Redis, Supervisor (queue workers)

---

## 1. GitHub Secrets (REQUIRED)

In **GitHub → Repository → Settings → Secrets and variables → Actions**, add:

| Secret name       | Description                          | Example / value      |
|-------------------|--------------------------------------|----------------------|
| `REMOTE_HOST`     | VPS IP or hostname                   | `62.72.23.5`         |
| `REMOTE_USER`     | SSH user (root or ubuntu)             | `root` or `ubuntu`   |
| `SSH_PRIVATE_KEY` | Full private key for SSH (PEM)       | Contents of `id_rsa` |

- **Never** put passwords or tokens in code. Use SSH key only.  
- Generate key: `ssh-keygen -t ed25519 -C "github-deploy" -f deploy_key -N ""`  
- On VPS: `cat deploy_key.pub >> ~/.ssh/authorized_keys`  
- In GitHub Secrets: paste the **private** key (`deploy_key`) as `SSH_PRIVATE_KEY`.

---

## 2. One-time server setup (VPS)

SSH into the server and run:

```bash
# Clone this repo first if not present, then:
sudo bash deployment/server-setup-vps.sh
```

This installs: Nginx, PHP 8.2-FPM, Node.js LTS, Composer, Redis, MySQL, Supervisor, ufw (22, 80, 443), and clones the repo to `/var/www/dar-elkhebra`.

Then:

1. Edit `/var/www/dar-elkhebra/.env` (copy from `.env.example` if needed):
   - `APP_ENV=production`, `APP_DEBUG=false`
   - `APP_URL=https://your-domain.com`
   - `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`
   - DB: MySQL or SQLite as needed
2. `cd /var/www/dar-elkhebra && php artisan key:generate && php artisan migrate --force`
3. SSL: `sudo certbot --nginx -d your-domain.com`

---

## 3. Automatic deployment (push to main)

On every **push to `main`**:

1. GitHub Actions runs the **Deploy to VPS** workflow.  
2. It SSHs to the server and runs `/var/www/dar-elkhebra/deploy.sh`.  
3. `deploy.sh` does: `git pull`, `composer install`, `npm ci`, `npm run build`, `migrate`, `optimize`, restart Supervisor workers, and `php artisan production:verify --strict-drivers`.

No manual steps; zero-downtime (no `php artisan down` by default).

---

## 4. Production verification (on server)

```bash
cd /var/www/dar-elkhebra
php artisan production:verify --strict-drivers
```

Ensures: config/route cache, Redis for cache/session/queue, bootstrap writable.

---

## 5. Load testing (on VPS)

```bash
# Install wrk if needed: sudo apt install wrk
wrk -t16 -c500 -d60s https://your-domain.com/ping
wrk -t16 -c1000 -d60s https://your-domain.com/ping
```

Target: ≥1000 req/s on `/ping`, 0% errors.

---

## 6. Push project to GitHub (first time)

If the repo is empty or you need to push from this machine:

1. **Do not** commit or store GitHub tokens in any file.  
2. Add remote (if not already):
   ```bash
   git remote add origin git@github.com:Salem-Team/dar-elkhebra.git
   ```
   Or with HTTPS (one-time push with token; **revoke the token after** if it was shared):
   ```bash
   git remote add origin https://github.com/Salem-Team/dar-elkhebra.git
   # Push (when prompted, use Personal Access Token as password):
   git push -u origin main
   ```
3. For CI/CD, use **SSH** on the server (deploy key in GitHub Secrets as `SSH_PRIVATE_KEY`).

---

## 7. Security rules

- Do **not** use plain passwords in scripts or code.  
- Do **not** expose GitHub tokens or API keys in the repo.  
- Use **SSH keys** and **GitHub Secrets** only for deployment.  
- If you used a token for a one-time push, revoke it in GitHub → Settings → Developer settings → Personal access tokens.
