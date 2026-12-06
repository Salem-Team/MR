<?php

namespace App\Console\Commands;

use App\Services\Resilience\DatabaseCircuitBreaker;
use Illuminate\Console\Command;

class ResetCircuitBreakerCommand extends Command
{
    protected $signature = 'resilience:reset-circuit
                            {--db : Reset database circuit breaker only (default)}';

    protected $description = 'Reset the database circuit breaker so requests can reach the DB again after connectivity is restored';

    public function handle(DatabaseCircuitBreaker $circuitBreaker): int
    {
        $circuitBreaker->reset();
        $statePath = storage_path('app/resilience/db_circuit_state.json');
        if (is_file($statePath)) {
            @unlink($statePath);
        }
        $this->info('Database circuit breaker has been reset (state: closed).');

        return self::SUCCESS;
    }
}
