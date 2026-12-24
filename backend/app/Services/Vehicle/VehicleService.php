<?php

namespace App\Services\Vehicle;

use App\Models\Customer;
use Exception;
use RuntimeException;

class VehicleService
{
    /**
     * @throws Exception
     */
    protected static function modifyTheValidatedData(array $validated, int $companyId): array
    {
        // From the validated data, We should have a customer_id, This is a UUID, So we need to get the raw id
        $customer = Customer::query()->where('company_id', $companyId)->where('uuid', $validated['customer_id'])->first();

        if ($customer === null) {
            throw new RuntimeException('Customer not found');
        }

        $validated['customer_id'] = $customer->id;
        // Uppercase the registration
        $validated['registration'] = strtoupper($validated['registration']);

        return $validated;
    }
}
