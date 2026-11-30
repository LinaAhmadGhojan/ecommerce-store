<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * لا عمود في القاعدة يتغيّر وحده عند تعديل الصف (ON UPDATE CURRENT_TIMESTAMP).
 * كان يمدّد صلاحية رموز OTP عند كل محاولة خاطئة، ويغيّر وقت مراحل السلة.
 */
class TimestampAutoUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_column_auto_updates_on_row_change(): void
    {
        $auto = DB::select(
            "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) AS col FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND EXTRA LIKE '%on update%'"
        );

        $this->assertSame([], array_map(fn ($r) => $r->col, $auto));
    }

    public function test_otp_expiry_is_not_extended_by_a_failed_attempt(): void
    {
        $expires = now()->addMinutes(10)->startOfSecond();
        $id = DB::table('auth_otps')->insertGetId([
            'channel' => 'email', 'destination' => 'x@wasla.test', 'purpose' => 'login',
            'code' => '123456', 'attempts' => 0, 'expires_at' => $expires,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('auth_otps')->where('id', $id)->increment('attempts');

        $this->assertSame($expires->toDateTimeString(), DB::table('auth_otps')->where('id', $id)->value('expires_at'));
    }
}
