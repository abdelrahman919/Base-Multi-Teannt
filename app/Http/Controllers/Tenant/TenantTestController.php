<?php

namespace App\Http\Controllers\Tenant;


use App\Http\Controllers\Controller;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class TenantTestController extends Controller
{
    public function test1(Request $request)
    {
        $user = User::whereEmail($request->input('email'))->firstOrFail();
        $password = $request->input('password', '12345678');
        return response()->json([
            'user'         => $user,
            'hash_check'   => Hash::check($password, $user->password),
            'raw_hash'     => $user->getRawOriginal('password'),
        ]);
    }

    public function test2(Request $request)
    {
        $credentials = $request->only('email', 'password');
        $user = User::where('email', $credentials['email'])->first();

        return response()->json([
            'user_found'  => $user !== null,
            'hash_check'  => $user ? Hash::check($credentials['password'], $user->password) : null,
            'is_active'   => $user?->is_active,
        ]);
    }
    public function test3(Request $request)
    {

    }
    public function test4(Request $request)
    {

    }
    public function test5(Request $request)
    {

    }
    public function test6(Request $request)
    {

    }
}
