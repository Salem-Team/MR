<?php

namespace Tests\Feature\Auth;

use App\Models\ForgotPasswordRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForgotPasswordAdminRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_forgot_password_admin_request(): void
    {
        $response = $this->post('/forgot-password', [
            'email' => 'client@example.com',
            'full_name' => 'عميل تجريبي',
            'phone' => '01000000000',
            'preferred_contact_method' => 'either',
            'notes' => 'أحتاج إعادة ضبط كلمة المرور.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('forgot_password_requests', [
            'email' => 'client@example.com',
            'status' => 'pending',
        ]);
    }

    public function test_recent_duplicate_request_is_not_reinserted(): void
    {
        ForgotPasswordRequest::query()->create([
            'email' => 'client@example.com',
            'status' => 'pending',
            'preferred_contact_method' => 'either',
        ]);

        $response = $this->post('/forgot-password', [
            'email' => 'client@example.com',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertSame(
            1,
            ForgotPasswordRequest::query()->where('email', 'client@example.com')->count()
        );
    }
}
