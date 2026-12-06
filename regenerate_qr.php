<?php

use App\Models\QrCode;

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$qr = QrCode::find(10);
if ($qr) {
    try {
        $qr->generateQrCodeImage();
        $qr->save();
        echo 'Generated: '.$qr->qr_image_path.PHP_EOL;
    } catch (\Exception $e) {
        echo 'Error: '.$e->getMessage().PHP_EOL;
    }
} else {
    echo 'QR Code ID 10 not found'.PHP_EOL;
}
