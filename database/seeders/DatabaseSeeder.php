<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // البيانات الأساسية (أدوار، تصنيفات، ماركات، سعر الصرف) — آمنة بكل البيئات
        $this->call([
            RoleSeeder::class,
            CategorySeeder::class,
            BrandSeeder::class,
            AttributeSeeder::class,
            ExternalPlatformSeeder::class,
            ExchangeRateSeeder::class,
        ]);

        // بيانات التجربة (حسابات ومتاجر وطلبات وهمية): ما بتنزل على الإنتاج إلا إذا SEED_DEMO=true
        if (app()->isProduction() && ! filter_var(env('SEED_DEMO', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->warn('Production: demo seeders skipped (set SEED_DEMO=true to run them).');

            return;
        }

        $this->call([
            WaslaSeeder::class,
            WhatsappBroadcastSeeder::class,
            SheinCatalogSeeder::class,
            ExpressSeeder::class,
            CustomerTrackingDemoSeeder::class,
        ]);
    }
}
