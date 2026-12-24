<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        $serviceTypes = ['MOT', 'Service', 'Repair', 'Tire Change', 'Diagnostic', 'Check-up'];
        $statuses = ['Scheduled', 'Confirmed', 'In Progress', 'Completed', 'Cancelled', 'No Show'];

        return [
            'vehicle_id' => Vehicle::factory(),
            'customer_id' => fn (array $appointment) => Vehicle::query()->find($appointment['vehicle_id'])->customer_id,
            'company_id' => fn (array $appointment) => Vehicle::query()->find($appointment['vehicle_id'])->company_id,
            'service_type' => $this->faker->randomElement($serviceTypes),
            'date_time' => $this->faker->dateTimeBetween('now', '+30 days'),
            'duration_minutes' => $this->faker->randomElement([30, 45, 60, 90]),
            'status' => $this->faker->randomElement($statuses),
            'mechanic_assigned' => $this->faker->boolean(70) ? $this->faker->name : null,
            'notes' => $this->faker->boolean(40) ? $this->faker->sentence : null,
        ];
    }
}
