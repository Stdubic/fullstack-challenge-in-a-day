<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Broadcasting authentication
Broadcast::routes(['middleware' => ['web', 'auth']]);

// Swagger API Documentation
if (config('l5-swagger.documentations.default.routes.api')) {
    Route::get(config('l5-swagger.documentations.default.routes.api'), function () {
        return view('l5-swagger::index');
    });
}

// Authentication routes
Route::post('/login', function (\Illuminate\Http\Request $request) {
    $credentials = $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    if (Auth::attempt($credentials, $request->boolean('remember'))) {
        $request->session()->regenerate();

        return response()->json(['message' => 'Login successful']);
    }

    return response()->json(['error' => 'Invalid credentials'], 401);
});

Route::post('/logout', function (\Illuminate\Http\Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->json(['message' => 'Logout successful']);
});
