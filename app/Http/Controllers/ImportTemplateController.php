<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ImportTemplateController extends Controller
{
    /**
     * Download clients import template as Excel file
     */
    public function clientsTemplate(): Response
    {
        $this->authorize('clients.view');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('نموذج استيراد العملاء');

        // Headers
        $headers = [
            'name' => 'الاسم *',
            'email' => 'البريد الإلكتروني *',
            'phone' => 'الهاتف *',
            'company_name' => 'اسم الشركة',
            'address' => 'العنوان',
            'city' => 'المدينة',
            'country' => 'الدولة',
            'tax_number' => 'الرقم الضريبي',
            'commercial_registration' => 'السجل التجاري',
            'industry' => 'مجال الصناعة',
            'notes' => 'ملاحظات',
            'status' => 'الحالة (active/inactive)',
        ];

        // Sample data (عملاء مكاتب محاسبة)
        $sampleData = [
            [
                'شركة الصناعات الغذائية المتحدة',
                'info@united-food.com',
                '01234567890',
                'الصناعات الغذائية المتحدة',
                'مدينة العبور - المنطقة الصناعية، القاهرة',
                'القاهرة',
                'مصر',
                '123456789',
                'CR-123456',
                'صناعة غذائية',
                'مراجعة سنوية + إقرار ضريبي',
                'active',
            ],
            [
                'مؤسسة البناء والتشييد الحديث',
                'contact@modern-construction.com',
                '01123456789',
                'البناء والتشييد الحديث',
                'كورنيش البحر 45، الإسكندرية',
                'الإسكندرية',
                'مصر',
                '987654321',
                'CR-654321',
                'بناء وتشييد',
                'إعداد قوائم مالية',
                'active',
            ],
        ];

        $this->buildSheet($sheet, $headers, $sampleData);

        // Add instructions sheet
        $this->addInstructionsSheet($spreadsheet, 'تعليمات استيراد العملاء', [
            ['الحقل', 'الوصف', 'مطلوب/اختياري', 'ملاحظات'],
            ['الاسم', 'اسم العميل أو الشركة', 'مطلوب', 'الحد الأقصى 255 حرف'],
            ['البريد الإلكتروني', 'بريد العميل الإلكتروني', 'مطلوب', 'يجب أن يكون فريداً'],
            ['الهاتف', 'رقم هاتف العميل', 'مطلوب', 'يجب أن يكون فريداً'],
            ['اسم الشركة', 'اسم الشركة إن وجد', 'اختياري', ''],
            ['العنوان', 'عنوان العميل', 'اختياري', ''],
            ['المدينة', 'المدينة', 'اختياري', ''],
            ['الدولة', 'الدولة', 'اختياري', 'الافتراضي: مصر'],
            ['الرقم الضريبي', 'الرقم الضريبي للشركة', 'اختياري', ''],
            ['السجل التجاري', 'رقم السجل التجاري', 'اختياري', ''],
            ['مجال الصناعة', 'مجال عمل الشركة', 'اختياري', ''],
            ['ملاحظات', 'أي ملاحظات إضافية', 'اختياري', ''],
            ['الحالة', 'حالة العميل', 'اختياري', 'active أو inactive (الافتراضي: active)'],
        ]);

        return $this->downloadExcel($spreadsheet, 'clients_import_template.xlsx');
    }

    /**
     * Download employees import template as Excel file
     */
    public function employeesTemplate(): Response
    {
        $this->authorize('hr.employees.view');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('نموذج استيراد الموظفين');

        // Headers
        $headers = [
            'first_name' => 'الاسم الأول *',
            'last_name' => 'اسم العائلة *',
            'email' => 'البريد الإلكتروني *',
            'phone' => 'الهاتف',
            'employee_code' => 'كود الموظف',
            'department' => 'القسم',
            'designation' => 'المسمى الوظيفي',
            'joining_date' => 'تاريخ التعيين (Y-m-d)',
            'gender' => 'النوع (male/female)',
            'date_of_birth' => 'تاريخ الميلاد (Y-m-d)',
            'address' => 'العنوان',
            'national_id' => 'الرقم القومي',
            'basic_salary' => 'الراتب الأساسي',
            'password' => 'كلمة المرور',
            'status' => 'الحالة (active/inactive/on_leave/terminated)',
        ];

        // Sample data (موظفو مكتب محاسبة)
        $sampleData = [
            [
                'أحمد',
                'محمد',
                'ahmed@mohaseba-office.com',
                '01234567890',
                'EMP001',
                'قسم المحاسبة',
                'محاسب أول',
                '2024-01-15',
                'male',
                '1990-05-20',
                'القاهرة، مصر',
                '12345678901234',
                '5000',
                'password123',
                'active',
            ],
            [
                'سارة',
                'أحمد',
                'sara@mohaseba-office.com',
                '01123456789',
                'EMP002',
                'قسم المراجعة',
                'مراجع قانوني',
                '2024-02-01',
                'female',
                '1992-08-15',
                'الجيزة، مصر',
                '98765432109876',
                '4500',
                'password123',
                'active',
            ],
        ];

        $this->buildSheet($sheet, $headers, $sampleData);

        // Add instructions sheet
        $this->addInstructionsSheet($spreadsheet, 'تعليمات استيراد الموظفين', [
            ['الحقل', 'الوصف', 'مطلوب/اختياري', 'ملاحظات'],
            ['الاسم الأول', 'الاسم الأول للموظف', 'مطلوب', ''],
            ['اسم العائلة', 'اسم العائلة للموظف', 'مطلوب', ''],
            ['البريد الإلكتروني', 'بريد الموظف الإلكتروني', 'مطلوب', 'يجب أن يكون فريداً'],
            ['الهاتف', 'رقم هاتف الموظف', 'اختياري', ''],
            ['كود الموظف', 'كود تعريفي للموظف', 'اختياري', 'سيتم توليده تلقائياً إذا لم يُذكر'],
            ['القسم', 'اسم القسم', 'اختياري', 'سيتم إنشاء قسم جديد إذا لم يكن موجوداً'],
            ['المسمى الوظيفي', 'المسمى الوظيفي', 'اختياري', 'سيتم إنشاء مسمى جديد إذا لم يكن موجوداً'],
            ['تاريخ التعيين', 'تاريخ بدء العمل', 'اختياري', 'صيغة: YYYY-MM-DD'],
            ['النوع', 'جنس الموظف', 'اختياري', 'male أو female (الافتراضي: male)'],
            ['تاريخ الميلاد', 'تاريخ ميلاد الموظف', 'اختياري', 'صيغة: YYYY-MM-DD'],
            ['العنوان', 'عنوان الموظف', 'اختياري', ''],
            ['الرقم القومي', 'الرقم القومي للموظف', 'اختياري', ''],
            ['الراتب الأساسي', 'الراتب الأساسي للموظف', 'اختياري', 'رقم عشري'],
            ['كلمة المرور', 'كلمة المرور الافتراضية', 'اختياري', 'الافتراضي: password123'],
            ['الحالة', 'حالة الموظف', 'اختياري', 'active/inactive/on_leave/terminated (الافتراضي: active)'],
        ]);

        return $this->downloadExcel($spreadsheet, 'employees_import_template.xlsx');
    }

    /**
     * Build sheet with headers and sample data
     */
    private function buildSheet($sheet, array $headers, array $sampleData): void
    {
        $col = 1;
        foreach ($headers as $key => $label) {
            $cell = $sheet->getCellByColumnAndRow($col, 1);
            $cell->setValue($label);
            $cell->getStyle()->getFont()->setBold(true);
            $cell->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4472C4');
            $cell->getStyle()->getFont()->getColor()->setRGB('FFFFFF');
            $cell->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $cell->getStyle()->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $col++;
        }

        // Add sample data
        $row = 2;
        foreach ($sampleData as $dataRow) {
            $col = 1;
            foreach ($dataRow as $value) {
                $cell = $sheet->getCellByColumnAndRow($col, $row);
                $cell->setValue($value);
                $cell->getStyle()->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $col++;
            }
            $row++;
        }

        // Auto-size columns
        foreach (range(1, count($headers)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
    }

    /**
     * Add instructions sheet
     */
    private function addInstructionsSheet(Spreadsheet $spreadsheet, string $title, array $instructions): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);
        $sheet->setRightToLeft(true);

        $row = 1;
        foreach ($instructions as $instructionRow) {
            $col = 1;
            foreach ($instructionRow as $value) {
                $cell = $sheet->getCellByColumnAndRow($col, $row);
                $cell->setValue($value);

                if ($row === 1) {
                    $cell->getStyle()->getFont()->setBold(true);
                    $cell->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('70AD47');
                    $cell->getStyle()->getFont()->getColor()->setRGB('FFFFFF');
                }

                $cell->getStyle()->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $col++;
            }
            $row++;
        }

        // Auto-size columns
        foreach (range(1, 4) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
    }

    /**
     * Download Excel file
     */
    private function downloadExcel(Spreadsheet $spreadsheet, string $filename): Response
    {
        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
