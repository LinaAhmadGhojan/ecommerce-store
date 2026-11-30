<?php

/*
|--------------------------------------------------------------------------
| صلاحيات لوحة الإدارة (wasla-admin)
|--------------------------------------------------------------------------
|
| كل صلاحية = مفتاح ونص عربي يظهر في اللوحة.
| كل دور يأخذ قائمة صلاحيات، و '*' تعني كل الصلاحيات.
| الأدوار غير المذكورة هنا (customer, seller, driver) لا تدخل اللوحة أبداً.
|
| لإضافة موظف جديد بصلاحيات محدودة: أعطيه دور staff أو accountant،
| أو أضيفي دوراً جديداً هنا وفي جدول roles.
|
*/

return [

    'permissions' => [
        'dashboard.view'   => 'عرض الرئيسية',
        'baskets.manage'   => 'إدارة السلال',
        'orders.manage'    => 'إدارة الطلبات',
        'express.manage'   => 'طلبات الإكسبرس',
        'customers.manage' => 'إدارة الزبائن',
        'payments.manage'  => 'المدفوعات والعرابين',
        'delivery.manage'  => 'الشحن والتوصيل',
        'marketers.manage' => 'المسوّقون والعمولات',
        'reports.view'     => 'التقارير',
        'settings.manage'  => 'الإعدادات',
        'staff.manage'     => 'الموظفون والصلاحيات',
    ],

    'roles' => [
        'admin' => ['*'],

        'staff' => [
            'dashboard.view',
            'baskets.manage',
            'orders.manage',
            'express.manage',
            'customers.manage',
            'delivery.manage',
        ],

        'accountant' => [
            'dashboard.view',
            'payments.manage',
            'marketers.manage',
            'reports.view',
        ],
    ],

    // مدة صلاحية جلسة اللوحة بالساعات (بعدها يُطلب الدخول من جديد)
    'token_hours' => (int) env('PANEL_TOKEN_HOURS', 12),

    // اسم وقدرة التوكن — توكن متجر الزبائن لا يفتح اللوحة
    'token_name' => 'admin-panel',
    'token_ability' => 'panel',
];
