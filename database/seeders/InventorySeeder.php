<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get some users for assignment
        $users = User::all();

        $assets = [
            // Laptops
            [
                'name' => 'Dell XPS 13',
                'asset_tag' => 'LAP-001',
                'serial_number' => 'DXP13-2024-001',
                'description' => 'لابتوب Dell XPS 13 للموظفين التنفيذيين',
                'category' => 'Laptop',
                'brand' => 'Dell',
                'model' => 'XPS 13 9310',
                'purchase_date' => '2024-01-15',
                'purchase_price' => 4500.00,
                'depreciation_rate' => 20.00,
                'warranty_until' => '2026-01-15',
                'condition' => 'good',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(30),
                'location' => 'المكتب الرئيسي - الطابق الثاني',
                'notes' => 'لابتوب عالي الأداء للمهام التنفيذية',
            ],
            [
                'name' => 'MacBook Pro 14"',
                'asset_tag' => 'LAP-002',
                'serial_number' => 'MBP14-2024-002',
                'description' => 'MacBook Pro لقسم المراجعة',
                'category' => 'Laptop',
                'brand' => 'Apple',
                'model' => 'MacBook Pro 14" M2',
                'purchase_date' => '2024-02-20',
                'purchase_price' => 8500.00,
                'depreciation_rate' => 25.00,
                'warranty_until' => '2026-02-20',
                'condition' => 'new',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(15),
                'location' => 'قسم المراجعة',
                'notes' => 'للمراجعين - مع برامج محاسبية',
            ],
            [
                'name' => 'HP EliteBook 840',
                'asset_tag' => 'LAP-003',
                'serial_number' => 'HPE840-2024-003',
                'description' => 'لابتوب HP للموظفين',
                'category' => 'Laptop',
                'brand' => 'HP',
                'model' => 'EliteBook 840 G8',
                'purchase_date' => '2024-03-10',
                'purchase_price' => 3200.00,
                'depreciation_rate' => 15.00,
                'warranty_until' => '2027-03-10',
                'condition' => 'good',
                'status' => 'available',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'المستودع الرئيسي',
                'notes' => 'لابتوب احتياطي',
            ],

            // Monitors
            [
                'name' => 'Dell UltraSharp 27"',
                'asset_tag' => 'MON-001',
                'serial_number' => 'DU27-2024-001',
                'description' => 'شاشة Dell 27 بوصة 4K',
                'category' => 'Monitor',
                'brand' => 'Dell',
                'model' => 'UltraSharp U2720Q',
                'purchase_date' => '2024-01-20',
                'purchase_price' => 1800.00,
                'depreciation_rate' => 10.00,
                'warranty_until' => '2027-01-20',
                'condition' => 'good',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(45),
                'location' => 'المكتب الرئيسي - الطابق الثالث',
                'notes' => 'شاشة عالية الدقة للتصميم',
            ],
            [
                'name' => 'LG 24" Monitor',
                'asset_tag' => 'MON-002',
                'serial_number' => 'LG24-2024-002',
                'description' => 'شاشة LG 24 بوصة',
                'category' => 'Monitor',
                'brand' => 'LG',
                'model' => '24MP88HV-S',
                'purchase_date' => '2024-02-15',
                'purchase_price' => 650.00,
                'warranty_until' => '2026-02-15',
                'condition' => 'good',
                'status' => 'available',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'المستودع الرئيسي',
                'notes' => 'شاشة احتياطية',
            ],

            // Phones
            [
                'name' => 'iPhone 14 Pro',
                'asset_tag' => 'PHN-001',
                'serial_number' => 'IP14P-2024-001',
                'description' => 'iPhone 14 Pro للمديرين',
                'category' => 'Phone',
                'brand' => 'Apple',
                'model' => 'iPhone 14 Pro',
                'purchase_date' => '2024-03-01',
                'purchase_price' => 4200.00,
                'warranty_until' => '2025-03-01',
                'condition' => 'new',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(20),
                'location' => 'المكتب التنفيذي',
                'notes' => 'هاتف العمل للإدارة',
            ],
            [
                'name' => 'Samsung Galaxy S23',
                'asset_tag' => 'PHN-002',
                'serial_number' => 'SGS23-2024-002',
                'description' => 'هاتف Samsung للموظفين',
                'category' => 'Phone',
                'brand' => 'Samsung',
                'model' => 'Galaxy S23',
                'purchase_date' => '2024-03-15',
                'purchase_price' => 2800.00,
                'warranty_until' => '2025-03-15',
                'condition' => 'good',
                'status' => 'available',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'المستودع الرئيسي',
                'notes' => 'هاتف احتياطي',
            ],

            // Keyboards & Mice
            [
                'name' => 'Logitech MX Keys',
                'asset_tag' => 'KEY-001',
                'serial_number' => 'LMXK-2024-001',
                'description' => 'لوحة مفاتيح لاسلكية',
                'category' => 'Keyboard',
                'brand' => 'Logitech',
                'model' => 'MX Keys',
                'purchase_date' => '2024-01-10',
                'purchase_price' => 450.00,
                'warranty_until' => '2025-01-10',
                'condition' => 'good',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(60),
                'location' => 'قسم المحاسبة',
                'notes' => 'لوحة مفاتيح ميكانيكية',
            ],
            [
                'name' => 'Logitech MX Master 3',
                'asset_tag' => 'MOU-001',
                'serial_number' => 'LMXM3-2024-001',
                'description' => 'ماوس لاسلكي احترافي',
                'category' => 'Mouse',
                'brand' => 'Logitech',
                'model' => 'MX Master 3',
                'purchase_date' => '2024-01-10',
                'purchase_price' => 350.00,
                'warranty_until' => '2025-01-10',
                'condition' => 'good',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(60),
                'location' => 'قسم المحاسبة',
                'notes' => 'ماوس عالي الأداء',
            ],

            // Printers
            [
                'name' => 'HP LaserJet Pro',
                'asset_tag' => 'PRT-001',
                'serial_number' => 'HPLJ-2024-001',
                'description' => 'طابعة ليزر للمكتب',
                'category' => 'Printer',
                'brand' => 'HP',
                'model' => 'LaserJet Pro M404dn',
                'purchase_date' => '2024-02-01',
                'purchase_price' => 1200.00,
                'warranty_until' => '2027-02-01',
                'condition' => 'good',
                'status' => 'available',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'المكتب الرئيسي - الطابق الأول',
                'notes' => 'طابعة مشتركة للقسم',
            ],

            // Headsets
            [
                'name' => 'Sony WH-1000XM5',
                'asset_tag' => 'HDS-001',
                'serial_number' => 'SWH1000-2024-001',
                'description' => 'سماعة احترافية بإلغاء الضوضاء',
                'category' => 'Headset',
                'brand' => 'Sony',
                'model' => 'WH-1000XM5',
                'purchase_date' => '2024-02-25',
                'purchase_price' => 1400.00,
                'warranty_until' => '2025-02-25',
                'condition' => 'new',
                'status' => 'assigned',
                'assigned_to' => $users->random()->id ?? null,
                'assigned_at' => now()->subDays(10),
                'location' => 'قسم خدمة العملاء',
                'notes' => 'سماعة للموظفين في خدمة العملاء',
            ],

            // Tablets
            [
                'name' => 'iPad Pro 12.9"',
                'asset_tag' => 'TAB-001',
                'serial_number' => 'IPP129-2024-001',
                'description' => 'تابلت iPad Pro للعروض التقديمية',
                'category' => 'Tablet',
                'brand' => 'Apple',
                'model' => 'iPad Pro 12.9" M2',
                'purchase_date' => '2024-03-20',
                'purchase_price' => 4800.00,
                'warranty_until' => '2025-03-20',
                'condition' => 'new',
                'status' => 'available',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'قاعة الاجتماعات',
                'notes' => 'للعروض التقديمية والاجتماعات',
            ],

            // Damaged/Maintenance items
            [
                'name' => 'Dell Latitude 5420',
                'asset_tag' => 'LAP-004',
                'serial_number' => 'DL5420-2023-004',
                'description' => 'لابتوب قديم تحت الصيانة',
                'category' => 'Laptop',
                'brand' => 'Dell',
                'model' => 'Latitude 5420',
                'purchase_date' => '2023-06-15',
                'purchase_price' => 2800.00,
                'warranty_until' => '2024-06-15',
                'condition' => 'damaged',
                'status' => 'maintenance',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'مركز الصيانة',
                'notes' => 'يحتاج استبدال البطارية والشاشة',
            ],

            // Retired items
            [
                'name' => 'Old Desktop PC',
                'asset_tag' => 'DSK-001',
                'serial_number' => 'DESK-2020-001',
                'description' => 'حاسوب مكتبي قديم متقاعد',
                'category' => 'Desktop',
                'brand' => 'HP',
                'model' => 'ProDesk 600 G5',
                'purchase_date' => '2020-01-10',
                'purchase_price' => 2200.00,
                'warranty_until' => '2023-01-10',
                'condition' => 'retired',
                'status' => 'retired',
                'assigned_to' => null,
                'assigned_at' => null,
                'location' => 'المستودع - قيد التخلص',
                'notes' => 'جهاز قديم تم استبداله',
            ],
        ];

        foreach ($assets as $asset) {
            $item = InventoryItem::updateOrCreate(
                ['asset_tag' => $asset['asset_tag']],
                $asset
            );

            // Create initial transaction for each item
            $item->transactions()->firstOrCreate(
                [
                    'transaction_type' => 'purchase',
                    'item_id' => $item->id,
                ],
                [
                    'notes' => 'تم شراء الأصل وإضافته للنظام',
                    'user_id' => $users->first()->id,
                    'transaction_date' => $asset['purchase_date'],
                ]
            );

            // If assigned, create assignment transaction
            if ($asset['status'] === 'assigned' && $asset['assigned_to']) {
                $item->transactions()->firstOrCreate(
                    [
                        'transaction_type' => 'assignment',
                        'item_id' => $item->id,
                        'assigned_to' => $asset['assigned_to'],
                    ],
                    [
                        'assigned_from' => null,
                        'notes' => 'تم تعيين الأصل للموظف',
                        'user_id' => $users->first()->id,
                        'transaction_date' => $asset['assigned_at'],
                    ]
                );
            }
        }
    }
}
