<?php

namespace Tests\Feature;

use App\Models\QrCode;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature Test: QrCode Controller
 *
 * Tests QR Codes module functionality and integration
 */
class QrCodeControllerTest extends TestCase
{
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->user = User::factory()->create([
            'role' => 'superadmin',
        ]);
    }

    /**
     * Test QR codes index page
     */
    #[Test]
    public function test_qr_codes_index_page()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        // Act
        $response = $this->actingAs($this->user)->get('/qr');

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'QR/Index', ['qrCodes', 'qrCodes.data']);
    }

    /**
     * Test create QR code page
     */
    #[Test]
    public function test_create_qr_code_page()
    {
        // Act
        $response = $this->actingAs($this->user)->get('/qr/create');

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'QR/Create');
    }

    /**
     * Test store QR code
     */
    #[Test]
    public function test_store_qr_code()
    {
        // Arrange
        $qrData = [
            'title' => 'New QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
            'size' => 200,
            'margin' => 10,
            'background_color' => '#FFFFFF',
            'foreground_color' => '#000000',
        ];

        // Act
        $response = $this->actingAs($this->user)->post('/qr', $qrData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('qr_codes', [
            'title' => 'New QR Code',
            'user_id' => $this->user->id,
        ]);

        $row = QrCode::query()->where('title', 'New QR Code')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->qr_image_path);
        $this->assertStringContainsString('/qr/'.$row->id.'/scan', $row->scan_url);
    }

    /**
     * Test show QR code
     */
    #[Test]
    public function test_show_qr_code()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        // Act
        $response = $this->actingAs($this->user)->get("/qr/{$qrCode->id}");

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'QR/Show', ['qrCode']);
    }

    /**
     * Test edit QR code page
     */
    #[Test]
    public function test_edit_qr_code_page()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        // Act
        $response = $this->actingAs($this->user)->get("/qr/{$qrCode->id}/edit");

        // Assert
        $response->assertStatus(200);
        $this->assertInertiaLike($response, 'QR/Edit', ['qrCode']);
    }

    /**
     * Test update QR code
     */
    #[Test]
    public function test_update_qr_code()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Original Title',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
        ]);

        $updateData = [
            'title' => 'Updated Title',
            'content' => 'https://updated.com',
            'type' => 'url',
            'status' => 'active',
        ];

        // Act
        $response = $this->actingAs($this->user)->put("/qr/{$qrCode->id}", $updateData);

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('qr_codes', [
            'id' => $qrCode->id,
            'title' => 'Updated Title',
        ]);
    }

    /**
     * Test toggle QR code status
     */
    #[Test]
    public function test_toggle_qr_code_status()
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
        $response = $this->actingAs($this->user)->post("/qr/{$qrCode->id}/toggle-status");

        // Assert
        $response->assertRedirect();
        $this->assertDatabaseHas('qr_codes', [
            'id' => $qrCode->id,
            'status' => 'inactive',
        ]);
    }

    /**
     * Test delete QR code
     */
    #[Test]
    public function test_delete_qr_code()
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
        $response = $this->actingAs($this->user)->delete("/qr/{$qrCode->id}");

        // Assert
        $response->assertRedirect();
        $this->assertSoftDeleted('qr_codes', [
            'id' => $qrCode->id,
        ]);
    }

    /**
     * Test scan QR code
     */
    #[Test]
    public function test_scan_qr_code()
    {
        // Arrange
        $qrCode = QrCode::create([
            'user_id' => $this->user->id,
            'title' => 'Test QR Code',
            'content' => 'https://example.com',
            'type' => 'url',
            'status' => 'active',
            'scans_count' => 0,
        ]);

        // Act - Scan endpoint should be public (no auth required)
        $response = $this->get("/qr/{$qrCode->id}/scan");

        // Assert - Check that it redirects (status 302) or returns redirect response
        // The redirect might go to external URL, so we just check status
        $response->assertStatus(302);

        // Refresh to get updated scan count
        $qrCode->refresh();
        $this->assertEquals(1, $qrCode->scans_count);
        $this->assertNotNull($qrCode->last_scanned_at);
    }
}
