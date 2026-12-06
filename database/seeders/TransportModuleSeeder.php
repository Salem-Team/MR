<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\InventoryItem;
use App\Models\Trip;
use App\Models\TripSection;
use App\Models\TripSectionField;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransportModuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::beginTransaction();
        try {
            // الحصول على مستخدمين موجودين
            $users = User::where('status', 'active')->get();
            if ($users->isEmpty()) {
                $this->command->warn('لا يوجد مستخدمين نشطين. سيتم إنشاء بيانات بدون سائقين.');
            }

            // 1. إنشاء عناصر مخزنية من نوع "سيارة"
            $this->command->info('إنشاء عناصر مخزنية للسيارات...');
            $carInventoryItems = $this->createCarInventoryItems();

            // 2. إنشاء أصول من هذه العناصر
            $this->command->info('إنشاء أصول للسيارات...');
            $assets = $this->createCarAssets($carInventoryItems);

            // 3. إنشاء سيارات (بعض من الأصول وبعض متأجرة)
            $this->command->info('إنشاء سيارات...');
            $vehicles = $this->createVehicles($assets);

            // 4. إنشاء رحلات
            $this->command->info('إنشاء رحلات...');
            $this->createTrips($vehicles, $users);

            DB::commit();
            $this->command->info('تم إنشاء بيانات موديول النقل بنجاح!');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('حدث خطأ أثناء إنشاء البيانات: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * إنشاء عناصر مخزنية من نوع "سيارة"
     */
    private function createCarInventoryItems(): array
    {
        $items = [
            [
                'name' => 'سيارة تويوتا كامري',
                'category' => 'سيارة',
                'quantity' => 2,
                'description' => 'سيارة سيدان فاخرة من تويوتا',
                'brand' => 'تويوتا',
                'model' => 'كامري',
                'purchase_price' => 120000.00,
                'purchase_date' => now()->subMonths(6),
            ],
            [
                'name' => 'سيارة هوندا أكورد',
                'category' => 'سيارة',
                'quantity' => 1,
                'description' => 'سيارة سيدان متوسطة الحجم',
                'brand' => 'هوندا',
                'model' => 'أكورد',
                'purchase_price' => 110000.00,
                'purchase_date' => now()->subMonths(4),
            ],
            [
                'name' => 'سيارة نيسان ألتيما',
                'category' => 'سيارة',
                'quantity' => 1,
                'description' => 'سيارة سيدان اقتصادية',
                'brand' => 'نيسان',
                'model' => 'ألتيما',
                'purchase_price' => 95000.00,
                'purchase_date' => now()->subMonths(3),
            ],
            [
                'name' => 'شاحنة تويوتا هايلوكس',
                'category' => 'سيارة',
                'quantity' => 1,
                'description' => 'شاحنة بيك أب متعددة الاستخدامات',
                'brand' => 'تويوتا',
                'model' => 'هايلوكس',
                'purchase_price' => 150000.00,
                'purchase_date' => now()->subMonths(8),
            ],
        ];

        $createdItems = [];
        foreach ($items as $item) {
            $createdItems[] = InventoryItem::create($item);
        }

        return $createdItems;
    }

    /**
     * إنشاء أصول من العناصر المخزنية
     */
    private function createCarAssets(array $inventoryItems): array
    {
        $assets = [];

        // خريطة للعلامات التجارية والموديلات بالإنجليزية
        $brandMap = [
            'تويوتا' => 'TOY',
            'هوندا' => 'HON',
            'نيسان' => 'NIS',
            'مرسيدس' => 'MER',
            'BMW' => 'BMW',
        ];

        $modelMap = [
            'كامري' => 'CAM',
            'أكورد' => 'ACC',
            'ألتيما' => 'ALT',
            'هايلوكس' => 'HIL',
            'C-Class' => 'C-C',
            'Series 3' => 'S3',
        ];

        foreach ($inventoryItems as $inventoryItem) {
            $quantity = $inventoryItem->quantity;

            // الحصول على الرمز الإنجليزي للعلامة التجارية والموديل
            $brandCode = $brandMap[$inventoryItem->brand] ?? strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $inventoryItem->brand), 0, 3));
            $modelCode = $modelMap[$inventoryItem->model] ?? strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $inventoryItem->model), 0, 3));

            for ($i = 1; $i <= $quantity; $i++) {
                $assetTag = $brandCode.'-'.$modelCode.'-'.str_pad($i, 3, '0', STR_PAD_LEFT);

                $assets[] = Asset::create([
                    'inventory_item_id' => $inventoryItem->id,
                    'asset_tag' => $assetTag,
                    'serial_number' => 'SN-'.$assetTag.'-'.now()->format('Y'),
                    'condition' => ['new', 'good', 'fair'][array_rand(['new', 'good', 'fair'])],
                    'status' => 'available',
                    'location' => 'الموقف الرئيسي',
                    'notes' => 'أصل من '.$inventoryItem->name,
                ]);
            }
        }

        return $assets;
    }

    /**
     * إنشاء سيارات (بعض من الأصول وبعض متأجرة)
     */
    private function createVehicles(array $assets): array
    {
        $vehicles = [];

        // سيارات من الأصول
        $vehicleData = [
            [
                'name' => 'تويوتا كامري - 001',
                'plate_number' => 'ABC-1234',
                'type' => 'سيدان',
                'brand' => 'تويوتا',
                'model' => 'كامري',
                'year' => 2023,
                'color' => 'أبيض',
                'source_type' => 'asset',
                'status' => 'available',
            ],
            [
                'name' => 'تويوتا كامري - 002',
                'plate_number' => 'ABC-1235',
                'type' => 'سيدان',
                'brand' => 'تويوتا',
                'model' => 'كامري',
                'year' => 2023,
                'color' => 'أسود',
                'source_type' => 'asset',
                'status' => 'available',
            ],
            [
                'name' => 'هوندا أكورد - 001',
                'plate_number' => 'DEF-5678',
                'type' => 'سيدان',
                'brand' => 'هوندا',
                'model' => 'أكورد',
                'year' => 2022,
                'color' => 'فضي',
                'source_type' => 'asset',
                'status' => 'in_use',
            ],
            [
                'name' => 'نيسان ألتيما - 001',
                'plate_number' => 'GHI-9012',
                'type' => 'سيدان',
                'brand' => 'نيسان',
                'model' => 'ألتيما',
                'year' => 2024,
                'color' => 'أزرق',
                'source_type' => 'asset',
                'status' => 'available',
            ],
            [
                'name' => 'تويوتا هايلوكس - 001',
                'plate_number' => 'JKL-3456',
                'type' => 'شاحنة',
                'brand' => 'تويوتا',
                'model' => 'هايلوكس',
                'year' => 2022,
                'color' => 'أبيض',
                'source_type' => 'asset',
                'status' => 'maintenance',
            ],
        ];

        // ربط السيارات بالأصول
        $assetIndex = 0;
        foreach ($vehicleData as $data) {
            if ($data['source_type'] === 'asset' && isset($assets[$assetIndex])) {
                $data['asset_id'] = $assets[$assetIndex]->id;
                // تحديث حالة الأصل إلى assigned إذا كانت السيارة في الاستخدام
                if ($data['status'] === 'in_use' || $data['status'] === 'maintenance') {
                    $assets[$assetIndex]->update(['status' => 'assigned']);
                }
                $assetIndex++;
            }

            $vehicles[] = Vehicle::create($data);
        }

        // سيارات متأجرة
        $rentedVehicles = [
            [
                'name' => 'سيارة تأجير - مرسيدس',
                'plate_number' => 'RENT-001',
                'type' => 'سيدان',
                'brand' => 'مرسيدس',
                'model' => 'C-Class',
                'year' => 2024,
                'color' => 'أسود',
                'source_type' => 'rented',
                'rental_company' => 'شركة تأجير السيارات الفاخرة',
                'rental_contact' => '01234567890',
                'rental_cost' => 5000.00,
                'status' => 'available',
                'notes' => 'سيارة تأجير شهري',
            ],
            [
                'name' => 'سيارة تأجير - BMW',
                'plate_number' => 'RENT-002',
                'type' => 'سيدان',
                'brand' => 'BMW',
                'model' => 'Series 3',
                'year' => 2024,
                'color' => 'أبيض',
                'source_type' => 'rented',
                'rental_company' => 'شركة تأجير السيارات الفاخرة',
                'rental_contact' => '01234567890',
                'rental_cost' => 6000.00,
                'status' => 'available',
                'notes' => 'سيارة تأجير شهري',
            ],
        ];

        foreach ($rentedVehicles as $data) {
            $vehicles[] = Vehicle::create($data);
        }

        return $vehicles;
    }

    /**
     * إنشاء رحلات مع أقسام ديناميكية
     */
    private function createTrips(array $vehicles, $users): void
    {
        if (empty($vehicles)) {
            return;
        }

        $trips = [
            [
                'trip_name' => 'رحلة عمل - زيارة العميل',
                'description' => 'رحلة لزيارة عميل في منطقة الرياض',
                'trip_date' => now()->subDays(5),
                'start_time' => '08:00',
                'end_time' => '12:30',
                'origin' => 'المكتب الرئيسي - الرياض',
                'destination' => 'مكتب العميل - حي العليا',
                'distance_km' => 45.5,
                'cost' => 150.00,
                'driver_type' => 'employee',
                'notes' => 'رحلة ناجحة - تم إتمام المهمة',
                'sections' => [
                    [
                        'name' => 'معلومات الرحلة',
                        'fields' => [
                            ['key' => 'نوع الرحلة', 'value' => 'عمل'],
                            ['key' => 'الغرض', 'value' => 'اجتماع عمل'],
                        ],
                    ],
                    [
                        'name' => 'تفاصيل إضافية',
                        'fields' => [
                            ['key' => 'عدد الركاب', 'value' => '3'],
                            ['key' => 'وقت الوصول', 'value' => '09:15'],
                        ],
                    ],
                ],
            ],
            [
                'trip_name' => 'رحلة تسليم - منتجات',
                'description' => 'تسليم منتجات للعميل',
                'trip_date' => now()->subDays(3),
                'start_time' => '10:00',
                'end_time' => '15:00',
                'origin' => 'المستودع',
                'destination' => 'موقع العميل - جدة',
                'distance_km' => 120.0,
                'cost' => 350.00,
                'driver_type' => 'external',
                'external_driver_name' => 'أحمد محمد',
                'external_driver_phone' => '0501234567',
                'external_driver_id_number' => '1234567890',
                'notes' => 'تم التسليم بنجاح',
                'sections' => [
                    [
                        'name' => 'معلومات التسليم',
                        'fields' => [
                            ['key' => 'عدد الصناديق', 'value' => '15'],
                            ['key' => 'الوزن', 'value' => '250 كجم'],
                        ],
                    ],
                ],
            ],
            [
                'trip_name' => 'رحلة استقبال - ضيوف',
                'description' => 'استقبال ضيوف من المطار',
                'trip_date' => now()->subDays(1),
                'start_time' => '14:00',
                'end_time' => '16:30',
                'origin' => 'مطار الملك خالد',
                'destination' => 'الفندق - الرياض',
                'distance_km' => 35.0,
                'cost' => 200.00,
                'driver_type' => 'employee',
                'notes' => 'رحلة مريحة',
                'sections' => [
                    [
                        'name' => 'معلومات الاستقبال',
                        'fields' => [
                            ['key' => 'عدد الضيوف', 'value' => '2'],
                            ['key' => 'رقم الرحلة', 'value' => 'SV-123'],
                        ],
                    ],
                ],
            ],
            [
                'trip_name' => 'رحلة صيانة - السيارة',
                'description' => 'نقل السيارة للصيانة',
                'trip_date' => now()->subDays(10),
                'start_time' => '09:00',
                'end_time' => '10:30',
                'origin' => 'المكتب',
                'destination' => 'ورشة الصيانة',
                'distance_km' => 20.0,
                'cost' => 80.00,
                'driver_type' => 'employee',
                'notes' => 'تم نقل السيارة بنجاح',
                'sections' => [
                    [
                        'name' => 'معلومات الصيانة',
                        'fields' => [
                            ['key' => 'نوع الصيانة', 'value' => 'دورية'],
                            ['key' => 'الورشة', 'value' => 'ورشة الصيانة المركزية'],
                        ],
                    ],
                ],
            ],
            [
                'trip_name' => 'رحلة عمل - اجتماع',
                'description' => 'رحلة لحضور اجتماع مهم',
                'trip_date' => now()->addDays(2),
                'start_time' => '07:30',
                'end_time' => '11:00',
                'origin' => 'المكتب',
                'destination' => 'مركز المؤتمرات',
                'distance_km' => 30.0,
                'cost' => 120.00,
                'driver_type' => 'employee',
                'notes' => 'رحلة مخططة',
                'sections' => [
                    [
                        'name' => 'معلومات الاجتماع',
                        'fields' => [
                            ['key' => 'نوع الاجتماع', 'value' => 'اجتماع عمل'],
                            ['key' => 'المدة المتوقعة', 'value' => '3 ساعات'],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($trips as $tripData) {
            // اختيار سيارة عشوائية
            $vehicle = $vehicles[array_rand($vehicles)];

            // اختيار سائق إذا كان موظف
            $driverId = null;
            if ($tripData['driver_type'] === 'employee' && $users->isNotEmpty() && $users->count() > 0) {
                $driverId = $users->random()->id;
            }

            // إنشاء الرحلة
            $trip = Trip::create([
                'vehicle_id' => $vehicle->id,
                'trip_name' => $tripData['trip_name'],
                'description' => $tripData['description'],
                'trip_date' => $tripData['trip_date'],
                'start_time' => $tripData['start_time'],
                'end_time' => $tripData['end_time'],
                'origin' => $tripData['origin'],
                'destination' => $tripData['destination'],
                'distance_km' => $tripData['distance_km'],
                'cost' => $tripData['cost'],
                'driver_type' => $tripData['driver_type'],
                'driver_id' => $driverId,
                'external_driver_name' => $tripData['external_driver_name'] ?? null,
                'external_driver_phone' => $tripData['external_driver_phone'] ?? null,
                'external_driver_id_number' => $tripData['external_driver_id_number'] ?? null,
                'notes' => $tripData['notes'],
                'created_by' => ($users->isNotEmpty() && $users->count() > 0) ? $users->random()->id : null,
            ]);

            // إنشاء الأقسام الديناميكية
            if (isset($tripData['sections']) && is_array($tripData['sections'])) {
                $order = 1;
                foreach ($tripData['sections'] as $sectionData) {
                    $section = TripSection::create([
                        'trip_id' => $trip->id,
                        'name' => $sectionData['name'],
                        'order' => $order++,
                    ]);

                    // إنشاء الحقول الديناميكية
                    if (isset($sectionData['fields']) && is_array($sectionData['fields'])) {
                        $fieldOrder = 1;
                        foreach ($sectionData['fields'] as $fieldData) {
                            TripSectionField::create([
                                'trip_section_id' => $section->id,
                                'key' => $fieldData['key'],
                                'value' => $fieldData['value'] ?? '',
                                'order' => $fieldOrder++,
                            ]);
                        }
                    }
                }
            }
        }
    }
}
