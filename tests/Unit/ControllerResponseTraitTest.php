<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تأكد أن الـ Controller يستخدم SendsConsistentResponses.
 */
class ControllerResponseTraitTest extends TestCase
{
    #[Test]
    public function base_controller_uses_sends_consistent_responses_trait(): void
    {
        $traits = class_uses_recursive(Controller::class);
        $traitName = \App\Http\Controllers\Concerns\SendsConsistentResponses::class;
        $this->assertContains($traitName, $traits, 'Controller must use SendsConsistentResponses trait');
    }

    #[Test]
    public function controller_has_redirect_success_method(): void
    {
        $this->assertTrue(method_exists(Controller::class, 'redirectSuccess'));
    }

    #[Test]
    public function controller_has_redirect_error_method(): void
    {
        $this->assertTrue(method_exists(Controller::class, 'redirectError'));
    }

    #[Test]
    public function controller_has_per_page_method(): void
    {
        $this->assertTrue(method_exists(Controller::class, 'perPage'));
    }
}
