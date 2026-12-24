<?php

namespace App\Services\Appointment;

use App\Models\Appointment;
use Illuminate\Database\Eloquent\Builder;

class AppointmentListService extends AppointmentService
{
    public static function listAppointments(int $companyId, ?string $serviceType = null, ?string $status = null, ?string $dateFrom = null, ?string $dateTo = null): Builder
    {
        $query = Appointment::with(['customer', 'vehicle'])
            ->where('company_id', $companyId);

        if ($serviceType) {
            $query->where('service_type', $serviceType);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($dateFrom) {
            $query->whereDate('date_time', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('date_time', '<=', $dateTo);
        }

        return $query->orderBy('date_time');
    }
}
