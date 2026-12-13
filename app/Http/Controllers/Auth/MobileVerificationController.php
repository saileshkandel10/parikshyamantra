<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\MobileOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MobileVerificationController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Auth/VerifyMobile', [
            'phone' => $request->user()->phone,
            'phoneVerified' => $request->user()->phone_verified_at !== null,
        ]);
    }

    public function send(Request $request, MobileOtpService $otp): RedirectResponse
    {
        if ($request->user()->phone_verified_at !== null) {
            return back()->with('success', 'Your mobile number is already verified.');
        }

        $otp->send($request->user());

        return back()->with('success', 'A verification code has been sent to your mobile number.');
    }

    public function verify(Request $request, MobileOtpService $otp): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $otp->verify($request->user(), $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'The code is invalid or has expired. Request a new code and try again.',
            ]);
        }

        return redirect()->route('profile.show')
            ->with('success', 'Your mobile number has been verified.');
    }
}
