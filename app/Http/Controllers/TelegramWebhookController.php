<?php

namespace App\Http\Controllers;

use App\Services\Telegram\BasketBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/telegram/webhook — للتشغيل على السيرفر بدل الاستطلاع.
 * تلغرام يرسل TELEGRAM_WEBHOOK_SECRET في ترويسة X-Telegram-Bot-Api-Secret-Token؛ بدونها يُرفض الطلب.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, BasketBot $bot): JsonResponse
    {
        $secret = (string) config('telegram.webhook_secret');
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            abort(403);
        }

        $bot->handle($request->all());

        return response()->json(['ok' => true]);
    }
}
