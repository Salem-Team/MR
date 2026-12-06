<?php

require '/var/www/dar-elkhebra/vendor/autoload.php';
$app = require '/var/www/dar-elkhebra/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$request = Illuminate\Http\Request::create('/locations', 'GET');
$response = $app->handle($request);
echo 'status='.$response->getStatusCode()."\n";
$content = $response->getContent();
echo 'len='.strlen($content)."\n";
if (! mb_check_encoding($content, 'UTF-8')) {
    echo "CONTENT NOT UTF8\n";
}
echo substr($content, 0, 300)."\n";
