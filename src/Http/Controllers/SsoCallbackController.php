<?php

namespace Company\AuthClient\Http\Controllers;

use Company\AuthClient\SSOClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class SsoCallbackController
{
    public function __invoke(Request $request, SSOClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);
        $expectedState = (string) $request->session()->pull('sso.state');
        abort_unless($expectedState !== '' && hash_equals($expectedState, $validated['state']), 419);
        try {
            $profile = $client->validate($validated['token']);
        } catch (Throwable $exception) {
            Log::warning('SSO callback exchange failed.', ['exception' => $exception::class]);

            return redirect('/')->withErrors(['sso' => 'Authentication could not be completed. Please try again.']);
        }

        $request->session()->put([
            'sso.user' => $profile['user'],
            'sso.roles' => $profile['roles'] ?? [],
            'sso.permissions' => $profile['permissions'] ?? [],
            'sso.session_grant' => $profile['session_grant'],
            'sso.validated_at' => now()->timestamp,
        ]);
        $request->session()->regenerate();

        return redirect()->to($request->session()->pull('sso.intended', '/'));
    }
}
