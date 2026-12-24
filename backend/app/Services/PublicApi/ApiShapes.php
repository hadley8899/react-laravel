<?php

namespace App\Services\PublicApi;

use App\Models\Customer;
use Carbon\CarbonInterface;

/** How records look in the public API. Changing one of these can break somebody's program. */
class ApiShapes
{
    /** @return array<string, mixed> */
    public static function customer(Customer $customer): array
    {
        $customer->loadMissing('tags');

        return [
            'id' => $customer->uuid,
            'email' => $customer->email,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'status' => $customer->status,
            'tags' => $customer->tags->pluck('name')->sort()->values()->all(),
            'created_at' => self::date($customer->created_at),
            'updated_at' => self::date($customer->updated_at),
        ];
    }

    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
