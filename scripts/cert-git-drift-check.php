<?php

declare(strict_types=1);

/**
 * Prints local git state for zero-drift checklist (compare to GitHub + server manually).
 * Usage: php scripts/cert-git-drift-check.php
 */
$root = dirname(__DIR__);
chdir($root);

$head = trim((string) shell_exec('git rev-parse HEAD') ?: '');
$branch = trim((string) shell_exec('git rev-parse --abbrev-ref HEAD') ?: '');
$status = (string) (shell_exec('git status -sb') ?: '');

echo "branch: {$branch}\n";
echo "HEAD:   {$head}\n";
echo "status:\n".$status."\n";
echo "---\n";
echo "Next: git fetch origin && git rev-parse origin/main\n";
echo "Server: ssh <host> 'cd /var/www/... && git rev-parse HEAD'\n";
