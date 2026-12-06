<?php

namespace Tests\Unit\Models;

use App\Models\QrCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit Test: QrCode Model
 *
 * Tests QrCode model functionality, relationships, and business logic
 */
class QrCodeTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->user = User::factory()->create([
            'role' => 'admin',
        ]);
    }

    #[Test]
    public function test_qr_code_relationships()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        // Act & Assert
        $this->assertInstanceOf(User::class, $qrCode->user);
        $this->assertEquals($this->user->id, $qrCode->user->id);
    }

    #[Test]
    public function test_qr_code_type_label()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        // Act & Assert
        $this->assertEquals('رابط', $qrCode->type_label);
    }

    #[Test]
    public function test_qr_code_status_label()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
        ]);

        // Act & Assert
        $this->assertEquals('نشط', $qrCode->status_label);
    }

    #[Test]
    public function test_qr_code_scopes()
    {
        // Arrange
        $activeQr = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Active QR',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
        ]);

        $inactiveQr = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Inactive QR',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'inactive',
        ]);

        // Act & Assert
        $this->assertTrue(QrCode::active()->get()->contains($activeQr));
        $this->assertTrue(QrCode::inactive()->get()->contains($inactiveQr));
        $this->assertFalse(QrCode::active()->get()->contains($inactiveQr));
    }

    #[Test]
    public function test_qr_code_toggle_status()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
        ]);

        // Act
        $qrCode->toggleStatus();

        // Assert
        $this->assertEquals('inactive', $qrCode->status);

        // Toggle again
        $qrCode->toggleStatus();
        $this->assertEquals('active', $qrCode->status);
    }

    #[Test]
    public function test_qr_code_increment_scans()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
            'scans_count' => 5,
        ]);

        // Act
        $qrCode->incrementScans();

        // Assert
        $this->assertEquals(6, $qrCode->scans_count);
        $this->assertNotNull($qrCode->last_scanned_at);
    }

    #[Test]
    public function test_qr_code_is_expired()
    {
        // Arrange
        $expiredQr = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Expired QR',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'expired',
        ]);

        $futureQr = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Future QR',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
            'expires_at' => Carbon::now()->addDay(),
        ]);

        $pastExpiredQr = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Past Expired QR',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
            'expires_at' => Carbon::now()->subDay(),
        ]);

        // Act & Assert
        $this->assertTrue($expiredQr->is_expired);
        $this->assertFalse($futureQr->is_expired);
        $this->assertTrue($pastExpiredQr->is_expired);
    }

    #[Test]
    public function test_qr_code_search_scope()
    {
        // Arrange
        $qr1 = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Website QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        $qr2 = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Contact QR Code',
            'content' => 'Contact information',
            'type' => 'vcard',
            'status' => 'active',
        ]);

        // Act
        $results = QrCode::search('Website')->get();

        // Assert
        $this->assertTrue($results->contains($qr1));
        $this->assertFalse($results->contains($qr2));
    }

    #[Test]
    public function test_qr_code_days_since_last_scan()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'Test content',
            'type' => 'text',
            'status' => 'active',
            'last_scanned_at' => Carbon::now()->subDays(5),
        ]);

        // Act & Assert
        $this->assertEquals(5, $qrCode->days_since_last_scan);
    }
}
