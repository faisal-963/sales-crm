<?php

/*
 * Starting points for different lines of work, offered on the Customize page. An admin can change everything
 * afterwards. To add one, copy a block; no other code is needed. Texts are [English, Arabic].
 *
 * stages: key => [chance to win in %, text]; the one named in quote_stage is where a deal goes when a quote is sent.
 * fields: key => [type, text, options for type "choice"]
 */

$text = fn (array $pair) => ['en' => $pair[0], 'ar' => $pair[1]];

$common = [
    'call' => ['Call', 'مكالمة'],
    'meeting' => ['Meeting', 'اجتماع'],
    'email' => ['Email', 'بريد'],
    'task' => ['Task', 'مهمة'],
];

$templates = [
    'general' => [
        'name' => ['General sales', 'مبيعات عامة'],
        'about' => ['Fits any business that sells to clients.', 'يناسب أي عمل يبيع لعملاء.'],
        'stages' => [
            'new' => [10, ['New', 'جديدة']], 'qualified' => [25, ['Qualified', 'مؤهلة']],
            'proposal' => [50, ['Proposal', 'عرض سعر']], 'negotiation' => [75, ['Negotiation', 'تفاوض']],
        ],
        'quote_stage' => 'proposal',
        'activity_types' => $common,
        'fields' => [],
    ],
    'real_estate' => [
        'name' => ['Real estate', 'عقارات'],
        'about' => ['Buyers, tenants and owners, from enquiry to contract.', 'مشترون ومستأجرون ومالكون، من الاستفسار إلى العقد.'],
        'stages' => [
            'enquiry' => [10, ['Enquiry', 'استفسار']], 'viewing' => [30, ['Viewing', 'معاينة']],
            'offer' => [55, ['Offer', 'عرض']], 'contract' => [85, ['Contract', 'عقد']],
        ],
        'quote_stage' => 'offer',
        'activity_types' => ['viewing' => ['Viewing', 'معاينة']] + $common,
        'fields' => [
            'deal' => [
                'property_type' => ['choice', ['Property type', 'نوع العقار'], [
                    'apartment' => ['Apartment', 'شقة'], 'house' => ['House', 'منزل'], 'office' => ['Office', 'مكتب'],
                    'shop' => ['Shop', 'محل'], 'land' => ['Land', 'أرض'],
                ]],
                'purpose' => ['choice', ['Purpose', 'الغرض'], ['sale' => ['Sale', 'بيع'], 'rent' => ['Rent', 'إيجار']]],
                'area_m2' => ['number', ['Area (m²)', 'المساحة (م²)']],
                'location' => ['text', ['Location', 'الموقع']],
            ],
        ],
    ],
    'clinic' => [
        'name' => ['Clinic or health centre', 'عيادة أو مركز صحي'],
        'about' => ['Patients and treatment plans, from booking to treatment.', 'مراجعون وخطط علاج، من الحجز إلى العلاج.'],
        'stages' => [
            'booked' => [20, ['Booked', 'محجوز']], 'examined' => [45, ['Examined', 'تم الفحص']],
            'plan_offered' => [65, ['Plan offered', 'عُرضت الخطة']], 'in_treatment' => [90, ['In treatment', 'قيد العلاج']],
        ],
        'quote_stage' => 'plan_offered',
        'activity_types' => ['appointment' => ['Appointment', 'موعد'], 'reminder' => ['Reminder', 'تذكير']] + $common,
        'fields' => [
            'company' => [
                'file_number' => ['text', ['File number', 'رقم الملف']],
                'birth_date' => ['date', ['Date of birth', 'تاريخ الميلاد']],
                'insured' => ['yes_no', ['Insured', 'لديه تأمين']],
            ],
            'deal' => ['treatment' => ['text', ['Treatment', 'العلاج']], 'sessions' => ['number', ['Sessions', 'عدد الجلسات']]],
        ],
    ],
    'contracting' => [
        'name' => ['Contracting and maintenance', 'مقاولات وصيانة'],
        'about' => ['Site visits, measurements, offers and work orders.', 'زيارات موقع وقياسات وعروض وأوامر عمل.'],
        'stages' => [
            'request' => [10, ['Request', 'طلب']], 'site_visit' => [30, ['Site visit', 'زيارة الموقع']],
            'offer' => [55, ['Offer', 'عرض']], 'agreement' => [80, ['Agreement', 'اتفاق']],
        ],
        'quote_stage' => 'offer',
        'activity_types' => ['site_visit' => ['Site visit', 'زيارة موقع']] + $common,
        'fields' => [
            'deal' => [
                'work_type' => ['choice', ['Type of work', 'نوع العمل'], [
                    'new_work' => ['New work', 'عمل جديد'], 'renovation' => ['Renovation', 'ترميم'], 'maintenance' => ['Maintenance', 'صيانة'],
                ]],
                'site_address' => ['text', ['Site address', 'عنوان الموقع']],
                'start_date' => ['date', ['Planned start', 'البدء المتوقع']],
            ],
        ],
    ],
    'training' => [
        'name' => ['Education and training', 'تعليم وتدريب'],
        'about' => ['Students and companies, from first question to enrolment.', 'طلاب وشركات، من أول سؤال إلى التسجيل.'],
        'stages' => [
            'interested' => [15, ['Interested', 'مهتم']], 'advised' => [40, ['Advised', 'تم الإرشاد']], 'applied' => [75, ['Applied', 'قدّم الطلب']],
        ],
        'quote_stage' => 'advised',
        'activity_types' => ['trial_lesson' => ['Trial lesson', 'درس تجريبي']] + $common,
        'fields' => [
            'deal' => [
                'course' => ['text', ['Course', 'الدورة']],
                'format' => ['choice', ['Format', 'طريقة الحضور'], ['on_site' => ['On site', 'حضوري'], 'online' => ['Online', 'عن بُعد']]],
                'starts_on' => ['date', ['Starts on', 'تاريخ البدء']],
            ],
        ],
    ],
    'agency' => [
        'name' => ['Agency or software services', 'وكالة أو خدمات برمجية'],
        'about' => ['Projects and retainers, from brief to signed scope.', 'مشاريع وعقود شهرية، من الفكرة إلى نطاق العمل الموقّع.'],
        'stages' => [
            'brief' => [15, ['Brief', 'وصف المشروع']], 'discovery' => [35, ['Discovery', 'دراسة']],
            'proposal' => [55, ['Proposal', 'عرض سعر']], 'scope_agreed' => [85, ['Scope agreed', 'اتفاق على النطاق']],
        ],
        'quote_stage' => 'proposal',
        'activity_types' => ['demo' => ['Demo', 'عرض توضيحي']] + $common,
        'fields' => [
            'company' => ['source' => ['choice', ['Found us through', 'كيف عرفنا'], [
                'referral' => ['Referral', 'توصية'], 'website' => ['Website', 'الموقع'], 'social' => ['Social media', 'وسائل التواصل'],
            ]]],
            'deal' => ['monthly' => ['yes_no', ['Monthly contract', 'عقد شهري']], 'delivery_date' => ['date', ['Delivery date', 'تاريخ التسليم']]],
        ],
    ],
];

// The compact lists above, in the shape of the models.
return array_map(fn (array $template) => [
    'name' => $text($template['name']),
    'about' => $text($template['about']),
    'stages' => array_combine(array_keys($template['stages']), array_map(fn (string $key, array $stage) => [
        'name' => $text($stage[1]), 'probability' => $stage[0], 'on_quote_sent' => $key === $template['quote_stage'],
    ], array_keys($template['stages']), $template['stages'])),
    'activity_types' => array_map($text, $template['activity_types']),
    'fields' => array_map(fn (array $fields) => array_map(fn (string $key, array $field) => [
        'key' => $key,
        'type' => $field[0],
        'name' => $text($field[1]),
        'options' => isset($field[2]) ? array_map(fn (string $option, array $pair) => ['key' => $option, 'name' => $text($pair)], array_keys($field[2]), $field[2]) : null,
    ], array_keys($fields), $fields), $template['fields']),
], $templates);
