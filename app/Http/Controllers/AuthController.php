<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp)
    {
    }

    // POST /auth/register
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users,email',
            'phone'    => ['required', 'regex:/^09\d{8}$/', 'unique:users,phone'],
            'password' => 'required|string|min:6|confirmed',
        ]);

        $data['role'] = 'borrower';

        $user = User::create($data);
        $this->otp->send($user);

        return response()->json([
            'message' => 'تم التسجيل، يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني',
            'email'   => $user->email,
            'phone'   => $user->phone,
        ], 201);
    }

    // POST /auth/verify-email
    public function verifyEmail(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'otp_code' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !$this->otp->matches($user, $data['otp_code'])) {
            return response()->json(['message' => 'رمز التحقق غير صحيح'], 422);
        }

        if ($this->otp->isExpired($user)) {
            return response()->json(['message' => 'انتهت صلاحية رمز التحقق، اطلب رمزاً جديداً'], 422);
        }

        $user->update(['email_verified_at' => now()]);
        $this->otp->clear($user);

        return response()->json([
            'message' => 'تم تأكيد الحساب بنجاح',
            'token'   => $user->createToken('mobile')->plainTextToken,
            'user'    => UserResource::make($user)->resolve(),
        ]);
    }

    // POST /auth/resend-code
    public function resendCode(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $data['email'])->first();

        if ($user && !$user->email_verified_at) {
            $this->otp->send($user);
        }

        return response()->json(['message' => 'إذا كان الحساب موجوداً، تم إرسال رمز جديد']);
    }

    // POST /auth/login (بالرقم أو بالإيميل)
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required_without:phone|nullable|email',
            'phone'    => 'required_without:email|nullable|string',
            'password' => 'required|string',
        ]);

        $user = !empty($data['phone'])
            ? User::where('phone', $data['phone'])->first()
            : User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'بيانات الدخول غير صحيحة'], 401);
        }

        if (!$user->email_verified_at) {
            return response()->json(['message' => 'يرجى تأكيد بريدك الإلكتروني أولاً'], 403);
        }

        return response()->json([
            'token' => $user->createToken('mobile')->plainTextToken,
            'user'  => UserResource::make($user)->resolve(),
        ]);
    }

    // POST /auth/forgot-password
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $data['email'])->first();

        if ($user && $user->email_verified_at) {
            $this->otp->send($user, 'استعادة كلمة المرور - المكتبة');
        }

        return response()->json(['message' => 'إذا كان الحساب موجوداً، تم إرسال رمز إلى بريدك الإلكتروني']);
    }

    // POST /auth/reset-password
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'otp_code' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !$user->email_verified_at || !$this->otp->matches($user, $data['otp_code'])) {
            return response()->json(['message' => 'رمز التحقق غير صحيح'], 422);
        }

        if ($this->otp->isExpired($user)) {
            return response()->json(['message' => 'انتهت صلاحية الرمز، اطلب رمزاً جديداً'], 422);
        }

        $user->update(['password' => $data['password']]);
        $this->otp->clear($user);

        $user->tokens()->delete();

        return response()->json(['message' => 'تم تغيير كلمة المرور، يمكنك تسجيل الدخول']);
    }

    // POST /auth/logout
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'تم تسجيل الخروج']);
    }

    // GET /auth/me
    public function me(Request $request)
    {
        return response()->json(UserResource::make($request->user())->resolve());
    }

    // PATCH /auth/profile
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name'  => 'required|string|max:100',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);

        return response()->json(UserResource::make($user)->resolve());
    }
}
