<?php

declare(strict_types=1);

return [
    'checkout_reminder_offer' => 'استخدم الرمز :code لخصم :percent%.',
    'title' => 'الإشعارات',
    'empty' => 'لا توجد إشعارات بعد.',
    'see_all' => 'عرض كل الإشعارات',
    'mark_all_read' => 'تعليم الكل كمقروء',
    'unread' => 'غير مقروء',
    'bell' => [
        'label' => 'الإشعارات|الإشعارات، إشعار واحد غير مقروء|الإشعارات، إشعاران غير مقروءين|الإشعارات، :count إشعارات غير مقروءة|الإشعارات، :count إشعارًا غير مقروء|الإشعارات، :count إشعار غير مقروء',
    ],
    'staff_alert_logged' => 'أُرسل تنبيه للفريق (:type).',
    'types' => [
        'new_login' => [
            'title' => 'تسجيل دخول جديد إلى حسابك',
            'body' => ':device، من :ip في :time. إن لم تكن أنت، فغيّر كلمة المرور الآن.',
        ],
        'welcome' => [
            'title' => 'مرحبًا بك في :brand',
            'body' => 'ابدأ بباقتك: أجب عن بضعة أسئلة واطّلع على الخطوات المناسبة لك.',
            'trial' => 'تستمر تجربتك المجانية حتى :date: يعمل المساعد الذكي وحدود التجربة حتى ذلك الحين. بعدها اختر باقة مدفوعة لمواصلة استخدامها.',
        ],
        'plan_changed' => [
            'title' => 'باقتك الآن :plan',
            'body' => 'اطّلع على ما تتضمنه في صفحة الخطط والأسعار.',
        ],
        'payment_received' => [
            'title' => 'تم استلام الدفعة: باقة :plan مفعّلة',
            'body' => 'دفعت :amount. باقتك سارية حتى :until.',
        ],
        'partner_status' => [
            'title' => 'طلب الشراكة: :status',
            'body' => ':message',
        ],
        'partner_commission' => [
            'title' => 'ربحت :amount',
            'body' => 'دفع أحدهم باستخدام رمزك :code.',
        ],
        'partner_payout' => [
            'title' => 'أُرسلت دفعة: :amount',
            'body' => 'مرجع التحويل :reference. التفاصيل في صفحة الشريك.',
        ],
        'staff_partner_application' => [
            'title' => ':name قدّم على برنامج الشركاء',
            'body' => 'راجع الطلب.',
        ],
        'payment_rejected' => [
            'title' => 'تعذّر تأكيد تحويلك (:reference)',
            'body' => ':note',
        ],
        'pack_received' => [
            'title' => 'أُضيفت الاستخدامات: :pack',
            'body' => 'دفعت :amount. تُحتسب في هذه المدة.',
        ],
        'uses_gifted' => [
            'title' => 'هدية من :brand: :amount استخدامات إضافية لـ :feature',
            'body' => ':note',
            'default_body' => 'أُضيفت إلى باقتك الآن، وتجدها في صفحة الاستخدام.',
        ],
        'team_message' => [
            'title' => ':subject',
            'body' => ':message',
        ],
        'staff_cancellation_request' => [
            'title' => ':name طلب استرداد',
            'body' => ':amount، :reference. السبب: :reason.',
        ],
        'staff_payment_receipt' => [
            'title' => ':name أرسل إيصال تحويل',
            'body' => ':amount، :reference. أكّده أو ارفضه.',
        ],
        'staff_partner_payout_request' => [
            'title' => ':name طلب تحويل أرباحه',
            'body' => 'المبلغ الجاهز للتحويل :amount.',
        ],
        'checkout_reminder' => [
            'title' => 'اشتراكك في :plan بانتظارك',
            'body' => 'كنت على بُعد خطوة من :plan (:period). اختياراتك محفوظة، أكمل متى ما كنت مستعدًا. :offer',
        ],
        'renewal_invoice' => [
            'title' => 'فاتورة تجديد :plan جاهزة للدفع',
            'body' => ':amount. تنتهي باقتك في :date؛ ادفع قبلها لتستمر دون انقطاع.',
        ],
        'subscription_ending' => [
            'title' => 'تنتهي باقة :plan في :date',
            'body' => 'جدّدها من صفحة الباقة والفواتير لتحتفظ بمزاياها.',
        ],
        'staff_support_message' => [
            'title' => 'رسالة دعم جديدة من :name',
            'body' => 'الموضوع: :topic.',
        ],
        'staff_forum_report' => [
            'title' => 'بلاغ جديد: :reason',
            'body' => 'في «:thread».',
        ],
        'staff_new_member' => [
            'title' => 'عضو جديد: :name',
            'body' => ':email · سجّل عبر :method.',
        ],
        'staff_new_subscription' => [
            'title' => ':name أصبح على باقة :plan',
            'body' => 'وُضع عضو على باقة.',
        ],
        'staff_new_thread' => [
            'title' => 'موضوع جديد من :name',
            'body' => '«:thread»',
        ],
        'review_approved' => [
            'title' => 'أصبح تقييمك منشورًا',
            'body' => 'شكرًا لمشاركتك تجربتك مع :brand.',
        ],
        'staff_new_review' => [
            'title' => 'تقييم جديد من :name (:rating من 5)',
            'body' => 'بانتظار الموافقة.',
        ],
        'staff_chat_message' => [
            'title' => 'رسالة جديدة من :name في :channel',
            'body' => '«:message»',
        ],
        'staff_knowledge_review' => [
            'title' => 'سؤال يحتاج إلى مراجعة: «:question»',
            'body' => ':question_status. اعتمد إجابته أو صحّحها.',
        ],
        'staff_ai_question' => [
            'title' => 'سؤال جديد عبر :channel',
            'body' => '«:question»',
        ],
        'staff_ai_task' => [
            'title' => 'مهمة ذكاء اصطناعي: :feature',
            'body' => ':model · :tokens رمز · :cost$ · :name',
        ],
        'staff_payment_started' => [
            'title' => 'بدأ :name الدفع',
            'body' => ':item · :amount · :method',
        ],
        'staff_checkout_opened' => [
            'title' => 'فُتحت صفحة الدفع: :plan',
            'body' => ':name · :period',
        ],
        'staff_promo_used' => [
            'title' => 'استُخدم رمز الخصم :code',
            'body' => 'دفع :name :amount.',
        ],
        'staff_post_published' => [
            'title' => 'نُشر: :post',
            'body' => 'على المدونة الآن.',
        ],
        'staff_forum_reply' => [
            'title' => 'ردّ :name في «:thread»',
            'body' => '«:excerpt»',
        ],
        'staff_telegram_answered' => [
            'title' => 'سؤال من المحادثات بإجابة: «:thread»',
            'published' => 'نُشر في المنتدى مع إجابته.',
            'review' => 'ينتظر مراجعتك في الإدارة > قاعدة المعرفة > المنتدى.',
        ],
        'staff_telegram_unanswered' => [
            'title' => 'سؤال من المحادثات: «:thread»',
            'published' => 'نُشر في المنتدى وينتظر إجابة.',
            'review' => 'ينتظر مراجعتك في الإدارة > قاعدة المعرفة > المنتدى.',
        ],
        'staff_chat_started' => [
            'title' => 'محادثة جديدة عبر :channel',
            'body' => ':name',
        ],
        'staff_chat_linked' => [
            'title' => 'ربط :name حسابه في :channel',
            'body' => 'باسم :contact.',
        ],
        'staff_daily_report' => [
            'title' => 'التقرير اليومي: :date',
            'body' => 'الزيارات: :visits (:visitors زائر، :views صفحة)
أعضاء جدد: :members
صفحة الدفع: فُتحت :checkouts، ودُفع :paid
المدفوعات: :payments (:amount)
الذكاء الاصطناعي: :ai_calls مهمة، :ai_cost$',
        ],
        'staff_blog_comment' => [
            'title' => 'تعليق جديد من :name على «:post»',
            'body' => ':excerpt',
        ],
        'staff_extension_connected' => [
            'title' => ':name ربط إضافة كروم',
            'body' => 'اتصال جديد بالإضافة.',
        ],
        'staff_email_failed' => [
            'title' => 'بريد إلى :email: :email_status',
            'body' => 'تعذّر تسليم رسالة بريد. تحقق من العنوان وسجل البريد.',
        ],
        'staff_health_failing' => [
            'title' => 'لا فحوصات فاشلة|فحص واحد فاشل|فحصان فاشلان|:count فحوصات فاشلة|:count فحصًا فاشلًا|:count فحص فاشل',
            'body' => ':checks',
        ],
        'profile_comment' => [
            'title' => 'علّق :name على ملفك',
            'body' => ':excerpt',
        ],
        'forum_reply' => [
            'title' => 'ردّ :name على «:thread»',
            'body' => ':excerpt',
        ],
        'forum_mention' => [
            'title' => 'أشار إليك :name في «:thread»',
            'body' => ':excerpt',
        ],
        'forum_answer' => [
            'title' => 'اختير ردّك كإجابة',
            'body' => 'اختار :name ردّك في «:thread» كإجابة.',
        ],
        'forum_telegram_answered' => [
            'title' => 'أُجيب في المنتدى: «:thread»',
            'body' => 'سؤال طُرح في المحادثات، مع إجابته.',
        ],
        'forum_telegram_unanswered' => [
            'title' => 'سؤال ينتظر إجابة: «:thread»',
            'body' => 'طُرح في المحادثات. هل تستطيع المساعدة؟',
        ],
        'forum_rating' => [
            'title' => 'وجد :name مشاركتك مفيدة',
            'body' => 'في «:thread».',
        ],
        'announcement' => [
            'title' => 'إعلان',
        ],
        'follow_up_trial_ending' => [
            'title' => 'تنتهي تجربتك المجانية في :date',
            'body' => 'اختر باقة قبل ذلك لتحتفظ بكل ما تستخدمه الآن دون انقطاع.',
        ],
        'follow_up_trial_ended' => [
            'title' => 'انتهت تجربتك المجانية',
            'body' => 'اختر باقة لتستعيد المساعد الذكي والحدود الأعلى. كل ما أضفته ما زال محفوظًا.',
        ],
        'follow_up_plan_ended' => [
            'title' => 'انتهت باقة :plan',
            'body' => 'مهامك وإعداداتك محفوظة. جدّد من صفحة الأسعار لتستعيد مزاياها.',
        ],
        'follow_up_onboarding' => [
            'title' => 'أكمل خطوات البداية',
            'body' => 'بضعة أسئلة سريعة، ويعرض لك :brand الخطوات والباقة المناسبة لك.',
        ],
        'follow_up_inactive' => [
            'title' => 'كل شيء كما تركته',
            'body' => 'مهامك وباقتك وإعداداتك بانتظارك. سجّل الدخول لتكمل من حيث توقفت.',
        ],
        'order_placed' => [
            'title' => 'تم استلام الطلب :number',
            'body' => 'الإجمالي :total، والدفع: :method. سنبقيك على اطلاع.',
        ],
        'order_paid' => [
            'title' => 'تم استلام دفع الطلب :number',
            'body' => 'شكرًا لك. نجهّز طلبك الآن.',
        ],
        'order_shipped' => [
            'title' => 'طلبك :number في الطريق',
            'body' => 'شُحن مع :carrier. رقم التتبع: :tracking.',
        ],
        'order_shipment' => [
            'title' => 'تحديث على الطلب :number',
            'body' => 'شحنتك: :status.',
        ],
        'order_delivered' => [
            'title' => 'تم تسليم الطلب :number',
            'body' => 'نتمنى أن ينال إعجابك، وأخبرنا برأيك.',
        ],
        'order_digital' => [
            'title' => 'منتجات طلبك :number جاهزة',
            'body' => 'تجد التنزيلات أو الرموز أو بيانات الدخول أدناه وفي صفحة طلبك.',
        ],
        'order_cancelled' => [
            'title' => 'أُلغي الطلب :number',
            'body' => 'السبب: :reason',
        ],
        'order_refunded' => [
            'title' => 'استرداد للطلب :number',
            'body' => 'سيعود إليك مبلغ :amount.',
        ],
        'order_message' => [
            'title' => 'رسالة بخصوص الطلب :number',
            'body' => ':message',
        ],
        'order_request_answered' => [
            'title' => 'طلب :type للطلب :number',
            'body' => 'تم الرد على طلبك: :answer. :note',
        ],
        'cart_reminder' => [
            'title' => 'تركت منتجات في سلتك',
            'body' => ':count منتجات بانتظارك.',
        ],
        'review_reply' => [
            'title' => 'رد المتجر على مراجعتك',
            'body' => 'بخصوص :product.',
        ],
        'staff_new_order' => [
            'title' => 'طلب جديد :number: :total',
            'body' => 'من :name.',
        ],
        'staff_order_paid_late' => [
            'title' => 'دُفع الطلب :number بعد انتهاء مهلته',
            'body' => 'دفع :name مبلغ :total وأُعيد فتح الطلب، فتحقق من مخزونه.',
        ],
        'staff_manual_delivery' => [
            'title' => 'الطلب :number يحتاج تسليمًا يدويًا',
            'body' => ':items',
        ],
        'staff_order_request' => [
            'title' => 'طلب على الطلب :number',
            'body' => 'يطلب :name :type.',
        ],
        'staff_low_stock' => [
            'title' => 'قارب على النفاد: :product',
            'body' => 'بقي :count.',
        ],
        'staff_product_review' => [
            'title' => 'مراجعة جديدة لـ :product',
            'body' => 'قيّم :name بـ :rating من 5.',
        ],
    ],
    'cancellation' => [
        'refunded' => [
            'title' => 'تمت الموافقة على طلب الاسترداد',
            'body' => 'أعدنا المبلغ إلى وسيلة الدفع التي استخدمتها، وقد يستغرق ظهوره في حسابك بضعة أيام عمل حسب البنك. توقّف اشتراكك المدفوع وانتقل حسابك إلى الباقة المجانية، ويمكنك الاشتراك من جديد متى شئت. :note',
        ],
        'ended' => [
            'title' => 'توقّف اشتراكك المدفوع',
            'body' => 'انتقل حسابك إلى الباقة المجانية، ويمكنك الاشتراك من جديد متى شئت. :note',
        ],
        'declined' => [
            'title' => 'ردّنا على طلب الاسترداد',
            'body' => 'راجعنا طلبك ولم نتمكن من قبوله، واشتراكك مستمر كما هو. :note',
        ],
    ],
    'security' => [
        'password_changed' => [
            'title' => 'تم تغيير كلمة المرور',
            'body' => 'إذا لم تقم بذلك فأعد تعيين كلمة المرور الآن وتواصل مع الدعم.',
        ],
        'two_factor_enabled' => [
            'title' => 'تم تفعيل التحقق بخطوتين',
            'body' => 'سيطلب حسابك الآن رمزًا من تطبيق المصادقة عند تسجيل الدخول.',
        ],
        'two_factor_disabled' => [
            'title' => 'تم إيقاف التحقق بخطوتين',
            'body' => 'إذا لم تقم بذلك فغيّر كلمة المرور وأعد تفعيله من إعدادات الحساب.',
        ],
        'account_locked' => [
            'title' => 'تم قفل حسابك',
            'body' => 'بعد عدة محاولات خاطئة لكلمة المرور، قُفل تسجيل الدخول لمدة :minutes دقيقة. إن لم تكن أنت فغيّر كلمة المرور.',
        ],
        'changed' => [
            'title' => 'تغيّر أمان حسابك',
            'body' => 'راجع إعدادات حسابك.',
        ],
    ],
    'mail' => [
        'greeting' => 'مرحبًا :name،',
        'open' => 'فتح',
        'manage' => 'اختر الرسائل التي تصلك من إعدادات حسابك: :url',
    ],
    'telegram' => [
        'title' => 'تيليجرام',
        'intro' => 'استقبل إشعاراتك على تيليجرام، واطّلع على حسابك ومهامك وباقتك من بوت :brand.',
        'how' => 'يفتح بوت :brand في تيليجرام برابط يُستخدم مرة واحدة (صالح عشر دقائق). اضغط «ابدأ» هناك للربط.',
        'connect' => 'ربط تيليجرام',
        'linked_as' => 'مرتبط باسم :name.',
        'stopped' => 'أوقفت البوت في تيليجرام: افتحه واضغط «ابدأ» لتصلك الإشعارات مجددًا.',
        'open_bot' => 'فتح البوت',
        'unlink' => 'إلغاء الربط',
        'unlink_confirm' => 'إلغاء ربط تيليجرام؟ لن تصلك الإشعارات هناك بعد الآن.',
        'unlinked' => 'أُلغي ربط تيليجرام.',
    ],
    'whatsapp' => [
        'title' => 'واتساب',
        'intro' => 'اسأل :brand في واتساب واحصل على إجابات عن حسابك ومهامك.',
        'how' => 'احصل على رمز يُستخدم مرة واحدة وأرسله إلى :brand من واتساب.',
        'connect' => 'ربط واتساب',
        'send_message' => 'أرسل هذه الرسالة إلى :brand في واتساب لربط حسابك:',
        'copy' => 'نسخ الرسالة',
        'copied' => 'نُسخت',
        'or_number' => 'لم يفتح واتساب؟ انسخ الرسالة وأرسلها إلى الرقم :number في واتساب.',
        'code_message' => 'ربط :code',
        'open' => 'فتح واتساب',
        'code_hint' => 'يعمل الرمز مرة واحدة، لمدة ثلاثين دقيقة.',
        'linked_as' => 'مرتبط بالرقم :number.',
        'unlink' => 'إلغاء الربط',
        'unlink_confirm' => 'إلغاء ربط واتساب؟',
        'unlinked' => 'أُلغي ربط واتساب.',
    ],
    'preferences' => [
        'channels' => 'التنبيهات وفين توصل لك',
        'channels_intro' => 'على الموقع أو بالبريد أو كليهما، لكل نوع من الإشعارات.',
        'title' => 'الإشعارات',
        'intro' => 'اختر فين توصل لك التنبيهات : في المنصة، أو بالبريد الإلكتروني، أو كليهما.',
        'saved' => 'حُفظت إعدادات الإشعارات.',
        'type' => 'نوع التنبيه',
        'in_app' => 'في المنصة',
        'email' => 'البريد',
        'whatsapp' => 'واتساب',
        'telegram' => 'تيليجرام',
        'security_note' => 'تنبيهات الأمان (كلمة المرور، التحقق بخطوتين، قفل الحساب) تُرسل بالبريد دائمًا.',
        'newsletter' => [
            'label' => 'النشرة البريدية والعروض',
            'hint' => 'أخبار ونصائح وعروض من :brand عبر البريد الإلكتروني. لا تصلك إلا إذا اخترتها، ويمكنك إيقافها في أي وقت.',
            'since' => 'وافقت في :date.',
        ],
        'groups' => [
            'security' => 'الأمان وتسجيل الدخول',
            'billing' => 'الاشتراك والمدفوعات',
            'partners' => 'برنامج الشركاء',
            'account' => 'الحساب',
            'community' => 'المجتمع',
            'news' => 'الأخبار',
            'staff' => 'تنبيهات الفريق',
            'orders' => 'الطلبات',
        ],
        'types' => [
            'new_login' => [
                'label' => 'تسجيلات الدخول الجديدة',
                'hint' => 'عند تسجيل الدخول من متصفح لم تستخدمه من قبل.',
            ],
            'welcome' => [
                'label' => 'الترحيب',
                'hint' => 'عند إنشاء حسابك.',
            ],
            'payment_received' => [
                'label' => 'المدفوعات',
                'hint' => 'عند تأكيد دفعة وبدء باقتك.',
            ],
            'partner_status' => [
                'label' => 'برنامج الشركاء',
                'hint' => 'عند قبول طلبك أو رفضه أو إيقافه.',
            ],
            'partner_commission' => [
                'label' => 'أرباح الشركاء',
                'hint' => 'عندما يدفع أحدهم برمزك الترويجي.',
            ],
            'partner_payout' => [
                'label' => 'دفعات الشركاء',
                'hint' => 'عند إرسال دفعة إلى حسابك البنكي.',
            ],
            'staff_partner_application' => [
                'label' => 'طلبات الشراكة',
                'hint' => 'عندما يقدّم أحدهم على برنامج الشركاء.',
            ],
            'payment_rejected' => [
                'label' => 'تحويلات لم تُؤكَّد',
                'hint' => 'عندما يتعذّر على الفريق تأكيد تحويل بنكي أو من محفظة أجريته.',
            ],
            'pack_received' => [
                'label' => 'الاستخدامات الإضافية',
                'hint' => 'عند إضافة استخدامات إضافية اشتريتها.',
            ],
            'uses_gifted' => [
                'label' => 'استخدامات إضافية من :brand',
                'hint' => 'عندما يمنحك فريق :brand استخدامات إضافية.',
            ],
            'team_message' => [
                'label' => 'رسائل الفريق',
                'hint' => 'رسالة يكتبها لك فريق :brand.',
            ],
            'cancellation_answered' => [
                'label' => 'طلبات الاسترداد',
                'hint' => 'عندما نردّ على طلب الاسترداد.',
            ],
            'staff_cancellation_request' => [
                'label' => 'طلبات الاسترداد',
                'hint' => 'عندما يطلب عضو استرداد مبلغ وفق سياسة الاسترداد.',
            ],
            'staff_payment_receipt' => [
                'label' => 'إيصالات التحويل',
                'hint' => 'عندما يرفع عضو إيصال تحويل بنكي أو من محفظة لتأكيده.',
            ],
            'staff_partner_payout_request' => [
                'label' => 'طلبات تحويل الشركاء',
                'hint' => 'عندما يطلب شريك تحويل رصيده الجاهز.',
            ],
            'renewal_invoice' => [
                'label' => 'فواتير التجديد',
                'hint' => 'مع التجديد التلقائي: فاتورتك التالية قبل انتهاء باقتك.',
            ],
            'checkout_reminder' => [
                'label' => 'تذكيرات إكمال الاشتراك',
                'hint' => 'غادرت صفحة الدفع قبل أن تدفع.',
            ],
            'subscription_ending' => [
                'label' => 'قرب انتهاء الباقة',
                'hint' => 'تذكير قبل انتهاء باقتك المدفوعة.',
            ],
            'plan_changed' => [
                'label' => 'تغيير الباقة',
                'hint' => 'عند تغيير باقتك.',
            ],
            'staff_support_message' => [
                'label' => 'رسائل الدعم',
                'hint' => 'عند وصول رسالة: عبر نموذج التواصل أو بالبريد إلى صندوق الدعم.',
            ],
            'staff_forum_report' => [
                'label' => 'البلاغات',
                'hint' => 'عندما يبلّغ عضو عن مشاركة أو تعليق على ملف.',
            ],
            'staff_new_member' => [
                'label' => 'الأعضاء الجدد',
                'hint' => 'عندما ينشئ أحد حسابًا.',
            ],
            'staff_new_subscription' => [
                'label' => 'المشتركون الجدد',
                'hint' => 'عند وضع عضو على باقة.',
            ],
            'staff_new_thread' => [
                'label' => 'مواضيع المنتدى الجديدة',
                'hint' => 'عندما يبدأ عضو موضوعًا.',
            ],
            'review_approved' => [
                'label' => 'التقييمات',
                'hint' => 'تمت الموافقة على تقييمك وظهر في صفحة التقييمات.',
            ],
            'staff_new_review' => [
                'label' => 'تقييمات جديدة',
                'hint' => 'يكتب عضو تقييمًا أو يعدّله، وينتظر الموافقة.',
            ],
            'staff_chat_message' => [
                'label' => 'رسائل المحادثات',
                'hint' => 'عندما يكتب أحد في تيليجرام أو واتساب: مرة لكل محادثة، حتى تُفتح المحادثة أو بعد ساعة من الهدوء.',
            ],
            'staff_knowledge_review' => [
                'label' => 'أسئلة للمراجعة',
                'hint' => 'سؤال طُرح في المحادثات بلا إجابة بعد، أو قُيّمت إجابته بأنها غير مفيدة أو عُلّمت خاطئة.',
            ],
            'staff_ai_question' => [
                'label' => 'الأسئلة الجديدة',
                'hint' => 'عندما يُطرح على المساعد سؤال جديد (تيليجرام أو واتساب أو التطبيق).',
            ],
            'staff_ai_task' => [
                'label' => 'مهام الذكاء الاصطناعي وتكلفتها',
                'hint' => 'كل مهمة ذكاء اصطناعي مع تكلفتها (دون عمليات البحث خلفها).',
            ],
            'staff_payment_started' => [
                'label' => 'بدء الدفع',
                'hint' => 'عندما يبدأ عضو الدفع (إلكترونيًا أو بالتحويل).',
            ],
            'staff_checkout_opened' => [
                'label' => 'فتح صفحة الدفع',
                'hint' => 'عندما يفتح عضو أو زائر صفحة الدفع لخطة.',
            ],
            'staff_promo_used' => [
                'label' => 'استخدام رموز الخصم',
                'hint' => 'عندما تُدفع دفعة برمز خصم.',
            ],
            'staff_journey_completed' => [
                'label' => 'إكمال خطوات البدء',
                'hint' => 'عندما يُكمل أحد أسئلة البدء.',
            ],
            'staff_post_published' => [
                'label' => 'نشر المقالات',
                'hint' => 'عندما يُنشر مقال في المدونة.',
            ],
            'staff_forum_reply' => [
                'label' => 'ردود المنتديات',
                'hint' => 'عندما يرد أحد في المجتمع.',
            ],
            'staff_telegram_answered' => [
                'label' => 'أسئلة المحادثات التي أجاب عنها المساعد إجابة مفيدة',
                'hint' => 'عندما يُنشر سؤال من المحادثات له إجابة معتمدة أو مفيدة، أو ينتظر المراجعة.',
            ],
            'staff_telegram_unanswered' => [
                'label' => 'أسئلة المحادثات الأخرى (بلا إجابة مفيدة)',
                'hint' => 'عندما يُنشر سؤال من المحادثات بلا إجابة مفيدة، أو ينتظر المراجعة.',
            ],
            'staff_chat_started' => [
                'label' => 'المحادثات الجديدة',
                'hint' => 'عندما يكتب أحد لأول مرة على تيليجرام أو واتساب.',
            ],
            'staff_chat_linked' => [
                'label' => 'ربط المحادثات بالحسابات',
                'hint' => 'عندما يربط عضو تيليجرام أو واتساب بحسابه.',
            ],
            'staff_daily_report' => [
                'label' => 'التقرير اليومي',
                'hint' => 'كل صباح: زيارات الأمس والأعضاء وصفحة الدفع والمدفوعات وتكلفة الذكاء الاصطناعي.',
            ],
            'staff_blog_comment' => [
                'label' => 'تعليقات المدونة الجديدة',
                'hint' => 'عندما يعلّق زائر أو عضو على منشور؛ يفتح صفحة المراجعة إذا كان التعليق ينتظرها.',
            ],
            'staff_extension_connected' => [
                'label' => 'اتصالات الإضافة',
                'hint' => 'عندما يربط عضو إضافة كروم.',
            ],
            'staff_email_failed' => [
                'label' => 'الرسائل الفاشلة',
                'hint' => 'عند ارتداد رسالة أو فشلها أو تصنيفها مزعجة.',
            ],
            'staff_health_failing' => [
                'label' => 'حالة النظام',
                'hint' => 'مرة يوميًا عند فشل فحص من فحوصات النظام.',
            ],
            'forum_reply' => [
                'label' => 'الردود على مواضيعي',
                'hint' => 'عندما يردّ أحد على موضوع بدأته.',
            ],
            'forum_mention' => [
                'label' => 'الإشارات',
                'hint' => 'عندما يكتب أحد @ متبوعة باسم المستخدم الخاص بك.',
            ],
            'forum_answer' => [
                'label' => 'الإجابات المعتمدة',
                'hint' => 'عندما يُختار ردّك كإجابة.',
            ],
            'forum_rating' => [
                'label' => 'تصويتات الإفادة',
                'hint' => 'عندما يجد أحد مشاركتك مفيدة.',
            ],
            'forum_telegram_answered' => [
                'label' => 'أسئلة المحادثات التي أجاب عنها المساعد إجابة مفيدة',
                'hint' => 'عندما يُنشر في المنتدى سؤال طُرح في المحادثات مع إجابته.',
            ],
            'forum_telegram_unanswered' => [
                'label' => 'أسئلة المحادثات الأخرى (بلا إجابة مفيدة)',
                'hint' => 'عندما يُنشر في المنتدى سؤال طُرح في المحادثات وينتظر من يجيب عنه.',
            ],
            'profile_comment' => [
                'label' => 'التعليقات على ملفي',
                'hint' => 'عندما يترك أحد تعليقًا على ملفك المجتمعي.',
            ],
            'announcement' => [
                'label' => 'الإعلانات',
                'hint' => 'أخبار من فريق :brand.',
            ],
            'security' => [
                'label' => 'تنبيهات الأمان',
                'hint' => 'تغييرات على كلمة المرور أو تسجيل الدخول.',
            ],
            'follow_up_trial_ending' => [
                'label' => 'قرب انتهاء التجربة',
                'hint' => 'تذكير قبل انتهاء تجربتك المجانية بأيام.',
            ],
            'follow_up_trial_ended' => [
                'label' => 'انتهاء التجربة',
                'hint' => 'رسالة بعد انتهاء تجربتك المجانية مع الباقات.',
            ],
            'follow_up_plan_ended' => [
                'label' => 'انتهاء الباقة',
                'hint' => 'رسالة بعد انتهاء باقة مدفوعة دون تجديد.',
            ],
            'follow_up_onboarding' => [
                'label' => 'خطوات البداية',
                'hint' => 'تذكير بإكمال خطوات البداية.',
            ],
            'follow_up_inactive' => [
                'label' => 'أثناء غيابك',
                'hint' => 'رسالة بعد مدة طويلة دون تسجيل الدخول.',
            ],
            'order_placed' => [
                'label' => 'استلام الطلبات',
                'hint' => 'استُلم طلبك.',
            ],
            'order_paid' => [
                'label' => 'الدفع',
                'hint' => 'تأكيد دفع طلبك.',
            ],
            'order_shipped' => [
                'label' => 'الشحن',
                'hint' => 'خروج طلبك من المتجر.',
            ],
            'order_shipment' => [
                'label' => 'تحديثات الشحن',
                'hint' => 'شحنتك خرجت للتوصيل أو عادت.',
            ],
            'order_delivered' => [
                'label' => 'التسليم',
                'hint' => 'تسليم طلبك.',
            ],
            'order_digital' => [
                'label' => 'التسليم الرقمي',
                'hint' => 'جاهزية مشترياتك الرقمية.',
            ],
            'order_cancelled' => [
                'label' => 'الإلغاء',
                'hint' => 'إلغاء أحد طلباتك.',
            ],
            'order_refunded' => [
                'label' => 'الاسترداد',
                'hint' => 'إعادة مبلغ من طلب.',
            ],
            'order_message' => [
                'label' => 'رسائل الطلبات',
                'hint' => 'يراسلك المتجر بخصوص طلب.',
            ],
            'order_request_answered' => [
                'label' => 'الرد على الطلبات',
                'hint' => 'رد المتجر على طلب الإلغاء أو الإرجاع.',
            ],
            'cart_reminder' => [
                'label' => 'تذكير السلة',
                'hint' => 'تركت منتجات في سلتك.',
            ],
            'review_reply' => [
                'label' => 'الرد على المراجعات',
                'hint' => 'رد المتجر على مراجعتك.',
            ],
            'staff_new_order' => [
                'label' => 'الطلبات الجديدة',
                'hint' => 'دفع طلب أو تقديمه بالدفع عند الاستلام.',
            ],
            'staff_order_paid_late' => [
                'label' => 'طلبات دُفعت متأخرة',
                'hint' => 'دفع طلب بعد إلغائه لعدم الدفع.',
            ],
            'staff_manual_delivery' => [
                'label' => 'التسليم اليدوي',
                'hint' => 'منتج رقمي مدفوع ينتظر الفريق (يدوي أو نفدت رموزه أو ملفاته).',
            ],
            'staff_order_request' => [
                'label' => 'طلبات العملاء',
                'hint' => 'عميل يطلب الإلغاء أو الإرجاع.',
            ],
            'staff_low_stock' => [
                'label' => 'انخفاض المخزون',
                'hint' => 'وصول منتج إلى حد التنبيه.',
            ],
            'staff_product_review' => [
                'label' => 'مراجعات المنتجات',
                'hint' => 'عميل يراجع منتجًا.',
            ],
        ],
    ],
    'settings' => 'إعدادات الإشعارات',
];
