<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            return ApiResponse::error('INVALID_CREDENTIALS', 'Email hoặc mật khẩu không đúng', 401);
        }

        $token = $user->createToken($data['device_name'] ?? 'api')->plainTextToken;
        AuditLogger::log('auth.api_login', $user, [], $user->organization_id);

        return ApiResponse::ok(['token' => $token, 'user' => $this->userPayload($user)]);
    }

    public function me(Request $request)
    {
        return ApiResponse::ok($this->userPayload($request->user()));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(['logged_out' => true]);
    }

    private function userPayload(User $user): array
    {
        return $user->only('id', 'name', 'email', 'role', 'organization_id') + ['permissions' => $user->permissions()];
    }
}
