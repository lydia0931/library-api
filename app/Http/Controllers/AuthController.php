<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    private function userData(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'phone'      => $user->phone,
            'avatar_url' => null,
            'role'       => $user->role,
        ];
    }

    private function sendOtp(User $user, string $subject = 'تأكيد الحساب - المكتبة'): void
    {
        $otp = (string) random_int(100000, 999999);

        $user->update([
            'otp_code'       => $otp,
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        Mail::raw("رمز التحقق الخاص بك هو: {$otp}", function ($message) use ($user, $subject) {
            $message->to($user->email)->subject($subject);
        });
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
        $this->sendOtp($user);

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

        if (!$user || !$user->otp_code || $user->otp_code !== $data['otp_code']) {
            return response()->json(['message' => 'رمز التحقق غير صحيح'], 422);
        }

        if ($user->otp_expires_at && now()->greaterThan($user->otp_expires_at)) {
            return response()->json(['message' => 'انتهت صلاحية رمز التحقق، اطلب رمزاً جديداً'], 422);
        }

        $user->update([
            'email_verified_at' => now(),
            'otp_code'          => null,
            'otp_expires_at'    => null,
        ]);

        return response()->json([
            'message' => 'تم تأكيد الحساب بنجاح',
            'token'   => $user->createToken('mobile')->plainTextToken,
            'user'    => $this->userData($user),
        ]);
    }

    // POST /auth/resend-code
    public function resendCode(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $data['email'])->first();

        if ($user && !$user->email_verified_at) {
            $this->sendOtp($user);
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
            'user'  => $this->userData($user),
        ]);
    }

    // POST /auth/forgot-password
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => 'required|email']);

        $user = User::where('email', $data['email'])->first();

        if ($user && $user->email_verified_at) {
            $this->sendOtp($user, 'استعادة كلمة المرور - المكتبة');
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

        if (!$user || !$user->email_verified_at || !$user->otp_code || $user->otp_code !== $data['otp_code']) {
            return response()->json(['message' => 'رمز التحقق غير صحيح'], 422);
        }

        if ($user->otp_expires_at && now()->greaterThan($user->otp_expires_at)) {
            return response()->json(['message' => 'انتهت صلاحية الرمز، اطلب رمزاً جديداً'], 422);
        }

        $user->update([
            'password'       => $data['password'],
            'otp_code'       => null,
            'otp_expires_at' => null,
        ]);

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
        return response()->json($this->userData($request->user()));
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

        return response()->json($this->userData($user));
    }
}