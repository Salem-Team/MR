<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Copies one MySQL database into a PostgreSQL database that already has the same migrations, and keeps the copy only if every table agrees.
 * MySQL is only read, in one snapshot. Everything in PostgreSQL happens in one transaction, so a failure leaves it as it was.
 */
class CopyDatabaseToPostgresCommand extends Command
{
    protected $signature = 'db:copy-to-pgsql
                            {--source= : MySQL database to read; the one of .env when left out}
                            {--force : Replace the rows of a PostgreSQL database that already has users}';

    protected $description = 'Copy a MySQL database into PostgreSQL (COPY_TARGET_URL) and check every table.';

    public function handle(): int
    {
        // من البيئة لا من سطر الأوامر: العنوان فيه كلمة السر.
        $url = (string) getenv('COPY_TARGET_URL');
        if ($url === '') {
            $this->error('Set COPY_TARGET_URL=postgresql://user:password@host:port/database');

            return self::FAILURE;
        }
        $mysql = config('database.connections.mysql');
        config([
            'database.connections.copy_source' => array_merge($mysql, array_filter(['database' => $this->option('source')])),
            'database.connections.copy_target' => array_merge(config('database.connections.pgsql'), ['url' => $url]),
        ]);
        [$from, $to] = [DB::connection('copy_source'), DB::connection('copy_target')];

        try {
            $from->statement('set session transaction isolation level repeatable read');
            $from->statement('start transaction with consistent snapshot, read only');
            $tables = $this->tables($from, $to);
            if (! $this->option('force') && $to->table('users')->exists()) {
                throw new RuntimeException('The PostgreSQL database already has users. Use --force to replace its rows.');
            }
            $to->transaction(function () use ($from, $to, $tables) {
                // بلا ترتيب للمفاتيح الأجنبية ولا تشغيل للـ triggers؛ المفاتيح تُفحص بعد النقل.
                $to->statement('set local session_replication_role = replica');
                $to->statement('truncate '.implode(', ', array_map(fn ($t) => '"'.$t.'"', array_keys($tables))).' restart identity');
                foreach ($tables as $table => $columns) {
                    $this->copy($from, $to, $table, $columns);
                }
                $problems = [...$this->differences($from, $to, $tables), ...$this->orphans($from, $to)];
                if ($problems !== []) {
                    throw new RuntimeException("Nothing was kept:\n- ".implode("\n- ", $problems));
                }
            });
        } catch (Throwable $e) {
            // رسالة الاستعلام تحمل الصف كله، وفيه بيانات الناس وكلمات سرهم المشفّرة.
            $this->error(mb_substr(($e instanceof QueryException ? $e->getPrevious() : $e)->getMessage(), 0, 4000));

            return self::FAILURE;
        } finally {
            $from->statement('rollback');
        }
        $this->info(count($tables).' tables copied. Rows, sums and foreign keys agree.');

        return self::SUCCESS;
    }

    /** @return array<string, array<string, string>> Every table with its columns and their PostgreSQL types. */
    private function tables(Connection $from, Connection $to): array
    {
        $names = fn ($rows) => array_map(fn ($row) => array_values((array) $row), $rows);
        $target = [];
        foreach ($names($to->select("select c.table_name, c.column_name, c.data_type from information_schema.columns c join information_schema.tables t using (table_schema, table_name) where c.table_schema = current_schema() and t.table_type = 'BASE TABLE' and c.is_generated = 'NEVER' order by c.table_name, c.ordinal_position")) as [$table, $column, $type]) {
            $target[$table][$column] = $type;
        }
        $source = [];
        foreach ($names($from->select("select c.table_name, c.column_name from information_schema.columns c join information_schema.tables t using (table_schema, table_name) where c.table_schema = database() and t.table_type = 'BASE TABLE' and coalesce(c.generation_expression, '') = '' order by c.table_name")) as [$table, $column]) {
            $source[$table][$column] = true;
        }
        $wrong = [];
        foreach ($source as $table => $columns) {
            if (! isset($target[$table])) {
                $wrong[] = "table {$table} is not in PostgreSQL";
            } elseif ($missing = array_keys(array_diff_key($columns, $target[$table]))) {
                $wrong[] = "{$table}: not in PostgreSQL: ".implode(', ', $missing);
            }
        }
        foreach ($target as $table => $columns) {
            if ($missing = array_keys(array_diff_key($columns, $source[$table] ?? []))) {
                $wrong[] = "{$table}: not in MySQL: ".implode(', ', $missing);
            }
        }
        $ran = fn (Connection $db) => $db->table('migrations')->pluck('migration')->all();
        if ($apart = [...array_diff($ran($from), $ran($to)), ...array_diff($ran($to), $ran($from))]) {
            $wrong[] = 'migrations run on one side only: '.implode(', ', $apart);
        }
        if ($wrong !== []) {
            throw new RuntimeException("The two databases are not built alike:\n- ".implode("\n- ", $wrong));
        }

        return array_map(fn ($table) => array_intersect_key($target[$table], $source[$table]), array_combine(array_keys($source), array_keys($source)));
    }

    /** @param array<string, string> $columns */
    private function copy(Connection $from, Connection $to, string $table, array $columns): void
    {
        // PostgreSQL يقبل 65535 قيمة في الأمر الواحد.
        $size = min(500, intdiv(65000, count($columns)));
        $order = isset($columns['id']) ? 'id' : array_key_first($columns);
        $rows = [];
        $read = $from->getPdo()->prepare('select * from `'.$table.'` order by `'.$order.'`', [(PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : \PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) => false]);
        $read->execute();
        while (($row = $read->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $line = [];
            foreach ($columns as $column => $type) {
                $line[$column] = $this->value($row[$column], $type, $table === 'users' && $column === 'email');
            }
            $rows[] = $line;
            if (count($rows) === $size) {
                $to->table($table)->insert($rows);
                $rows = [];
            }
        }
        $read->closeCursor();
        if ($rows !== []) {
            $to->table($table)->insert($rows);
        }
        if (isset($columns['id']) && ($sequence = $to->scalar("select pg_get_serial_sequence(?, 'id')", ['"'.$table.'"']))) {
            $to->select("select setval(?, coalesce((select max(id) from \"{$table}\"), 1), exists (select 1 from \"{$table}\"))", [$sequence]);
        }
    }

    private function value(mixed $value, string $type, bool $isEmail): mixed
    {
        return match (true) {
            $value === null => null,
            $type === 'boolean' => (bool) $value,
            // تاريخ فارغ في MySQL القديم
            (str_starts_with($type, 'timestamp') || $type === 'date') && str_starts_with((string) $value, '0000-00-00') => null,
            // الدخول في PostgreSQL يفرّق بين الحروف الكبيرة والصغيرة؛ بريدان يتساويان بعدها يوقفان النقل بقيد التفرد.
            $isEmail => mb_strtolower(trim($value)),
            default => $value,
        };
    }

    /**
     * @param  array<string, array<string, string>>  $tables
     * @return list<string>
     */
    private function differences(Connection $from, Connection $to, array $tables): array
    {
        $problems = [];
        foreach ($tables as $table => $columns) {
            $exact = array_keys(array_intersect($columns, ['numeric', 'bigint', 'integer', 'smallint']));
            $days = array_keys(array_intersect($columns, ['timestamp without time zone', 'timestamp with time zone', 'date']));
            $filled = array_keys(array_diff($columns, ['timestamp without time zone', 'timestamp with time zone', 'date']));
            $ask = fn (string $quote) => implode(', ', ['count(*) as n', ...array_map(fn ($c) => "sum({$quote}{$c}{$quote}) as {$quote}s_{$c}{$quote}", $exact), ...array_map(fn ($c) => "count({$quote}{$c}{$quote}) as {$quote}c_{$c}{$quote}", $filled),
                ...array_map(fn ($c) => "count(case when {$quote}{$c}{$quote} > '1000-01-01' then 1 end) as {$quote}d_{$c}{$quote}, cast(max(case when {$quote}{$c}{$quote} > '1000-01-01' then {$quote}{$c}{$quote} end) as char(19)) as {$quote}m_{$c}{$quote}", $days)]);
            $a = (array) $from->selectOne('select '.$ask('`').' from `'.$table.'`');
            $b = (array) $to->selectOne('select '.$ask('"').' from "'.$table.'"');
            foreach ($a as $key => $value) {
                // نصوص لا أرقام: المجموع بالقروش أطول مما يحمله float.
                if ($this->plain($value) !== $this->plain($b[$key])) {
                    $problems[] = "{$table}.{$key}: MySQL ".($value ?? 'null').', PostgreSQL '.($b[$key] ?? 'null');
                }
            }
            $this->line(sprintf('%-48s %d', $table, $b['n']));
        }

        return $problems;
    }

    private function plain(mixed $number): string
    {
        $text = trim((string) ($number ?? ''));

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /**
     * Rows whose parent is gone. One that MySQL has as well was copied as it is, and is still refused: PostgreSQL would fail on it later.
     *
     * @return list<string>
     */
    private function orphans(Connection $from, Connection $to): array
    {
        $keys = $to->select("select k.conrelid::regclass::text as child, a.attname as col, k.confrelid::regclass::text as parent, b.attname as ref from pg_constraint k join pg_attribute a on a.attrelid = k.conrelid and a.attnum = k.conkey[1] join pg_attribute b on b.attrelid = k.confrelid and b.attnum = k.confkey[1] where k.contype = 'f' and k.connamespace = current_schema()::regnamespace and array_length(k.conkey, 1) = 1");
        $problems = [];
        foreach ($keys as $key) {
            $lost = $to->scalar("select count(*) from {$key->child} c where c.\"{$key->col}\" is not null and not exists (select 1 from {$key->parent} p where p.\"{$key->ref}\" = c.\"{$key->col}\")");
            if ($lost > 0) {
                $problems[] = "{$key->child}.{$key->col}: {$lost} rows point to a row of {$key->parent} that is gone";
            }
        }

        return $problems;
    }
}
