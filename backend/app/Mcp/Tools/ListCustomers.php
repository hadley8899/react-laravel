<?php

namespace App\Mcp\Tools;

use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Customers in the company, 25 per page, by name. Search by name or email address.')]
#[IsReadOnly(true)]
#[IsOpenWorld(false)]
class ListCustomers extends AppTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request, 'view_customers');
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $customers = Customer::query()->where('company_id', $user->company_id)
            ->when($data['search'] ?? null, fn ($query, $search) => $query->whereAny(['first_name', 'last_name', 'email'], 'like', $this->like($search)))
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->paginate(self::PER_PAGE, page: (int) ($data['page'] ?? 1));

        return $this->page($customers, 'customers', fn (Customer $customer): array => [
            'uuid' => $customer->uuid,
            'name' => trim($customer->first_name.' '.$customer->last_name),
            'email' => $customer->email,
            'status' => $customer->status,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a name or email address'),
            ...$this->pageSchema($schema),
        ];
    }
}
