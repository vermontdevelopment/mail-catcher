<?php

namespace VermontDevelopment\MailCatcher\Console;

use Illuminate\Console\Command;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

class PruneCommand extends Command
{
    protected $signature = 'mail-catcher:prune';

    protected $description = 'Delete caught mails (DB rows and files) older than mail-catcher.retentionDays, plus old orphan directories';

    public function handle(): int
    {
        $prunedCount = (new CaughtMail())->pruneAll();
        $orphanCount = $this->pruneOrphanDirectories();

        $this->info("Pruned {$prunedCount} caught mails and {$orphanCount} orphan directories.");

        return self::SUCCESS;
    }

    /**
     * Directories without a DB row whose files are all older than the retention cutoff.
     */
    private function pruneOrphanDirectories(): int
    {
        $disk = CaughtMail::disk();
        $cutoff = now()->subDays(CaughtMail::retentionDays())->getTimestamp();
        $prefix = CaughtMail::baseDirectory().'/';
        $orphanCount = 0;

        foreach (array_chunk($disk->directories(CaughtMail::baseDirectory()), 1000) as $chunk) {
            $uuids = array_map(fn (string $directory) => basename($directory), $chunk);
            $knownUuids = CaughtMail::query()->whereIn('uuid', $uuids)->pluck('uuid')->all();

            foreach ($chunk as $directory) {
                if (in_array(basename($directory), $knownUuids, true) || ! str_starts_with($directory, $prefix)) {
                    continue;
                }

                $files = $disk->allFiles($directory);

                if ($files === []) {
                    continue;
                }

                foreach ($files as $file) {
                    if ($disk->lastModified($file) >= $cutoff) {
                        continue 2;
                    }
                }

                $disk->deleteDirectory($directory);
                $orphanCount++;
            }
        }

        return $orphanCount;
    }
}
