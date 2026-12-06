<?php

// ضبط قاعدة البيانات للاختبارات على الذاكرة قبل تحميل التطبيق (حتى لا تُستخدم database/database.sqlite)
putenv('DB_DATABASE=:memory:');
$_ENV['DB_DATABASE'] = ':memory:';

require __DIR__.'/../vendor/autoload.php';

// بعد تحميل PHPUnit: رفع حد الزمن — على Windows قد يبقى 60s رغم phpunit.xml فيجب التكرار هنا.
@ini_set('max_execution_time', '0');
@set_time_limit(0);
