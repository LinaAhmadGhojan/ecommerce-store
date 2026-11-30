<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * إنشاء حساب للوحة الإدارة أو تغيير كلمة مروره — من الطرفية، بدون أن تظهر كلمة المرور على الشاشة.
 *
 *   php artisan wasla:panel-user
 */
class PanelUserCommand extends Command
{
    protected $signature = 'wasla:panel-user';

    protected $description = 'إنشاء حساب لوحة إدارة (مديرة/موظف/محاسب) أو تغيير كلمة مروره';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->ask('البريد الإلكتروني')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('البريد غير صحيح.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        $roles = array_keys(config('panel.roles'));
        $role = $this->choice('الدور', $roles, $user?->role?->name && in_array($user->role->name, $roles, true) ? $user->role->name : 'admin');
        $name = $this->ask('الاسم', $user?->name ?? 'مديرة وصلة');

        $password = (string) $this->secret('كلمة المرور (لن تظهر أثناء الكتابة، 10 أحرف على الأقل)');
        if (mb_strlen($password) < 10) {
            $this->error('كلمة المرور قصيرة — 10 أحرف على الأقل.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('أعيدي كتابة كلمة المرور')) {
            $this->error('كلمتا المرور غير متطابقتين.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make($password),
            'role_id' => Role::where('name', $role)->value('id'),
            'is_active' => true,
        ]);

        // كلمة مرور جديدة ← تسقط كل جلسات اللوحة القديمة لهذا الحساب
        $user->tokens()->where('name', config('panel.token_name'))->delete();

        $this->info("تم. ادخلي إلى اللوحة بالبريد {$email} (الدور: {$role}).");

        return self::SUCCESS;
    }
}
