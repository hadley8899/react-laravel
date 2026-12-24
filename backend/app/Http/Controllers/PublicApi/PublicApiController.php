<?php

namespace App\Http\Controllers\PublicApi;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\PublicApi\ApiErrors;
use App\Services\PublicApi\ApiException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

abstract class PublicApiController extends Controller
{
    protected function company(Request $request): Company
    {
        return $request->user()->company;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function saved(string $result, array $data): JsonResponse
    {
        return response()->json(['result' => $result, 'data' => $data], $result === 'created' ? 201 : 200);
    }

    /**
     * Saves each item by itself, so one bad item does not stop the rest.
     *
     * @param  string  $label  The detail repeated in each result, so a caller can match them up
     * @param  Closure(mixed): array{0: string, 1: string}  $save  Saves one item and returns the result and its ID
     */
    protected function batch(Request $request, string $key, string $label, Closure $save): JsonResponse
    {
        $items = $request->json($key);
        $limit = config('public_api.batch_size');
        if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > $limit) {
            throw new ApiException('invalid_request', "Send between 1 and {$limit} items in \"{$key}\".", 422, [$key => ["Send a list of 1 to {$limit} items."]]);
        }

        $results = [];
        $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => 0];
        foreach ($items as $index => $item) {
            $name = is_array($item) && is_scalar($item[$label] ?? null) ? (string) $item[$label] : null;
            $line = ['index' => $index, $label => $name];
            try {
                [$result, $id] = $save($item);
                $results[] = $line + ['result' => $result, 'id' => $id];
            } catch (Throwable $error) {
                [$status, $details] = ApiErrors::describe($error);
                if ($status >= 500) {
                    report($error);
                }
                $result = 'failed';
                $results[] = $line + ['result' => $result, 'error' => $details];
            }
            $summary[$result]++;
        }

        return response()->json(['summary' => $summary, 'results' => $results]);
    }
}
