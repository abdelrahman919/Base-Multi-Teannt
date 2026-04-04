<?php

declare(strict_types=1);

return [

    'auth' => [
        'invalid_credentials' => 'بيانات الاعتماد غير صحيحة.',
        'account_inactive'    => 'الحساب غير مفعّل.',
        'logged_in'           => 'تم تسجيل الدخول بنجاح.',
        'logged_out'          => 'تم تسجيل الخروج بنجاح.',
        'registered'          => 'تم إنشاء الحساب بنجاح.',
        'user_fetched'        => 'تم جلب بيانات المستخدم بنجاح.',
        'profile_fetched'     => 'تم جلب الملف الشخصي بنجاح.',
        'admin_fetched'       => 'تم جلب بيانات المدير بنجاح.',
    ],

    'impersonation' => [
        'started'                    => 'تم بدء جلسة انتحال الهوية.',
        'ended'                      => 'تم إنهاء جلسة انتحال الهوية.',
        'chained_not_allowed'        => 'لا يمكن بدء جلسة انتحال هوية أثناء حمل رمز انتحال هوية آخر.',
        'no_active_session'          => 'لا توجد جلسة انتحال هوية نشطة لإيقافها.',
        'self_not_allowed'           => 'لا يمكن انتحال هويتك الخاصة.',
        'super_tenant_not_allowed'   => 'لا يمكن انتحال هوية مستخدم super_tenant.',
        'already_being_impersonated' => 'هذا المستخدم يخضع بالفعل لجلسة انتحال هوية نشطة.',
    ],

    'tenants' => [
        'provisioned'    => 'تم تهيئة المستأجر بنجاح.',
        'deleted'        => 'تم حذف المستأجر بنجاح.',
        'already_exists' => 'يوجد مستأجر بهذا المعرف بالفعل.',
    ],

    'audit' => [
        'events' => [
            'login'               => 'تسجيل دخول ناجح',
            'logout'              => 'تسجيل خروج',
            'login_failed'        => 'محاولة دخول فاشلة',
            'register'            => 'إنشاء حساب جديد',
            'impersonation_start' => 'بدء جلسة انتحال هوية',
            'impersonation_stop'  => 'إنهاء جلسة انتحال هوية',
        ],
    ],

];
