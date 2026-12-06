<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * اختبارات أوامر Artisan (التأكد من إزالة أو وجود أوامر معينة)
 */
class ArtisanCommandsTest extends TestCase
{
    /**
     * أمر cache:auto تم إزالته من المشروع
     */
    #[Test]
    public function cache_auto_command_is_removed(): void
    {
        Artisan::call('list', ['--raw' => true]);
        $output = Artisan::output();

        $this->assertStringNotContainsString('cache:auto', $output, 'يجب ألا يكون أمر cache:auto مسجلاً');
    }
}
