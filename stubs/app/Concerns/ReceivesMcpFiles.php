<?php

declare(strict_types=1);

namespace App\Concerns;

use App\DataTransferObjects\IncomingFile;
use App\Exceptions\ActionException;
use App\Services\Mcp\CheckFile;
use App\Services\Mcp\FetchRemoteFile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * For an MCP tool that takes files. ChatGPT fills `files` with links it makes itself; any app can
 * send a small file in `content`. Every file is checked by its bytes before the tool sees it.
 *
 * Guide: docs/02-development/20-mcp-files.md.
 */
trait ReceivesMcpFiles
{
    /** Tells ChatGPT to put real files in `files`. Without it ChatGPT never passes one. */
    public function mergeMeta(array $baseArray): array
    {
        $this->setMeta('openai/fileParams', ['files']);

        return parent::mergeMeta($baseArray);
    }

    /** @return array<string, Type> */
    protected function fileSchema(JsonSchema $schema): array
    {
        $max = (int) config('mcp-files.max_files');

        return [
            // The four properties, and which two are required, are fixed by ChatGPT. Do not change them.
            'files' => $schema->array()->max($max)->items($schema->object([
                'download_url' => $schema->string()->required(),
                'file_id' => $schema->string()->required(),
                'mime_type' => $schema->string(),
                'file_name' => $schema->string(),
            ])->withoutAdditionalProperties())->description('Files passed by the app itself.'),
            'content' => $schema->array()->max($max)->items($schema->object([
                'name' => $schema->string()->description('With its ending, such as invoice.pdf.')->required(),
                'data' => $schema->string()->description('The file as base64. Only if you really have the bytes. Never a path.')->required(),
            ]))->description('Small files, when your app cannot pass `files`.'),
        ];
    }

    /** @return array<string, list<string>> */
    protected function fileRules(): array
    {
        $max = 'max:'.config('mcp-files.max_files');

        return [
            'files' => ['nullable', 'array', $max],
            'files.*.download_url' => ['required', 'string', 'max:8192'],
            'files.*.mime_type' => ['nullable', 'string', 'max:255'],
            'files.*.file_name' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'array', $max],
            'content.*.name' => ['required', 'string', 'max:255'],
            'content.*.data' => ['required', 'string'],
        ];
    }

    /**
     * All of them, or an ActionException with words for the person. Nothing is kept yet.
     *
     * @param  array<string, mixed>  $data  validated with fileRules()
     * @return list<IncomingFile>
     */
    protected function incomingFiles(array $data): array
    {
        $check = app(CheckFile::class);
        $fetch = app(FetchRemoteFile::class);

        return array_values([
            ...array_map(fn (array $file): IncomingFile => $check($fetch($file['download_url']), $file['file_name'] ?? null, $file['mime_type'] ?? null), $data['files'] ?? []),
            ...array_map(fn (array $file): IncomingFile => $check($this->decodeFile($file['data']), $file['name']), $data['content'] ?? []),
        ]);
    }

    private function decodeFile(string $data): string
    {
        $data = (string) preg_replace('/^data:[^,]{0,200};base64,/', '', trim($data));

        if (strlen($data) > (int) config('mcp-files.max_inline_bytes') * 1.4) {
            throw new ActionException(__('This file is too big to send as base64.'));
        }

        $content = base64_decode((string) preg_replace('/\s+/', '', $data), true);

        return $content !== false && $content !== '' ? $content : throw new ActionException(__('`data` is not base64.'));
    }
}
