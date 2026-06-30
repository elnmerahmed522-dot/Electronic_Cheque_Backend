<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    public function showLinkRequestForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        // We will just simulate success for this demo environment
        // In a real app, we would use:
        // $status = Password::sendResetLink($request->only('email'));

        return back()->with('status', 'We have emailed your password reset link!');
    }

    public function showResetForm(Request $request, $token = null)
    {
        return view('auth.reset-password')->with(
            ['token' => $token, 'email' => $request->email]
        );
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:8|confirmed',
        ]);

        // Simulate password reset
        $user = \App\Models\User::where('email', $request->email)->first();
        if ($user) {
            $user->update(['password' => \Illuminate\Support\Facades\Hash::make($request->password)]);
            return redirect()->route('login')->with('status', 'Your password has been reset!');
        }

        return back()->withErrors(['email' => 'We can\'t find a user with that email address.']);
    }
}
