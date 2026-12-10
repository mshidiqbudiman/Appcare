<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

Route::post('/spa/login', function (Request $request) {
    $data=$request->validate(['email'=>'required|email','password'=>'required|string']);
    if (!Auth::guard('web')->attempt($data)) return response()->json(['message'=>'Invalid credentials.'],401);
    $request->session()->regenerate();
    return response()->json(['data'=>Auth::guard('web')->user()]);
})->middleware('throttle:10,1');
Route::post('/spa/logout', function (Request $request) {
    Auth::guard('web')->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
    return response()->json(['data'=>['message'=>'Logged out.']]);
})->middleware('auth:web');
Route::view('/{any?}', 'app')->where('any','^(?!api|spa|up|sanctum).*$');
