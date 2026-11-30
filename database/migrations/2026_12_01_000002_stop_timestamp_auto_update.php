<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * على MariaDB/MySQL (مع explicit_defaults_for_timestamp=OFF) أول عمود TIMESTAMP NOT NULL في الجدول
 * يأخذ تلقائياً ON UPDATE CURRENT_TIMESTAMP — أي تعديل على الصف يكتب فوقه وقت الخادم المحلي.
 *
 *  - auth_otps.expires_at: كل محاولة خاطئة (increment attempts) كانت تمدّد صلاحية الرمز ~3 ساعات.
 *  - stage_events.happened_at: تسجيل عدد المُبلَّغات كان يغيّر وقت المرحلة.
 *
 * الحل: DATETIME — لا تحويل مناطق زمنية ولا تحديث تلقائي، والتطبيق يكتب الوقت بنفسه.
 */
return new class extends Migration
{
    private array $columns = [
        ['auth_otps', 'expires_at'],
        ['stage_events', 'happened_at'],
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ($this->columns as [$table, $column]) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` DATETIME NOT NULL");
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ($this->columns as [$table, $column]) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL");
        }
    }
};
