<?php

namespace App\Services\AiErpBrain;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Phase 1 — Full Project Intelligence.
 * Builds an internal model of backend, frontend, database, auth, and module interactions.
 */
class ProjectIntelligenceService
{
    protected static ?array $model = null;

    public function getModel(): array
    {
        if (self::$model !== null) {
            return self::$model;
        }

        self::$model = [
            'backend' => $this->analyzeBackend(),
            'routes' => $this->analyzeRoutes(),
            'database' => $this->analyzeDatabase(),
            'auth' => $this->analyzeAuth(),
            'modules' => $this->getModulesMap(),
            'captured_at' => now()->toIso8601String(),
        ];

        return self::$model;
    }

    public function clearCache(): void
    {
        self::$model = null;
    }

    protected function analyzeBackend(): array
    {
        $laravel = app();

        return [
            'version' => $laravel->version(),
            'env' => $laravel->environment(),
            'debug' => config('app.debug'),
            'timezone' => config('app.timezone'),
            'locale' => config('app.locale'),
        ];
    }

    protected function analyzeRoutes(): array
    {
        $routes = Route::getRoutes();
        $byName = [];
        $byPrefix = [];
        foreach ($routes as $route) {
            $name = $route->getName();
            if ($name && ! str_starts_with($name, 'ignition')) {
                $byName[$name] = [
                    'uri' => $route->uri(),
                    'methods' => $route->methods(),
                ];
                $prefix = explode('.', $name)[0] ?? 'other';
                if (! isset($byPrefix[$prefix])) {
                    $byPrefix[$prefix] = 0;
                }
                $byPrefix[$prefix]++;
            }
        }

        return [
            'total_named' => count($byName),
            'by_prefix' => $byPrefix,
        ];
    }

    protected function analyzeDatabase(): array
    {
        $tables = [];
        try {
            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                $tables = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
                $tables = array_column($tables, 'name');
            } else {
                $schema = DB::getSchemaBuilder();
                $tables = $schema->getTableListing();
                $tables = array_map(fn ($t) => $t->name, $tables);
            }
        } catch (\Throwable $e) {
            $tables = ['error' => $e->getMessage()];
        }

        return [
            'driver' => DB::getDriverName(),
            'tables' => is_array($tables) ? $tables : [],
            'table_count' => is_array($tables) ? count($tables) : 0,
        ];
    }

    protected function analyzeAuth(): array
    {
        return [
            'default_guard' => config('auth.defaults.guard'),
            'providers' => array_keys(config('auth.providers', [])),
            'fortify_enabled' => class_exists(\Laravel\Fortify\Fortify::class),
            'sanctum_enabled' => class_exists(\Laravel\Sanctum\Sanctum::class),
        ];
    }

    protected function getModulesMap(): array
    {
        return [
            'clients' => ['controller' => 'ClientController', 'models' => ['Client']],
            'work' => ['controller' => 'ProjectController, TaskController, ContractController', 'models' => ['Project', 'Task', 'Contract']],
            'hr' => ['controller' => 'EmployeeController, DepartmentController, LeaveController, AttendanceController, SalaryController', 'models' => ['User', 'Department', 'Leave', 'Attendance', 'Salary']],
            'finance' => ['controller' => 'InvoiceController, PaymentController, JournalEntryController, ExpenseController, ChartOfAccountController', 'models' => ['Invoice', 'JournalEntry', 'Payment', 'Expense', 'ChartOfAccount']],
            'custodies' => ['controller' => 'CustodyController', 'models' => ['Custody']],
            'transport' => ['controller' => 'VehicleController, TripController', 'models' => ['Vehicle', 'Trip']],
            'reports' => ['controller' => 'ComprehensiveReportController, ReportController'],
            'audit_logs' => ['controller' => 'AuditLogController', 'models' => ['AuditLog']],
            'notifications' => ['controller' => 'NotificationController'],
            'roles' => ['controller' => 'RoleController', 'models' => ['Role', 'Permission']],
        ];
    }
}
