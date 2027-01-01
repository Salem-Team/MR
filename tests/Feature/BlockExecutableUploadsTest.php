<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BlockExecutableUploadsTest extends TestCase
{
    public function test_php_uploads_are_rejected_on_web_and_api(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        foreach (['web', 'api'] as $group) {
            Route::middleware($group)->post("/_upload-{$group}", fn () => 'ok');

            $this->postJson("/_upload-{$group}", ['files' => [UploadedFile::fake()->create('x.PhP', 1)]])->assertStatus(422);
            $this->post("/_upload-{$group}", ['file' => UploadedFile::fake()->create('plan.pdf', 1)])->assertOk();
        }
    }
}
