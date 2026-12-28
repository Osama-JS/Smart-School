<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotificationTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $adminUserId = DB::table('users')->where('username', 'admin')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        $templates = [
            [
                'name'             => 'إشعار غياب طالب',
                'category'         => 'attendance',
                'title'            => 'إشعار غياب عن الدوام المدرسي',
                'message'          => 'ولي الأمر الكريم، نود إفادتكم بأن الطالب تغيّب عن الدوام المدرسي اليوم. نرجو التكرم بالتواصل مع إدارة المدرسة أو تقديم العذر الرسمي في أقرب وقت.',
                'type'             => 'important',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'تنبيه تأخر صباحي للطالب',
                'category'         => 'attendance',
                'title'            => 'تنبيه تأخر صباحي',
                'message'          => 'ولي الأمر الكريم، نحيطكم علماً بتأخر الطالب عن حضور الطابور الصباحي وبداية الحصة الأولى اليوم. نأمل التعاون في الحرص على الحضور المبكر حفاظاً على انتظام العملية التعليمية.',
                'type'             => 'general',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => false, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'استدعاء ولي أمر',
                'category'         => 'discipline',
                'title'            => 'استدعاء ولي أمر لمراجعة الإدارة',
                'message'          => 'ولي الأمر الكريم، نأمل التكرم بمراجعة إدارة المدرسة يوم غد لمناقشة أمر تربوي وسلوكي هام يخص الطالب، شاكرين ومقدرين تعاونكم الدائم.',
                'type'             => 'warning',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => false,
                'lock_content'     => true,
            ],
            [
                'name'             => 'إشعار مخالفة سلوكية وتعهد',
                'category'         => 'discipline',
                'title'            => 'إشعار مخالفة سلوكية',
                'message'          => 'ولي الأمر الكريم، نحيطكم علماً بتسجيل مخالفة سلوكية بحق الطالب وفق لائحة السلوك والمواظبة المعتمدة. يرجى المتابعة والتواصل مع الإرشاد الطلابي لإتمام الإجراء اللازم.',
                'type'             => 'warning',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => false,
                'lock_content'     => true,
            ],
            [
                'name'             => 'تذكير بموعد استحقاق قسط',
                'category'         => 'finance',
                'title'            => 'تذكير باستحقاق قسط دراسي',
                'message'          => 'ولي الأمر الكريم، نذكّركم بقرب موعد استحقاق القسط الدراسي الخاص بكم. نرجو التكرم بالسداد في الموعد المحدد، ويمكنكم الاطلاع على التفاصيل عبر بوابة ولي الأمر.',
                'type'             => 'important',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'إشعار جدول ومواعيد الاختبارات',
                'category'         => 'academic',
                'title'            => 'إعلان جدول ومواعيد الاختبارات',
                'message'          => 'أعزاءنا الطلاب وأولياء الأمور الكرام، تم اعتماد جدول الاختبارات القادمة ونشره عبر النظام. نرجو الاطلاع على المواعيد والاستعداد الجيد مع تمنياتنا بالتوفيق والنجاح.',
                'type'             => 'important',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => false, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'إشعار صدور النتائج والشهادات',
                'category'         => 'academic',
                'title'            => 'صدور النتائج الدراسية',
                'message'          => 'ولي الأمر الكريم، يسعدنا إبلاغكم بصدور النتائج الدراسية وإتاحتها عبر النظام. نتمنى لجميع أبنائنا الطلاب دوام التفوق والنجاح.',
                'type'             => 'important',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'تهنئة طالب بالتميز والتفوق',
                'category'         => 'academic',
                'title'            => 'تهنئة بالتميز والتفوق',
                'message'          => 'تتقدم إدارة مدارس القيم الأهلية بخالص التهاني والتبريكات للطالب وأسرته الكريمة على تميّزه وتفوقه، متمنين له مزيداً من الإبداع والعطاء.',
                'type'             => 'general',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => false, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'إعلان إجازة رسمية أو تعليق دراسة',
                'category'         => 'general',
                'title'            => 'إعلان إجازة رسمية / تعليق الدراسة',
                'message'          => 'إخوتنا وأبناءنا الكرام، نود إفادتكم بالإعلان الرسمي بشأن الإجازة أو تعليق الدراسة للفترة المحددة. يُرجى متابعة التحديثات عبر قنوات المدرسة المعتمدة.',
                'type'             => 'important',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => true, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
            [
                'name'             => 'تنبيه إداري عام للموظفين',
                'category'         => 'hr',
                'title'            => 'تنبيه إداري عام',
                'message'          => 'الزملاء الكرام، نرجو الاطلاع على هذا التعميم الإداري والالتزام بما ورد فيه في المواعيد المحددة، شاكرين لكم حسن تعاونكم وجهودكم المستمرة.',
                'type'             => 'general',
                'default_channels' => ['in_app' => true, 'firebase' => true, 'whatsapp' => false, 'email' => false],
                'is_pre_approved'  => true,
                'lock_content'     => false,
            ],
        ];

        $created = 0;
        $now = now();

        DB::transaction(function () use ($templates, $adminUserId, $now, &$created) {
            foreach ($templates as $tpl) {
                $exists = DB::table('notification_templates')
                    ->whereNull('branch_id')
                    ->where('name', $tpl['name'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $isPreApproved = $tpl['is_pre_approved'];

                DB::table('notification_templates')->insert([
                    'branch_id'        => null,
                    'name'             => $tpl['name'],
                    'category'         => $tpl['category'],
                    'title'            => $tpl['title'],
                    'message'          => $tpl['message'],
                    'type'             => $tpl['type'],
                    'default_channels' => json_encode($tpl['default_channels'], JSON_UNESCAPED_UNICODE),
                    'variables'        => json_encode([], JSON_UNESCAPED_UNICODE),
                    'is_pre_approved'  => $isPreApproved,
                    'lock_content'     => $tpl['lock_content'],
                    'is_active'        => true,
                    'created_by'       => $adminUserId,
                    'approved_by'      => $isPreApproved ? $adminUserId : null,
                    'approved_at'      => $isPreApproved ? $now : null,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);
                $created++;
            }
        });

        $this->command?->info("Global notification templates created: {$created}");
    }
}
