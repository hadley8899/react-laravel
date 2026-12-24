<?php

namespace App\Services\PublicApi;

/** The same request written for curl, PHP and JavaScript, so an example is only ever written once. */
class CodeSamples
{
    private const int JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * @param  array<string, mixed>  $endpoint
     * @return array<string, string>
     */
    public static function for(array $endpoint): array
    {
        $url = config('public_api.url').str_replace('{id}', $endpoint['example_id'] ?? '', $endpoint['path']);

        return ['curl' => self::curl($url, $endpoint['body']), 'PHP' => self::php($url, $endpoint['body']), 'JavaScript' => self::javaScript($url, $endpoint['body'])];
    }

    public static function json(mixed $value): string
    {
        return (string) json_encode($value, self::JSON);
    }

    /** @param  array<string, mixed>|null  $body */
    private static function curl(string $url, ?array $body): string
    {
        $lines = ["curl {$url}", '  -H "Authorization: Bearer $API_KEY"'];
        if ($body !== null) {
            $lines[] = '  -H "Content-Type: application/json"';
            $lines[] = "  -d '".str_replace("'", "'\\''", self::json($body))."'";
        }

        return implode(" \\\n", $lines);
    }

    /** @param  array<string, mixed>|null  $body */
    private static function php(string $url, ?array $body): string
    {
        $post = $body === null ? '' : "\n    CURLOPT_POSTFIELDS => json_encode(".self::indent(self::phpArray($body)).'),';
        $type = $body === null ? '' : "\n        'Content-Type: application/json',";

        return <<<CODE
        \$request = curl_init('{$url}');
        curl_setopt_array(\$request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . getenv('API_KEY'),{$type}
            ],{$post}
        ]);
        \$response = json_decode(curl_exec(\$request), true);
        \$status = curl_getinfo(\$request, CURLINFO_RESPONSE_CODE);
        CODE;
    }

    /** @param  array<string, mixed>|null  $body */
    private static function javaScript(string $url, ?array $body): string
    {
        $headers = '    Authorization: `Bearer ${process.env.API_KEY}`,'.($body === null ? '' : "\n    'Content-Type': 'application/json',");
        $method = $body === null ? '' : "  method: 'POST',\n";
        $send = $body === null ? '' : "\n  body: JSON.stringify(".str_replace("\n", "\n  ", preg_replace('/^( *)"([A-Za-z_]+)":/m', '$1$2:', str_replace('    ', '  ', self::json($body)))).'),';

        return "// Run this on your server, never in a web page.\nconst response = await fetch('{$url}', {\n{$method}  headers: {\n{$headers}\n  },{$send}\n});\nconst result = await response.json();";
    }

    private static function phpArray(mixed $value): string
    {
        if (! is_array($value)) {
            return $value === null ? 'null' : var_export($value, true);
        }
        $lines = array_map(
            fn (int|string $key, mixed $item): string => '    '.(is_int($key) ? '' : var_export($key, true).' => ').self::indent(self::phpArray($item)).',',
            array_keys($value), $value,
        );

        return "[\n".implode("\n", $lines)."\n]";
    }

    private static function indent(string $code): string
    {
        return str_replace("\n", "\n    ", $code);
    }
}
