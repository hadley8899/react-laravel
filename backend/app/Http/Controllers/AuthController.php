<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptInvitationRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\User;
use App\Notifications\NewUserRegistered;
use App\Notifications\PasswordUpdatedNotification;
use App\Services\Auth\SignInService;
use App\Services\Auth\UserSessionService;
use Database\Seeders\CompanyVariableSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;

class AuthController
{
    /**
     * @throws ValidationException
     */
    public function login(LoginRequest $request, SignInService $signIn): JsonResponse
    {
        $user = $signIn->attempt($request->validated('email'), $request->validated('password'), $request->validated('code'));

        if ($user === null) {
            return response()->json(['requires_two_factor' => true])->header('Cache-Control', 'no-store');
        }

        $user->load(['company', 'roles']);

        return response()->json([
            'user' => new UserResource($user),
            'token' => $user->createToken(UserSessionService::SESSION_TOKEN)->plainTextToken,
        ])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user?->currentAccessToken();

        if ($currentToken instanceof PersonalAccessToken) {
            $currentToken->delete();
        } elseif ($user && $request->bearerToken()) {
            $bearerToken = PersonalAccessToken::findToken($request->bearerToken());

            if ($bearerToken?->tokenable?->is($user)) {
                $bearerToken->delete();
            }
        }

        return response()->json(['message' => 'Logged out successfully']);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        return DB::transaction(static function () use ($request) {
            if ($request->filled('company_code')) {
                $company = Company::query()->where('company_code', $request->company_code)->firstOrFail();
                $userStatus = 'pending';
                $userRole = 'User';
            } else {
                $company = Company::query()->create([
                    'name' => $request->company_name,
                    'email' => $request->email,
                    'setup_complete' => false,
                    // For a free trial, set 'trial_ends_at' here. AccountAccess refuses sign-in once it has passed.
                ]);
                $userStatus = 'active';
                $userRole = 'Admin';
                (new CompanyVariableSeeder($company->id))->run();
            }
            Role::findOrCreate($userRole);
            $user = User::query()->create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'company_id' => $company->id,
                'status' => $userStatus,
            ]);
            $user->assignRole($userRole);
            if ($userStatus === 'pending') {
                $admins = $company->users()->permission('manage_users')->where('status', 'active')->get();
                Notification::send($admins, new NewUserRegistered($user, $company));
            }
            event(new Registered($user));

            return response()->json([
                'success' => true,
                'company_code' => $company->company_code,
                'message' => $userStatus === 'active'
                    ? 'Company created! You’re the owner—invite your team from Settings.'
                    : 'Registration submitted. An admin will approve your account shortly.',
            ], 201);
        });
    }

    public function verifyEmail(Request $request): RedirectResponse
    {
        // From the route we have the id and hash
        $id = $request->route('id');
        $hash = $request->route('hash');

        $user = User::query()->find($id);
        $frontendUrl = config('app.frontend_url');

        // The hash alone could be worked out by anyone who knows the address, so the link's signature counts too.
        if ($user === null || ! $request->hasValidSignature()) {
            return redirect($frontendUrl.'/login?verified='.($user?->hasVerifiedEmail() ? '1' : '0'));
        }

        if ($user->hasVerifiedEmail()) {
            return redirect($frontendUrl.'/login?verified=1');
        }

        // Make sure the hash is valid
        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            return redirect($frontendUrl.'/login?verified=0');
        }

        if ($user->markEmailAsVerified()) {
            return redirect($frontendUrl.'/login?verified=1');
        }

        return redirect($frontendUrl.'/login?verified=0');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        // The answer is the same for an unknown address, so this cannot be used to find out who has an account.
        Password::broker()->sendResetLink($request->only('email'));

        return response()->json(['message' => 'If that address has an account, we have emailed it a link.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'string', PasswordRule::default(), 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            static function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                app(UserSessionService::class)->endAll($user);

                // Send password updated notification
                $user->notify(new PasswordUpdatedNotification);

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => 'Password has been reset successfully'])
            : response()->json(['message' => __($status)], 400);
    }

    public function acceptInvitation(AcceptInvitationRequest $request): JsonResponse
    {
        $user = User::query()
            ->where('invitation_token', $request->token)
            ->where('status', 'invited')
            ->firstOrFail();

        $user->forceFill([
            'password' => Hash::make($request->password),
            'invitation_token' => null,
            'status' => 'active',
            'email_verified_at' => now(),              // save a click
        ])->save();

        return response()->json([
            'message' => 'Invitation accepted – you can sign in now.',
        ]);
    }
}
