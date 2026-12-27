<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ErrorPageDebugHintsTest extends TestCase
{
    #[Test]
    public function server_error_page_hides_setup_hints_unless_debug(): void
    {
        config(['app.debug' => false]);
        Route::get('/__boom', fn () => throw new \RuntimeException('secret-detail'));

        $response = $this->get('/__boom')->assertStatus(500);
        $response->assertSee('عذراً، حدث خطأ غير متوقع', false);
        foreach (['DB_HOST', '.env', 'artisan', 'secret-detail'] as $hint) {
            $response->assertDontSee($hint, false);
        }
    }
}
