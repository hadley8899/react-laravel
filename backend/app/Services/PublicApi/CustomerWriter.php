<?php

namespace App\Services\PublicApi;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds a customer, or updates the one who already has the email address. */
class CustomerWriter
{
    /**
     * @return array{0: string, 1: Customer} "created", "updated" or "unchanged", and the customer
     *
     * @throws ValidationException
     */
    public function save(Company $company, mixed $item): array
    {
        $data = ApiRules::check($item, ApiRules::customer());

        return DB::transaction(function () use ($company, $data): array {
            // Locking the company stops two requests at once adding the same person twice.
            Company::query()->whereKey($company->id)->lockForUpdate()->first();
            $customer = Customer::query()->where('company_id', $company->id)->where('email', $data['email'])->first()
                ?? new Customer(['company_id' => $company->id, 'email' => $data['email'], 'status' => 'Active']);

            if (! $customer->exists) {
                $missing = array_filter(['first_name', 'last_name'], fn (string $name): bool => blank($data[$name] ?? null));
                if ($missing) {
                    throw ValidationException::withMessages(array_fill_keys($missing, ['A new customer needs this.']));
                }
            }

            $new = ! $customer->exists;
            $customer->fill($data);
            $changed = $customer->isDirty();
            $customer->save();

            return [$new ? 'created' : ($changed ? 'updated' : 'unchanged'), $customer->refresh()];
        });
    }
}
