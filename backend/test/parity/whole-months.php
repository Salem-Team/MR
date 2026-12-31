<?php

// For the "cfo" part of finance.mjs only: Laravel's assistant counts back with subMonths(), which on the 29th to the 31st skips the
// short months and counts others twice. NestJS counts every month once, so Laravel is started on this file, with months that stop at their end:
// cd public && php -S 127.0.0.1:<port> ../backend/test/parity/whole-months.php
require_once __DIR__.'/../../../vendor/autoload.php';
Carbon\Carbon::useMonthsOverflow(false);

return require __DIR__.'/../../../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
