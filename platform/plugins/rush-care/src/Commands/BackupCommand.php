<?php

namespace Botble\RushCare\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Daily database dump, and a restore test that loads the newest dump into a scratch database and
 * checks it. A backup that has never been restored is a hope, not a backup.
 *
 * Dumps hold customer and prescription data (names are encrypted at rest; phones are not), so they stay
 * in storage/ (never committed) and go off the server only encrypted (docs/RUNBOOK.md).
 * The password goes to the MySQL tools through MYSQL_PWD, never on the command line.
 */
class BackupCommand extends Command
{
    protected $signature = 'rush-care:backup {--verify : Restore the newest dump into a scratch database and check it}';

    protected $description = 'Dump the database, or prove the newest dump restores';

    /** Tables whose rows must come back after a restore. */
    private const CHECK = ['rc_shops', 'rc_products', 'rc_batches', 'rc_stock_movements', 'rc_sales', 'rc_sale_lines', 'rc_payments', 'rc_audit_log', 'users'];

    public function handle(): int
    {
        return $this->option('verify') ? $this->verify() : $this->dump();
    }

    /** @return array{host: string, port: string, user: string, password: string, database: string} */
    private function db(): array
    {
        $c = (array) config('database.connections.'.config('database.default'));

        return ['host' => (string) ($c['host'] ?? '127.0.0.1'), 'port' => (string) ($c['port'] ?? '3306'),
            'user' => (string) ($c['username'] ?? ''), 'password' => (string) ($c['password'] ?? ''), 'database' => (string) ($c['database'] ?? '')];
    }

    /** @return array{dir: string, keep_days: int, dump: string, client: string, scratch: string} */
    private function settings(): array
    {
        $c = (array) config('plugins.rush-care.rush-care.backup');

        return [
            'dir' => (string) (($c['dir'] ?? '') ?: storage_path('app/backups')),
            'keep_days' => max(1, (int) ($c['keep_days'] ?? 14)),
            'dump' => (string) (($c['mysqldump'] ?? '') ?: 'mysqldump'),
            'client' => (string) (($c['mysql'] ?? '') ?: 'mysql'),
            'scratch' => (string) (($c['scratch_db'] ?? '') ?: $this->db()['database'].'_restore_check'),
        ];
    }

    private function shell(string $command): Process
    {
        // bash, not /bin/sh: dash (Ubuntu/Debian's sh) rejects pipefail.
        $process = new Process(['bash', '-c', $command], null, ['MYSQL_PWD' => $this->db()['password']], null, 3600);
        $process->run();

        return $process;
    }

    private function conn(): string
    {
        $db = $this->db();

        return '-h '.escapeshellarg($db['host']).' -P '.escapeshellarg($db['port']).' -u '.escapeshellarg($db['user']);
    }

    private function dump(): int
    {
        $s = $this->settings();
        if (! is_dir($s['dir']) && ! mkdir($s['dir'], 0700, true) && ! is_dir($s['dir'])) {
            $this->error('Cannot create '.$s['dir']);

            return self::FAILURE;
        }
        $file = $s['dir'].'/rush-care-'.now()->format('Ymd-His').'.sql.gz';
        // pipefail: a failed mysqldump must not leave a small, valid-looking gzip behind.
        $p = $this->shell('set -o pipefail; '.$s['dump'].' --single-transaction --routines --triggers --no-tablespaces --set-gtid-purged=OFF '
            .$this->conn().' '.escapeshellarg($this->db()['database']).' | gzip -9 > '.escapeshellarg($file));
        if (! $p->isSuccessful()) {
            @unlink($file);
            $this->error('Backup failed: '.trim($p->getErrorOutput()));
            report(new \RuntimeException('Rush Care backup failed: '.trim($p->getErrorOutput())));

            return self::FAILURE;
        }
        chmod($file, 0600);

        $cutoff = now()->subDays($s['keep_days'])->getTimestamp();
        foreach (glob($s['dir'].'/rush-care-*.sql.gz') ?: [] as $old) {
            if (filemtime($old) < $cutoff) {
                unlink($old);
            }
        }
        $this->info('Backup written: '.basename($file).' ('.number_format((int) filesize($file)).' bytes)');

        return self::SUCCESS;
    }

    private function verify(): int
    {
        $s = $this->settings();
        $files = glob($s['dir'].'/rush-care-*.sql.gz') ?: [];
        sort($files);
        $file = end($files);
        if (! $file) {
            $this->error('No backup found in '.$s['dir']);

            return self::FAILURE;
        }
        $scratch = $s['scratch'];
        // It gets dropped: refuse anything that doesn't look like a scratch database.
        if ($scratch === $this->db()['database'] || ! preg_match('/^[A-Za-z0-9_]*restore[A-Za-z0-9_]*$/', $scratch)) {
            $this->error('The scratch database name must contain "restore", differ from the live one and use only letters, digits and _.');

            return self::FAILURE;
        }

        DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
        DB::statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        try {
            $p = $this->shell('set -o pipefail; gunzip -c '.escapeshellarg($file).' | '.$s['client'].' '.$this->conn().' '.escapeshellarg($scratch));
            if (! $p->isSuccessful()) {
                $this->error('Restore failed: '.trim($p->getErrorOutput()));

                return self::FAILURE;
            }

            $live = $this->db()['database'];
            $rows = [];
            $ok = true;
            foreach (self::CHECK as $table) {
                $restored = (int) DB::table("{$scratch}.{$table}")->count();
                $now = (int) DB::table("{$live}.{$table}")->count();
                // The live DB may have grown since the dump; it can't have fewer append-only rows.
                $pass = $restored <= $now && ($restored > 0 || $now === 0);
                $ok = $ok && $pass;
                $rows[] = [$table, number_format($restored), number_format($now), $pass ? 'ok' : 'CHECK'];
            }
            $triggers = (int) DB::table('information_schema.triggers')->where('trigger_schema', $scratch)->count();
            $liveTriggers = (int) DB::table('information_schema.triggers')->where('trigger_schema', $live)->count();
            $ok = $ok && $triggers === $liveTriggers;
            $rows[] = ['append-only triggers', $triggers, $liveTriggers, $triggers === $liveTriggers ? 'ok' : 'CHECK'];

            $this->table(['Table', 'In backup', 'Live now', ''], $rows);
            $this->line(($ok ? 'Restore test passed: ' : 'Restore test FAILED: ').basename($file));
            if (! $ok) {
                report(new \RuntimeException('Rush Care restore test failed for '.basename($file)));
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        } finally {
            DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
        }
    }
}
