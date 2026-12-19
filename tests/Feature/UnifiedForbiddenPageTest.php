<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UnifiedForbiddenPageTest extends TestCase
{
    public function test_abort_403_shows_the_unified_screen(): void
    {
        Route::middleware('web')->match(['get', 'post'], '/_t403', fn () => abort(403, 'هذه المرحلة ليست مفتوحة'));
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

        $this->get('/_t403')->assertStatus(403)->assertSee('errors\/UnifiedErrorPage', false);
        $this->from('/dashboard')->post('/_t403', [], $inertia)->assertRedirect('/dashboard')->assertSessionHas('error', 'هذه المرحلة ليست مفتوحة');
        $this->getJson('/_t403')->assertStatus(403)->assertJsonPath('message', 'هذه المرحلة ليست مفتوحة');
    }
}
