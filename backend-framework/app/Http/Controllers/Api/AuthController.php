<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'organization_name' => ['required', 'string', 'max:180'],
            'branch_name' => ['required', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $baseSlug = Str::slug($data['organization_name']);

            if ($baseSlug === '') {
                $baseSlug = 'organization';
            }

            $slug = $baseSlug;

            while (Organization::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.Str::lower(Str::random(6));
            }

            $organization = Organization::create([
                'name' => $data['organization_name'],
                'slug' => $slug,
                'status' => 'active',
                'default_currency' => 'MAD',
                'timezone' => 'Africa/Casablanca',
            ]);

            $branch = Branch::create([
                'organization_id' => $organization->id,
                'name' => $data['branch_name'],
                'code' => 'HQ',
                'city' => $data['city'] ?? null,
                'country' => 'Morocco',
                'is_headquarters' => true,
                'status' => 'active',
            ]);

            $organization->users()->attach($user->id, [
                'role' => 'Organization Admin',
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $branch->users()->attach($user->id, [
                'organization_id' => $organization->id,
                'assigned_by' => null,
            ]);

            return $user;
        });

        Auth::login($result);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Organization registered successfully.',
            'data' => $this->userPayload($result),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => ['Too many login attempts. Please try again later.'],
            ]);
        }

        if (!Auth::attempt([
            'email' => $data['email'],
            'password' => $data['password'],
        ])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Login successful.',
            'data' => $this->userPayload($request->user()),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'data' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    private function userPayload(User $user): array
    {
        $organizations = $user->organizations()
            ->wherePivot('status', 'active')
            ->get()
            ->map(function ($organization) use ($user) {
                $branches = $user->branches()
                    ->where('branches.organization_id', $organization->id)
                    ->where('branches.status', 'active')
                    ->get(['branches.id', 'branches.name', 'branches.code']);

                return [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                    'role' => $organization->pivot->role,
                    'branches' => $branches,
                ];
            });

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'organizations' => $organizations,
        ];
    }
}