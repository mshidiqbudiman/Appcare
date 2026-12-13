<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Http\Controllers\PasswordResetController;
use App\Support\LoginAttempts;

Route::post('/spa/forgot-password', [PasswordResetController::class, 'sendCode']);
Route::get('/spa/password-reset/status', [PasswordResetController::class, 'status']);
Route::post('/spa/password-reset/verify', [PasswordResetController::class, 'verify'])->middleware('throttle:10,1');
Route::post('/spa/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');

Route::get('/spa/login/status', function (Request $request, LoginAttempts $attempts) {
    $email = $request->query('email', '');
    return response()->json($attempts->status(is_string($email) ? $email : '', $request->ip()));
});
Route::post('/spa/login', function (Request $request, LoginAttempts $attempts) {
    $data=$request->validate(['email'=>'required|email','password'=>'required|string']);
    if ($failure = $attempts->attempt($data['email'], $data['password'], $request->ip())) return $failure;
    $request->session()->regenerate();
    $user=Auth::guard('web')->user();
    $user->setAttribute('roles', $user->roleNames());
    return response()->json(['data'=>$user]);
});
Route::post('/spa/logout', function (Request $request) {
    Auth::guard('web')->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
    return response()->json(['data'=>['message'=>'Logged out.']]);
})->middleware(['auth:web',\App\Http\Middleware\EnsureActiveUser::class]);
Route::view('/{any?}', 'app')->where('any','^(?!api|spa|up|sanctum).*$');
