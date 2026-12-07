<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\KPI;
use App\Models\KPIMeasurement;
use App\Models\KPIPeriod;
use App\Models\LandingTrustSetting;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\Project;
use App\Models\Role;
use App\Models\Salary;
use App\Models\Task;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Finance\JournalEntryService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * محاكاة أعمال كاملة لمكتب محاسبة (بيانات SIM).
 *
 * تشغيل مُستحسن بعد تهيئة النظام الأساسية:
 *   php artisan db:seed --class=RolesAndPermissionsSeeder
 *   php artisan db:seed --class=UserSeeder
 *   php artisan db:seed --class=HRModuleSeeder
 *   php artisan db:seed --class=ChartOfAccountsSeeder
 *   php artisan db:seed --class=BusinessSimulationSeeder
 *
 * أو بعد AllModulesSeeder لإثراء قاعدة موجودة (لا يحذف بياناتك القديمة؛ يضيف بيانات SIM-*).
 *
 * كلمات مرور موظفي المحاكاة (جميعاً): SimDemo2026!
 */
class BusinessSimulationSeeder extends Seeder
{
    private const SIM_NOTE = 'محاكاة الأعمال';

    private const SIM_EMAIL_MARKER = 'demo.example.local';

    private const MONTHS = 6;

    private const STAFF_COUNT = 28;

    public static function companyName(): string
    {
        if (function_exists('branding')) {
            $name = trim((string) branding()->displayName());
            if ($name !== '') {
                return $name;
            }
        }

        return (string) env('APP_NAME', 'Default Company');
    }

    private const CLIENT_COUNT = 22;

    private Carbon $rangeStart;

    private Carbon $rangeEnd;

    private ?User $actor = null;

    /** @var array<int, ChartOfAccount> */
    private array $accounts = [];

    private ?BankAccount $bank = null;

    public function run(): void
    {
        $this->command->info('═══ محاكاة أعمال: '.self::companyName().' ═══');

        $this->actor = User::whereIn('role', ['superadmin', 'admin'])->orderBy('id')->first()
            ?? User::orderBy('id')->first();

        if (! $this->actor) {
            $this->command->error('لا يوجد مستخدم. شغّل UserSeeder أولاً.');

            return;
        }

        $this->prerequisites();
        $this->setTimeline();
        $this->resolveAccounts();

        if (User::where('email', 'like', '%sim.staff01%'.self::SIM_EMAIL_MARKER.'%')->exists()) {
            $this->command->warn('يبدو أن المحاكاة أُضيفت مسبقاً (بريد sim.staff*). تخطّي التشغيل لتجنب التكرار.');

            return;
        }

        Event::fake([
            \App\Events\Finance\InvoiceCreated::class,
            \App\Events\Finance\PaymentReceived::class,
            \App\Events\Finance\ExpenseApproved::class,
            \App\Events\Finance\PayrollCreated::class,
        ]);

        $this->brandCompany();
        $this->ensureFiscalPeriodsOpen();
        $this->ensureBankAccount();

        $staff = $this->seedStaff();
        $clients = $this->seedClients();
        $projects = $this->seedProjectsAndContracts($clients, $staff);
        $this->seedTasks($projects, $staff);
        $this->seedFinanceTimeline($clients, $projects);
        $this->seedSalaries($staff);
        $this->seedAttendanceSample($staff);
        $this->seedLeaves($staff);
        $this->seedCalendar($clients, $staff);
        $this->seedKpiEvolution();
        $this->seedNotifications($staff);
        $this->postBalancedMonthJournals();

        $this->printReport($staff, $clients, $projects);

        $this->command->info('انتهت المحاكاة. موظفو SIM: كلمة المرور SimDemo2026!');
    }

    private function prerequisites(): void
    {
        $this->call(HRModuleSeeder::class);
        $this->call(ChartOfAccountsSeeder::class);
    }

    private function setTimeline(): void
    {
        $this->rangeStart = Carbon::now()->subMonths(self::MONTHS - 1)->startOfMonth();
        $this->rangeEnd = Carbon::now()->endOfMonth();
    }

    private function resolveAccounts(): void
    {
        $codes = ['1100' => 'cash', '1200' => 'ar', '4100' => 'revenue', '5200' => 'opex'];
        foreach ($codes as $code => $key) {
            $acc = ChartOfAccount::where('account_code', $code)->first();
            if (! $acc) {
                throw new \RuntimeException("Chart account {$code} missing. Run ChartOfAccountsSeeder first.");
            }
            $this->accounts[$key] = $acc;
        }
    }

    private function brandCompany(): void
    {
        if (Schema::hasTable('landing_trust_settings')) {
            $row = LandingTrustSetting::query()->orderBy('id')->first();
            if ($row) {
                $row->update(['heading' => self::companyName().' — شركات تثق بخبرتنا']);
            }
        }
    }

    private function ensureFiscalPeriodsOpen(): void
    {
        $cursor = $this->rangeStart->copy();
        while ($cursor->lte($this->rangeEnd)) {
            FiscalPeriod::updateOrCreate(
                [
                    'fiscal_year' => $cursor->year,
                    'period_number' => $cursor->month,
                ],
                [
                    'period_name' => 'فترة '.$cursor->translatedFormat('F Y'),
                    'start_date' => $cursor->copy()->startOfMonth(),
                    'end_date' => $cursor->copy()->endOfMonth(),
                    'status' => 'Open',
                    'closed_at' => null,
                    'closed_by' => null,
                ]
            );
            $cursor->addMonth();
        }
        FiscalPeriod::clearPeriodsListCache();
    }

    private function ensureBankAccount(): void
    {
        $this->bank = BankAccount::where('status', 'active')->orderBy('id')->first();
        if ($this->bank) {
            return;
        }

        $this->bank = BankAccount::create([
            'account_name' => 'حساب المحاكاة — البنك الأهلي المصري',
            'bank_name' => 'البنك الأهلي المصري',
            'account_number' => 'SIM-EGP-001',
            'currency' => 'EGP',
            'opening_balance' => 250000,
            'balance' => 250000,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function seedStaff()
    {
        $deptAcc = Department::where('code', 'ACC')->first();
        $deptAud = Department::where('code', 'AUD')->first();
        $deptTax = Department::where('code', 'TAX')->first();
        $deptHr = Department::where('code', 'HR')->first();
        $deptAdm = Department::where('code', 'ADM')->first();

        $desMap = Designation::query()->pluck('id', 'name_ar');

        $roleEmployee = Role::where('slug', 'employee')->value('id');
        $roleStaff = Role::where('slug', 'staff')->value('id');
        $fallbackRoleId = $roleEmployee ?? $roleStaff;

        $names = [
            ['أحمد', 'السيد', 'محاسب أول'],
            ['فاطمة', 'محمود', 'مراجع ضرائب'],
            ['كريم', 'عادل', 'محاسب'],
            ['نورا', 'حسين', 'أخصائي ضرائب'],
            ['يوسف', 'الشناوي', 'محاسب'],
            ['مريم', 'كمال', 'سكرتيرة تنفيذية'],
            ['طارق', 'نبيل', 'مراجع قانوني'],
            ['سلمى', 'رفعت', 'محاسب'],
            ['هشام', 'فؤاد', 'محاسب أول'],
            ['دينا', 'عمر', 'أخصائي ضرائب'],
            ['محمود', 'الجندي', 'محاسب'],
            ['رنا', 'صابر', 'مراجع ميداني'],
            ['وليد', 'مطر', 'محاسب'],
            ['إيمان', 'البحيري', 'موارد بشرية'],
            ['باسم', 'الزهار', 'محاسب'],
            ['شيماء', 'العقاد', 'محاسب'],
            ['عمرو', 'حمدي', 'أخصائي ضرائب'],
            ['ليلى', 'منصور', 'محاسب'],
            ['سامي', 'القرشي', 'مراجع'],
            ['هالة', 'بدوي', 'محاسب'],
            ['جمال', 'السعدني', 'محاسب تحت التمرين'],
            ['أسماء', 'الخطيب', 'محاسب'],
            ['رامي', 'الشافعي', 'محاسب أول'],
            ['نهى', 'الطويل', 'أخصائي ضرائب'],
            ['خالد', 'المصري', 'محاسب'],
            ['منى', 'السيد', 'سكرتيرة'],
            ['تامر', 'البيومي', 'مراجع'],
            ['سارة', 'إبراهيم', 'محاسب'],
        ];

        $cycle = [$deptAcc, $deptAud, $deptTax, $deptHr, $deptAdm];
        $created = collect();

        $pwd = Hash::make('SimDemo2026!');

        for ($i = 0; $i < self::STAFF_COUNT; $i++) {
            [$fn, $ln, $titleHint] = $names[$i % count($names)];
            $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $email = 'sim.staff'.$n.'@'.self::SIM_EMAIL_MARKER;

            $dept = $cycle[$i % count($cycle)] ?? $deptAcc;
            $salary = 5200.0 + ($i * 487) % 14500; // 5.2k–19.9k تقريباً، حتمي

            $designationId = $desMap['محاسب'] ?? $desMap->first();

            $user = User::createTrusted([
                'name' => $fn.' '.$ln.' — '.$titleHint,
                'first_name' => $fn,
                'last_name' => $ln,
                'email' => $email,
                'password' => $pwd,
                'role' => $i < 4 ? 'staff' : 'employee',
                'status' => 'active',
                'email_verified_at' => now(),
                'department_id' => $dept?->id,
                'designation_id' => $designationId,
                'employee_code' => 'SIM-EMP-'.$n,
                'salary' => $salary,
                'joining_date' => $this->rangeStart->copy()->subMonths(3)->addDays(min($i, 20)),
                'phone' => '0100'.str_pad((string) (1000000 + $i * 13711), 7, '0', STR_PAD_LEFT),
            ]);

            if ($fallbackRoleId) {
                $user->assignRole((int) $fallbackRoleId, $this->actor->id);
            }

            $created->push($user);
        }

        return $created;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Client>
     */
    private function seedClients()
    {
        $profiles = [
            ['شركة النيل للأغذية المتخصصة', 'تصنيع أغذية', 'info@nilefoods-sim.example'],
            ['مؤسسة حدائق القاهرة للمقاولات', 'مقاولات عامة', 'bids@cairo-gardens-sim.example'],
            ['شركة دلتا للاستيراد والتصدير', 'تجارة عامة', 'ops@delta-trade-sim.example'],
            ['مصنع الشرق للبلاستيك', 'صناعة تعبئة', 'finance@east-plast-sim.example'],
            ['مجموعة الأهرام للخدمات اللوجستية', 'لوجستيات', 'cfo@pyramid-log-sim.example'],
            ['شركة سمارت لينك لتكنولوجيا المعلومات', 'برمجيات', 'hello@smartlink-sim.example'],
            ['صيدليات الرحمة المتحدة', 'صيدليات', 'accounts@rahma-pharm-sim.example'],
            ['فندق وشقق النخيل الزاهر', 'ضيافة', 'controller@palmhotel-sim.example'],
            ['شركة وادي الملوك للاستثمار العقاري', 'عقارات', 'treasury@kingsvalley-sim.example'],
            ['مكتب المحاماة — الزيات وشركاه', 'خدمات قانونية', 'billing@zayat-law-sim.example'],
            ['شركة النور للأجهزة الكهربائية', 'تجارة تجزئة', 'ap@noor-appliances-sim.example'],
            ['مزارع الهضبة الزراعية', 'زراعة', 'cfo@plateau-farms-sim.example'],
            ['شركة السلام للتأمين التكافلي', 'تأمين', 'finance@salam-takaful-sim.example'],
            ['مركز الأمل الطبي المتخصص', 'رعاية صحية', 'accounts@amal-clinic-sim.example'],
            ['شركة الجسر للشحن الدولي', 'شحن', 'ar@bridge-freight-sim.example'],
            ['مطاحن الصعيد للدقيق', 'مطاحن', 'cfo@saeed-flour-sim.example'],
            ['شركة بورسعيد للملاحة البحرية', 'خدمات بحرية', 'finance@portmarine-sim.example'],
            ['أكاديمية المستقبل للتدريب', 'تعليم', 'billing@future-acad-sim.example'],
            ['شركة الكهرباء الخضراء للطاقة', 'طاقة متجددة', 'controller@greenvolt-sim.example'],
            ['مخابز الحسني الفاخرة', 'مخابز', 'cfo@husseiny-bake-sim.example'],
            ['شركة لوتس للأثاث المكتبي', 'تصنيع أثاث', 'ar@lotus-office-sim.example'],
            ['مستشفى الرافدين التخصصي', 'مستشفى', 'finance@rafidain-hosp-sim.example'],
        ];

        $created = collect();
        foreach ($profiles as $idx => $row) {
            if ($idx >= self::CLIENT_COUNT) {
                break;
            }
            [$name, $activity, $email] = $row;
            $c = Client::create([
                'name' => $name,
                'company' => $name,
                'activity_type' => $activity,
                'email' => $email,
                'phone' => '02'.str_pad((string) (24000000 + $idx * 913), 8, '0', STR_PAD_LEFT),
                'address' => 'القاهرة الكبرى — فرع محاكاة '.($idx + 1),
                'status' => Client::STATUS_ACTIVE,
                'notes' => 'عميل محاكاة الأعمال — سجل زمني متصل بالمشاريع والفواتير.',
                'follow_up_at' => $this->rangeStart->copy()->addDays(7 + $idx * 3),
            ]);
            $created->push($c);
        }

        return $created;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     * @return \Illuminate\Support\Collection<int, Project>
     */
    private function seedProjectsAndContracts($clients, $staff)
    {
        $projects = collect();
        $pm = $staff->values();

        foreach ($clients as $ci => $client) {
            $count = ($ci % 3 === 0) ? 2 : 1;
            for ($p = 0; $p < $count; $p++) {
                $start = $this->rangeStart->copy()->addDays($ci * 2 + $p * 5);
                $code = 'SIM-PRJ-'.$start->format('Ym').'-'.str_pad((string) ($ci * 2 + $p), 3, '0', STR_PAD_LEFT);
                $fees = 35000 + ($ci * 1800) + ($p * 9000);
                $hon = (int) round($fees * 0.12);

                $proj = Project::create([
                    'code' => $code,
                    'name' => ($p === 0 ? 'مراجعة وقوائم — ' : 'إقرار ضريبي — ').$client->name,
                    'description' => 'مشروع مرتبط بعقد خدمات؛ بيانات محاكاة زمنية.',
                    'client_id' => $client->id,
                    'status' => $start->lt(Carbon::now()->subMonth()) ? 'in_progress' : 'planning',
                    'start_date' => $start,
                    'end_date' => $start->copy()->addMonths(4),
                    'budget' => ['fees' => $fees, 'honorarium' => $hon, 'total' => $fees + $hon],
                    'currency' => 'EGP',
                    'project_manager_id' => $pm[$ci % $pm->count()]->id,
                    'created_by' => $this->actor->id,
                ]);
                $projects->push($proj);

                Contract::create([
                    'contract_number' => 'SIM-CTR-'.$code,
                    'subject' => 'عقد أتعاب محاسبة ومراجعة — '.$client->name,
                    'client_id' => $client->id,
                    'type' => $p === 0 ? 'consulting' : 'service',
                    'value' => (float) ($fees + $hon),
                    'currency' => 'EGP',
                    'start_date' => $start,
                    'end_date' => $start->copy()->addMonths(5),
                    'status' => 'active',
                    'description' => 'أتعاب دورية ومستحقات مرتبطة بمراحل المشروع.',
                    'created_by' => $this->actor->id,
                ]);
            }
        }

        return $projects;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Project>  $projects
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedTasks($projects, $staff): void
    {
        $templates = [
            ['جمع مستندات أرصدة', 'مراجعة'],
            ['إعداد ميزان المراجعة', 'محاسبة'],
            ['مسودة الإقرار الضريبي', 'ضرائب'],
            ['متابعة خطابات الإدارة', 'مراجعة'],
            ['تحليل تغيرات الإيرادات', 'محاسبة'],
        ];

        $u = $staff->values();
        $ti = 0;
        foreach ($projects as $pi => $project) {
            foreach ($templates as $k => $tpl) {
                if ($k > 0 && $pi % 2 === 1 && $k > 2) {
                    continue;
                }
                $due = $project->start_date->copy()->addDays(5 + $k * 4 + $pi);
                $statusCycle = ['completed', 'completed', 'review', 'in_progress', 'todo'];
                $st = $statusCycle[($ti + $k + $pi) % count($statusCycle)];
                $completed = $st === 'completed' ? $due->copy()->subDays(2) : null;

                Task::create([
                    'name' => $tpl[0].' — '.$project->code,
                    'description' => 'مهمة ضمن مشروع '.$project->name,
                    'project_id' => $project->id,
                    'assigned_to' => $u[$ti % $u->count()]->id,
                    'priority' => $k === 0 ? 'high' : 'medium',
                    'status' => $st,
                    'progress' => $st === 'completed' ? 100 : ($st === 'review' ? 85 : ($st === 'in_progress' ? 45 : 0)),
                    'start_date' => $project->start_date,
                    'due_date' => $due,
                    'completed_at' => $completed,
                    'created_by' => $this->actor->id,
                ]);
                $ti++;
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @param  \Illuminate\Support\Collection<int, Project>  $projects
     */
    private function seedFinanceTimeline($clients, $projects): void
    {
        $taxRate = 14.0;
        $invIndex = 0;

        for ($m = 0; $m < self::MONTHS; $m++) {
            $month = $this->rangeStart->copy()->addMonths($m);
            $monthEnd = $month->copy()->endOfMonth();
            $fp = FiscalPeriod::getPeriodForDate($month);

            $invoicesThisMonth = 5 + ($m % 3);

            for ($i = 0; $i < $invoicesThisMonth; $i++) {
                $client = $clients[($m * 2 + $i) % $clients->count()];
                $project = $projects->firstWhere('client_id', $client->id) ?? $projects[$invIndex % $projects->count()];
                $lineBase = 6000 + ($invIndex * 733) % 12000 + $m * 400;
                $items = [
                    ['description' => 'أتعاب مراجعة ومهنية — '.$month->translatedFormat('F Y'), 'quantity' => 1, 'rate' => $lineBase],
                    ['description' => 'أتعاب إعداد ومراجعة مستندات', 'quantity' => 1, 'rate' => (int) round($lineBase * 0.35)],
                ];

                $inv = new Invoice([
                    'invoice_number' => 'SIM-INV-'.$month->format('Ym').'-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'client_id' => $client->id,
                    'client_name' => $client->name,
                    'client_email' => $client->email,
                    'client_phone' => $client->phone,
                    'client_address' => $client->address,
                    'project_id' => $project->id,
                    'items' => $items,
                    'tax_rate' => $taxRate,
                    'currency' => 'EGP',
                    'status' => 'sent',
                    'invoice_date' => $month->copy()->day(3 + $i * 4),
                    'due_date' => $month->copy()->day(10 + $i * 4)->addDays(18),
                    'description' => 'فاتورة خدمات محاسبة — محاكاة زمنية',
                    'notes' => 'محاكاة الأعمال (SIM)',
                    'created_by' => $this->actor->id,
                    'fiscal_period_id' => $fp?->id,
                ]);
                $inv->calculateTotals();
                $inv->save();

                // دفعات: نسبة تحصيل ترتفع مع الوقت (حتمية)
                $collectRatio = 0.55 + $m * 0.06 + ($i % 3) * 0.05;
                $collectRatio = min(0.92, $collectRatio);
                $payAmount = round((float) $inv->total * $collectRatio, 2);

                if ($payAmount >= 0.01) {
                    $pay = new Payment([
                        'payment_number' => 'SIM-PAY-'.$inv->invoice_number,
                        'invoice_id' => $inv->id,
                        'client_id' => $client->id,
                        'client_name' => $client->name,
                        'invoice_number' => $inv->invoice_number,
                        'amount' => $payAmount,
                        'currency' => 'EGP',
                        'payment_date' => $inv->invoice_date->copy()->addDays(5 + $i),
                        'payment_method' => $i % 2 === 0 ? 'bank_transfer' : 'online',
                        'status' => 'completed',
                        'description' => 'تحصيل عميل — محاكاة',
                        'notes' => 'SIM محاكاة',
                        'created_by' => $this->actor->id,
                        'fiscal_period_id' => $fp?->id,
                        'bank_account_id' => $this->bank?->id,
                    ]);
                    $pay->save();
                }

                // جزء الفواتير يُغلق كاملاً في أشهر لاحقة
                if ($m >= 2 && $i === 0) {
                    $remaining = round((float) $inv->total - $payAmount, 2);
                    if ($remaining > 0.01) {
                        $p2 = new Payment([
                            'payment_number' => 'SIM-PAY-FNL-'.$inv->invoice_number,
                            'invoice_id' => $inv->id,
                            'client_id' => $client->id,
                            'client_name' => $client->name,
                            'invoice_number' => $inv->invoice_number,
                            'amount' => $remaining,
                            'currency' => 'EGP',
                            'payment_date' => $monthEnd->copy()->subDays(2),
                            'payment_method' => 'bank_transfer',
                            'status' => 'completed',
                            'description' => 'تسوية باقي الفاتورة — SIM',
                            'notes' => 'SIM محاكاة',
                            'created_by' => $this->actor->id,
                            'fiscal_period_id' => $fp?->id,
                            'bank_account_id' => $this->bank?->id,
                        ]);
                        $p2->save();
                    }
                }

                $invIndex++;
            }

            // مصروفات تشغيل شهرية (حتمية)
            $expenseSpecs = [
                ['category' => 'إيجار ومرافق', 'amount' => 12000 + $m * 400],
                ['category' => 'برمجيات واشتراكات', 'amount' => 3500 + ($m % 2) * 500],
                ['category' => 'مواصلات وانتداب', 'amount' => 2800 + ($m % 5) * 120],
            ];
            foreach ($expenseSpecs as $ei => $spec) {
                Expense::create([
                    'expense_number' => 'SIM-EXP-'.$month->format('Ym').'-'.str_pad((string) ($ei + 1), 2, '0', STR_PAD_LEFT),
                    'category' => $spec['category'],
                    'description' => $spec['category'].' — '.$month->translatedFormat('F Y'),
                    'amount' => $spec['amount'],
                    'currency' => 'EGP',
                    'status' => 'paid',
                    'expense_date' => $month->copy()->day(12 + $ei * 5),
                    'notes' => 'محاكاة الأعمال',
                    'created_by' => $this->actor->id,
                    'fiscal_period_id' => $fp?->id,
                    'account_id' => $this->accounts['opex']->id,
                    'bank_account_id' => $this->bank?->id,
                    'payment_method' => 'bank_transfer',
                ]);
            }

        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedSalaries($staff): void
    {
        $cursor = $this->rangeStart->copy();
        while ($cursor->lte($this->rangeEnd)) {
            $fp = FiscalPeriod::getPeriodForDate($cursor);
            foreach ($staff as $user) {
                $base = (float) ($user->salary ?? 8000);
                $bonus = ($cursor->month + $user->id) % 4 === 0 ? 800.0 : 0.0;
                $ded = 350.0 + ($user->id % 5) * 40;
                $net = round($base + $bonus - $ded, 2);

                Salary::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'year' => $cursor->year,
                        'month' => $cursor->month,
                    ],
                    [
                        'base_salary' => $base,
                        'bonuses' => $bonus,
                        'deductions' => $ded,
                        'overtime' => 0,
                        'net_salary' => $net,
                        'status' => $cursor->lt(Carbon::now()->startOfMonth()) ? 'paid' : 'pending',
                        'payment_date' => $cursor->copy()->endOfMonth(),
                        'notes' => 'راتب محاكاة الأعمال',
                        'processed_by' => $this->actor->id,
                        'fiscal_period_id' => $fp?->id,
                        'breakdown' => [
                            ['key' => 'أساسي', 'value' => $base, 'type' => 'income'],
                            ['key' => 'مكافأة', 'value' => $bonus, 'type' => 'income'],
                            ['key' => 'استقطاعات', 'value' => $ded, 'type' => 'deduction'],
                        ],
                    ]
                );
            }
            $cursor->addMonth();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedAttendanceSample($staff): void
    {
        $sample = $staff->take(12);
        $cursor = $this->rangeStart->copy();
        while ($cursor->lte($this->rangeEnd)) {
            if ($cursor->isFriday() || $cursor->isSaturday()) {
                $cursor->addDay();

                continue;
            }
            foreach ($sample as $ui => $user) {
                if (($cursor->day + $ui) % 7 === 0) {
                    continue; // يوم غياب محاكاة
                }
                $in = $cursor->copy()->setTime(8, 15 + ($ui % 3) * 5);
                $out = $in->copy()->addHours(8)->addMinutes(30);

                \App\Models\AttendanceLog::create([
                    'user_id' => $user->id,
                    'date' => $cursor->toDateString(),
                    'check_in_at' => $in,
                    'check_out_at' => $out,
                    'check_in_lat' => 30.0444,
                    'check_in_lng' => 31.2357,
                    'check_out_lat' => 30.0444,
                    'check_out_lng' => 31.2357,
                    'work_from' => 'office',
                    'notes' => 'حضور محاكاة الأعمال',
                ]);
            }
            $cursor->addDay();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedLeaves($staff): void
    {
        $type = LeaveType::where('name_ar', 'إجازة سنوية')->first()
            ?? LeaveType::active()->orderBy('id')->first();
        if (! $type) {
            return;
        }

        $pick = $staff->slice(0, 8)->values();
        foreach ($pick as $i => $user) {
            $start = $this->rangeStart->copy()->addDays(12 + $i * 17);
            Leave::create([
                'user_id' => $user->id,
                'leave_type_id' => $type->id,
                'start_date' => $start,
                'end_date' => $start->copy()->addDays(1),
                'total_days' => 2,
                'reason' => 'إجازة شخصية — محاكاة',
                'status' => 'approved',
                'approved_by' => $this->actor->id,
                'approved_at' => $start->copy()->subDays(3),
                'is_paid' => true,
            ]);
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedCalendar($clients, $staff): void
    {
        $topics = [
            'اجتماع مراجعة مع '.$clients->first()->name,
            'موعد تسليم مستندات ضريبية',
            'مكالمة متابعة تحصيل',
            'ورشة داخلية — جودة الملفات',
            'اجتماع إدارة أسبوعي',
        ];

        $cursor = $this->rangeStart->copy();
        $e = 0;
        while ($cursor->lte($this->rangeEnd) && $e < 48) {
            $t = $topics[$e % count($topics)];
            CalendarEvent::create([
                'title' => '[محاكاة] '.$t,
                'description' => 'حدث تقويم مرتبط بسير عمل المكتب.',
                'type' => 'meeting',
                'start_date' => $cursor->copy()->setTime(10, 0),
                'end_date' => $cursor->copy()->setTime(11, 30),
                'color' => '#7367F0',
                'all_day' => false,
                'location' => 'مقر '.self::companyName(),
                'user_id' => $staff[$e % $staff->count()]->id,
                'is_public' => false,
            ]);
            $cursor->addDays(4);
            $e++;
        }
    }

    private function seedKpiEvolution(): void
    {
        $dept = Department::where('code', 'ACC')->first();

        $kpi = KPI::updateOrCreate(
            ['name' => 'إيرادات أتعاب (محاكاة الأعمال)'],
            [
                'description' => 'مجموع فواتير SIM شهرياً — مؤشر يدوي للعرض والتقارير.',
                'department_id' => $dept?->id,
                'calculation_type' => 'manual',
                'calculation_rule' => ['source' => 'dar_elkhebra_simulation'],
                'target_value' => 90000,
                'unit' => 'EGP',
                'is_active' => true,
                'created_by' => $this->actor->id,
            ]
        );

        for ($m = 0; $m < self::MONTHS; $m++) {
            $start = $this->rangeStart->copy()->addMonths($m)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            $period = KPIPeriod::firstOrCreate(
                [
                    'kpi_id' => $kpi->id,
                    'name' => $start->format('Y-m').' — '.$start->translatedFormat('F Y'),
                ],
                [
                    'period_type' => 'month',
                    'start_date' => $start,
                    'end_date' => $end,
                    'target_value' => 70000 + $m * 8000,
                    'order' => $m,
                ]
            );

            $actual = (float) Invoice::query()
                ->where('invoice_number', 'like', 'SIM-INV-%')
                ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
                ->sum('total');

            KPIMeasurement::updateOrCreate(
                [
                    'kpi_id' => $kpi->id,
                    'kpi_period_id' => $period->id,
                ],
                [
                    'measured_value' => $actual,
                    'measured_at' => $end->copy()->setTime(18, 0),
                    'calculation_method' => 'simulation_seed',
                    'created_by' => $this->actor->id,
                ]
            );
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     */
    private function seedNotifications($staff): void
    {
        $targets = $staff->take(6);
        foreach ($targets as $i => $user) {
            $user->notifyNow(new SystemNotification(
                'activity',
                'متابعة عميل',
                'تذكير: مراجعة مستندات العميل خلال ٤٨ ساعة — محاكاة الأعمال.',
                '/clients',
                'العملاء',
                ['simulation' => true, 'idx' => $i],
                'normal',
                'tabler-bell'
            ));
        }
    }

    private function postBalancedMonthJournals(): void
    {
        $svc = app(JournalEntryService::class);
        $uid = $this->actor->id;

        for ($m = 0; $m < self::MONTHS; $m++) {
            $start = $this->rangeStart->copy()->addMonths($m)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $fp = FiscalPeriod::getPeriodForDate($start);
            if (! $fp) {
                continue;
            }

            $rev = (float) Invoice::query()
                ->where('invoice_number', 'like', 'SIM-INV-%')
                ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
                ->sum('total');

            $cashIn = (float) Payment::query()
                ->where('status', 'completed')
                ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
                ->whereHas('invoice', function ($q) {
                    $q->where('invoice_number', 'like', 'SIM-INV-%');
                })
                ->sum('amount');

            $expPaid = (float) Expense::query()
                ->where('expense_number', 'like', 'SIM-EXP-%')
                ->where('status', 'paid')
                ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()])
                ->sum('amount');

            if ($rev < 0.01 && $cashIn < 0.01 && $expPaid < 0.01) {
                continue;
            }

            $suffix = $start->format('Ym');

            // قيد 1: إثبات الإيراد والذمم
            if ($rev >= 0.01 && ! JournalEntry::where('entry_number', 'SIM-JE-'.$suffix.'-R1')->exists()) {
                $e1 = $svc->createEntry([
                    'entry_number' => 'SIM-JE-'.$suffix.'-R1',
                    'entry_date' => $end->toDateString(),
                    'description' => 'إثبات إيرادات أتعاب — '.$start->translatedFormat('F Y'),
                    'narration' => 'محاكاة: فواتير SIM للشهر',
                    'status' => 'draft',
                    'created_by' => $uid,
                    'fiscal_period_id' => $fp->id,
                    'entry_type' => 'general',
                ], [
                    [
                        'account_id' => $this->accounts['ar']->id,
                        'description' => 'ذمم عملاء — إيراد مستحق',
                        'debit_amount' => $rev,
                        'credit_amount' => 0,
                        'line_order' => 1,
                    ],
                    [
                        'account_id' => $this->accounts['revenue']->id,
                        'description' => 'إيرادات أتعاب مهنية',
                        'debit_amount' => 0,
                        'credit_amount' => $rev,
                        'line_order' => 2,
                    ],
                ]);
                $svc->postEntry($e1, $uid);
            }

            // قيد 2: تحصيلات نقدية
            if ($cashIn >= 0.01 && ! JournalEntry::where('entry_number', 'SIM-JE-'.$suffix.'-C1')->exists()) {
                $e2 = $svc->createEntry([
                    'entry_number' => 'SIM-JE-'.$suffix.'-C1',
                    'entry_date' => $end->toDateString(),
                    'description' => 'تحصيلات عملاء — '.$start->translatedFormat('F Y'),
                    'narration' => 'محاكاة: دفعات SIM',
                    'status' => 'draft',
                    'created_by' => $uid,
                    'fiscal_period_id' => $fp->id,
                    'entry_type' => 'general',
                ], [
                    [
                        'account_id' => $this->accounts['cash']->id,
                        'description' => 'إيداع بنكي / تحصيل',
                        'debit_amount' => $cashIn,
                        'credit_amount' => 0,
                        'line_order' => 1,
                    ],
                    [
                        'account_id' => $this->accounts['ar']->id,
                        'description' => 'تخفيض ذمم العملاء',
                        'debit_amount' => 0,
                        'credit_amount' => $cashIn,
                        'line_order' => 2,
                    ],
                ]);
                $svc->postEntry($e2, $uid);
            }

            // قيد 3: مصروفات نقدية
            if ($expPaid >= 0.01 && ! JournalEntry::where('entry_number', 'SIM-JE-'.$suffix.'-E1')->exists()) {
                $e3 = $svc->createEntry([
                    'entry_number' => 'SIM-JE-'.$suffix.'-E1',
                    'entry_date' => $end->toDateString(),
                    'description' => 'مصروفات تشغيل — '.$start->translatedFormat('F Y'),
                    'narration' => 'محاكاة: مصروفات SIM',
                    'status' => 'draft',
                    'created_by' => $uid,
                    'fiscal_period_id' => $fp->id,
                    'entry_type' => 'general',
                ], [
                    [
                        'account_id' => $this->accounts['opex']->id,
                        'description' => 'مصروفات إدارية وتشغيلية',
                        'debit_amount' => $expPaid,
                        'credit_amount' => 0,
                        'line_order' => 1,
                    ],
                    [
                        'account_id' => $this->accounts['cash']->id,
                        'description' => 'سداد من البنك',
                        'debit_amount' => 0,
                        'credit_amount' => $expPaid,
                        'line_order' => 2,
                    ],
                ]);
                $svc->postEntry($e3, $uid);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $staff
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @param  \Illuminate\Support\Collection<int, Project>  $projects
     */
    private function printReport($staff, $clients, $projects): void
    {
        $invC = Invoice::where('invoice_number', 'like', 'SIM-INV-%')->count();
        $payC = Payment::whereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', 'SIM-INV-%'))->count();
        $expC = Expense::where('expense_number', 'like', 'SIM-EXP-%')->count();
        $jeC = JournalEntry::where('entry_number', 'like', 'SIM-JE-%')->count();
        $salC = Salary::where('notes', 'like', '%محاكاة الأعمال%')->count();
        $taskC = Task::where('name', 'like', '%SIM-PRJ-%')->count();
        $calC = CalendarEvent::where('title', 'like', '[محاكاة]%')->count();

        $this->command->newLine();
        $this->command->info('── تقرير المحاكاة ──');
        $this->command->table(
            ['البند', 'القيمة'],
            [
                ['الشركة', self::companyName()],
                ['نطاق الزمن', $this->rangeStart->toDateString().' → '.$this->rangeEnd->toDateString()],
                ['الأشهر', (string) self::MONTHS],
                ['موظفو SIM', (string) $staff->count()],
                ['عملاء SIM', (string) $clients->count()],
                ['مشاريع SIM', (string) $projects->count()],
                ['فواتير SIM-INV', (string) $invC],
                ['دفعات SIM', (string) $payC],
                ['مصروفات SIM-EXP', (string) $expC],
                ['قيود SIM-JE', (string) $jeC],
                ['سجلات رواتب محاكاة', (string) $salC],
                ['مهام مرتبطة بمشاريع SIM', (string) $taskC],
                ['أحداث تقويم محاكاة', (string) $calC],
            ]
        );

        $totalInv = (float) Invoice::where('invoice_number', 'like', 'SIM-INV-%')->sum('total');
        $totalPay = (float) Payment::where('status', 'completed')
            ->whereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', 'SIM-INV-%'))
            ->sum('amount');
        $totalExp = (float) Expense::where('expense_number', 'like', 'SIM-EXP-%')->where('status', 'paid')->sum('amount');

        $this->command->info(sprintf('إجمالي فواتير SIM: %s ج.م | تحصيلات مكتملة: %s ج.م | مصروفات مدفوعة: %s ج.م',
            number_format($totalInv, 2),
            number_format($totalPay, 2),
            number_format($totalExp, 2)
        ));

        $this->command->info('التحقق: كل قيد SIM-JE يُنشأ متوازناً عبر JournalEntryService::postEntry.');
    }
}
