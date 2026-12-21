<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/** A file that has been checked (App\Services\Mcp\CheckFile) but not kept yet. */
final readonly class IncomingFile
{
    public function __construct(
        public string $name,
        public string $mime,
        public string $content,
    ) {}

    /** Of the file as it was sent. */
    public function sha256(): string
    {
        return hash('sha256', $this->content);
    }

    /**
     * Hands it over as an upload, the way the web forms do, and cleans up after.
     *
     * @template T
     *
     * @param  callable(UploadedFile): T  $use
     * @return T
     */
    public function asUpload(callable $use): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'mcp-file');

        if ($path === false || file_put_contents($path, $this->content) === false) {
            throw new RuntimeException('Could not write a temporary file.');
        }

        try {
            return $use(new UploadedFile($path, $this->name, $this->mime, test: true));
        } finally {
            @unlink($path);
        }
    }
}
