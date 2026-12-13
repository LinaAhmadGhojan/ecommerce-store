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
        'fund.manage'      => 'الصندوق وأرشفة السلال',
        'catalog.manage'   => 'المتجر والمنتجات',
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
            'catalog.manage',
        ],

        'accountant' => [
            'dashboard.view',
            'payments.manage',
            'marketers.manage',
            'reports.view',
        ],
    ],

    /*
    | متى يُعتبر الطلب «متأخراً» (بالساعات) — طلب بقي في نفس المرحلة أكثر من هذا.
    | عدّليها حسب واقع الشغل؛ تظهر في الرئيسية وقائمة «المطلوب منك الآن».
    */
    'late_after_hours' => [
        'store' => [
            'pending' => 24,          // بانتظار التأكيد
            'confirmed' => 72,
            'preparing' => 72,        // قيد التجهيز
            'shipped' => 168,         // تم الشحن
            'out_for_delivery' => 48, // خرج للتسليم
        ],
        'links' => [
            'pending' => 24,          // رابط جديد لم يُسعَّر
            'under_review' => 24,
        ],
        'express' => [
            'pending' => 2,           // إكسبرس جديد لم يُقبل
        ],
    ],

    /*
    | السلال (D4)
    */
    'baskets' => [
        'carton_fee_aed' => (float) env('BASKET_CARTON_FEE_AED', 165), // شحن الكرتون لسوريا
        'pieces_per_carton' => [75, 100],  // لاقتراح عدد الكراتين فقط — الإدخال يدوي
        'default_days' => 7,               // مدة السلة الجديدة إن لم يُحدَّد تاريخ النهاية
        'eta_spread_days' => 2,            // الموعد يُعرض كمدى: من … إلى (+2 يوم)
    ],

    // تصميم ليبل الشحن: exports.label-classic (ليبل وصلة الأصلي — الأساسي) أو exports.label (ليبل شحن عالمي بالعربي)
    'label_view' => env('WASLA_LABEL_VIEW', 'exports.label-classic'),

    // نسبة صندوق وصلة من ربح كل سلة (تُقترح وقت الأرشفة وتأكدها المديرة)
    'fund_percent' => (int) env('WASLA_FUND_PERCENT', 10),

    // مدة حفظ أرقام الرئيسية مؤقتاً بالثواني (لتخفيف الضغط على القاعدة)
    'overview_cache_seconds' => 60,

    // مدة صلاحية جلسة اللوحة بالساعات (بعدها يُطلب الدخول من جديد)
    'token_hours' => (int) env('PANEL_TOKEN_HOURS', 12),

    // اسم وقدرة التوكن — توكن متجر الزبائن لا يفتح اللوحة
    'token_name' => 'admin-panel',
    'token_ability' => 'panel',
];
