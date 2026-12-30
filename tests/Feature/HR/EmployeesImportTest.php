<?php

namespace Tests\Feature\HR;

use App\Imports\EmployeesImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class EmployeesImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_new_rows_and_never_overwrites_existing_accounts(): void
    {
        $existing = User::factory()->create(['email' => 'boss@example.com', 'name' => 'Boss', 'employee_code' => null]);

        $import = new EmployeesImport;
        $import->collection(new Collection([
            array_values(EmployeesImport::COLUMNS),
            // Numbers and an Excel serial date, as a real sheet returns them; no employee code.
            ['Ali', 'Hassan', 'ali@example.com', 1012345678, null, 'HR', 'Accountant', 45306, 'male', '1990-01-01', null, 5000, null, null, 'single', 4],
            ['Evil', 'Row', 'boss@example.com'],
            ['Bad', 'Date', 'bad@example.com', null, null, null, null, '31/02/2024'],
        ]));

        $this->assertSame(1, $import->getImportedCount(), implode(PHP_EOL, $import->getErrors()));
        $this->assertCount(2, $import->getErrors());
        $this->assertSame('Boss', $existing->fresh()->name);

        $ali = User::where('email', 'ali@example.com')->firstOrFail();
        $this->assertSame('2024-01-15', $ali->joining_date->toDateString());
        $this->assertNotEmpty($ali->employee_code);
    }

    public function test_the_downloaded_template_can_be_filled_and_uploaded(): void
    {
        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $this->actingAs(User::factory()->create(['role' => 'Super Admin', 'status' => 'active']), 'web');

        $path = tempnam(sys_get_temp_dir(), 'emp').'.xlsx';
        file_put_contents($path, $this->get('/hr/employees/import/template')->assertOk()->getContent());

        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $book->getSheet(0)->fromArray([['Mona', 'Adel', 'mona@example.com', '01000000000', null, null, null, null, 'female', '1995-05-05', null, null, null, null, 'married', '2']], null, 'A2');
        \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save($path);

        $this->post('/hr/employees/import', ['file' => new \Illuminate\Http\UploadedFile($path, 'e.xlsx', null, null, true)])
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseHas('users', ['email' => 'mona@example.com']);
    }
}
