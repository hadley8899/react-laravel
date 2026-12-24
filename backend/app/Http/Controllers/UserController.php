<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\ChangePasswordRequest;
use App\Http\Requests\User\UpdateUserPreferencesRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\UserSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function user(): UserResource
    {
        $user = auth()->user();

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $validated = $request->validated();

        if ($request->hasFile('avatar')) {

            if ($user->avatar_path) {
                Storage::delete($user->avatar_path);
            }

            $path = $request->file('avatar')?->store('avatars', 'public');
            $validated['avatar_path'] = $path;
        }

        $user->update($validated);

        return new UserResource($user->fresh());
    }

    /**
     * Change the user's password.
     *
     * @throws ValidationException
     */
    public function changePassword(ChangePasswordRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();

        // Verify the current password
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        // Update the password
        $user->password = Hash::make($validated['password']);
        $user->save();
        // The authenticated instance holds the current token; the route-bound one does not.
        app(UserSessionService::class)->endOthers($request->user());

        return response()->json(['message' => 'Password changed successfully']);
    }

    public function updatePreferences(UpdateUserPreferencesRequest $req, User $user): UserResource
    {
        $user->update($req->validated());

        return new UserResource($user->fresh());
    }
}
