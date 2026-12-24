<?php

namespace App\Mcp\Tools;

use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('One customer with their contact details and tags.')]
#[IsReadOnly(true)]
#[IsOpenWorld(false)]
class GetCustomer extends AppTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request, 'view_customers');
        $data = $request->validate(['customer' => ['required', 'uuid']]);
        $customer = Customer::query()->where('company_id', $user->company_id)->where('uuid', $data['customer'])->with('tags:id,name')->first()
            ?? $this->fail('customer', 'That customer was not found.');

        return Response::json([
            ...$customer->only(['uuid', 'first_name', 'last_name', 'email', 'phone', 'address', 'status']),
            'tags' => $customer->tags->pluck('name'),
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['customer' => $schema->string()->description('Customer uuid from list-customers')->required()];
    }
}
