<?php

namespace App\Console\Commands;

use App\Services\Resilience\SelfHealingOrchestrator;
use Illuminate\Console\Command;

class SelfHealingRunCommand extends Command
{
    protected $signature = 'self-healing:run {--json : Output machine-readable summary}';

    protected $description = 'Evaluate rule-based self-healing (safe actions only; disabled unless SELF_HEALING_ENABLED=true).';

    public function handle(SelfHealingOrchestrator $orchestrator): int
    {
        $result = $orchestrator->run();

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        if (! $result['enabled']) {
            $this->info('Self-healing is disabled (SELF_HEALING_ENABLED=false).');

            return self::SUCCESS;
        }

        $this->info('Self-healing evaluation complete.');
        if (! empty($result['rules_evaluated'])) {
            foreach ($result['rules_evaluated'] as $rule => $ev) {
                $f = ! empty($ev['triggered']) ? 'YES' : 'no';
                $this->line("  Rule [{$rule}] triggered: {$f}");
            }
        }
        if (! empty($result['actions_taken'])) {
            $this->table(['Rule', 'Action', 'Slot'], array_map(fn ($a) => [
                $a['rule'] ?? '',
                $a['action'] ?? '',
                ! empty($a['consumed_action_slot']) ? 'yes' : 'no',
            ], $result['actions_taken']));
        }
        if (! empty($result['skipped'])) {
            $this->warn('Skipped: '.implode(', ', $result['skipped']));
        }

        return self::SUCCESS;
    }
}
