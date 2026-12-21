<?php

declare(strict_types=1);

use App\Concerns\ReceivesMcpFiles;
use App\Contracts\HostResolver;
use App\DataTransferObjects\IncomingFile;
use App\Exceptions\ActionException;
use App\Services\Mcp\CheckFile;
use App\Services\Mcp\FetchRemoteFile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\Tool;

class TakesFilesTool extends Tool
{
    use ReceivesMcpFiles;

    public function schema(JsonSchema $schema): array
    {
        return $this->fileSchema($schema);
    }

    /** @return list<IncomingFile> */
    public function take(array $data): array
    {
        return $this->incomingFiles(validator($data, $this->fileRules())->validate());
    }
}

function mcpPng(): string
{
    ob_start();
    imagepng(imagecreatetruecolor(10, 10));

    return (string) ob_get_clean();
}

function hostResolvesTo(string ...$addresses): void
{
    app()->bind(HostResolver::class, fn () => new class($addresses) implements HostResolver
    {
        public function __construct(private array $addresses) {}

        public function addresses(string $host): array
        {
            return $this->addresses;
        }
    });
}

function fetchMcpFile(string $url): string
{
    return app(FetchRemoteFile::class)($url);
}

it('tells ChatGPT which field takes files, in the shape it needs', function () {
    $tool = (new TakesFilesTool)->toArray();

    expect($tool['_meta']['openai/fileParams'])->toBe(['files'])
        ->and($tool['inputSchema']['properties']['files']['items']['required'])->toBe(['download_url', 'file_id'])
        ->and(array_keys($tool['inputSchema']['properties']['files']['items']['properties']))->toBe(['download_url', 'file_id', 'mime_type', 'file_name']);
});

it('takes files from ChatGPT and in base64', function () {
    hostResolvesTo('20.60.0.1');
    Http::fake(['*' => Http::response(mcpPng())]);

    [$linked, $inline] = (new TakesFilesTool)->take([
        'files' => [['download_url' => 'https://files.oaiusercontent.com/a?sig=x', 'file_id' => 'f1', 'file_name' => 'a.png']],
        'content' => [['name' => 'b.png', 'data' => base64_encode(mcpPng())]],
    ]);

    expect($linked->mime)->toBe('image/png')->and($inline->name)->toBe('b.png')
        ->and($inline->asUpload(fn (UploadedFile $file) => $file->getClientOriginalName()))->toBe('b.png');
});

it('gets files from every place ChatGPT keeps them', function (string $host) {
    hostResolvesTo('20.60.0.1');
    Http::fake(['*' => Http::response('bytes')]);

    expect(fetchMcpFile("https://{$host}/file?sig=x"))->toBe('bytes');
})->with([
    'files.oaiusercontent.com', 'files.openai.com', 'chatgpt.com', 'oaisdmntpreastus3.blob.core.windows.net',
    'oaisdmntpraustraliaeast.blob.core.windows.net', 'oaisdmntprindiasocentral.blob.core.windows.net',
]);

it('never asks any other host, or in another way than https', function (string $url) {
    hostResolvesTo('20.60.0.1');
    Http::fake();

    expect(fn () => fetchMcpFile($url))->toThrow(ActionException::class);
    Http::assertNothingSent();
})->with([
    'https://example.com/x', 'http://files.openai.com/x', 'https://files.openai.com:8443/x', 'https://u:p@files.openai.com/x',
    'https://169.254.169.254/latest/meta-data', 'file:///etc/passwd', 'https://eviloaiusercontent.com/x', 'https://files.openai.com.evil.test/x',
    'https://evil.blob.core.windows.net/x', 'https://oaisdmntpr.evil.blob.core.windows.net/x', 'https://oaisdmntpreastus3.blob.core.windows.net.evil.test/x',
]);

it('never connects to a private address, whatever DNS says', function (string $address) {
    hostResolvesTo('20.60.0.1', $address);
    Http::fake();

    expect(fn () => fetchMcpFile('https://files.openai.com/x'))->toThrow(ActionException::class);
    Http::assertNothingSent();
})->with(['127.0.0.1', '10.0.0.5', '192.168.1.1', '169.254.169.254', '::1', 'fd00::1', '::ffff:10.0.0.1']);

it('checks each redirect again', function () {
    hostResolvesTo('20.60.0.1');
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://169.254.169.254/secret'])]);

    expect(fn () => fetchMcpFile('https://files.openai.com/x'))->toThrow(ActionException::class);
    Http::assertSentCount(1);
});

// Http::fake() never reaches Guzzle's cURL handler, which refuses cURL options it manages itself.
it('gives Guzzle only the cURL option it accepts, and stays on https', function () {
    hostResolvesTo('20.60.0.1');
    $sent = [];
    Http::fake(function ($request, array $options) use (&$sent) {
        $sent = $options;

        return Http::response('bytes');
    });

    fetchMcpFile('https://files.openai.com/x');

    expect($sent['protocols'])->toBe(['https'])
        ->and($sent['curl'])->toBe([CURLOPT_RESOLVE => ['files.openai.com:443:20.60.0.1']]);
});

it('goes by the bytes, not by what the file says it is', function (string $content, string $name, ?string $claimed) {
    expect(fn () => (new CheckFile)($content, $name, $claimed))->toThrow(ActionException::class);
})->with([
    'a script named as a picture' => ['<?php echo 1;', 'a.png', 'image/png'],
    'a picture named as a PDF' => [fn () => mcpPng(), 'a.pdf', null],
    'a wrong claimed type' => [fn () => mcpPng(), 'a.png', 'application/pdf'],
    'nothing' => ['', 'a.png', null],
]);
