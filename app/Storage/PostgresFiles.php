<?php

namespace App\Storage;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;

/** Small demo uploads only. A file's disk always determines its visibility. */
final class PostgresFiles implements FilesystemAdapter
{
    private const MAX_BYTES = 16 * 1024 * 1024;
    private const METADATA = ['path', 'size', 'mime', 'modified'];

    public function __construct(private readonly string $disk) {}

    private function files(): Builder
    {
        return DB::table('demo_files')->where('disk', $this->disk);
    }

    private function children(string $directory): Builder
    {
        return $this->files()->whereRaw('starts_with(path, ?)', [$directory === '' ? '' : $directory.'/']);
    }

    public function fileExists(string $path): bool
    {
        return $this->files()->where('path', $path)->exists();
    }

    public function directoryExists(string $path): bool
    {
        return $this->children($path)->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        if ($path === '' || strlen($path) > 512 || strlen($contents) > self::MAX_BYTES) {
            throw UnableToWriteFile::atLocation($path, 'Invalid path or file exceeds demo size limit.');
        }

        // PDO binds a stream as a binary parameter for PostgreSQL bytea.
        $stream = fopen('php://temp', 'w+b');
        try {
            if (fwrite($stream, $contents) !== strlen($contents) || ! rewind($stream)) {
                throw UnableToWriteFile::atLocation($path);
            }

            DB::table('demo_files')->upsert([
                'disk' => $this->disk,
                'path' => $path,
                'content' => $stream,
                'size' => strlen($contents),
                'mime' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream',
                'modified' => time(),
            ], ['disk', 'path'], ['content', 'size', 'mime', 'modified']);
        } finally {
            fclose($stream);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $bytes = stream_get_contents($contents, self::MAX_BYTES + 1);
        if ($bytes === false) {
            throw UnableToWriteFile::atLocation($path);
        }
        $this->write($path, $bytes, $config);
    }

    public function readStream(string $path)
    {
        $stream = $this->files()->where('path', $path)->value('content');
        if (! is_resource($stream)) {
            throw UnableToReadFile::fromLocation($path);
        }

        return $stream;
    }

    public function read(string $path): string
    {
        $stream = $this->readStream($path);
        try {
            $bytes = stream_get_contents($stream);
            if ($bytes === false) {
                throw UnableToReadFile::fromLocation($path);
            }

            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    public function delete(string $path): void
    {
        $this->files()->where('path', $path)->delete();
    }

    public function deleteDirectory(string $path): void
    {
        $this->children($path)->delete();
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Directories are implicit, as in object storage.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        if ($visibility !== ($this->disk === 'public' ? 'public' : 'private')) {
            throw UnableToSetVisibility::atLocation($path);
        }
    }

    private function attributes(object $file): FileAttributes
    {
        return new FileAttributes($file->path, $file->size, $this->disk === 'public' ? 'public' : 'private', $file->modified, $file->mime);
    }

    private function metadata(string $path, string $type): FileAttributes
    {
        $file = $this->files()->where('path', $path)->first(self::METADATA);

        return $file ? $this->attributes($file) : throw UnableToRetrieveMetadata::create($path, $type);
    }

    public function visibility(string $path): FileAttributes
    {
        return $this->metadata($path, 'visibility');
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->metadata($path, 'mimeType');
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->metadata($path, 'lastModified');
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->metadata($path, 'fileSize');
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $seen = [];
        foreach ($this->children($path)->get(self::METADATA) as $file) {
            $relative = $path === '' ? $file->path : substr($file->path, strlen($path) + 1);
            $segments = explode('/', $relative);
            array_pop($segments);
            $dir = $path;
            foreach ($segments as $segment) {
                $dir = ltrim($dir.'/'.$segment, '/');
                if (! isset($seen[$dir])) {
                    $seen[$dir] = true;
                    yield new DirectoryAttributes($dir);
                }
                if (! $deep) {
                    continue 2;
                }
            }

            yield $this->attributes($file);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->write($destination, $this->read($source), $config);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if ($source !== $destination) {
            DB::transaction(function () use ($source, $destination, $config) {
                $this->copy($source, $destination, $config);
                $this->delete($source);
            });
        }
    }
}
