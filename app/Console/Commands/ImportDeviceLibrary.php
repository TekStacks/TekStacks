<?php

namespace App\Console\Commands;

use App\Catalog\LibraryDownload;
use App\Catalog\LibraryDownloadFailed;
use App\Catalog\LibraryImport;
use App\Catalog\MakeSync;
use Illuminate\Console\Command;

class ImportDeviceLibrary extends Command
{
    protected $signature = 'catalog:import-library {path? : a checkout of the library; with none, the pinned release is downloaded} {--dry-run : count what would change} {--no-images : skip the rack face images}';

    protected $description = 'Import the device library into the device catalog';

    public function handle(LibraryImport $import, LibraryDownload $download): int
    {
        // A few library images are thousands of pixels wide and need more than a 128 MB limit to decode.
        if (($limit = ini_get('memory_limit')) !== '-1' && $this->bytes((string) $limit) < 1024 ** 3) {
            ini_set('memory_limit', '1G');
        }
        $path = match (true) {
            $this->argument('path') === null => (string) config('catalog.library.path'),
            str_starts_with($this->argument('path'), '/') => $this->argument('path'),
            default => base_path($this->argument('path')),
        };

        try {
            if ($this->argument('path') === null) {
                $this->info('Downloading the device library ('.config('catalog.library.version').')...');
                $download->fetch($path, ! $this->option('no-images'));
            }
            $done = $import->run($path, (bool) $this->option('dry-run'));
        } catch (\InvalidArgumentException|LibraryDownloadFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($this->option('dry-run') ? 'Would create ' : 'Created ')."{$done['created']}, updated {$done['updated']}, unchanged {$done['unchanged']}, kept as corrected {$done['kept']}, unreadable ".count($done['failed']).'.');
        foreach (array_slice($done['failed'], 0, 20) as $failure) {
            $this->warn('  '.$failure);
        }

        if (! $this->option('dry-run')) {
            $makes = app(MakeSync::class)->run();
            $this->info("Built-in makes: added {$makes['added']}, company copies folded in {$makes['folded']}.");
        }

        if (! $this->option('no-images')) {
            $images = $import->images($path, (bool) $this->option('dry-run'));
            $this->info('Rack face images: '.($this->option('dry-run') ? 'would store ' : 'stored ')."{$images['stored']}, unchanged {$images['unchanged']}, not matched to a device {$images['unmatched']}, refused ".count($images['refused']).'.');
            foreach (array_slice($images['refused'], 0, 10) as $refused) {
                $this->warn('  '.$refused);
            }
        }

        return self::SUCCESS;
    }

    private function bytes(string $limit): int
    {
        $number = (int) $limit;

        return match (strtolower(substr(trim($limit), -1))) {
            'g' => $number * 1024 ** 3, 'm' => $number * 1024 ** 2, 'k' => $number * 1024, default => $number,
        };
    }
}
