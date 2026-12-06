# MR Architecture-Studio

منصة إدارة أعمال لاستوديو **MR Architecture-Studio** (Eng. Mohamed Refaat).

مبنية على قالب ROOTK Product CRM، ومنفصلة تمامًا عن دار الخبرة — ريبو مستقل ودومين مستقل.

- **Domain:** https://mr.rootk-eg.com
- **Repo:** https://github.com/Salem-Team/MR

## المتطلبات

- PHP 8.2+
- Composer
- Node.js & npm
- MySQL أو SQLite

## التثبيت

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan rootk:install
npm install && npm run build
```

## التشغيل محليًا

```bash
php artisan serve --port=8000
npm run dev
```

## الهوية

- الاسم: MR Architecture-Studio
- الألوان: أسود / رمادي (`#111111`, `#000000`, `#6B6B6B`)
- اللوجو: `public/branding/logo-light.png` و `logo-dark.png`
