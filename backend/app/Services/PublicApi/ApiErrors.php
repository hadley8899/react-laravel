<?php

namespace App\Services\PublicApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Every public API error has the same shape, and an unexpected one never shows its details. */
class ApiErrors
{
    public static function render(Throwable $error, Request $request): JsonResponse
    {
        [$status, $body] = self::describe($error);

        return response()->json(
            ['error' => $body, 'request_id' => $request->attributes->get('public_api_request_id')],
            $status,
            $error instanceof HttpExceptionInterface ? $error->getHeaders() : [],
        );
    }

    /**
     * @return array{0: int, 1: array{code: string, message: string, fields?: array<string, array<int, string>>}}
     */
    public static function describe(Throwable $error): array
    {
        if ($error instanceof ApiException) {
            return [$error->status, ['code' => $error->errorCode, 'message' => $error->getMessage()] + ($error->fields ? ['fields' => $error->fields] : [])];
        }
        if ($error instanceof ValidationException) {
            return [422, ['code' => 'invalid_request', 'message' => 'Some of the details are missing or wrong. See "fields".', 'fields' => $error->errors()]];
        }
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;

        return [$status, match ($status) {
            404 => ['code' => 'not_found', 'message' => 'Nothing was found at this address.'],
            405 => ['code' => 'method_not_allowed', 'message' => 'This address does not accept that method.'],
            413 => ['code' => 'too_large', 'message' => 'The request is too large. Send fewer items at once.'],
            429 => ['code' => 'rate_limited', 'message' => 'Too many requests. Wait for the number of seconds in the Retry-After header.'],
            503 => ['code' => 'unavailable', 'message' => config('app.name').' is being updated. Try again in a minute.'],
            default => $status < 500
                ? ['code' => 'bad_request', 'message' => 'The request could not be understood.']
                : ['code' => 'server_error', 'message' => 'Something went wrong on our side. Try again, and send us the request ID if it keeps happening.'],
        }];
    }
}
