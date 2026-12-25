<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $validated['email'] = strtolower(trim($validated['email']));

        $status = Password::sendResetLink($validated);

        if ($status === Password::RESET_LINK_THROTTLED) {
            return back()->withErrors(['email' => 'Please wait before requesting another reset link.']);
        }

        return back()->with('status', 'If an account exists for that email, a password reset link has been sent.');
    }
}
