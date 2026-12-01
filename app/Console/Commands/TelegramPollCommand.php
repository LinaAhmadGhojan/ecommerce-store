<?php

namespace App\Console\Commands;

use App\Services\Telegram\BasketBot;
use App\Services\Telegram\TelegramClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * تشغيل بوت تلغرام على الجهاز (بدون رابط إنترنت عام):
 *
 *   php artisan wasla:telegram-poll
 *
 * يبقى يعمل ويستقبل الرسائل حتى تغلقي النافذة (Ctrl+C). على السيرفر يُفضَّل الـ webhook.
 */
class TelegramPollCommand extends Command
{
    protected $signature = 'wasla:telegram-poll {--once : معالجة دفعة واحدة ثم التوقف}';

    protected $description = 'تشغيل بوت تلغرام وصلة (استقبال الرسائل باستمرار)';

    public function handle(TelegramClient $tg, BasketBot $bot): int
    {
        if (! $tg->configured()) {
            $this->error('ضعي TELEGRAM_BOT_TOKEN في ملف .env أولاً (من BotFather).');

            return self::FAILURE;
        }

        // الاستطلاع لا يعمل إن كان webhook مفعّلاً — نلغيه (الرسائل المعلّقة تبقى)
        $tg->call('deleteWebhook', ['drop_pending_updates' => false]);
        $me = $tg->call('getMe')['result'] ?? [];
        $this->info('البوت يعمل: @'.($me['username'] ?? '?').' — اتركي هذه النافذة مفتوحة. (Ctrl+C للإيقاف)');

        $offset = Cache::get('tg:poll-offset');
        do {
            try {
                // ألبوم عم يوصل: انتظار قصير حتى نبعت تأكيده بعد آخر صورة
                $wait = $this->option('once') ? 0 : ($bot->hasPendingAlbums() ? 1 : 25);
                foreach ($tg->getUpdates($offset, $wait) as $update) {
                    $offset = $update['update_id'] + 1;
                    Cache::forever('tg:poll-offset', $offset);
                    $bot->handle($update);
                    $this->line('• رسالة من '.($update['message']['from']['first_name'] ?? '?'));
                }
                $bot->flushAlbums();
            } catch (\Throwable $e) {
                $this->warn('انقطاع مؤقت: '.$e->getMessage().' — إعادة المحاولة بعد 5 ثوانٍ');
                sleep(5);
            }
        } while (! $this->option('once'));

        return self::SUCCESS;
    }
}
