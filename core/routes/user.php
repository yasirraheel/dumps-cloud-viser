<?php

use Illuminate\Support\Facades\Route;

Route::namespace('User\Auth')->name('user.')->middleware('guest')->group(function () {
    Route::controller('LoginController')->group(function () {
        Route::get('/login', 'showLoginForm')->name('login');
        Route::post('/login', 'login');
        Route::get('logout', 'logout')->middleware('auth')->withoutMiddleware('guest')->name('logout');
    });

    Route::controller('RegisterController')->group(function () {
        Route::get('register', 'showRegistrationForm')->name('register');
        Route::post('register', 'register');
        Route::post('check-user', 'checkUser')->name('checkUser')->withoutMiddleware('guest');
    });

    Route::controller('ForgotPasswordController')->prefix('password')->name('password.')->group(function () {
        Route::get('reset', 'showLinkRequestForm')->name('request');
        Route::post('email', 'sendResetCodeEmail')->name('email');
        Route::get('code-verify', 'codeVerify')->name('code.verify');
        Route::post('verify-code', 'verifyCode')->name('verify.code');
    });

    Route::controller('ResetPasswordController')->group(function () {
        Route::post('password/reset', 'reset')->name('password.update');
        Route::get('password/reset/{token}', 'showResetForm')->name('password.reset');
    });

    Route::controller('SocialiteController')->group(function () {
        Route::get('social-login/{provider}', 'socialLogin')->name('social.login');
        Route::get('social-login/callback/{provider}', 'callback')->name('social.login.callback');
    });
});

Route::middleware('auth')->name('user.')->group(function () {

    Route::get('user-data', 'User\UserController@userData')->name('data');
    Route::post('user-data-submit', 'User\UserController@userDataSubmit')->name('data.submit');

    //authorization
    Route::middleware('registration.complete')->namespace('User')->controller('AuthorizationController')->group(function () {
        Route::get('authorization', 'authorizeForm')->name('authorization');
        Route::get('resend-verify/{type}', 'sendVerifyCode')->name('send.verify.code');
        Route::post('verify-email', 'emailVerification')->name('verify.email');
        Route::post('verify-mobile', 'mobileVerification')->name('verify.mobile');
        Route::post('verify-g2fa', 'g2faVerification')->name('2fa.verify');
    });

    Route::middleware(['check.status', 'registration.complete'])->group(function () {

        Route::namespace('User')->group(function () {

            Route::controller('UserController')->group(function () {
                Route::get('dashboard', 'home')->name('home');
                Route::get('download-attachments/{file_hash}', 'downloadAttachment')->name('download.attachment');
                //Report
                Route::any('deposit/history', 'depositHistory')->name('deposit.history');

                Route::post('add-device-token', 'addDeviceToken')->name('add.device.token');
                Route::post('subscribe/plan/{id}/{interval?}', 'subscribePlan')->name('subscribe.plan');

                Route::get('subscription/log', 'subscriptionLog')->name('subscription.log');
                Route::post('apply/coupon', 'applyCoupon')->name('apply.coupon');
                Route::post('remove/coupon', 'removeCoupon')->name('remove.coupon');
                Route::get('referral', 'referrals')->name('referrals');
                Route::get('transactions', 'transactions')->name('transactions');

            });

            //Profile setting
            Route::controller('ExamController')->name('exam.')->prefix('exam')->group(function () {
                Route::get('custom', 'custom')->name('custom');
                Route::post('custom/preview', 'customPreview')->name('custom.preview')->middleware('throttle:60,1');
                Route::post('custom/begin', 'customBegin')->name('custom.begin');
                Route::get('history', 'history')->name('history');
                Route::get('view/{id}', 'view')->name('view');
                Route::get('review/{id}/{index?}', 'review')->name('review');
                Route::post('retake/{id}/{mode}', 'retake')->name('retake');
                Route::get('start/{slug}', 'start')->name('start');
                Route::get('plain/{slug}', 'plain')->name('plain');
                Route::get('take/{id}', 'take')->name('take');
                Route::get('resume/{id}', 'resume')->name('resume');
                Route::post('begin/{slug}', 'begin')->name('begin');
                Route::post('delete/{id}', 'deleteAttempt')->name('delete');
                Route::get('attempt/{id}/question/{index}', 'question')->name('question')->middleware('throttle:120,1');
                Route::post('attempt/{id}/question/verify', 'verifyQuestion')->name('question.verify')->middleware('throttle:60,1');
                Route::post('attempt/{id}/question/unverify', 'unverifyQuestion')->name('question.unverify')->middleware('throttle:60,1');
                Route::post('attempt/{id}/answer/{index}', 'revealAnswer')->name('answer.reveal')->middleware('throttle:60,1');
                Route::post('attempt/{id}/answer/{index}/check', 'checkAnswer')->name('answer.check')->middleware('throttle:60,1');
                Route::post('attempt/{id}/confirm-drag-drop/{index}', 'confirmDragDrop')->name('drag-drop.confirm')->middleware('throttle:60,1');
                Route::post('attempt/{id}/session', 'saveSession')->name('session.save')->middleware('throttle:120,1');
                Route::post('attempt/{id}/lab-session', 'saveLabSession')->name('lab-session.save')->middleware('throttle:120,1');
                Route::post('attempt/{id}/lab/verify', 'verifyLab')->name('lab.verify')->middleware('throttle:60,1');
                Route::post('attempt/{id}/lab/unverify', 'unverifyLab')->name('lab.unverify')->middleware('throttle:60,1');
                Route::post('attempt/{id}/security-event', 'securityEvent')->name('security.event')->middleware('throttle:60,1');
                // Submission is already protected by auth, active-attempt lookup,
                // plan checks, and the signed exam-access token. Do not throttle
                // this endpoint: the timer-expiry submit must not become a 429.
                Route::post('attempt/{id}/submit', 'submit')->name('submit');
                Route::get('certificate/download/{slug}', 'certificateDownload')->name('certificate.download');
            });
            Route::controller('ProfileController')->group(function () {
                Route::get('profile-setting', 'profile')->name('profile.setting');
                Route::post('profile-setting', 'submitProfile');
                Route::get('change-password', 'changePassword')->name('change.password');
                Route::post('change-password', 'submitPassword');
            });

        });

        // Payment
        Route::prefix('deposit')->name('deposit.')->controller('Gateway\PaymentController')->group(function () {
            Route::any('/', 'deposit')->name('index');
            Route::post('insert', 'depositInsert')->name('insert');
            Route::get('confirm', 'depositConfirm')->name('confirm');
            Route::get('manual', 'manualDepositConfirm')->name('manual.confirm');
            Route::post('manual', 'manualDepositUpdate')->name('manual.update');
        });
    });
});
