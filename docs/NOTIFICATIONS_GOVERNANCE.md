# دليل حوكمة نظام الإشعارات والاعتمادات الداخلية

## 1. نظرة عامة ومبادئ الحوكمة

تمت ترقية نظام الإشعارات في المنظومة المدرسية الذكية ليعمل بنموذج **حوكمة واعتمادات متعددة المستويات** مع الفصل الكامل بين الواجهة الحالية للإشعارات (جداول `notifications` و`user_notification_reads`) وبين دورة حياة الحملة والاعتماد (`notification_campaigns` وما يتفرع عنها).

### المبادئ الأساسية
1. **أقل صلاحية لازمة (Least Privilege):** تقسيم صلاحيات الإشعارات إلى 24 صلاحية مستقلة تحت وحدة `notifications` (`الإشعارات والاعتمادات`) في [NotificationPermissions.php](file:///c:/xampp/htdocs/Smart-School/app/Support/NotificationPermissions.php).
2. **فصل المهام (Segregation of Duties):** يُمنع منشئ الإشعار من اعتماد طلبه في أي مرحلة (`ApprovalRuleEngine::canUserActOnStep`).
3. **عزل الفروع (Branch Isolation):** لا يمكن لغير الأدوار التنفيذية العليا (رئيس مجلس الإدارة، مدير النظام، المدير العام) الوصول إلى إشعارات أو حملات فروع أخرى.
4. **تجميد بصمة المحتوى (`content_hash`):** أي تعديل يجريه المنشئ على إشعار `pending_approval` يبطل الاعتمادات السابقة تلقائياً ويعيد الطلب إلى `draft` مع تسجيل `approval_invalidated`. كما يُسجَّل تعديل المعتمِد في `notification_audit_logs` بالنسخة قبل وبعد (`before`/`after`).
5. **عدم كسر القنوات الحالية:** تظل الإشعارات التلقائية فورية افتراضياً ما لم يتم تفعيل خيار **"يتطلب اعتماداً قبل الإرسال"** لها، وتستمر نقاط قراءة الإشعارات في الويب والجوال بالعمل مع استبعاد الإشعارات المسحوبة (`notRecalled()`).

---

## 2. مصفوفة الصلاحيات (وحدة `notifications`)

| المجموعة | الصلاحيات |
|---------|-----------|
| **الإنشاء والإرسال** | `إنشاء إشعار`، `إرسال إشعار مباشر`، `إرسال إشعار طارئ`، `جدولة إشعار` |
| **نطاق الجمهور** | `الإرسال لجميع الفرع`، `الإرسال حسب الدور`، `الإرسال لمستخدمين محددين`، `الإرسال لأولياء الأمور`، `الإرسال للطلاب`، `الإرسال لعدة فروع` |
| **القنوات** | `استخدام قناة البريد`، `استخدام قناة Firebase`، `استخدام قناة واتساب` |
| **الأولوية** | `إرسال إشعار هام أو تحذيري` |
| **الاعتماد** | `اعتماد الإشعارات`، `الاعتماد النهائي للإشعارات`، `تفويض صلاحية الاعتماد` |
| **الإدارة والمراقبة** | `عرض الإشعارات المرسلة`، `مراقبة الإشعارات الشاملة`، `سحب إشعار`، `إعادة إرسال إشعار`، `إدارة إعدادات الإشعارات التلقائية`، `إدارة سياسات الاعتماد`، `إدارة قوالب الإشعارات` |

### الإسناد الافتراضي للأدوار
- **مدير النظام / رئيس مجلس الإدارة / مدير عام / المدير التنفيذي:** كامل الصلاحيات (تتم مزامنتها عبر `MasterPermissionsSeeder`).
- **مدير الفرع:** 20 صلاحية داخل فرعه (باستثناء `الإرسال لعدة فروع`، `الاعتماد النهائي للإشعارات`، `إدارة إعدادات الإشعارات التلقائية`، `إدارة سياسات الاعتماد`).
- **موجه:** `إنشاء إشعار`، `اعتماد الإشعارات`، استهداف التابعين المباشرين تحت إدارته (`own_subordinates`) عبر الأدوار أو الأفراد أو جميع التابعين، Firebase، `عرض الإشعارات المرسلة` (وتخضع إشعاراته لاعتماد `مدير الفرع`).
- **إداري:** نفس صلاحيات الموجه بدون `اعتماد الإشعارات`.
- **معلم:** `إنشاء إشعار`، `الإرسال لأولياء الأمور` (مقيد بطلاب فصوله فقط)، Firebase، `عرض الإشعارات المرسلة`.
- **طالب / ولي أمر:** استقبال فقط (ممنوعان من كافة شاشات ومسارات الإرسال والإدارة).

---

## 3. سياسات المرسلين ونطاقات الجمهور (`AudienceResolver` و`SenderPolicyGuard`)

تُضبط سياسة كل دور في جدول `notification_sender_policies` عبر [NotificationPolicyController.php](file:///c:/xampp/htdocs/Smart-School/app/Http/Controllers/Admin/NotificationPolicyController.php):
- **نطاقات الجمهور (`audience_scope`):**
  - `branch`: جميع المستخدمين النشطين داخل فرع المرسل.
  - `own_classes`: أولياء أمور (والمصرح لهم من الطلاب) المسجلين في الشعب التي يرتبط بها المعلم كمربي صف (`divisions.homeroom_teacher_id`) أو مسند مادة (`division_subject_teachers`) أو في جدول الحصص (`master_timetable`).
  - `own_department`: موظفو قسم المرسل فقط.
  - `own_subordinates`: الموظفون والمعلمون المرتبطون مباشرة بالمرسل عبر `employees.manager_id` فقط (مُفعّل افتراضياً لدور `موجه` لمنع مراسلة جميع معلمي القسم/الفرع).
  - `all_branches`: عبر الفروع المحددة أو كافة الفروع.
- **ضوابط السياسة:** `allowed_target_types`، `allowed_target_roles`، `allowed_channels`، `allowed_types`، `max_recipients_without_approval`، `daily_quota`، و`requires_approval` (`always` | `by_rules` | `never`).

---

## 4. محرك قواعد الاعتماد (`ApprovalRuleEngine` و`CampaignWorkflowService`)

1. **تجاوز الطوارئ (`is_emergency`):** يتطلب صلاحية `إرسال إشعار طارئ` + مبرر نصي، ويُرسل فوراً مع إشعار مديري الفرع للمراجعة اللاحقة.
2. **القوالب المعتمدة مسبقاً (`notification_templates`):** إذا كان القالب `is_pre_approved=true` ولم يتغير محتواه المقفل يتجاوز مسار الاعتماد.
3. **سلاسل الاعتماد متعددة المستويات:** تدعم كل مرحلة `role` أو `permission` أو `user` أو `direct_manager`، ومهلة `sla_hours`، وإجراء انتهاء المهلة (`escalate` | `auto_approve` | `auto_reject` | `none`).
4. **التفويض المؤقت (`notification_approval_delegations`):** يتيح للمعتمِد تفويض مستخدم آخر ضمن فترة محددة، ويُوثق الاعتماد باسم المفوَّض وعبارة *"نيابة عن..."*.
5. **الإشعارات التلقائية الحساسة:** في [Settings.jsx](file:///c:/xampp/htdocs/Smart-School/resources/js/Pages/Admin/Notifications/Settings.jsx) و[AutomaticNotificationService.php](file:///c:/xampp/htdocs/Smart-School/app/Services/AutomaticNotificationService.php)، يمكن تفعيل خيار `requires_approval` لأنواع مثل `student_pledge` و`employee_violation` لتوجيهها لمسار الاعتماد عند التفعيل.

---

## 5. الطوابير والجدولة والتصعيد

| المكوّن | الوظيفة | الجدولة |
|--------|---------|---------|
| [DispatchCampaignJob.php](file:///c:/xampp/htdocs/Smart-School/app/Jobs/Notifications/DispatchCampaignJob.php) | نقل الحملة إلى `sending`، نشر `in_app`، وإطلاق دفعات القنوات الخارجية | تلقائي بعد الاعتماد |
| [SendChannelBatchJob.php](file:///c:/xampp/htdocs/Smart-School/app/Jobs/Notifications/SendChannelBatchJob.php) | إرسال دفعات `firebase` و`email` و`whatsapp` (100 مستلم/دفعة) وتحديث `notification_deliveries` | عبر `queue:work` |
| [DispatchScheduledNotifications.php](file:///c:/xampp/htdocs/Smart-School/app/Console/Commands/DispatchScheduledNotifications.php) | إرسال الحملات المجدولة عند حلول `scheduled_at` | كل دقيقة (`everyMinute`) |
| [EscalateOverdueApprovals.php](file:///c:/xampp/htdocs/Smart-School/app/Console/Commands/EscalateOverdueApprovals.php) | تصعيد أو حسم المراحل المتأخرة عن مهلة SLA | كل 15 دقيقة (`everyFifteenMinutes`) |

---

## 6. مرجع المسارات والصلاحيات

### مسارات الويب (`routes/web.php`)
- `admin/notifications/campaigns/*` (`إنشاء إشعار|إرسال إشعار مباشر`)
- `admin/notifications/campaigns/{campaign}/recall` (`سحب إشعار`)
- `admin/notifications/approvals/*` (`اعتماد الإشعارات|الاعتماد النهائي للإشعارات`)
- `admin/notifications/approvals/delegations/*` (`تفويض صلاحية الاعتماد`)
- `admin/notifications/policies/*` (`إدارة سياسات الاعتماد` / `إدارة قوالب الإشعارات`)
- `admin/notifications/settings` (`إدارة إعدادات الإشعارات التلقائية`)
- `admin/notifications/global-monitor` (`مراقبة الإشعارات الشاملة`)

### مسارات الجوال (`routes/api.php` تحت `auth:sanctum`)
- `GET api/mobile/notifications/approvals` و`/count` و`/{step}`
- `POST api/mobile/notifications/approvals/bulk-approve` و`/{step}/approve|reject|return`
- `GET api/mobile/notifications/campaigns`، `POST .../preview`، `POST .../`

---

## 7. أوامر التجهيز والتشغيل

```bash
php artisan migrate --force
php artisan db:seed --class=MasterPermissionsSeeder --force
php artisan db:seed --class=MobileAppPermissionsSeeder --force
php artisan db:seed --class=NotificationGovernanceSeeder --force
php artisan queue:work
php artisan schedule:work
```
