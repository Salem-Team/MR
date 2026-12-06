# Fix production: "No input file specified" and 404 on root

## Root cause

- Nginx **root** is not pointing to Laravel's **`/public`** directory, **or**
- **FastCGI** `SCRIPT_FILENAME` is wrong (must use `$realpath_root$fastcgi_script_name`).

---

## 1. Fix Nginx config (critical)

On the **server**:

```bash
# If your app is in /var/www/dar-elkhebra (no -crm):
sudo nano /etc/nginx/sites-available/dar-elkhebra
```

Paste the contents of **`deployment/nginx-dar-elkhebra-production.conf`** (from this repo).

**If your app directory is `/var/www/dar-elkhebra-crm`** (with `-crm`), set:

```nginx
root /var/www/dar-elkhebra-crm/public;
```

**If PHP is 8.3** (not 8.2), change:

```nginx
fastcgi_pass unix:/run/php/php8.3-fpm.sock;
```

Then enable and test:

```bash
sudo ln -sf /etc/nginx/sites-available/dar-elkhebra /etc/nginx/sites-enabled/
sudo nginx -t
```

---

## 2. Restart services

```bash
sudo systemctl restart nginx
sudo systemctl restart php8.2-fpm
# or: sudo systemctl restart php8.3-fpm
```

---

## 3. Verify file structure on server

```bash
ls -la /var/www/dar-elkhebra/public/index.php   # must exist
ls -la /var/www/dar-elkhebra/app/
```

If you use `dar-elkhebra-crm`:

```bash
ls -la /var/www/dar-elkhebra-crm/public/index.php
```

---

## 4. Fix permissions

```bash
sudo chown -R www-data:www-data /var/www/dar-elkhebra
sudo chmod -R 755 /var/www/dar-elkhebra
sudo chmod -R 775 /var/www/dar-elkhebra/storage /var/www/dar-elkhebra/bootstrap/cache
```

(Use `/var/www/dar-elkhebra-crm` if that is your app path.)

---

## 5. Clear Laravel cache

From the **app directory** (not public):

```bash
cd /var/www/dar-elkhebra
php artisan config:clear
php artisan route:clear
php artisan cache:clear
php artisan view:clear
```

Or run as www-data:

```bash
cd /var/www/dar-elkhebra
sudo -u www-data php artisan config:clear
sudo -u www-data php artisan route:clear
sudo -u www-data php artisan cache:clear
```

---

## 6. One-shot script (optional)

Copy **`deployment/fix-production-server.sh`** to the server, then:

```bash
# If app is in /var/www/dar-elkhebra-crm:
export APP_DIR=/var/www/dar-elkhebra-crm
# If PHP is 8.3:
export PHP_FPM_SERVICE=php8.3-fpm

chmod +x fix-production-server.sh
sudo ./fix-production-server.sh
```

**Note:** The script does **not** copy the Nginx config. Copy **`nginx-dar-elkhebra-production.conf`** to `/etc/nginx/sites-available/dar-elkhebra` and enable it before running the script.

---

## Validation

After applying the steps:

- Root loads: **https://dar-elkhebra.rootk-eg.com/**
- No "No input file specified"
- No 404 on root
- Laravel routes (e.g. `/login`, `/dashboard`) work

Quick check:

```bash
curl -I https://dar-elkhebra.rootk-eg.com/
# Expect: HTTP/2 200 (or 302 to login)
```
