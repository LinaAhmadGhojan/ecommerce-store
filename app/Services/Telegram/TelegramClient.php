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
            'allowed_updates' => ['message'],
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
