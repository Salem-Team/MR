<?php

namespace Database\Seeders;

use App\Models\QrCode;
use App\Models\User;
use Illuminate\Database\Seeder;

class QrCodeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Seeding QR Codes...');

        // Get admin user or first user
        $user = User::where('role', 'superadmin')->first() ?? User::first();

        if (! $user) {
            $this->command->warn('No users found. Skipping QR codes seeding.');

            return;
        }

        $qrCodes = [
            [
                'user_id' => $user->id,
                'title' => 'موقع الشركة',
                'content' => 'https://example.com',
                'type' => 'url',
                'status' => 'active',
                'size' => 200,
                'margin' => 10,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#000000',
                'scans_count' => 245,
                'last_scanned_at' => now()->subDays(5),
            ],
            [
                'user_id' => $user->id,
                'title' => 'معلومات الاتصال',
                'content' => '+966501234567',
                'type' => 'phone',
                'status' => 'active',
                'size' => 200,
                'margin' => 10,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#000000',
                'scans_count' => 189,
                'last_scanned_at' => now()->subDays(6),
            ],
            [
                'user_id' => $user->id,
                'title' => 'شبكة الواي فاي',
                'content' => 'WIFI:T:WPA;S:DemoOfficeWifi;P:password123;;',
                'type' => 'wifi',
                'status' => 'inactive',
                'size' => 250,
                'margin' => 15,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#333333',
                'scans_count' => 67,
                'last_scanned_at' => now()->subDays(10),
            ],
            [
                'user_id' => $user->id,
                'title' => 'واتساب الدعم الفني',
                'content' => 'https://wa.me/966501234567',
                'type' => 'whatsapp',
                'status' => 'active',
                'size' => 200,
                'margin' => 10,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#25D366',
                'scans_count' => 423,
                'last_scanned_at' => now()->subDays(1),
            ],
            [
                'user_id' => $user->id,
                'title' => 'البريد الإلكتروني',
                'content' => 'mailto:info@example.com',
                'type' => 'email',
                'status' => 'active',
                'size' => 180,
                'margin' => 10,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#000000',
                'scans_count' => 156,
                'last_scanned_at' => now()->subDays(3),
            ],
            [
                'user_id' => $user->id,
                'title' => 'رسالة ترحيب',
                'content' => 'مرحباً بكم في نظام '.branding()->displayName().' لإدارة العملاء',
                'type' => 'text',
                'status' => 'active',
                'size' => 200,
                'margin' => 10,
                'background_color' => '#F5F5F5',
                'foreground_color' => '#997B1B',
                'scans_count' => 89,
                'last_scanned_at' => now()->subDays(7),
            ],
            [
                'user_id' => $user->id,
                'title' => 'صفحة المنتجات',
                'content' => 'https://example.com/products',
                'type' => 'url',
                'status' => 'expired',
                'size' => 200,
                'margin' => 10,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#000000',
                'scans_count' => 34,
                'last_scanned_at' => now()->subDays(30),
                'expires_at' => now()->subDays(5),
            ],
            [
                'user_id' => $user->id,
                'title' => 'رقم خدمة العملاء',
                'content' => 'SMSTO:920001234:مرحباً، أحتاج مساعدة',
                'type' => 'sms',
                'status' => 'active',
                'size' => 220,
                'margin' => 12,
                'background_color' => '#FFFFFF',
                'foreground_color' => '#0066CC',
                'scans_count' => 112,
                'last_scanned_at' => now()->subDays(2),
            ],
        ];

        foreach ($qrCodes as $qrData) {
            QrCode::updateOrCreate(
                ['title' => $qrData['title'], 'user_id' => $qrData['user_id']],
                $qrData
            );
        }

        $this->command->info('QR Codes seeded successfully!');
    }
}
