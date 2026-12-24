<?php

namespace App\Services\PublicApi;

/**
 * The one description of the public API. The documentation page and openapi.json are both made from it, and
 * PublicApiReferenceTest sends every example here to the real API, so what we publish keeps matching what it does.
 *
 * Details are [name, type, required, what it is]. A dot goes inside an object and [] inside a list.
 *
 * @phpstan-type Detail array{0: string, 1: string, 2: bool, 3: string}
 */
class ApiReference
{
    private const string CUSTOMER_ID = '9c1f5f0e-6f0b-4c36-8d5b-3b1c6b0c7a11';

    /**
     * @return array<int, array{id: string, title: string, intro: string, endpoints: array<int, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return [
            [
                'id' => 'account', 'title' => 'Your account', 'intro' => 'Check that a key works.',
                'endpoints' => [self::account()],
            ],
            [
                'id' => 'customers', 'title' => 'Customers',
                'intro' => 'A customer is found by their email address, so sending the same person again updates them.',
                'endpoints' => [self::saveCustomer(), self::saveCustomers(), self::lookUpCustomer(), self::getCustomer()],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function endpoints(): array
    {
        return array_merge(...array_column(self::groups(), 'endpoints'));
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string}> Status, code and what to do
     */
    public static function errors(): array
    {
        return [
            [400, 'invalid_json', 'The body is not valid JSON.'],
            [400, 'bad_request', 'The request could not be understood.'],
            [401, 'missing_key', 'No API key was sent.'],
            [401, 'invalid_key', 'The key is wrong or has been deleted.'],
            [401, 'expired_key', 'The key has passed its end date. Create a new one.'],
            [403, 'key_not_allowed', 'The key does not have the ability this needs. Create one that does.'],
            [403, 'owner_not_allowed', 'The person who made the key may not do this.'],
            [403, 'account_not_active', 'The account is not active, or its free trial has ended.'],
            [403, 'key_owner_moved', 'The person who made the key has moved to another business.'],
            [404, 'not_found', 'There is nothing at this address.'],
            [404, 'customer_not_found', 'No customer matches.'],
            [405, 'method_not_allowed', 'The address is right but the method (GET or POST) is wrong.'],
            [413, 'too_large', 'The request is too big. Send fewer items at once.'],
            [415, 'json_required', 'Send the header Content-Type: application/json.'],
            [422, 'invalid_request', 'Something is missing or wrong. "fields" says what.'],
            [429, 'rate_limited', 'Too many requests. Wait for the seconds given in Retry-After.'],
            [500, 'server_error', 'Something went wrong on our side. Try again later.'],
            [503, 'unavailable', 'We are updating the service. Try again in a minute.'],
        ];
    }

    /** @return array<string, mixed> */
    private static function account(): array
    {
        return [
            'id' => 'get-account', 'method' => 'GET', 'path' => '/v1/account', 'title' => 'Check your key',
            'about' => ['Shows which business a key belongs to and what it can do. Any working key can use this, so it is a good first test.'],
            'ability' => null, 'details' => [], 'body' => null, 'status' => 200,
            'response' => ['data' => [
                'business' => 'Paper & Pine',
                'key' => ['name' => 'Webstore', 'can' => ['customers:read', 'customers:write'], 'expires_at' => null],
                'requests_per_minute' => config('public_api.requests_per_minute'),
            ]],
            'notes' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function saveCustomer(): array
    {
        return [
            'id' => 'save-customer', 'method' => 'POST', 'path' => '/v1/customers', 'title' => 'Add or update a customer',
            'about' => ['Adds the customer if they are new and updates them if not. Anything you leave out stays as it is. Send null to clear a phone number or address.'],
            'ability' => 'customers:write', 'details' => self::customerDetails(), 'status' => 201,
            'body' => ['email' => 'sam@example.com', 'first_name' => 'Sam', 'last_name' => 'Taylor', 'phone' => '01632 960144', 'tags' => ['Trade customer']],
            'response' => ['result' => 'created', 'data' => self::customer()],
            'notes' => ['`result` is `created` (status 201), `updated` or `unchanged` (both status 200).'],
        ];
    }

    /** @return array<string, mixed> */
    private static function saveCustomers(): array
    {
        return self::batchOf('customers', 'save-customers', 'Add or update many customers', 'customers:write', self::customerDetails(), [
            ['email' => 'sam@example.com', 'phone' => '01632 960145'],
            ['email' => 'not-an-email'],
        ], 'email', self::CUSTOMER_ID, 'updated', ['email' => ['The email field must be a valid email address.']]);
    }

    /** @return array<string, mixed> */
    private static function lookUpCustomer(): array
    {
        return [
            'id' => 'look-up-customer', 'method' => 'POST', 'path' => '/v1/customers/lookup', 'title' => 'Look up a customer',
            'about' => ['Finds one customer by their email address.', 'This is a POST so that email addresses stay out of web addresses and server logs. It does not change anything.'],
            'ability' => 'customers:read', 'details' => [['email', 'string', true, 'Their email address.']], 'body' => ['email' => 'sam@example.com'], 'status' => 200,
            'response' => ['data' => self::customer()], 'notes' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function getCustomer(): array
    {
        return [
            'id' => 'get-customer', 'method' => 'GET', 'path' => '/v1/customers/{id}', 'title' => 'Get a customer by ID',
            'about' => ['Gets one customer using the `id` we returned when you saved them.'],
            'ability' => 'customers:read', 'details' => [], 'body' => null, 'status' => 200, 'example_id' => self::CUSTOMER_ID,
            'response' => ['data' => self::customer()], 'notes' => [],
        ];
    }

    /**
     * @param  array<int, Detail>  $details
     * @param  array{0: array<string, mixed>, 1: array<string, mixed>}  $items  One that works and one that does not
     * @param  array<string, array<int, string>>  $fields
     * @return array<string, mixed>
     */
    private static function batchOf(string $key, string $id, string $title, string $ability, array $details, array $items, string $label, string $savedId, string $result, array $fields): array
    {
        $limit = config('public_api.batch_size');

        return [
            'id' => $id, 'method' => 'POST', 'path' => "/v1/{$key}/batch", 'title' => $title,
            'about' => [
                "Sends up to {$limit} at once. Each item takes the same details as a single one.",
                'Items are saved one by one, so a bad item does not stop the rest. The response is 200 even when some fail: always check `summary.failed`.',
            ],
            'ability' => $ability,
            'details' => [[$key, 'list of objects', true, "1 to {$limit} items."], ...array_map(fn (array $detail): array => ["{$key}[].{$detail[0]}", ...array_slice($detail, 1)], $details)],
            'show_details' => 1,
            'body' => [$key => $items], 'status' => 200,
            'response' => [
                'summary' => array_merge(['created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => 1], [$result => 1]),
                'results' => [
                    ['index' => 0, $label => $items[0][$label], 'result' => $result, 'id' => $savedId],
                    ['index' => 1, $label => $items[1][$label], 'result' => 'failed', 'error' => [
                        'code' => 'invalid_request', 'message' => 'Some of the details are missing or wrong. See "fields".', 'fields' => $fields,
                    ]],
                ],
            ],
            'notes' => [],
        ];
    }

    /** @return array<int, Detail> */
    private static function customerDetails(): array
    {
        return [
            ['email', 'string', true, 'Their email address, which is how we know them.'],
            ['first_name', 'string', false, 'Needed for a new customer.'],
            ['last_name', 'string', false, 'Needed for a new customer.'],
            ['phone', 'string', false, 'Up to 20 characters.'],
            ['address', 'string', false, 'Their postal address.'],
            ['status', 'string', false, '`Active` or `Inactive`. A new customer is `Active`.'],
            ['tags', 'list of strings', false, 'Tags to add. New tags are created. Tags the customer already has stay.'],
        ];
    }

    /** @return array<string, mixed> */
    private static function customer(): array
    {
        return [
            'id' => self::CUSTOMER_ID, 'email' => 'sam@example.com', 'first_name' => 'Sam', 'last_name' => 'Taylor',
            'phone' => '01632 960144', 'address' => null, 'status' => 'Active', 'tags' => ['Trade customer'],
            'created_at' => '2026-12-01T09:30:00Z', 'updated_at' => '2026-12-01T09:30:00Z',
        ];
    }
}
