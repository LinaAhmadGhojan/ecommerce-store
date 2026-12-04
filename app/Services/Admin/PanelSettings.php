<?php

namespace App\Services\Admin;

use App\Services\StoreSettings;

/**
 * إعدادات لوحة الإدارة التي تغيّرها المديرة بنفسها (D7) — محفوظة مع إعدادات المتجر
 * (storage/app/settings/store.json)، والقيمة في config/panel.php تبقى احتياطية.
 */
class PanelSettings
{
    public function __construct(private StoreSettings $store)
    {
    }

    /** سعر شحن الكرتون الواحد لسوريا بالدرهم — يُثبَّت لكل سلة جديدة عند فتحها */
    public function cartonFeeAed(): float
    {
        return (float) $this->store->get('panel.carton_fee_aed', config('panel.baskets.carton_fee_aed', 165));
    }

    /** نسبة العربون المطلوبة من مبلغ الزبونة (%) — تُنبّه السلة عن الزبائن تحتها */
    public function depositPercent(): int
    {
        return (int) $this->store->get('panel.deposit_percent', 30);
    }

    /** قناة/مجموعة الفرز في تلغرام — تُربط من البوت (أو TELEGRAM_TEAM_CHAT_ID في .env) */
    public function telegramChannel(): ?array
    {
        $saved = $this->store->get('panel.telegram_channel');
        if (is_array($saved) && ! empty($saved['id'])) {
            return $saved;
        }

        return config('telegram.team_chat_id') ? ['id' => config('telegram.team_chat_id'), 'title' => null] : null;
    }

    /** النشر بقناة الفرز (المديرة وقّفته 4 كانون الأول 2026 — بيرجع بإعداد واحد) */
    public function channelEnabled(): bool
    {
        return (bool) ($this->store->get('panel.telegram_channel_enabled') ?? true);
    }

    public function setChannelEnabled(bool $on): void
    {
        $all = $this->store->all();
        data_set($all, 'panel.telegram_channel_enabled', $on);
        $this->store->put($all);
    }

    public function setTelegramChannel(int|string $id, ?string $title): void
    {
        $all = $this->store->all();
        data_set($all, 'panel.telegram_channel', ['id' => $id, 'title' => $title]);
        $this->store->put($all);
    }

    public function update(array $values): void
    {
        $all = $this->store->all();
        foreach (['carton_fee_aed', 'deposit_percent'] as $key) {
            if (array_key_exists($key, $values)) {
                data_set($all, "panel.$key", $values[$key]);
            }
        }
        $this->store->put($all);
    }
}
