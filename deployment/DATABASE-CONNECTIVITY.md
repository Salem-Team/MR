# Database connectivity

The application uses **direct MySQL connection only**. No SSH tunnel is supported or required.

## Local setup

1. **Start MySQL**
   - **Linux:** `sudo service mysql start`
   - **Windows:** Start the MySQL service from Services (services.msc).

2. **Create database** (if not exists):

   - Option A — from project root: `php create_db_once.php`
   - Option B — in MySQL client: `CREATE DATABASE dar_elkhebra_local;`

3. **`.env`** (local):

   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=dar_elkhebra_local
   DB_USERNAME=root
   DB_PASSWORD=
   ```

4. **Reset Laravel state and verify:**

   ```bash
   php artisan optimize:clear
   php artisan config:clear
   php artisan cache:clear
   php artisan migrate:status
   ```

## Production

- **`.env`:** `DB_HOST=localhost` (or your DB server hostname), `DB_PORT=3306`, and set `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Ensure the app server can reach MySQL on port 3306 (firewall/security groups).

## Health check

- **`GET /health/db`** — Database connectivity check. Use for monitoring and after deploy.

## Troubleshooting

If you see **"لا يمكن الاتصال بقاعدة البيانات"** or **503**:

- MySQL service is running.
- `.env` has correct `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Local: MySQL is on 3306; production: network/firewall allows app server → DB server on 3306.
- Run: `php artisan config:clear` then `php artisan migrate:status` or open `/health/db`.
