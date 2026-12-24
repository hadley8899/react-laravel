<?php

namespace App\Services\PublicApi;

/** Turns the reference into an OpenAPI file, for tools such as Postman and code generators. */
class OpenApi
{
    /**
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        $paths = [];
        $tags = [];
        foreach (ApiReference::groups() as $group) {
            $tags[] = ['name' => $group['title'], 'description' => $group['intro']];
            foreach ($group['endpoints'] as $endpoint) {
                $paths[$endpoint['path']][strtolower($endpoint['method'])] = self::operation($endpoint, $group['title']);
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('app.name').' API', 'version' => '1',
                'description' => 'Full guide: '.config('public_api.url'),
                'contact' => ['name' => config('app.name'), 'email' => config('public_api.support_email')],
            ],
            'servers' => [['url' => config('public_api.url')]],
            'security' => [['apiKey' => []]],
            'tags' => $tags,
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'An API key made in the app, under API keys.']],
                'schemas' => ['Error' => [
                    'type' => 'object', 'required' => ['error', 'request_id'],
                    'properties' => [
                        'error' => ['type' => 'object', 'required' => ['code', 'message'], 'properties' => [
                            'code' => ['type' => 'string', 'enum' => array_column(ApiReference::errors(), 1)],
                            'message' => ['type' => 'string'],
                            'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        ]],
                        'request_id' => ['type' => 'string'],
                    ],
                ]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $endpoint
     * @return array<string, mixed>
     */
    private static function operation(array $endpoint, string $tag): array
    {
        $example = ['content' => ['application/json' => ['schema' => self::shapeOf($endpoint['response']), 'example' => $endpoint['response']]]];
        $responses = [(string) $endpoint['status'] => ['description' => 'It worked.'] + $example];
        if ($endpoint['status'] === 201) {
            $responses['200'] = ['description' => 'It already existed, and was updated or left unchanged.'] + $example;
        }
        $responses['default'] = ['description' => 'It did not work.', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];

        $operation = [
            'operationId' => lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $endpoint['id'])))),
            'tags' => [$tag], 'summary' => $endpoint['title'],
            'description' => implode("\n\n", [...$endpoint['about'], ...$endpoint['notes'], ...($endpoint['ability'] ? ["The key needs `{$endpoint['ability']}`."] : [])]),
        ];
        if (isset($endpoint['example_id'])) {
            $operation['parameters'] = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid'], 'example' => $endpoint['example_id']]];
        }
        if ($endpoint['body'] !== null) {
            $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => self::bodySchema($endpoint['details']), 'example' => $endpoint['body']]]];
        }

        return $operation + ['responses' => $responses];
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: bool, 3: string}>  $details
     * @return array<string, mixed>
     */
    private static function bodySchema(array $details, string $prefix = ''): array
    {
        $schema = ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
        foreach ($details as [$name, $type, $required, $about]) {
            $key = $prefix === '' || str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : '';
            if ($key === '' || str_contains($key, '.')) {
                continue;
            }
            $property = match ($type) {
                'object' => self::objectSchema($details, $name.'.'),
                'list of objects' => ['type' => 'array', 'items' => self::objectSchema($details, $name.'[].')],
                'list of strings' => ['type' => 'array', 'items' => ['type' => 'string']],
                'date' => ['type' => 'string', 'description' => 'ISO 8601'],
                default => ['type' => $type],
            };
            $schema['properties'][$key] = ['description' => $about] + $property;
            if ($required) {
                $schema['required'][] = $key;
            }
        }

        return $schema;
    }

    /**
     * An object with no listed details, such as `properties`, can hold anything.
     *
     * @param  array<int, array{0: string, 1: string, 2: bool, 3: string}>  $details
     * @return array<string, mixed>
     */
    private static function objectSchema(array $details, string $prefix): array
    {
        $schema = self::bodySchema($details, $prefix);

        return $schema['properties'] === [] ? ['type' => 'object', 'additionalProperties' => true] : $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function shapeOf(mixed $value): array
    {
        return match (true) {
            is_array($value) && array_is_list($value) => ['type' => 'array', 'items' => isset($value[0]) && ! is_array($value[0]) ? self::shapeOf($value[0]) : ['type' => 'object']],
            is_array($value) => ['type' => 'object', 'properties' => array_map(self::shapeOf(...), $value)],
            is_bool($value) => ['type' => 'boolean'],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            $value === null => ['description' => 'Can be null.'],
            default => ['type' => ['string', 'null']],
        };
    }
}
