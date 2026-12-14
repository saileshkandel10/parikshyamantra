<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        // Public registration ALWAYS creates a Student account only.
        // Teacher/institution access goes through reviewed applications;
        // there is no public Super Admin registration.
        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'phone' => $request->validated('phone'),
                'password' => Hash::make($request->validated('password')),
                'status' => User::STATUS_ACTIVE,
            ]);

            if (! \Spatie\Permission\Models\Role::where('name', Roles::STUDENT)->exists()) {
                (new RolePermissionSeeder)->run();
            }

            $user->assignRole(Roles::STUDENT);
            app(\App\Domain\Communication\NotificationDispatcher::class)->send($user,'system',null,
                \App\Mail\BrandedMail::welcome($user->name));

            return $user;
        });

        event(new Registered($user)); // sends email verification

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('success', 'Account created. Please verify your email to continue.');
    }
}
