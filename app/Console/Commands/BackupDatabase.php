<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * NFR-06: daily database backup, kept for KEEP_DAYS days. mysqldump (consistent snapshot, no
 * locks with InnoDB) → gzip → the backup disk (`filesystems.backup_disk`: local folder by default,
 * an S3 bucket in production). The password goes to mysqldump through MYSQL_PWD, never on the
 * command line. Restore: `gunzip -c amanah-….sql.gz | mysql -u … -p amanah`.
 */
class BackupDatabase extends Command
{
    public const KEEP_DAYS = 7;

    public const FOLDER = 'database';

    protected $signature = 'backup:database {--connection= : Database connection (default: the app\'s)}';

    protected $description = 'Back up the database (gzip) and delete backups older than 7 days';

    public function handle(): int
    {
        $name = (string) ($this->option('connection') ?: config('database.default'));
        /** @var array{driver?: string, host?: string, port?: int|string, username?: string, password?: string, database?: string}|null $db */
        $db = config("database.connections.$name");

        if (! in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error("Only MySQL/MariaDB can be backed up; connection [$name] is not one.");

            return self::FAILURE;
        }

        $dump = (string) tempnam(sys_get_temp_dir(), 'amanah-backup-');
        $gzip = $dump.'.gz';

        try {
            $result = Process::env(['MYSQL_PWD' => (string) ($db['password'] ?? '')])
                ->timeout(3600)
                ->run([
                    'mysqldump',
                    '--host='.($db['host'] ?? '127.0.0.1'),
                    '--port='.($db['port'] ?? 3306),
                    '--user='.($db['username'] ?? ''),
                    '--single-transaction',
                    '--quick',
                    '--routines',
                    '--no-tablespaces',
                    '--result-file='.$dump,
                    (string) ($db['database'] ?? ''),
                ]);

            if ($result->failed() || ! is_file($dump) || filesize($dump) === 0) {
                $this->error('mysqldump failed: '.trim($result->errorOutput()));

                return self::FAILURE;
            }

            $this->compress($dump, $gzip);

            $file = self::FOLDER.'/amanah-'.now()->utc()->format('Y-m-d-His').'.sql.gz';
            $stream = fopen($gzip, 'rb');
            Storage::disk(self::disk())->writeStream($file, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $this->info(sprintf('Backup %s (%s KB). %d old backup(s) removed.', $file, number_format(filesize($gzip) / 1024), $this->prune()));

            return self::SUCCESS;
        } finally {
            @unlink($dump);
            @unlink($gzip);
        }
    }

    public static function disk(): string
    {
        return (string) config('filesystems.backup_disk', 'backups');
    }

    /**
     * Gzip in chunks, so a large dump never has to fit in memory.
     */
    private function compress(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');

        if ($in === false || $out === false) {
            throw new \RuntimeException('Could not open the backup files for compression.');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 1024));
        }

        fclose($in);
        gzclose($out);
    }

    private function prune(): int
    {
        $disk = Storage::disk(self::disk());
        $cutoff = now()->subDays(self::KEEP_DAYS)->getTimestamp();
        $old = array_values(array_filter($disk->files(self::FOLDER), fn (string $file): bool => $disk->lastModified($file) < $cutoff));

        $disk->delete($old);

        return count($old);
    }
}
