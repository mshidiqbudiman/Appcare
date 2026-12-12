<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Http\Controllers\PasswordResetController;

Route::post('/spa/forgot-password', [PasswordResetController::class, 'sendCode']);
Route::get('/spa/password-reset/status', [PasswordResetController::class, 'status']);
Route::post('/spa/password-reset/verify', [PasswordResetController::class, 'verify'])->middleware('throttle:10,1');
Route::post('/spa/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');

Route::post('/spa/login', function (Request $request) {
    $data=$request->validate(['email'=>'required|email','password'=>'required|string']);
    $data['email']=mb_strtolower(trim($data['email']));
    $account=User::whereRaw('LOWER(email) = ?',[$data['email']])->first();
    if (!$account || !Auth::guard('web')->attempt(['email'=>$account->email,'password'=>$data['password'],'is_active'=>true])) return response()->json(['message'=>'Invalid credentials.'],401);
    $request->session()->regenerate();
    return response()->json(['data'=>Auth::guard('web')->user()]);
})->middleware('throttle:10,1');
Route::post('/spa/logout', function (Request $request) {
    Auth::guard('web')->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
    return response()->json(['data'=>['message'=>'Logged out.']]);
})->middleware(['auth:web',\App\Http\Middleware\EnsureActiveUser::class]);
Route::view('/{any?}', 'app')->where('any','^(?!api|spa|up|sanctum).*$');
