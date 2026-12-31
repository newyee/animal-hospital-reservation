<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_FAILURES = 5;

    private const WAIT_SECONDS = 60;

    public function login(LoginRequest $request): UserResource
    {
        // メールアドレスは小文字で保存しているので、小文字にそろえてから探す
        $email = mb_strtolower($request->string('email')->toString());

        // 失敗の回数は「メールアドレス + 接続元」ごとに数える
        $key = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "ログインに続けて失敗したため、一時的に制限しています。{$seconds} 秒後にもう一度お試しください。",
            ])->status(Response::HTTP_TOO_MANY_REQUESTS);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $request->string('password')->toString()])) {
            RateLimiter::hit($key, self::WAIT_SECONDS);

            // どちらが違うかは伝えない。登録されているメールアドレスを探られないようにするため
            throw ValidationException::withMessages([
                'email' => 'メールアドレスかパスワードが正しくありません。',
            ]);
        }

        RateLimiter::clear($key);

        // ログインの前後でセッション ID を変え、前の ID を知っている人に乗っ取られるのを防ぐ
        $request->session()->regenerate();

        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** ログイン中の会員。画面を開き直したときに、誰がログインしているかを知るために使う */
    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
