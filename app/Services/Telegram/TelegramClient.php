<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * اتصال بسيط بـ Telegram Bot API. التوكن من config/telegram.php (.env) ولا يُكتب في السجلات أبداً.
 */
class TelegramClient
{
    public function configured(): bool
    {
        return filled(config('telegram.bot_token'));
    }

    /** @return array<string, mixed> */
    public function call(string $method, array $params = [], int $timeout = 15): array
    {
        $token = config('telegram.bot_token') ?: throw new RuntimeException('TELEGRAM_BOT_TOKEN غير مضبوط في .env');

        $res = Http::timeout($timeout + 5)->asJson()->post(config('telegram.api_base')."/bot{$token}/{$method}", $params);
        $body = $res->json() ?? [];

        if (! ($body['ok'] ?? false)) {
            // وصف الخطأ فقط — الرابط يحوي التوكن فلا يُسجَّل
            Log::warning('telegram.api_error', ['method' => $method, 'status' => $res->status(), 'description' => $body['description'] ?? null]);
            throw new RuntimeException('Telegram: '.($body['description'] ?? 'HTTP '.$res->status()));
        }

        return $body;
    }

    /** @return list<array<string, mixed>> */
    public function getUpdates(?int $offset, int $timeout = 25): array
    {
        return $this->call('getUpdates', array_filter([
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => ['message', 'callback_query'],
        ], fn ($v) => $v !== null), $timeout)['result'] ?? [];
    }

    public function send(int|string $chatId, string $text, ?array $keyboard = null): void
    {
        $this->call('sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'reply_markup' => $keyboard,
            'disable_web_page_preview' => true,
        ], fn ($v) => $v !== null));
    }

    /** صور مع تعليق (ألبوم حتى 10 صور لكل رسالة؛ بلا صور = رسالة نصية) */
    public function sendAlbum(int|string $chatId, array $photoPaths, string $caption): void
    {
        $paths = array_values(array_filter($photoPaths, fn ($p) => $p && Storage::disk('public')->exists($p)));
        if ($paths === []) {
            $this->send($chatId, $caption);

            return;
        }

        $token = config('telegram.bot_token');
        $chunks = array_chunk($paths, 10);
        $last = count($chunks) - 1;
        foreach ($chunks as $i => $chunk) {
            $media = [];
            $request = Http::timeout(60);
            foreach ($chunk as $j => $path) {
                $request = $request->attach("p{$j}", Storage::disk('public')->get($path), basename($path));
                // النص على آخر دفعة: بيطلع تحت كل الصور كرسالة وحدة
                $media[] = ['type' => 'photo', 'media' => "attach://p{$j}"] + ($i === $last && $j === 0 ? ['caption' => $caption, 'parse_mode' => 'HTML'] : []);
            }
            $res = $request->post(config('telegram.api_base')."/bot{$token}/sendMediaGroup", [
                'chat_id' => $chatId,
                'media' => json_encode($media, JSON_UNESCAPED_UNICODE),
            ]);
            if (! ($res->json('ok') ?? false)) {
                Log::warning('telegram.album_error', ['description' => $res->json('description')]);
            }
        }
    }

    /**
     * صورة (أو ملف إذا مو صورة) مع تعليق وأزرار جوّا الرسالة. بيرجّع message_id.
     *
     * @param  array<int, array<int, array{text: string, callback_data: string}>>  $buttons
     */
    public function sendReceipt(int|string $chatId, ?string $localPath, string $caption, array $buttons): ?int
    {
        $token = config('telegram.bot_token') ?: throw new RuntimeException('TELEGRAM_BOT_TOKEN غير مضبوط في .env');
        $markup = json_encode(['inline_keyboard' => $buttons], JSON_UNESCAPED_UNICODE);

        if (! $localPath || ! is_file($localPath)) {
            $res = $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $caption, 'parse_mode' => 'HTML', 'reply_markup' => json_decode($markup, true)]);

            return $res['result']['message_id'] ?? null;
        }

        $isImage = str_starts_with((string) @mime_content_type($localPath), 'image/');
        $field = $isImage ? 'photo' : 'document';
        $res = Http::timeout(60)
            ->attach($field, (string) file_get_contents($localPath), basename($localPath))
            ->post(config('telegram.api_base')."/bot{$token}/".($isImage ? 'sendPhoto' : 'sendDocument'), [
                'chat_id' => $chatId, 'caption' => mb_substr($caption, 0, 1000), 'parse_mode' => 'HTML', 'reply_markup' => $markup,
            ]);
        if (! ($res->json('ok') ?? false)) {
            Log::warning('telegram.receipt_error', ['status' => $res->status(), 'description' => $res->json('description')]);

            return null;
        }

        return $res->json('result.message_id');
    }

    /** تعديل تعليق/نص رسالة وشيل أزرارها (بعد التأكيد أو الرفض) */
    public function finishMessage(int|string $chatId, int $messageId, string $text, bool $hasMedia): void
    {
        try {
            $this->call($hasMedia ? 'editMessageCaption' : 'editMessageText', array_filter([
                'chat_id' => $chatId,
                'message_id' => $messageId,
                $hasMedia ? 'caption' : 'text' => mb_substr($text, 0, $hasMedia ? 1000 : 4000),
                'parse_mode' => 'HTML',
                'reply_markup' => ['inline_keyboard' => []],
            ]));
        } catch (\Throwable $e) {
            Log::info('telegram.edit_failed', ['error' => $e->getMessage()]);
        }
    }

    public function answerCallback(string $callbackId, string $text = '', bool $alert = false): void
    {
        try {
            $this->call('answerCallbackQuery', array_filter(['callback_query_id' => $callbackId, 'text' => $text, 'show_alert' => $alert ?: null]));
        } catch (\Throwable) {
            // زر قديم انتهت صلاحيته — مو مشكلة
        }
    }

    /** يرسل ملفاً (PDF مثلاً) من مسار محلي */
    public function sendDocument(int|string $chatId, string $localPath, string $fileName, string $caption = ''): void
    {
        $token = config('telegram.bot_token') ?: throw new RuntimeException('TELEGRAM_BOT_TOKEN غير مضبوط في .env');
        $res = Http::timeout(120)
            ->attach('document', (string) file_get_contents($localPath), $fileName)
            ->post(config('telegram.api_base')."/bot{$token}/sendDocument", array_filter([
                'chat_id' => $chatId,
                'caption' => $caption,
                'parse_mode' => 'HTML',
            ], fn ($v) => $v !== ''));

        if (! ($res->json('ok') ?? false)) {
            Log::warning('telegram.document_error', ['status' => $res->status(), 'description' => $res->json('description')]);
            throw new RuntimeException('Telegram: '.($res->json('description') ?? 'HTTP '.$res->status()));
        }
    }

    /** ينزّل صورة أرسلتها الموظفة ويحفظها في التخزين العام، ويعيد المسار. */
    public function downloadPhoto(string $fileId, string $dir): string
    {
        $remote = $this->call('getFile', ['file_id' => $fileId])['result']['file_path'] ?? throw new RuntimeException('Telegram: no file_path');
        $token = config('telegram.bot_token');
        $bytes = Http::timeout(60)->get(config('telegram.api_base')."/file/bot{$token}/{$remote}")->throw()->body();

        $ext = strtolower(pathinfo($remote, PATHINFO_EXTENSION)) ?: 'jpg';
        $path = trim($dir, '/').'/tg-'.Str::random(20).'.'.$ext;
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }
}
