<?php

return [
    'ad_approved' => 'تمت الموافقة على إعلانك ":title".',
    'ad_rejected' => 'تم رفض إعلانك ":title". السبب: :reason',
    'paid_ad_rejected' => 'تم رفض إعلانك ":title": :reason. عاد مكانه إلى باقة :package (متبقي :left أماكن). المكان غير محجوز: يمكن لإعلان جديد أن يشغله. إذا كانت الباقة ممتلئة أو منتهية، يمكنك إعادة إرسال هذا الإعلان كإعلان مجاني.',
    'revision_approved' => [
        'edit' => 'تمت الموافقة على تعديل إعلانك ":title" وهو منشور بالتغييرات الجديدة.',
        'replace' => 'تمت الموافقة على الإعلان البديل لإعلانك ":title" وأصبح منشورًا.',
        'correction' => 'تمت الموافقة على تصحيح إعلانك ":title" وأصبح منشورًا من جديد.',
    ],
    'revision_rejected' => [
        'edit' => 'تم رفض تعديل إعلانك ":title" وبقي إعلانك كما هو. السبب: :reason',
        'replace' => 'تم رفض الإعلان البديل لإعلانك ":title" وبقي إعلانك كما هو. السبب: :reason',
        'correction' => 'تم رفض تصحيح إعلانك ":title". السبب: :reason',
    ],
    'ad_suspended' => 'تم إيقاف إعلانك ":title". السبب: :reason. :mode',
    'ad_reinstated' => 'تم رفع الإيقاف عن إعلانك ":title".',
    'ad_moved' => 'تم نقل إعلانك ":title" إلى القسم ":category".',
    'ad_move_summary' => 'تم نقل :count من إعلاناتك إلى القسم ":category".',
    'ad_expired' => 'انتهت مدة إعلانك ":title".',
    'subscription_gift_received' => 'هدية من 4Deal: :package. تبدأ :starts وتنتهي :ends.',
    'subscription_started' => 'بدأ اشتراكك في باقة :package وينتهي :ends.',
    'subscription_ending' => 'ينتهي اشتراكك في باقة :package بعد :days يوم (:ends).',
    'subscription_ended' => 'انتهى اشتراكك في باقة :package وتم إيقاف إعلاناتك المنشورة.',
    'ads_grace_reminder' => 'سيتم حذف :count من إعلاناتك الموقوفة بعد :days أيام. اشترك في باقة أو انقلها إلى اشتراك آخر.',
    'ads_deleted_after_grace' => 'انتهت مهلة :days أيام وتم حذف :count من إعلاناتك الموقوفة.',
    'ads_returned' => 'عاد :count من إعلاناتك الموقوفة في باقة :package. المتبقي لإعلانات جديدة: :left.',
    'ads_choice_open' => 'إعلاناتك الموقوفة (:count) أكثر من الأماكن في باقة :package (:places). اختر ما يعود قبل :ends.',
    'ads_choice_24h' => 'بقي يوم واحد لاختيار الإعلانات التي تعود في باقة :package (:count إعلان، :places مكان). ينتهي الاختيار :ends.',
    'ads_choice_6h' => 'بقيت 6 ساعات لاختيار الإعلانات التي تعود في باقة :package (:count إعلان، :places مكان). ينتهي الاختيار :ends.',
    'ads_choice_applied' => 'انتهى وقت الاختيار في باقة :package: عاد :kept من أقدم إعلاناتك وتم حذف :removed.',
];
