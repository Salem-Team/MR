<?php

namespace App\Services\HR;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;

class InternationalizationService
{
    // Supported languages
    const SUPPORTED_LANGUAGES = [
        'en' => 'English',
        'ar' => 'العربية',
    ];

    // RTL languages
    const RTL_LANGUAGES = ['ar'];

    /**
     * Set application language
     */
    public function setLanguage(string $language): bool
    {
        if (! $this->isLanguageSupported($language)) {
            return false;
        }

        App::setLocale($language);
        Session::put('locale', $language);

        return true;
    }

    /**
     * Get current language
     */
    public function getCurrentLanguage(): string
    {
        return Session::get('locale', config('app.locale', 'en'));
    }

    /**
     * Check if language is supported
     */
    public function isLanguageSupported(string $language): bool
    {
        return array_key_exists($language, self::SUPPORTED_LANGUAGES);
    }

    /**
     * Check if current language is RTL
     */
    public function isRTL(?string $language = null): bool
    {
        $language = $language ?? $this->getCurrentLanguage();

        return in_array($language, self::RTL_LANGUAGES);
    }

    /**
     * Get supported languages
     */
    public function getSupportedLanguages(): array
    {
        return self::SUPPORTED_LANGUAGES;
    }

    /**
     * Get localized field value
     */
    public function getLocalizedField($model, string $field, ?string $language = null): ?string
    {
        $language = $language ?? $this->getCurrentLanguage();

        // If current language is English or no localized field exists, return default
        if ($language === 'en' || ! isset($model->{$field.'_'.$language})) {
            return $model->{$field} ?? null;
        }

        // Return localized field if it exists and is not empty
        $localizedValue = $model->{$field.'_'.$language};

        return ! empty($localizedValue) ? $localizedValue : ($model->{$field} ?? null);
    }

    /**
     * Set localized field value
     */
    public function setLocalizedField($model, string $field, string $value, ?string $language = null): void
    {
        $language = $language ?? $this->getCurrentLanguage();

        if ($language === 'en') {
            $model->{$field} = $value;
        } else {
            $model->{$field.'_'.$language} = $value;
        }
    }

    /**
     * Get HR translations
     */
    public function getHRTranslations(?string $language = null): array
    {
        $language = $language ?? $this->getCurrentLanguage();

        return [
            'common' => $this->getCommonTranslations($language),
            'employee' => $this->getEmployeeTranslations($language),
            'attendance' => $this->getAttendanceTranslations($language),
            'leave' => $this->getLeaveTranslations($language),
            'appreciation' => $this->getAppreciationTranslations($language),
            'permission' => $this->getPermissionTranslations($language),
            'salary' => $this->getSalaryTranslations($language),
            'dashboard' => $this->getDashboardTranslations($language),
        ];
    }

    /**
     * Get common translations
     */
    protected function getCommonTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'save' => 'Save',
                'cancel' => 'Cancel',
                'delete' => 'Delete',
                'edit' => 'Edit',
                'view' => 'View',
                'create' => 'Create',
                'update' => 'Update',
                'search' => 'Search',
                'filter' => 'Filter',
                'export' => 'Export',
                'import' => 'Import',
                'approve' => 'Approve',
                'reject' => 'Reject',
                'pending' => 'Pending',
                'approved' => 'Approved',
                'rejected' => 'Rejected',
                'active' => 'Active',
                'inactive' => 'Inactive',
                'yes' => 'Yes',
                'no' => 'No',
                'loading' => 'Loading...',
                'no_data' => 'No data available',
                'success' => 'Success',
                'error' => 'Error',
                'warning' => 'Warning',
                'info' => 'Information',
            ],
            'ar' => [
                'save' => 'حفظ',
                'cancel' => 'إلغاء',
                'delete' => 'حذف',
                'edit' => 'تعديل',
                'view' => 'عرض',
                'create' => 'إنشاء',
                'update' => 'تحديث',
                'search' => 'بحث',
                'filter' => 'تصفية',
                'export' => 'تصدير',
                'import' => 'استيراد',
                'approve' => 'موافقة',
                'reject' => 'رفض',
                'pending' => 'قيد الانتظار',
                'approved' => 'موافق عليه',
                'rejected' => 'مرفوض',
                'active' => 'نشط',
                'inactive' => 'غير نشط',
                'yes' => 'نعم',
                'no' => 'لا',
                'loading' => 'جاري التحميل...',
                'no_data' => 'لا توجد بيانات متاحة',
                'success' => 'نجح',
                'error' => 'خطأ',
                'warning' => 'تحذير',
                'info' => 'معلومات',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get employee translations
     */
    protected function getEmployeeTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'employee' => 'Employee',
                'employees' => 'Employees',
                'employee_code' => 'Employee Code',
                'name' => 'Name',
                'email' => 'Email',
                'phone' => 'Phone',
                'department' => 'Department',
                'designation' => 'Designation',
                'joining_date' => 'Joining Date',
                'status' => 'Status',
                'salary' => 'Salary',
                'address' => 'Address',
                'emergency_contact' => 'Emergency Contact',
                'profile' => 'Profile',
                'terminate' => 'Terminate',
                'reactivate' => 'Reactivate',
            ],
            'ar' => [
                'employee' => 'موظف',
                'employees' => 'الموظفون',
                'employee_code' => 'رقم الموظف',
                'name' => 'الاسم',
                'email' => 'البريد الإلكتروني',
                'phone' => 'الهاتف',
                'department' => 'القسم',
                'designation' => 'المنصب',
                'joining_date' => 'تاريخ الالتحاق',
                'status' => 'الحالة',
                'salary' => 'الراتب',
                'address' => 'العنوان',
                'emergency_contact' => 'جهة الاتصال الطارئة',
                'profile' => 'الملف الشخصي',
                'terminate' => 'إنهاء الخدمة',
                'reactivate' => 'إعادة التفعيل',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get attendance translations
     */
    protected function getAttendanceTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'attendance' => 'Attendance',
                'check_in' => 'Check In',
                'check_out' => 'Check Out',
                'present' => 'Present',
                'absent' => 'Absent',
                'late' => 'Late',
                'early_leave' => 'Early Leave',
                'overtime' => 'Overtime',
                'total_hours' => 'Total Hours',
                'calendar' => 'Calendar',
                'statistics' => 'Statistics',
                'correction_request' => 'Correction Request',
            ],
            'ar' => [
                'attendance' => 'الحضور',
                'check_in' => 'تسجيل الحضور',
                'check_out' => 'تسجيل الانصراف',
                'present' => 'حاضر',
                'absent' => 'غائب',
                'late' => 'متأخر',
                'early_leave' => 'انصراف مبكر',
                'overtime' => 'ساعات إضافية',
                'total_hours' => 'إجمالي الساعات',
                'calendar' => 'التقويم',
                'statistics' => 'الإحصائيات',
                'correction_request' => 'طلب تصحيح',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get leave translations
     */
    protected function getLeaveTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'leave' => 'Leave',
                'leaves' => 'Leaves',
                'leave_request' => 'Leave Request',
                'leave_type' => 'Leave Type',
                'start_date' => 'Start Date',
                'end_date' => 'End Date',
                'total_days' => 'Total Days',
                'reason' => 'Reason',
                'balance' => 'Balance',
                'remaining' => 'Remaining',
                'used' => 'Used',
                'carry_forward' => 'Carry Forward',
            ],
            'ar' => [
                'leave' => 'إجازة',
                'leaves' => 'الإجازات',
                'leave_request' => 'طلب إجازة',
                'leave_type' => 'نوع الإجازة',
                'start_date' => 'تاريخ البداية',
                'end_date' => 'تاريخ النهاية',
                'total_days' => 'إجمالي الأيام',
                'reason' => 'السبب',
                'balance' => 'الرصيد',
                'remaining' => 'المتبقي',
                'used' => 'المستخدم',
                'carry_forward' => 'ترحيل',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get appreciation translations
     */
    protected function getAppreciationTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'appreciation' => 'Appreciation',
                'appreciations' => 'Appreciations',
                'award' => 'Award',
                'award_type' => 'Award Type',
                'certificate' => 'Certificate',
                'achievement' => 'Achievement',
                'performance' => 'Performance',
                'score' => 'Score',
                'grade' => 'Grade',
                'board' => 'Board',
            ],
            'ar' => [
                'appreciation' => 'تقدير',
                'appreciations' => 'التقديرات',
                'award' => 'جائزة',
                'award_type' => 'نوع الجائزة',
                'certificate' => 'شهادة',
                'achievement' => 'إنجاز',
                'performance' => 'الأداء',
                'score' => 'النتيجة',
                'grade' => 'الدرجة',
                'board' => 'لوحة',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get permission translations
     */
    protected function getPermissionTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'permission' => 'Permission',
                'permissions' => 'Permissions',
                'permission_request' => 'Permission Request',
                'early_leave' => 'Early Leave',
                'late_arrival' => 'Late Arrival',
                'work_from_home' => 'Work From Home',
                'meeting_permission' => 'Meeting Permission',
                'training' => 'Training',
                'personal' => 'Personal',
                'medical' => 'Medical',
                'other' => 'Other',
            ],
            'ar' => [
                'permission' => 'إذن',
                'permissions' => 'الأذونات',
                'permission_request' => 'طلب إذن',
                'early_leave' => 'إذن انصراف مبكر',
                'late_arrival' => 'إذن تأخير',
                'work_from_home' => 'العمل من المنزل',
                'meeting_permission' => 'إذن اجتماع',
                'training' => 'تدريب',
                'personal' => 'شخصي',
                'medical' => 'طبي',
                'other' => 'أخرى',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get salary translations
     */
    protected function getSalaryTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'salary' => 'Salary',
                'salaries' => 'Salaries',
                'base_salary' => 'Base Salary',
                'bonuses' => 'Bonuses',
                'deductions' => 'Deductions',
                'net_salary' => 'Net Salary',
                'gross_salary' => 'Gross Salary',
                'payment_date' => 'Payment Date',
                'paid' => 'Paid',
                'calculate' => 'Calculate',
            ],
            'ar' => [
                'salary' => 'راتب',
                'salaries' => 'الرواتب',
                'base_salary' => 'الراتب الأساسي',
                'bonuses' => 'المكافآت',
                'deductions' => 'الخصومات',
                'net_salary' => 'صافي الراتب',
                'gross_salary' => 'إجمالي الراتب',
                'payment_date' => 'تاريخ الدفع',
                'paid' => 'مدفوع',
                'calculate' => 'احسب',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Get dashboard translations
     */
    protected function getDashboardTranslations(string $language): array
    {
        $translations = [
            'en' => [
                'dashboard' => 'Dashboard',
                'overview' => 'Overview',
                'summary' => 'Summary',
                'recent' => 'Recent',
                'pending_requests' => 'Pending Requests',
                'top_performers' => 'Top Performers',
                'attendance_rate' => 'Attendance Rate',
                'total_employees' => 'Total Employees',
                'this_month' => 'This Month',
                'today' => 'Today',
            ],
            'ar' => [
                'dashboard' => 'لوحة التحكم',
                'overview' => 'نظرة عامة',
                'summary' => 'ملخص',
                'recent' => 'الأحدث',
                'pending_requests' => 'الطلبات المعلقة',
                'top_performers' => 'أفضل الموظفين',
                'attendance_rate' => 'معدل الحضور',
                'total_employees' => 'إجمالي الموظفين',
                'this_month' => 'هذا الشهر',
                'today' => 'اليوم',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    /**
     * Format date according to language
     */
    public function formatDate($date, ?string $language = null): string
    {
        $language = $language ?? $this->getCurrentLanguage();

        if (! $date) {
            return '';
        }

        $carbonDate = \Carbon\Carbon::parse($date);

        if ($language === 'ar') {
            // Arabic date format
            return $carbonDate->format('d/m/Y');
        }

        // English date format
        return $carbonDate->format('M d, Y');
    }

    /**
     * Format number according to language
     */
    public function formatNumber($number, ?string $language = null): string
    {
        $language = $language ?? $this->getCurrentLanguage();

        if (! is_numeric($number)) {
            return (string) $number;
        }

        if ($language === 'ar') {
            // Arabic number formatting
            return number_format($number, 2, '٫', '٬');
        }

        // English number formatting
        return number_format($number, 2);
    }

    /**
     * Get direction for CSS
     */
    public function getDirection(?string $language = null): string
    {
        return $this->isRTL($language) ? 'rtl' : 'ltr';
    }

    /**
     * Get text alignment for CSS
     */
    public function getTextAlign(?string $language = null): string
    {
        return $this->isRTL($language) ? 'right' : 'left';
    }
}
