<?php

namespace App\Catalog;

use App\Support\OutboundFailure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;
use ZipArchive;

class LibraryDownload
{
    private const FOLDERS = ['device-types', 'elevation-images'];

    /** @throws LibraryDownloadFailed */
    public function fetch(string $path, bool $images = true): void
    {
        $version = (string) config('catalog.library.version');
        $url = str_replace('{version}', $version, (string) config('catalog.library.url'));
        $archive = $path.'.zip';
        $incoming = $path.'.incoming';

        File::ensureDirectoryExists(dirname($path));
        File::delete($archive);
        File::deleteDirectory($incoming);
        try {
            try {
                Http::timeout(1800)->sink($archive)->get($url)->throw();
            } catch (Throwable $e) {
                throw new LibraryDownloadFailed("Could not download the device library from {$url}: {$e->getMessage()}", previous: $e);
            }
            if (! hash_equals(strtolower((string) config('catalog.library.sha256')), (string) hash_file('sha256', $archive))) {
                throw new LibraryDownloadFailed("The device library downloaded from {$url} does not match its pinned checksum, so it was not used.");
            }
            $this->unpack($archive, $incoming, $images ? self::FOLDERS : ['device-types']);
            if (! is_dir($incoming.'/device-types')) {
                throw new LibraryDownloadFailed("The device library downloaded from {$url} has no device-types folder.");
            }

            File::deleteDirectory($path);
            if (! File::moveDirectory($incoming, $path)) {
                throw new LibraryDownloadFailed("The device library was unpacked to {$incoming} but could not be moved to {$path}.");
            }
        } catch (LibraryDownloadFailed $e) {
            OutboundFailure::log('Device library download failed', $e, ['host' => (string) parse_url($url, PHP_URL_HOST)]);

            throw $e;
        } finally {
            File::delete($archive);
            File::deleteDirectory($incoming);
        }
    }

    /** @param  list<string>  $folders */
    private function unpack(string $archive, string $into, array $folders): void
    {
        $zip = new ZipArchive;
        if (($opened = $zip->open($archive, ZipArchive::RDONLY)) !== true) {
            throw new LibraryDownloadFailed("The downloaded device library is not a readable zip (error {$opened}).");
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $segments = array_slice(explode('/', $name), 1);
                if (str_ends_with($name, '/') || count($segments) < 2 || ! in_array($segments[0], $folders, true) || $this->unsafe($segments) || $this->isLink($zip, $i)) {
                    continue;
                }

                $target = $into.'/'.implode('/', $segments);
                File::ensureDirectoryExists(dirname($target));
                $from = $zip->getStream($name);
                $to = fopen($target, 'wb');
                if ($from === false || $to === false) {
                    throw new LibraryDownloadFailed("Could not unpack {$name} from the downloaded device library.");
                }
                stream_copy_to_stream($from, $to);
                fclose($from);
                fclose($to);
            }
        } finally {
            $zip->close();
        }
    }

    /** @param  list<string>  $segments */
    private function unsafe(array $segments): bool
    {
        foreach ($segments as $segment) {
            if (in_array($segment, ['', '.', '..'], true) || str_contains($segment, '\\') || str_contains($segment, "\0")) {
                return true;
            }
        }

        return false;
    }

    private function isLink(ZipArchive $zip, int $index): bool
    {
        $zip->getExternalAttributesIndex($index, $system, $attributes);

        return $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
    }
}
