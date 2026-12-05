<?php

return [
    'validation' => [
        'failed' => 'البيانات المدخلة غير صحيحة.',
        'arabic_required' => 'النص العربي مطلوب.',
    ],
    'auth' => [
        'unauthenticated' => 'يجب تسجيل الدخول أولاً.',
        'forbidden' => 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
        'invalid_credentials' => 'بيانات الدخول غير صحيحة.',
        'account_suspended' => 'حسابك موقوف. تواصل مع الدعم.',
        'account_deactivated' => 'هذا الحساب معطّل.',
        'too_many_attempts' => 'محاولات كثيرة. حاول مرة أخرى لاحقاً.',
        'code_invalid' => 'الرمز غير صحيح.',
        'code_expired' => 'انتهت صلاحية الرمز.',
        'code_burned' => 'الرمز لم يعد صالحاً. اطلب رمزاً جديداً.',
        'backup_code_invalid' => 'رمز الطوارئ غير صحيح أو مستخدم.',
        'challenge_invalid' => 'خطوة تسجيل الدخول غير صالحة. ابدأ من جديد.',
        'token_expired' => 'انتهت الجلسة. سجّل الدخول مرة أخرى.',
        'refresh_reused' => 'تم إلغاء هذه الجلسة. سجّل الدخول مرة أخرى.',
        'captcha_failed' => 'فشل التحقق من الكابتشا.',
        'wrong_guard' => 'لا يمكن استخدام هذا الرمز هنا.',
        'registrations_disabled' => 'التسجيل الجديد مغلق حالياً.',
    ],
    'identity' => [
        'email_taken' => 'هذا البريد الإلكتروني مسجّل بالفعل.',
        'mobile_taken' => 'رقم الموبايل مسجّل بالفعل. تواصل مع الدعم إذا كان رقمك.',
        'common_password' => 'كلمة المرور شائعة جداً أو تساوي رقم موبايلك.',
        'arabic_digits_not_allowed' => 'استخدم الأرقام الإنجليزية (0-9) لرقم الموبايل.',
    ],
    'http' => [
        'not_found' => 'المورد غير موجود.',
        'method_not_allowed' => 'الطريقة غير مسموح بها.',
        'too_many_requests' => 'محاولات كثيرة. حاول مرة أخرى لاحقاً.',
    ],
    'settings' => [
        'unknown_key' => 'هذا الإعداد غير موجود.',
    ],
    'legal' => [
        'version_locked' => 'لا يمكن تعديل نسخة منشورة.',
    ],
    'authz' => [
        'cannot_edit_own_roles' => 'لا يمكنك تعديل أدوارك بنفسك.',
        'cannot_grant_unheld_permission' => 'لا يمكنك منح صلاحية لا تملكها.',
        'last_super_admin' => 'لا يمكن إزالة آخر مدير عام أو تخفيض دوره.',
        'role_locked' => 'هذا الدور محمي ولا يمكن تعديله أو حذفه.',
    ],
    'server' => [
        'error' => 'حدث خطأ غير متوقع.',
    ],
];
