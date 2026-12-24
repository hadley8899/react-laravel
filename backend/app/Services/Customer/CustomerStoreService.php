<?php

namespace App\Services\Customer;

use App\Models\Customer;

class CustomerStoreService extends CustomerService
{
    public static function storeCustomer(array $validated): Customer
    {
        $customer = Customer::query()->create($validated);

        return $customer->fresh();
    }
}
