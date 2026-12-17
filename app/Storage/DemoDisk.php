<?php

namespace App\Storage;

use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\WhitespacePathNormalizer;

/** Some image tools, ZIP exports and byte-range responses need local files. */
final class DemoDisk extends FilesystemAdapter
{
    private ?string $scratch = null;

    public function path($path)
    {
        $path = (new WhitespacePathNormalizer(false))->normalizePath($path);
        if (! $this->scratch) {
            $dir = sys_get_temp_dir().'/media-'.bin2hex(random_bytes(16));
            if (! mkdir($dir, 0700)) {
                throw UnableToReadFile::fromLocation($path);
            }
            $this->scratch = $dir;
            register_shutdown_function(static function () use ($dir) {
                // Includes any responsive variants generated next to the source.
                foreach (glob($dir.'/*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($dir);
            });
        }

        // Never derive a local path from user input. Keep only media suffixes for FFmpeg.
        $suffix = preg_match('/\.(?:mp4|webm|jpg|jpeg|png|webp)$/D', $path, $match) ? $match[0] : '';
        $file = $this->scratch.'/'.bin2hex(random_bytes(12)).$suffix;
        $bytes = $this->get($path);
        if ($bytes !== null && file_put_contents($file, $bytes) !== strlen($bytes)) {
            throw UnableToReadFile::fromLocation($path);
        }

        return $file;
    }
}
