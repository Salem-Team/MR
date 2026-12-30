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
        $this->authorize('viewAny', \App\Models\Client::class);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('نموذج استيراد العملاء');

        // العناوين التي يقرأها ClientsImport
        $headers = [
            'name' => 'اسم العميل',
            'phone' => 'رقم التليفون',
            'unit_type' => 'نوع الوحدة',
            'unit_location' => 'مكان الوحدة',
            'unit_finishing' => 'حالة الوحدة',
            'unit_area' => 'مساحة الوحدة',
            'source' => 'المصدر',
            'notes' => 'الملاحظات',
            'email' => 'البريد الإلكتروني',
            'company' => 'اسم الشركة',
            'address' => 'العنوان',
            'tax_number' => 'الرقم الضريبي',
            'status' => 'الحالة (active/inactive)',
            'whatsapp' => 'whatsapp',
            'facebook' => 'facebook',
            'instagram' => 'instagram',
        ];

        // بيانات وهمية للتوضيح
        $sampleData = [
            ['عميل تجريبي', '01000000000', 'شقة', 'مدينة نصر', 'نصف تشطيب', '120 صافي', 'واتساب', 'يطلب معاينة'],
        ];

        $this->buildSheet($sheet, $headers, $sampleData);
        // Text format keeps the leading zero of phone numbers.
        $sheet->getStyle('B2:B501')->getNumberFormat()->setFormatCode('@');

        // Add instructions sheet
        $this->addInstructionsSheet($spreadsheet, 'تعليمات استيراد العملاء', [
            ['الحقل', 'الوصف', 'مطلوب/اختياري', 'ملاحظات'],
            ['اسم العميل', 'اسم العميل أو الشركة', 'مطلوب', 'الحد الأقصى 255 حرف'],
            ['رقم التليفون', 'رقم هاتف العميل', 'اختياري', 'الرقم المكرر لا ينشئ عميلاً جديداً: تُملأ الحقول الفارغة فقط'],
            ['نوع الوحدة', 'شقة، فيلا، دوبلكس، شاليه...', 'اختياري', ''],
            ['مكان الوحدة', 'مكان الوحدة', 'اختياري', ''],
            ['حالة الوحدة', 'طوب أحمر، محارة، نصف تشطيب...', 'اختياري', ''],
            ['مساحة الوحدة', 'نص حر', 'اختياري', ''],
            ['المصدر', 'مصدر العميل', 'اختياري', 'القيمة الجديدة تُضاف إلى مصادر العملاء'],
            ['الملاحظات', 'ملاحظة العميل', 'اختياري', ''],
            ['البريد الإلكتروني', 'بريد العميل الإلكتروني', 'اختياري', 'يجب أن يكون فريداً إن وُجد'],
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

        $this->buildSheet($sheet, \App\Imports\EmployeesImport::COLUMNS, []);
        // Text format keeps the leading zero of phone numbers.
        $sheet->getStyle('D2:D501')->getNumberFormat()->setFormatCode('@');

        // Add instructions sheet
        $this->addInstructionsSheet($spreadsheet, 'تعليمات استيراد الموظفين', [
            ['الحقل', 'الوصف', 'مطلوب/اختياري', 'ملاحظات'],
            ['الاسم الأول', 'الاسم الأول للموظف', 'مطلوب', ''],
            ['اسم العائلة', 'اسم العائلة للموظف', 'مطلوب', ''],
            ['البريد الإلكتروني', 'بريد الموظف الإلكتروني', 'مطلوب', 'يجب أن يكون فريداً'],
            ['الهاتف', 'رقم هاتف الموظف', 'مطلوب', ''],
            ['كود الموظف', 'كود تعريفي للموظف', 'تلقائي', 'يتولد تلقائياً، والقيمة المكتوبة في الملف لا تُحفظ'],
            ['القسم', 'اسم القسم', 'اختياري', 'سيتم إنشاء قسم جديد إذا لم يكن موجوداً'],
            ['المسمى الوظيفي', 'المسمى الوظيفي', 'اختياري', 'سيتم إنشاء مسمى جديد إذا لم يكن موجوداً'],
            ['تاريخ التعيين', 'تاريخ بدء العمل', 'اختياري', 'صيغة: YYYY-MM-DD'],
            ['النوع', 'جنس الموظف', 'مطلوب', 'male أو female'],
            ['تاريخ الميلاد', 'تاريخ ميلاد الموظف', 'مطلوب', 'صيغة: YYYY-MM-DD'],
            ['العنوان', 'عنوان الموظف', 'اختياري', ''],
            ['الراتب الأساسي', 'الراتب الأساسي للموظف', 'اختياري', 'رقم عشري'],
            ['كلمة المرور', 'كلمة المرور', 'اختياري', '8 أحرف على الأقل، وإن تُركت فارغة تُولَّد تلقائياً'],
            ['الحالة', 'حالة الموظف', 'اختياري', 'active/inactive/on_leave/terminated (الافتراضي: active)'],
            ['الحالة الاجتماعية', 'الحالة الاجتماعية للموظف', 'مطلوب', 'single/married/divorced/widowed'],
            ['سنوات الخبرة', 'عدد سنوات الخبرة', 'مطلوب', 'رقم صحيح من 0 إلى 60'],
        ]);

        return $this->downloadExcel($spreadsheet, 'employees_import_template.xlsx');
    }

    public function accountsTemplate(): Response
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('نموذج دليل الحسابات');
        $this->buildSheet($sheet, \App\Imports\ChartOfAccountsImport::COLUMNS, []);
        $analyses = $spreadsheet->createSheet();
        $analyses->setRightToLeft(true);
        $analyses->setTitle('التحليلات');
        $this->buildSheet($analyses, \App\Imports\ChartOfAccountsImport::ANALYSIS_COLUMNS, []);

        $this->addInstructionsSheet($spreadsheet, 'تعليمات دليل الحسابات', [
            ['الحقل', 'الوصف', 'مطلوب/اختياري', 'ملاحظات'],
            ['رقم الحساب', 'رقم لا يتكرر', 'اختياري', 'فارغ = يتحدد تلقائياً من الحساب العام. رقم موجود = تعديل الحساب نفسه، والخانة الفارغة لا تغيّر قيمته'],
            ['اسم الحساب', 'اسم الحساب', 'مطلوب', ''],
            ['رقم الحساب العام', 'الحساب الذي يتبعه', 'اختياري', 'مسجل في النظام أو في صف سابق من الملف'],
            ['النوع', 'الأصول، الخصوم، حقوق الملكية، الإيرادات، المصروفات', 'مطلوب للحساب الرئيسي', 'الفرعي يأخذ نوع حسابه العام'],
            ['الرصيد الافتتاحي', 'رقم موجب', 'اختياري', ''],
            ['الفرع', 'اسم الفرع كما في النظام', 'اختياري', 'فارغ = كل الفروع'],
            ['مركز التكلفة', 'اختياري، إلزامي، غير مقبول', 'اختياري', ''],
            ['الحالة', 'نشط، غير نشط', 'اختياري', 'فارغ = نشط'],
            ['نوع التحليل', 'عام، خاص', 'اختياري', ''],
            ['نوع النشاط', 'تشغيلي، استثماري، تمويلي، أخرى', 'اختياري', 'مع «أخرى» اكتب اسم النشاط الآخر'],
            ['يظهر في', 'الميزانية العمومية، قائمة الدخل، قائمة التدفقات النقدية، قائمة حقوق الملكية', 'اختياري', 'فارغ = حسب النوع'],
            ['يقبل التكاليف', 'نعم، لا', 'اختياري', ''],
            ['ورقة التحليلات', 'رقم الحساب والتحليل العام والتحليل الخاص', 'اختياري', 'الموجود لا يتكرر، ولا يُحذف تحليل بالاستيراد'],
            ['', 'أي خطأ في صف يوقف الملف كله، فلا يُحفظ نصف الدليل', '', ''],
        ]);

        return $this->downloadExcel($spreadsheet, 'chart_of_accounts_template.xlsx');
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
