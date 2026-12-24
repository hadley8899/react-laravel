<?php

namespace App\Services\Vehicle;

use App\Models\Vehicle;
use Exception;

class VehicleUpdateService extends VehicleService
{
    /**
     * @throws Exception
     */
    public static function update(array $validated, Vehicle $vehicle): Vehicle
    {
        $validated = self::modifyTheValidatedData($validated, $vehicle->company_id);

        $vehicle->update($validated);

        return $vehicle;
    }
}
