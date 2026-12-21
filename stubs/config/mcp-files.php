<?php

/*
| Files an AI app passes to an MCP tool (App\Concerns\ReceivesMcpFiles).
| See docs/02-development/20-mcp-files.md.
*/
return [

    // Largest file, in bytes.
    'max_bytes' => (int) env('MCP_FILES_MAX_BYTES', 12 * 1024 * 1024),

    // Largest file sent as base64 inside a tool call. The AI app has to write every letter of it.
    'max_inline_bytes' => (int) env('MCP_FILES_MAX_INLINE_BYTES', 2 * 1024 * 1024),

    'max_files' => 10,

    /*
    | The only hosts a file may be fetched from: where ChatGPT keeps the files it passes to a tool.
    | A leading dot covers every name under it. `*` stands for letters and digits, never a dot.
    | ChatGPT has one Azure account per region (oaisdmntpreastus3, oaisdmntpraustraliaeast ...).
    | Never shorten that to *.blob.core.windows.net: anyone can rent a name there.
    */
    'hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'MCP_FILES_HOSTS',
        '.oaiusercontent.com,chatgpt.com,files.openai.com,oaisdmntpr*.blob.core.windows.net',
    ))))),

    'timeout' => 20,

];
