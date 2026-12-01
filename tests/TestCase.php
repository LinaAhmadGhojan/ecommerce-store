<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // لا اختبار يتصل بالإنترنت (Firebase، واتساب، تلغرام…) — أي طلب HTTP غير مزيّف يُفشل الاختبار
        Http::preventStrayRequests();

        // إعدادات المتجر محفوظة في ملف على القرص المحلي — الاختبارات تعمل على نسخة وهمية حتى لا تغيّر الإعدادات الحقيقية
        Storage::fake('local');
    }
}
