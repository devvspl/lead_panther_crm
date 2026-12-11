<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\Msg91OtpController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    Volt::route('register', 'pages.auth.register')
        ->name('register');

    Volt::route('login', 'pages.auth.login')
        ->name('login');

    Volt::route('forgot-password', 'pages.auth.forgot-password')
        ->name('password.request');

    Volt::route('reset-password/{token}', 'pages.auth.reset-password')
        ->name('password.reset');

    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->name('auth.google.redirect');

    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('auth.google.callback');

    Route::post('auth/msg91-otp/send-login', [Msg91OtpController::class, 'sendLoginOtp'])
        ->middleware('throttle:15,1')
        ->name('auth.msg91-otp.send-login');

    Route::post('auth/msg91-otp/verify-login-otp', [Msg91OtpController::class, 'verifyLoginOtp'])
        ->middleware('throttle:15,1')
        ->name('auth.msg91-otp.verify-login-otp');

    Route::post('auth/msg91-otp/verify-login', [Msg91OtpController::class, 'verifyLogin'])
        ->middleware('throttle:15,1')
        ->name('auth.msg91-otp.verify-login');

    Route::post('auth/msg91-otp/verify-register', [Msg91OtpController::class, 'verifyRegister'])
        ->middleware('throttle:15,1')
        ->name('auth.msg91-otp.verify-register');
});

Route::middleware('auth')->group(function () {
    Volt::route('verify-email', 'pages.auth.verify-email')
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Volt::route('confirm-password', 'pages.auth.confirm-password')
        ->name('password.confirm');

    Route::post('logout', function (Logout $logout) {
        $logout();
        return redirect('/');
    })->name('logout');
});
