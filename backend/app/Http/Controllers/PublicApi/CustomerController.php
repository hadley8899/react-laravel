<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\Customer;
use App\Services\PublicApi\ApiException;
use App\Services\PublicApi\ApiRules;
use App\Services\PublicApi\ApiShapes;
use App\Services\PublicApi\CustomerWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The worked example of a public API resource. Copy its shape for the next one. */
class CustomerController extends PublicApiController
{
    public function __construct(private readonly CustomerWriter $writer) {}

    public function store(Request $request): JsonResponse
    {
        [$result, $customer] = $this->writer->save($this->company($request), $request->json()->all());

        return $this->saved($result, ApiShapes::customer($customer));
    }

    public function batchStore(Request $request): JsonResponse
    {
        return $this->batch($request, 'customers', 'email', function (mixed $item) use ($request): array {
            [$result, $customer] = $this->writer->save($this->company($request), $item);

            return [$result, $customer->uuid];
        });
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = ApiRules::check($request->json()->all(), ApiRules::customerLookup());

        return $this->found($request, 'email', $data['email']);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->found($request, 'uuid', $id);
    }

    /**
     * Another company's customer looks the same as one that does not exist.
     */
    private function found(Request $request, string $column, string $value): JsonResponse
    {
        $customer = Customer::query()->where('company_id', $this->company($request)->id)->where($column, $value)->first()
            ?? throw new ApiException('customer_not_found', 'No customer matches.', 404);

        return response()->json(['data' => ApiShapes::customer($customer)]);
    }
}
