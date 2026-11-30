<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * دوران جديدان للوحة الإدارة: موظف (staff) ومحاسب (accountant).
 * صلاحيات كل دور معرّفة في config/panel.php.
 */
return new class extends Migration
{
    private array $roles = [
        'staff' => 'موظف',
        'accountant' => 'محاسب',
    ];

    public function up(): void
    {
        foreach ($this->roles as $name => $label) {
            if (! DB::table('roles')->where('name', $name)->exists()) {
                DB::table('roles')->insert([
                    'name' => $name,
                    'label' => $label,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('roles')->whereIn('name', array_keys($this->roles))->pluck('id');

        // لا نحذف دوراً عليه مستخدمون
        if (DB::table('users')->whereIn('role_id', $ids)->exists()) {
            return;
        }

        DB::table('roles')->whereIn('id', $ids)->delete();
    }
};
