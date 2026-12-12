<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetController extends Controller
{
    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        $email = mb_strtolower(trim($data['email']));
        $emailKey = 'password-code-email:'.hash('sha256', $email);
        $ipKey = 'password-code-ip:'.hash('sha256', $request->ip());

        if (RateLimiter::tooManyAttempts($emailKey, 6) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            return response()->json(['message' => 'Too many requests. Please try again later.'], 429);
        }
        RateLimiter::hit($emailKey, 900);
        RateLimiter::hit($ipKey, 900);

        $mailer = config('mail.default');
        if ($mailer === 'log' || in_array('log', config("mail.mailers.{$mailer}.mailers", []), true)) {
            Log::warning('Password reset code delivery is disabled for the log mailer.');
            return response()->json(['message' => 'Unable to send the verification code. Please try again later.'], 503);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        $email = $user?->email ?? $email;
        $request->session()->put('password_reset_email', $email);
        $request->session()->forget('password_reset_authorization');

        try {
            $result = DB::transaction(function () use ($email, $user) {
                DB::table('password_reset_otps')->insertOrIgnore(['email' => $email]);
                $record = DB::table('password_reset_otps')->where('email', $email)->lockForUpdate()->first();
                $now = now();
                if ($record->locked_until && $now->lt($record->locked_until)) return 'locked';
                if ($record->resend_available_at && $now->lt($record->resend_available_at)) return 'cooldown';

                $newWindow = !$record->resend_window_started_at || $now->gte(\Carbon\Carbon::parse($record->resend_window_started_at)->addMinutes(15));
                $resends = $newWindow ? 0 : $record->resend_count;
                if ($record->expires_at && $resends >= 3) return 'limit';

                $code = sprintf('%06d', random_int(0, 999999));
                if ($user) $user->notify(new PasswordResetCode($code));

                DB::table('password_reset_otps')->where('email', $email)->update([
                    'code_hash' => Hash::make($code),
                    'expires_at' => $now->copy()->addMinutes(5),
                    'resend_available_at' => $now->copy()->addSeconds(60),
                    'resend_window_started_at' => $newWindow ? $now : $record->resend_window_started_at,
                    'resend_count' => $record->expires_at ? $resends + 1 : 0,
                    'authorization_hash' => null,
                    'authorization_expires_at' => null,
                ]);
                return 'sent';
            });
        } catch (Throwable $exception) {
            Log::error('Password reset code delivery failed.', ['type' => get_class($exception)]);
            return response()->json(['message' => 'Unable to send the verification code. Please try again later.'], 503);
        }

        if ($result === 'locked' || $result === 'limit') {
            return response()->json(['message' => 'Too many attempts. Please try again in 15 minutes.'], 429);
        }
        if ($result === 'cooldown') return response()->json(['message' => 'Please wait before requesting another code.'], 429);

        return response()->json(['message' => 'If an account exists with this email, a verification code has been sent.'] + $this->timing($email));
    }

    public function status(Request $request): JsonResponse
    {
        $email = $request->session()->get('password_reset_email');
        if (!$email) return response()->json(['message' => 'Start a new password reset request.'], 409);
        $record = DB::table('password_reset_otps')->where('email', $email)->first();
        if (!$record) return response()->json(['message' => 'Start a new password reset request.'], 409);

        $authorization = $request->session()->get('password_reset_authorization');
        $verified = $authorization && $record->authorization_hash && $record->authorization_expires_at
            && hash_equals($record->authorization_hash, hash('sha256', $authorization))
            && now()->lt($record->authorization_expires_at);

        return response()->json(['email' => $email, 'verified' => (bool) $verified] + $this->timing($email));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|digits:6']);
        $email = $request->session()->get('password_reset_email');
        if (!$email) return response()->json(['message' => 'Incorrect verification code.'], 422);

        $result = DB::transaction(function () use ($email, $data, $request) {
            $record = DB::table('password_reset_otps')->where('email', $email)->lockForUpdate()->first();
            if (!$record) return 'incorrect';
            $now = now();
            if ($record->locked_until && $now->lt($record->locked_until)) return 'locked';
            if (!$record->code_hash || !$record->expires_at || $now->gte($record->expires_at)) return 'expired';

            if (!Hash::check($data['code'], $record->code_hash)) {
                $attempts = ($record->locked_until && $now->gte($record->locked_until) ? 0 : $record->failed_attempts) + 1;
                DB::table('password_reset_otps')->where('email', $email)->update([
                    'failed_attempts' => $attempts,
                    'locked_until' => $attempts >= 5 ? $now->copy()->addMinutes(15) : null,
                ]);
                return $attempts >= 5 ? 'locked' : 'incorrect';
            }

            $authorization = Str::random(64);
            DB::table('password_reset_otps')->where('email', $email)->update([
                'code_hash' => null,
                'authorization_hash' => hash('sha256', $authorization),
                'authorization_expires_at' => $now->copy()->addMinutes(10),
            ]);
            $request->session()->put('password_reset_authorization', $authorization);
            return 'verified';
        });

        return match ($result) {
            'verified' => response()->json(['message' => 'Verification successful.']),
            'locked' => response()->json(['message' => 'Too many attempts. Please try again in 15 minutes.'], 429),
            'expired' => response()->json(['message' => 'Your verification code has expired.'], 422),
            default => response()->json(['message' => 'Incorrect verification code.'], 422),
        };
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => 'required|string|min:8|confirmed']);
        $email = $request->session()->get('password_reset_email');
        $authorization = $request->session()->get('password_reset_authorization');
        if (!$email || !$authorization) return response()->json(['message' => 'Verify your code before resetting your password.'], 403);

        $updated = DB::transaction(function () use ($email, $authorization, $data) {
            $record = DB::table('password_reset_otps')->where('email', $email)->lockForUpdate()->first();
            if (!$record || !$record->authorization_hash || !$record->authorization_expires_at
                || now()->gte($record->authorization_expires_at)
                || !hash_equals($record->authorization_hash, hash('sha256', $authorization))) return false;

            $user = User::where('email', $email)->first();
            if (!$user) return false;
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
            DB::table('password_reset_otps')->where('email', $email)->delete();
            return true;
        });

        if (!$updated) return response()->json(['message' => 'Verify your code before resetting your password.'], 403);
        $request->session()->forget(['password_reset_email', 'password_reset_authorization']);
        return response()->json(['message' => 'Your password has been reset successfully. Please sign in.']);
    }

    private function timing(string $email): array
    {
        $record = DB::table('password_reset_otps')->where('email', $email)->first();
        return [
            'server_now' => now()->toIso8601String(),
            'expires_at' => $record?->expires_at ? \Carbon\Carbon::parse($record->expires_at, 'UTC')->toIso8601String() : null,
            'resend_available_at' => $record?->resend_available_at ? \Carbon\Carbon::parse($record->resend_available_at, 'UTC')->toIso8601String() : null,
        ];
    }
}
