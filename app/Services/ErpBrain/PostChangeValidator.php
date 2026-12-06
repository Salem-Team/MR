<?php

namespace App\Services\ErpBrain;

/**
 * Phase 12 — Post-Change Validation.
 * After any system change: run automated tests, verify features and financial correctness.
 */
class PostChangeValidator
{
    public function __construct(
        private SystemHealthMonitor $health,
        private AccountingIntelligence $accounting,
        private AutomatedTestingEngine $testing
    ) {}

    public function run(): array
    {
        return [
            'health' => $this->health->run(),
            'accounting' => $this->accounting->run(),
            'testing' => $this->testing->run(),
        ];
    }
}
