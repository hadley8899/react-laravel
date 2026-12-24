<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\ContactCustomVariable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactCustomVariable>
 */
class ContactCustomVariableFactory extends Factory
{
    public function definition(): array
    {
        $name = $this->faker->unique()->word();

        return [
            'company_id' => Company::factory(),
            'friendly_name' => ucfirst($name),
            'key' => strtoupper($name),
            'type' => 'text',
        ];
    }
}
