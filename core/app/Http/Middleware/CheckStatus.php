<?php

namespace App\Http\Middleware;

use Closure;
use Auth;

class CheckStatus
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Auth::check()) {
            $user = auth()->user();
            if ($user->status  && $user->ev  && $user->sv  && $user->tv) {
                return $next($request);
            } else {
                if ($request->is('api/*')) {
                    $notify[] = 'You need to verify your account first. Please logout and re-login';
                    return response()->json([
                        'remark'=>'unverified',
                        'status'=>'error',
                        'message'=>['error'=>$notify],
                        'data'=>[
                            'user'=>$user
                        ],
                    ]);
                } elseif ($request->expectsJson() || $request->ajax()) {
                    $suspended = !$user->status;
                    $msg = $suspended
                        ? ($user->ban_reason ? 'Your account has been suspended: ' . $user->ban_reason : 'Your account has been suspended due to exam security violations.')
                        : 'Account verification is required to continue.';
                    return response()->json([
                        'success' => false,
                        'account_suspended' => $suspended,
                        'message' => $msg,
                        'redirect_url' => route('user.authorization'),
                    ], 403);
                } else {
                    return to_route('user.authorization');
                }
            }
        }
        abort(403);
    }
}
