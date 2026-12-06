# رفع التحديثات من GitHub إلى السيرفر
# شغّله من مجلد المشروع: .\deploy-update.ps1

$SERVER = "root@187.77.162.79"
$REMOTE_PATH = "/var/www/dar-elkhebra"

Write-Host "Pulling from GitHub..." -ForegroundColor Cyan
git pull origin main
if ($LASTEXITCODE -ne 0) { exit 1 }

Write-Host "Uploading to server..." -ForegroundColor Cyan
tar -c --exclude=node_modules --exclude=vendor --exclude=.env --exclude=.git -f - . | ssh $SERVER "cd $REMOTE_PATH; tar xf -"
if ($LASTEXITCODE -ne 0) {
    Write-Host "Deploy upload failed. Try: bash deploy-update.sh" -ForegroundColor Yellow
    exit 1
}

Write-Host "Running update on server..." -ForegroundColor Cyan
ssh $SERVER "set -e; cd $REMOTE_PATH; composer install --no-dev --optimize-autoloader; npm ci; npm run build; php artisan migrate --force; php artisan permissions:sync --no-interaction; php artisan config:cache; php artisan route:cache; php artisan view:cache; php artisan queue:restart 2>/dev/null || true; chown -R www-data:www-data $REMOTE_PATH; echo Done"

Write-Host "`nDone." -ForegroundColor Green
