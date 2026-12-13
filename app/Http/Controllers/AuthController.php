<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
        ]);

        $token = $user->createToken('phytofix-web')->plainTextToken;

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Those details do not match an account. Try again or create a new account.'], 422);
        }

        $user->tokens()->delete();
        $token = $user->createToken('phytofix-web')->plainTextToken;

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $token,
        ]);
    }

    public function googleLogin(Request $request)
    {
        $data = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
        ]);
        $apiKey = config('services.firebase.web_api_key');

        if (! $apiKey) {
            Log::error('Firebase Google sign-in is unavailable because FIREBASE_WEB_API_KEY is not configured.');

            return response()->json(['message' => 'Google sign-in is not configured on the server.'], 503);
        }

        try {
            $verification = Http::acceptJson()
                ->timeout(10)
                ->post('https://identitytoolkit.googleapis.com/v1/accounts:lookup?key='.urlencode($apiKey), [
                    'idToken' => $data['id_token'],
                ]);
        } catch (ConnectionException $exception) {
            Log::error('Firebase token verification could not be reached.', ['exception' => $exception]);

            return response()->json(['message' => 'Google sign-in is temporarily unavailable. Please try again.'], 503);
        }

        if (! $verification->successful()) {
            Log::warning('Firebase rejected a Google sign-in token.', ['status' => $verification->status()]);

            return response()->json(['message' => 'Google sign-in could not be verified. Please try again.'], 401);
        }

        $firebaseUser = $verification->json('users.0');

        if (! is_array($firebaseUser)) {
            return response()->json(['message' => 'A verified Google account is required.'], 401);
        }

        $providerIds = array_column($firebaseUser['providerUserInfo'] ?? [], 'providerId');
        $email = strtolower((string) ($firebaseUser['email'] ?? ''));

        if (
            ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! ($firebaseUser['emailVerified'] ?? false)
            || ! in_array('google.com', $providerIds, true)
        ) {
            return response()->json(['message' => 'A verified Google account is required.'], 401);
        }

        $name = trim((string) ($firebaseUser['displayName'] ?? ''));
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => mb_substr($name !== '' ? $name : Str::before($email, '@'), 0, 255),
                'password' => Str::random(64),
                'email_verified_at' => now(),
            ],
        );

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->tokens()->delete();
        $token = $user->createToken('phytofix-web')->plainTextToken;

        return response()->json([
            'user' => $this->userPayload($user),
            'token' => $token,
        ]);
    }

    public function adminLogin(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $admin = Admin::where('email', strtolower($data['email']))->first();

        if (! $admin || ! Hash::check($data['password'], $admin->password)) {
            return response()->json(['message' => 'Invalid admin credentials. Try again.'], 422);
        }

        $token = $admin->createToken('phytofix-admin')->plainTextToken;

        return response()->json(['user' => $this->userPayload($admin), 'token' => $token]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json($this->userPayload($user));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function userPayload(User|Admin $user): array
    {
        $payload = [
            'name' => $user->name,
            'email' => $user->email,
        ];

        if ($user instanceof Admin) {
            $payload['role'] = 'admin';
        }

        return $payload;
    }
}
