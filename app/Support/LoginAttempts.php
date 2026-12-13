<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class LoginAttempts
{
    private function keys(string $email, string $ip): array
    {
        $ipKey = 'login:ip:'.hash('sha256', $ip);

        return ['login:identity:'.hash('sha256', mb_strtolower(trim($email)).'|'.$ip), $ipKey];
    }

    private function state(string $key): array
    {
        $state = Cache::get($key, ['failures' => 0, 'stage' => 0, 'locked_until' => 0]);
        if ($state['locked_until'] && $state['locked_until'] <= now()->timestamp) {
            $state['failures'] = 0;
            $state['locked_until'] = 0;
        }

        return $state;
    }

    private function lockout(array $keys): int
    {
        return max(array_map(fn ($key) => $this->state($key)['locked_until'], $keys));
    }

    private function recordFailure(string $key, int $limit): void
    {
        $state = $this->state($key);
        $state['failures']++;
        if ($state['failures'] >= $limit) {
            $state['failures'] = 0;
            $state['stage']++;
            $state['locked_until'] = now()->timestamp + match ($state['stage']) {
                1 => 600,
                2 => 1800,
                default => 3600,
            };
        }
        Cache::forever($key, $state);
    }

    public function response(int $lockedUntil): JsonResponse
    {
        $seconds = max(1, $lockedUntil - now()->timestamp);
        $duration = sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);

        return response()->json([
            'message' => "Too many sign-in attempts. Try again in {$duration}.",
            'retry_after' => $seconds,
            'locked_until' => gmdate('Y-m-d\TH:i:s\Z', $lockedUntil),
        ], 429)->header('Retry-After', (string) $seconds);
    }

    public function status(string $email, string $ip): array
    {
        $keys = $this->keys($email, $ip);
        $lockedUntil = $email ? $this->lockout($keys) : $this->lockout([$keys[1]]);

        return [
            'locked_until' => $lockedUntil ? gmdate('Y-m-d\TH:i:s\Z', $lockedUntil) : null,
            'retry_after' => max(0, $lockedUntil - now()->timestamp),
        ];
    }

    public function attempt(string $email, string $password, string $ip): ?JsonResponse
    {
        $keys = $this->keys($email, $ip);

        return Cache::lock('login:mutex:'.hash('sha256', $ip), 10)->block(5, function () use ($keys, $email, $password) {
            if ($lockedUntil = $this->lockout($keys)) return $this->response($lockedUntil);

            $account = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();
            if ($account && Auth::guard('web')->attempt([
                'email' => $account->email, 'password' => $password, 'is_active' => true,
            ])) {
                Cache::forget($keys[0]);
                return null;
            }

            $this->recordFailure($keys[0], 5);
            $this->recordFailure($keys[1], 25);
            if ($lockedUntil = $this->lockout($keys)) return $this->response($lockedUntil);

            return response()->json(['message' => 'Incorrect email or password.'], 401);
        });
    }
}
