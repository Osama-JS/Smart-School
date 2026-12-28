<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use App\Models\Setting;

class NotificationSettingsController extends Controller
{
    /**
     * القائمة التعريفية لجميع الإشعارات التلقائية في المنصة
     */
    private function getAvailableNotificationTypes(): array
    {
        return [
            // ─── 1. قسم شؤون الطلاب وأولياء الأمور ───
            [
                'key' => 'homework',
                'name' => 'إشعار الواجبات المدرسية',
                'description' => 'إرسال إشعار فوري للطلاب وأولياء أمورهم عند قيام المعلم بنشر واجب منزلي جديد (سواء من الويب أو تطبيق الجوال).',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'attendance',
                'name' => 'إشعار غياب وتأخر الطلاب',
                'description' => 'إرسال تنبيه فوري لهاتف ولي الأمر فور رصد غياب أو تأخر ابنه في كشف الحضور اليومي أو حضور الحصص.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app', 'sms'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'student_pledge',
                'name' => 'إشعار التعهدات والمخالفات السلوكية للطلاب',
                'description' => 'إرسال إشعار فوري لولي الأمر والطالب عند تسجيل تعهد سلوكي أو مخالفة تربوية في النظام.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
                'supports_approval' => true,
            ],
            [
                'key' => 'parent_summon',
                'name' => 'إشعار استدعاء ولي الأمر',
                'description' => 'إرسال إشعار لولي الأمر عند إصدار طلب استدعاء رسمي لحضور المدرسة.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app', 'sms'],
                'default_channels' => ['firebase', 'in_app'],
                'supports_approval' => true,
            ],
            [
                'key' => 'grades',
                'name' => 'إشعار رصد واعتماد الدرجات الشهرية',
                'description' => 'إرسال إشعار للطلاب وأولياء الأمور عند اعتماد ونشر درجات تقييم شهري جديد أو نتائج اختبارات.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
                'supports_approval' => true,
            ],
            [
                'key' => 'finance_invoice_issued',
                'name' => 'إشعار إصدار فاتورة رسوم دراسية',
                'description' => 'إرسال إشعار لولي الأمر عند إصدار فاتورة رسوم دراسية جديدة للطالب مع الصافي المستحق.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'finance_payment_received',
                'name' => 'إشعار تأكيد سداد وإصدار سند قبض',
                'description' => 'إرسال إشعار فوري لولي الأمر عند تسجيل أو اعتماد دفعة مالية مع رقم سند القبض والمبلغ.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'finance_installment_reminder',
                'name' => 'تذكير موعد استحقاق قسط دراسي',
                'description' => 'إرسال تذكير تلقائي لولي الأمر قبل موعد استحقاق القسط وفق الأيام المحددة في إعدادات المالية.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'finance_installment_overdue',
                'name' => 'تنبيه تأخر سداد قسط دراسي',
                'description' => 'إرسال تنبيه لولي الأمر عند تجاوز تاريخ استحقاق قسط دراسي دون سداد.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app', 'sms'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'finance_bank_transfer_review',
                'name' => 'إشعار مراجعة واعتماد التحويلات البنكية',
                'description' => 'إشعار المحاسبين عند رفع إيصال تحويل بنكي وإشعار ولي الأمر عند اعتماده أو رفضه.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'clinic_visit',
                'name' => 'إشعار زيارات وطوارئ العيادة المدرسية',
                'description' => 'إرسال تنبيه فوري لولي الأمر عند زيارة الطالب للعيادة المدرسية أو خروجه للمنزل أو في الحالات الطارئة.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app', 'email', 'sms'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'transport_trip_started',
                'name' => 'إشعار بدء رحلة الحافلة المدرسية',
                'description' => 'إرسال إشعار تلقائي لأولياء أمور الطلاب المسجلين في الرحلة عند بدء السائق أو المشرف للرحلة الصباحية أو المسائية.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'transport_student_boarded',
                'name' => 'إشعار صعود الطالب إلى الحافلة',
                'description' => 'إرسال تنبيه فوري لولي الأمر عند تسجيل صعود الطالب إلى الحافلة المدرسية يدوياً أو عبر مسح رمز QR.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'transport_student_dropped_off',
                'name' => 'إشعار نزول الطالب من الحافلة',
                'description' => 'إرسال تنبيه فوري لولي الأمر عند تسجيل نزول الطالب من الحافلة بسلام (فردياً أو عبر الإنزال الجماعي أو QR).',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'transport_student_absent',
                'name' => 'إشعار غياب الطالب عن الحافلة',
                'description' => 'إرسال تنبيه فوري لولي الأمر عند تسجيل غياب الطالب عن رحلة الحافلة المدرسية.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'transport_trip_completed',
                'name' => 'إشعار انتهاء رحلة الحافلة المدرسية',
                'description' => 'إرسال إشعار تلقائي لأولياء أمور الطلاب عند إغلاق الرحلة وتأكيد خلو الحافلة بالكامل.',
                'category' => 'students',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],

            // ─── 2. قسم شؤون الموظفين والمعلمين ───
            [
                'key' => 'employee_request_new',
                'name' => 'إشعار تقديم طلب جديد (للمدير والـ HR)',
                'description' => 'إشعار فوري لمدير الفرع ومسؤولي الموارد البشرية عند قيام موظف بتقديم طلب إجازة أو إذن جديد.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app', 'email'],
                'default_channels' => ['firebase', 'in_app', 'email'],
            ],
            [
                'key' => 'employee_request_decision',
                'name' => 'إشعار نتيجة الطلب (للموظف صاحب الطلب)',
                'description' => 'إشعار فوري للموظف عند اتخاذ قرار الإدارة (اعتماد أو رفض) بخصوص طلبه مع إرفاق الملاحظات.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app', 'email'],
                'default_channels' => ['firebase', 'in_app', 'email'],
            ],
            [
                'key' => 'employee_achievement',
                'name' => 'إشعار تسجيل إنجاز ونقاط تميز',
                'description' => 'إشعار تشجيعي للموظف فور توثيق إنجاز جديد له أو منحه نقاط تميز في النظام.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
            ],
            [
                'key' => 'employee_violation',
                'name' => 'إشعار تسجيل مخالفة إدارية',
                'description' => 'إشعار إداري للموظف فور تسجيل مخالفة أو لفت نظر في النظام لإلزامه بتأكيد العلم.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app'],
                'default_channels' => ['firebase', 'in_app'],
                'supports_approval' => true,
            ],
            [
                'key' => 'meeting',
                'name' => 'إشعار دعوات الاجتماعات المدرسية',
                'description' => 'إشعار تلقائي لجميع الموظفين والمعلمين المشاركين عند جدولة اجتماع مدرسي جديد.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app', 'email'],
                'default_channels' => ['firebase', 'in_app', 'email'],
            ],
            [
                'key' => 'transport_document_expiry',
                'name' => 'تنبيه انتهاء تراخيص وتأمين أسطول النقل',
                'description' => 'إرسال تنبيه استباقي يومي لمدير الفرع ومسؤولي النقل عند اقتراب أو انتهاء ترخيص الحافلات أو تأمينها أو رخص السائقين.',
                'category' => 'employees',
                'supported_channels' => ['firebase', 'in_app', 'email'],
                'default_channels' => ['firebase', 'in_app', 'email'],
            ],
        ];
    }

    /**
     * عرض شاشة إعدادات الإشعارات التلقائية
     */
    public function index()
    {
        Gate::authorize('manageSettings', Notification::class);

        $types = $this->getAvailableNotificationTypes();

        $settings = [];
        foreach ($types as $type) {
            $key = $type['key'];
            $enabledRaw = Setting::get("auto_notify_{$key}_enabled", true);
            $channelsRaw = Setting::get("auto_notify_{$key}_channels", null);

            $enabled = filter_var($enabledRaw, FILTER_VALIDATE_BOOLEAN);
            if ($channelsRaw === null) {
                $channels = $type['default_channels'];
            } else {
                $channels = is_array($channelsRaw) ? $channelsRaw : (json_decode($channelsRaw, true) ?? $type['default_channels']);
            }

            $settings[$key] = [
                'enabled' => $enabled,
                'channels' => $channels,
                'requires_approval' => filter_var(Setting::get("auto_notify_{$key}_requires_approval", false), FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return Inertia::render('Admin/Notifications/Settings', [
            'notificationTypes' => $types,
            'currentSettings' => $settings,
        ]);
    }

    /**
     * حفظ وتحديث إعدادات الإشعارات التلقائية
     */
    public function update(Request $request)
    {
        Gate::authorize('manageSettings', Notification::class);

        $request->validate([
            'settings' => 'required|array',
            'settings.*.enabled' => 'required|boolean',
            'settings.*.channels' => 'nullable|array',
            'settings.*.channels.*' => 'in:firebase,in_app,email',
            'settings.*.requires_approval' => 'nullable|boolean',
        ]);

        foreach ($request->input('settings') as $key => $data) {
            Setting::set("auto_notify_{$key}_enabled", $data['enabled'] ? '1' : '0', 'boolean');
            $channels = $data['channels'] ?? ['firebase', 'in_app'];
            Setting::set("auto_notify_{$key}_channels", json_encode(array_values($channels)), 'json');
            if (array_key_exists('requires_approval', $data)) {
                Setting::set("auto_notify_{$key}_requires_approval", !empty($data['requires_approval']) ? '1' : '0', 'boolean');
            }
        }

        return back()->with('success', 'تم حفظ وتحديث إعدادات الإشعارات التلقائية بنجاح.');
    }
}

