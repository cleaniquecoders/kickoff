# Files over MCP

How an MCP tool takes a file from ChatGPT or another AI app, without the traps that cost us time.

## Use It

```php
use App\Concerns\ReceivesMcpFiles;

class UploadInvoiceTool extends Tool
{
    use ReceivesMcpFiles;

    public function schema(JsonSchema $schema): array
    {
        return ['title' => $schema->string()->required(), ...$this->fileSchema($schema)];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], ...$this->fileRules()]);

        try {
            foreach ($this->incomingFiles($data) as $file) {
                $file->asUpload(fn (UploadedFile $upload) => $invoice->addMedia($upload)->toMediaCollection('files'));
            }
        } catch (ActionException $e) {
            return Response::error($e->getMessage());
        }
        // ...
    }
}
```

Check the ability and the tenant first, as in every tool. The trait checks the file, not the person.

## Which Way In

| App | How the file arrives |
|---|---|
| ChatGPT | `files`: a link ChatGPT makes itself. We fetch it |
| Any | `content`: base64, 2 MB at most |
| Claude, larger files | Neither works well. Give the person a one-time upload page. Not in Kickoff: build it when the product needs it |

## What Is Checked

| Check | Where |
|---|---|
| Only listed hosts, https on 443, public address, address pinned, each redirect checked again | `FetchRemoteFile` |
| 12 MB at most, also when the size is not declared | `FetchRemoteFile`, `CheckFile` |
| The bytes decide the type: PDF, PNG, JPEG, WebP. Name and claimed type must agree | `CheckFile` |

## What Went Wrong Before

| What ChatGPT said | Cause | Kept away by |
|---|---|---|
| "Files cannot be fetched from oaisdmntpreastus3.blob.core.windows.net" | ChatGPT keeps files in its own Azure storage, one account per region | `oaisdmntpr*` in `config/mcp-files.php` |
| Internal error, nothing saved | Guzzle 8 refuses `CURLOPT_PROTOCOLS_STR`. `Http::fake()` never shows it | Guzzle's `protocols` option, and a test on the options sent |
| It never passes a file | The tool lacks `_meta["openai/fileParams"]` | `ReceivesMcpFiles` adds it |

Never widen the list to `*.blob.core.windows.net`: anyone can rent a name there. Someone could still rent
an unused name that starts with `oaisdmntpr`; the other checks apply to such a file.

ChatGPT's hosts are not documented and can change again. The error names the host: check it, then add it to
`MCP_FILES_HOSTS` or the config. After any change to `FetchRemoteFile`, **try one real upload from ChatGPT**.

## Cross-References

- [MCP Server and OAuth](19-mcp-oauth.md)
- [ChatGPT file inputs](https://developers.openai.com/apps-sdk/reference)
