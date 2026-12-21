<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\DataTransferObjects\IncomingFile;
use App\Exceptions\ActionException;
use finfo;
use Illuminate\Support\Str;

/** What a file says it is counts for nothing: its bytes decide, and its name must agree with them. */
class CheckFile
{
    private const array EXTENSIONS = ['application/pdf' => ['pdf'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];

    public function __invoke(string $content, ?string $name = null, ?string $claimed = null): IncomingFile
    {
        $name = $this->cleanName($name);
        $limit = (int) config('mcp-files.max_bytes');

        if ($content === '') {
            throw new ActionException(__(':name is empty. Send it again.', ['name' => $name]));
        }

        if (strlen($content) > $limit) {
            throw new ActionException(__(':name is :size MB. The limit is :limit MB.', [
                'name' => $name, 'size' => number_format(strlen($content) / 1048576, 1), 'limit' => number_format($limit / 1048576, 0),
            ]));
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($content);

        if (! isset(self::EXTENSIONS[$mime]) || ($mime === 'application/pdf' && ! str_starts_with($content, '%PDF-'))) {
            throw new ActionException(__(':name is not a PDF, PNG, JPEG or WebP file. Change it to one of these and send it again.', ['name' => $name]));
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($extension === '') {
            $name .= '.'.self::EXTENSIONS[$mime][0];
        } elseif (! in_array($extension, self::EXTENSIONS[$mime], true)) {
            throw new ActionException(__('The name :name does not match what is inside it (:mime). Rename it to end in .:extension and send it again.', [
                'name' => $name, 'mime' => $mime, 'extension' => self::EXTENSIONS[$mime][0],
            ]));
        }

        $claimed = strtolower(trim(explode(';', (string) $claimed)[0]));

        if (str_replace('image/jpg', 'image/jpeg', $claimed) !== $mime && ! in_array($claimed, ['', 'application/octet-stream', 'binary/octet-stream'], true)) {
            throw new ActionException(__(':name was sent as :claimed, but it is :mime. Send it with the right type.', ['name' => $name, 'claimed' => $claimed, 'mime' => $mime]));
        }

        return new IncomingFile($name, $mime, $content);
    }

    private function cleanName(?string $name): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F<>:"|?*]+/u', '', $name), " .\t");
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return $name === '' ? 'file' : Str::limit(pathinfo($name, PATHINFO_FILENAME), 120, '').($extension !== '' ? '.'.Str::limit($extension, 10, '') : '');
    }
}
