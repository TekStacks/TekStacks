<?php

namespace App\Console\Commands;

use App\Files\FileDisks;
use App\Support\OutboundFailure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Proves the file disks work: writes, reads and deletes a test file on the attachments and exports disks and each one a
 * package adds (FileDisks), and says where they point. Run after setting FILES_DISK=s3.
 */
class CheckFileStorage extends Command
{
    protected $signature = 'files:check';

    protected $description = 'Write, read and delete a test file on each file disk';

    public function handle(FileDisks $disks): int
    {
        $failed = false;
        foreach ($disks->all() as $disk) {
            $config = config("filesystems.disks.{$disk}");
            $where = $config['driver'] === 's3' ? "S3 bucket {$config['bucket']} in {$config['region']}".(filled($config['root'] ?? null) ? ", under {$config['root']}/" : '') : 'this server, '.$config['root'];
            $path = 'healthchecks/'.Str::random(20).'.txt';
            $body = 'TekStacks storage check '.now()->toIso8601String();

            try {
                Storage::disk($disk)->put($path, $body);
                $read = Storage::disk($disk)->get($path);
                Storage::disk($disk)->delete($path);
                throw_unless($read === $body, new \RuntimeException('read back something else'));
                throw_if(Storage::disk($disk)->exists($path), new \RuntimeException('the test file was not deleted'));
                $this->info("{$disk}: works ({$where})");
            } catch (\Throwable $e) {
                $failed = true;
                OutboundFailure::log('File storage check failed', $e, ['disk' => $disk, 'where' => $where], [$config['secret'] ?? null]);
                $this->error("{$disk}: failed ({$where}): ".$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
