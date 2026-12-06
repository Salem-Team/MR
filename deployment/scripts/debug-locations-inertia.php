<?php

require '/var/www/dar-elkhebra/vendor/autoload.php';
$app = require '/var/www/dar-elkhebra/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$request = Illuminate\Http\Request::create('/locations', 'GET', [], [], [], [
    'HTTP_X_INERTIA' => 'true',
    'HTTP_X_INERTIA_VERSION' => '1',
    'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
]);
try {
    $response = $app->handle($request);
    echo 'status='.$response->getStatusCode()."\n";
    $content = $response->getContent();
    echo 'len='.strlen($content)."\n";
    echo substr($content, 0, 400)."\n";
} catch (Throwable $e) {
    echo 'EX: '.$e->getMessage()."\n";
}
