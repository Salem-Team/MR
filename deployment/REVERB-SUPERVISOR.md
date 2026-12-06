# Laravel Reverb in production (Supervisor)

Run Reverb as a **long-lived process** beside `php-fpm` / queue workers.

## Example Supervisor program

```ini
[program:reverb]
process_name=%(program_name)s
command=php /var/www/your-app/artisan reverb:start --host=0.0.0.0 --port=8080
directory=/var/www/your-app
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/supervisor/reverb.log
stopwaitsecs=3600
```

- Put **`REVERB_APP_ID`**, **`REVERB_APP_KEY`**, **`REVERB_APP_SECRET`**, and matching **`VITE_REVERB_*`** in `.env` (see `.env.example`).
- Reverse-proxy **WebSocket** (e.g. nginx `proxy_pass` to the Reverb port) or expose the port only on an internal network.
- Scale web servers and Reverb separately; one Reverb instance is often enough for moderate CRM traffic.

For full chat architecture, see [PROJECT-CHAT-SYSTEM-REPORT.md](./PROJECT-CHAT-SYSTEM-REPORT.md).
