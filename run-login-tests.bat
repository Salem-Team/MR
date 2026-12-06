@echo off
REM اختبارات اللوجين — تستخدم SQLite في الذاكرة (من phpunit.xml)
vendor\bin\phpunit tests\Feature\LoginTest.php %*
