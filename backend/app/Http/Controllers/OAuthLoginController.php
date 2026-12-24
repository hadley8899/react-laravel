<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureOAuthSessionIsCurrent;
use App\Http\Requests\LoginRequest;
use App\Services\Auth\SignInService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class OAuthLoginController extends Controller
{
    public function show(): Response
    {
        return response()->view('oauth.login')->header('X-Frame-Options', 'DENY');
    }

    /**
     * @throws ValidationException
     */
    public function login(LoginRequest $request, SignInService $signIn): RedirectResponse
    {
        $user = $signIn->attempt($request->validated('email'), $request->validated('password'), $request->validated('code'));

        if ($user === null) {
            throw ValidationException::withMessages(['code' => ['Enter your two-factor code.']]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(EnsureOAuthSessionIsCurrent::KEY, EnsureOAuthSessionIsCurrent::stamp($user));

        return redirect()->intended(route('login'))->with('signedIn', true);
    }

    /**
     * "Not you?" on the approval page: sign out and come back to the same approval afterwards.
     */
    public function logout(Request $request): RedirectResponse
    {
        $returnTo = url()->previous();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('url.intended', $returnTo);

        return redirect()->route('login');
    }
}
