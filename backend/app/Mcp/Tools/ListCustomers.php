<?php

namespace App\Mcp\Tools;

use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Customers in the company, 25 per page, by name. Search by name or email address, or filter by tag.')]
#[IsReadOnly(true)]
#[IsOpenWorld(false)]
class ListCustomers extends AppTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request, 'view_customers');
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'tag' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $customers = Customer::query()->where('company_id', $user->company_id)
            ->with('tags:id,name')
            ->when($data['search'] ?? null, fn ($query, $search) => $query->whereAny(['first_name', 'last_name', 'email'], 'like', $this->like($search)))
            ->when($data['tag'] ?? null, fn ($query, $tag) => $query->whereHas('tags', fn ($tags) => $tags->where('name', $tag)))
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->paginate(self::PER_PAGE, page: (int) ($data['page'] ?? 1));

        return $this->page($customers, 'customers', fn (Customer $customer): array => [
            'uuid' => $customer->uuid,
            'name' => trim($customer->first_name.' '.$customer->last_name),
            'email' => $customer->email,
            'status' => $customer->status,
            'tags' => $customer->tags->pluck('name'),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a name or email address'),
            'tag' => $schema->string()->description('The exact name of a tag'),
            ...$this->pageSchema($schema),
        ];
    }
}
