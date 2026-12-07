<?php

// رسائل واتساب المرسلة إلى مشرفي الموقع. تُرسل كل رسالة بجميع لغات الموقع معًا
// (App\Services\WhatsApp\BilingualMessage)، لذا حافظ على تطابقها مع lang/en/whatsapp.php.
return [
    'new_post' => [
        'heading' => '🆕 إعلان جديد على :site',
        'heading_pending' => '⏳ إعلان جديد على :site بانتظار موافقتك',
        'heading_content' => '🆕 جديد على :site',
        'type' => 'القسم: :type',
        'contact' => '📞 للتواصل: :contact',
        'view' => '🔗 على الموقع: :link',
        'admin' => '🛠 في لوحة التحكم: :link',
        'approve' => '✅ للموافقة عليه من لوحة التحكم: :link',
    ],

    'new_stable' => [
        'heading' => '🐎 إسطبل جديد مسجّل على :site بانتظار الموافقة',
        'place' => '📍 :city، :region',
        'owner' => '👤 المالك: :name (:phone)',
        'admin' => '🛠 للمراجعة والموافقة: :link',
    ],

    'refund_due' => [
        'heading' => '💸 استرداد مستحق على :site',
        'reason' => [
            'booking_cancelled' => 'أُلغي حجز مدفوع.',
            'paid_after_cancel' => 'وصل الدفع لطلب كان قد أُلغي من قبل.',
        ],
        'order' => '🧾 الطلب: :number',
        'booking' => '🐎 الحجز :reference في :stable',
        'customer' => '👤 العميل: :name (:phone)',
        'amount' => '💰 المبلغ المسترد: :amount',
        'stable_account' => '🏦 دُفع المبلغ في حساب الإسطبل نفسه: يتم الاسترداد من هناك.',
        'admin' => '🛠 أتمّ الاسترداد ثم سجّله في لوحة الإدارة: :link',
    ],

    'youtube' => [
        'heading' => '▶️ جديد على يوتيوب: :channel',
        'public_heading' => '🎬 جديد في مكتبة الفيديو: :channel',
        'watch' => '▶️ شاهده على موقعنا: :link',
        'kind' => 'النوع: :kind',
        'live' => '🔴 بث مباشر الآن',
        'upcoming' => '📅 بث مباشر أو عرض أول مجدول',
        'upcoming_at' => '📅 بث مباشر أو عرض أول يبدأ :time (بتوقيت مسقط)',
        'not_embeddable' => '⚠️ القناة لا تسمح بتشغيله على مواقع أخرى، لذا لا يمكن تشغيله في مكتبة الفيديو.',
        'more' => '…و:count غيرها في صندوق الوارد.',
        'added' => '📚 أُضيف إلى مكتبة الفيديو وهو ظاهر: :link',
        'public' => '🌐 على الموقع: :link',
        'added_hidden' => '📚 أُضيف إلى مكتبة الفيديو مخفيًا حتى تنشره: :link',
        'inbox' => '🛠 للإضافة إلى مكتبة الفيديو: :link',
    ],

    'race_result' => [
        'heading' => 'نتائج السباق: :race',
        'jockey' => 'الفارس: :name',
        'trainer' => 'المدرب: :name',
        'owner' => 'المالك: :name',
        'margin' => 'الفارق :value',
        'replay' => 'إعادة السباق: :link',
        'no_replay' => 'إعادة السباق: لم تُنشر على يوتيوب بعد',
        'page' => 'النتائج كاملة: :link',
        'video_heading' => 'إعادة السباق متاحة على يوتيوب: :race',
    ],

    'booking_ticket' => [
        'confirmed' => '✅ تم تأكيد حجزك في :stable: :offering، :date :time، :riders. :payment. التذكرة مرفقة: اعرض رمز QR في الإسطبل لتسجيل الحضور. التفاصيل: :url',
        'reminder' => '⏰ نراك غدًا في :stable: :offering، :date :time. التذكرة مرفقة: اعرض رمز QR عند وصولك.',
    ],

    'stable_sales_report' => "📊 تقرير مبيعات :stable\n:period\nالحجوزات: :bookings\nما دفعه العملاء: :collected\nحصتك: :share\nكشف الحساب: :url",

    'auction_application' => [
        'heading' => '🐎 :site: بائع يريد عرض حصان في مزاد',
        'horse' => 'الحصان: :name (:gender)',
        'bloodline' => 'الأب :sire، الأم :dam',
        'reserve' => 'أقل سعر يقبل به: :amount',
        'seller' => 'البائع: :name، :phone',
        'admin' => 'راجعه: :link',
    ],

    'auction_registration' => [
        'heading' => '🔔 :site: مزايد بانتظار الموافقة',
        'auction' => 'المزاد: :auction',
        'bidder' => 'المزايد :number: :name، :phone',
        'deposit_paid' => 'التأمين: مدفوع',
        'no_deposit' => 'التأمين: غير مطلوب',
        'admin' => 'اقبله أو ارفضه (تبويب المزايدون): :link',
    ],

    'post_types' => [
        'transfer_post' => 'لوحة النقل',
        'horse_sale_post' => 'خيول للبيع',
        'tool_sale_post' => 'أدوات للبيع',
        'farrier' => 'البياطرة',
        'jockey' => 'الفرسان',
        'trainer' => 'المدربون',
        'stable' => 'الإسطبلات',
        'clinic' => 'العيادات',
        'center' => 'المراكز',
        'shop' => 'المتاجر',
        'stallion' => 'الفحول',
        'auction' => 'المزادات',
        'event' => 'الفعاليات',
        'blog_post' => 'المدونة',
        'library_video' => 'مكتبة الفيديو',
        'stable_registration' => 'تسجيل إسطبلات جديدة',
        'youtube_video' => 'فيديوهات يوتيوب جديدة (القنوات المتابعة)',
        'race_result' => 'نتائج السباقات (تُرسل تلقائيًا عند نشرها)',
        'booking_ticket' => 'تذاكر الحجز للعملاء (PDF برمز QR لتسجيل الحضور)',
        'stable_sales_report' => 'تقارير المبيعات لملّاك الإسطبلات (تُضبط في كل إسطبل)',
        'refund_due' => 'الاستردادات المستحقة (إلغاء حجز مدفوع، أو دفع لطلب ملغى)',
        'auction_messages' => 'رسائل المزادات للمزايدين والبائعين (القبول، المزايدة عليك، قرب الإغلاق، الفوز، استحقاق الفاتورة، النتائج)',
        'auction_application' => 'طلبات البائعين الجديدة للمزادات',
        'auction_registration' => 'مزايدون بانتظار الموافقة',
    ],

    'transfer_kinds' => [
        'offer' => 'يعرض النقل',
        'request' => 'يبحث عن نقل',
    ],

    'fields' => [
        'name' => 'الاسم: :value',
        'kind' => 'الإعلان: :value',
        'route' => 'من :from إلى :to',
        'date' => 'التاريخ: :value',
        'capacity' => 'السعة: :value',
        'category' => 'الفئة: :value',
        'city' => 'المدينة: :value',
        'riding_types' => 'أنواع الفروسية: :value',
        'disciplines' => 'التخصصات: :value',
        'price' => 'السعر: :value',
        'negotiable' => '(قابل للتفاوض)',
    ],

    'test' => '✅ رسالة تجريبية من :site: تنبيهات المشرفين عبر واتساب تعمل.',
];
