<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Every tool gets its user, permission check and company scope from here. A record in another company
 * gives the same message as one that does not exist.
 */
abstract class AppTool extends Tool
{
    protected const PER_PAGE = 25;

    /**
     * The signed-in person as the app's own User, because the token resolves to McpUser, which has no roles.
     */
    protected function user(Request $request, ?string $permission = null): User
    {
        $user = User::query()->findOrFail($request->user()->getAuthIdentifier());

        if ($permission !== null && ! $user->can($permission)) {
            $this->fail('permission', 'Your role does not allow this.');
        }

        return $user;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * @param  callable(mixed): array<string, mixed>  $present
     */
    protected function page(LengthAwarePaginator $page, string $key, callable $present): Response
    {
        return Response::json([
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
            $key => collect($page->items())->map($present)->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function pageSchema(JsonSchema $schema): array
    {
        return ['page' => $schema->integer()->description('Page number, starting at 1.')];
    }

    /**
     * Escapes LIKE wildcards so a search for "50%" means just that.
     */
    protected function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
