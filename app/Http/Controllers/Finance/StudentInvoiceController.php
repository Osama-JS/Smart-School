<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\DiscountRule;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\FeePlan;
use App\Models\FeeType;
use App\Models\FinanceSponsorStudent;
use App\Models\Grade;
use App\Models\InstallmentPlan;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\StudentInvoice;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\FinancialHoldService;
use App\Services\Finance\StudentBillingService;
use App\Services\Finance\StudentLedgerService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentInvoiceController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly StudentBillingService $billingService,
        private readonly StudentLedgerService $ledgerService,
        private readonly FinancialHoldService $holdService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    private function resolveInvoicePermissions(): array
    {
        $user = auth()->user();

        return [
            'create_invoice' => (bool) ($user?->hasPermission(FinancePermissions::MANAGE_INVOICES)),
            'cancel_invoice' => (bool) ($user?->hasPermission(FinancePermissions::CANCEL_INVOICES)),
            'export_pdf_csv' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::EXPORT_INVOICES_AND_STATEMENTS)
                || $user->hasPermission(FinancePermissions::VIEW_INVOICES)
            )),
            'collect_payment' => (bool) ($user?->hasPermission(FinancePermissions::COLLECT_PAYMENTS)),
            'add_discount' => (bool) ($user && (
                $user->hasPermission(FinancePermissions::REQUEST_DISCOUNTS)
                || $user->hasPermission(FinancePermissions::MANAGE_DISCOUNTS)
                || $user->hasPermission(FinancePermissions::MANAGE_INVOICES)
            )),
            'approve_discount' => (bool) ($user?->hasPermission(FinancePermissions::MANAGE_DISCOUNTS)),
            'revoke_discount' => (bool) ($user?->hasPermission(FinancePermissions::REVOKE_APPROVED_DISCOUNTS)),
            'manage_hold' => (bool) ($user?->hasPermission(FinancePermissions::MANAGE_HOLDS)),
        ];
    }

    private function buildInvoicesBaseQuery(Request $request, int $branchId, ?int $selectedYearId)
    {
        return StudentInvoice::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($request->filled('grade_id'), fn ($q) => $q->whereHas(
                'enrollment.division',
                fn ($dq) => $dq->where('grade_id', (int) $request->grade_id)
            ))
            ->when($request->filled('division_id'), fn ($q) => $q->whereHas(
                'enrollment',
                fn ($eq) => $eq->where('division_id', (int) $request->division_id)
            ))
            ->when($request->boolean('blocked_only'), fn ($q) => $q->whereHas(
                'enrollment',
                fn ($eq) => $eq->where('is_result_blocked', true)
            ))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . trim($request->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('invoice_number', 'like', $term)
                        ->orWhereHas('student.user', fn ($uq) => $uq->where('name', 'like', $term)->orWhere('username', 'like', $term));
                });
            });
    }

    private function applyInvoiceSort($query, string $sort)
    {
        return match ($sort) {
            'oldest' => $query->orderBy('id'),
            'highest_remaining' => $query->orderByDesc('remaining_balance')->orderByDesc('id'),
            'highest_net' => $query->orderByDesc('net_total')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : $activeYear?->id;

        $allowedSorts = ['newest', 'oldest', 'highest_remaining', 'highest_net'];
        $sort = in_array($request->input('sort'), $allowedSorts, true)
            ? $request->input('sort')
            : 'newest';

        $baseQuery = $this->buildInvoicesBaseQuery($request, $branchId, $selectedYearId);

        $filteredQuery = (clone $baseQuery)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));

        $agg = (clone $filteredQuery)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->selectRaw('COUNT(*) as active_count, COALESCE(SUM(net_total), 0) as total_net, COALESCE(SUM(paid_total), 0) as total_paid, COALESCE(SUM(remaining_balance), 0) as total_remaining')
            ->first();

        $totalNet = round((float) ($agg->total_net ?? 0), 2);
        $totalPaid = round((float) ($agg->total_paid ?? 0), 2);
        $totalRemaining = round((float) ($agg->total_remaining ?? 0), 2);

        $statusRows = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        $blockedCount = (clone $filteredQuery)
            ->whereHas('enrollment', fn ($eq) => $eq->where('is_result_blocked', true))
            ->distinct('student_id')
            ->count('student_id');

        $summary = [
            'invoices_count' => (clone $filteredQuery)->count(),
            'active_count' => (int) ($agg->active_count ?? 0),
            'total_net' => $totalNet,
            'total_paid' => $totalPaid,
            'total_remaining' => $totalRemaining,
            'collection_rate' => $totalNet > 0 ? round(($totalPaid / $totalNet) * 100, 1) : 0.0,
            'paid_count' => (int) ($statusRows[StudentInvoice::STATUS_PAID] ?? 0),
            'overdue_count' => (int) ($statusRows[StudentInvoice::STATUS_OVERDUE] ?? 0),
            'blocked_count' => $blockedCount,
            'status_counts' => [
                'all' => array_sum(array_map('intval', $statusRows)),
                'issued' => (int) ($statusRows[StudentInvoice::STATUS_ISSUED] ?? 0),
                'partial' => (int) ($statusRows[StudentInvoice::STATUS_PARTIAL] ?? 0),
                'paid' => (int) ($statusRows[StudentInvoice::STATUS_PAID] ?? 0),
                'overdue' => (int) ($statusRows[StudentInvoice::STATUS_OVERDUE] ?? 0),
                'cancelled' => (int) ($statusRows[StudentInvoice::STATUS_CANCELLED] ?? 0),
            ],
        ];

        $unbilledCount = $selectedYearId
            ? $this->billingService->getUnbilledEnrollments($branchId, $selectedYearId)->count()
            : 0;

        $invoices = $this->applyInvoiceSort((clone $filteredQuery), $sort)
            ->with([
                'student.user:id,name,username',
                'enrollment:id,student_id,division_id,is_result_blocked,financial_block_override',
                'enrollment.division:id,name,grade_id',
                'enrollment.division.grade:id,name',
                'academicYear:id,name',
            ])
            ->paginate(20)
            ->withQueryString();

        $sections = Section::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $grades = Grade::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'section_id')
            ->orderBy('name')
            ->get();

        $divisions = Division::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'grade_id')
            ->orderBy('name')
            ->get();

        $installmentPlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'is_default', 'academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'code', 'is_taxable')
            ->orderBy('sort_order')
            ->get();

        $feePlans = FeePlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->select('id', 'name', 'grade_id', 'is_default', 'academic_year_id')
            ->orderByDesc('is_default')
            ->get();

        $students = Student::with(['user:id,name,username,branch_id'])
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
            ->get()
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->user?->name ?? ('طالب #' . $s->id),
                'username' => $s->user?->username,
            ])
            ->sortBy('name')
            ->values();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Invoices/Index', [
            'invoices' => $invoices,
            'summary' => $summary,
            'unbilledCount' => $unbilledCount,
            'setting' => $setting,
            'academicYears' => $academicYears,
            'sections' => $sections,
            'grades' => $grades,
            'divisions' => $divisions,
            'installmentPlans' => $installmentPlans,
            'feeTypes' => $feeTypes,
            'feePlans' => $feePlans,
            'students' => $students,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'can' => $this->resolveInvoicePermissions(),
            'filters' => [
                'branch_id' => $branchId,
                'academic_year_id' => $selectedYearId,
                'grade_id' => $request->input('grade_id', ''),
                'division_id' => $request->input('division_id', ''),
                'status' => $request->input('status', ''),
                'blocked_only' => $request->boolean('blocked_only'),
                'search' => $request->input('search', ''),
                'sort' => $sort,
            ],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : null;
        $allowedSorts = ['newest', 'oldest', 'highest_remaining', 'highest_net'];
        $sort = in_array($request->input('sort'), $allowedSorts, true)
            ? $request->input('sort')
            : 'newest';

        $query = $this->buildInvoicesBaseQuery($request, $branchId, $selectedYearId)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));

        $rows = $this->applyInvoiceSort($query, $sort)
            ->with([
                'student.user:id,name,username',
                'enrollment:id,student_id,division_id,is_result_blocked',
                'enrollment.division:id,name,grade_id',
                'enrollment.division.grade:id,name',
            ])
            ->get();

        $statusLabels = [
            'paid' => 'مدفوعة',
            'partial' => 'جزئية',
            'overdue' => 'متأخرة',
            'issued' => 'صادرة',
            'cancelled' => 'ملغاة',
            'draft' => 'مسودة',
        ];

        return response()->streamDownload(function () use ($rows, $statusLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'رقم الفاتورة',
                'التاريخ',
                'الطالب',
                'اسم المستخدم',
                'الصف',
                'الشعبة',
                'الصافي',
                'المدفوع',
                'المتبقي',
                'الحالة',
                'حجب النتائج',
            ]);
            foreach ($rows as $inv) {
                fputcsv($out, [
                    $inv->invoice_number,
                    $inv->issue_date?->format('Y-m-d') ?? '',
                    $inv->student?->user?->name ?? '—',
                    $inv->student?->user?->username ?? '',
                    $inv->enrollment?->division?->grade?->name ?? '—',
                    $inv->enrollment?->division?->name ?? '—',
                    $inv->net_total,
                    $inv->paid_total,
                    $inv->remaining_balance,
                    $statusLabels[$inv->status] ?? $inv->status,
                    $inv->enrollment?->is_result_blocked ? 'محجوب' : 'غير محجوب',
                ]);
            }
            fclose($out);
        }, 'student_invoices_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'fee_plan_id' => ['nullable', 'exists:fee_plans,id'],
            'installment_plan_id' => ['nullable', 'exists:installment_plans,id'],
            'issue_date' => ['nullable', 'date'],
            'is_tax_exempt' => ['boolean'],
            'include_carry_forward' => ['boolean'],
            'apply_sibling_discount' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.fee_type_id' => ['nullable', 'exists:fee_types,id'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.unit_amount' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $student = Student::with('user')->findOrFail((int) $validated['student_id']);
        $this->authorizeFinanceBranch((int) ($student->user?->branch_id ?? $branchId));

        $options = array_merge($validated, ['branch_id' => $branchId]);

        try {
            $invoice = $this->billingService->createInvoiceForStudent($student, $options, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('finance.students.show', $student->id)
            ->with('success', "تم إصدار الفاتورة رقم {$invoice->invoice_number} بنجاح.");
    }

    public function bulkGenerate(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'grade_id' => ['nullable', 'exists:grades,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'fee_plan_id' => ['nullable', 'exists:fee_plans,id'],
            'installment_plan_id' => ['nullable', 'exists:installment_plans,id'],
            'issue_date' => ['nullable', 'date'],
            'include_carry_forward' => ['boolean'],
            'apply_sibling_discount' => ['boolean'],
        ]);

        try {
            $result = $this->billingService->bulkGenerateInvoices(
                $branchId,
                (int) $validated['academic_year_id'],
                [
                    'section_id' => $validated['section_id'] ?? null,
                    'grade_id' => $validated['grade_id'] ?? null,
                    'division_id' => $validated['division_id'] ?? null,
                ],
                [
                    'fee_plan_id' => $validated['fee_plan_id'] ?? null,
                    'installment_plan_id' => $validated['installment_plan_id'] ?? null,
                    'issue_date' => $validated['issue_date'] ?? now()->toDateString(),
                    'include_carry_forward' => (bool) ($validated['include_carry_forward'] ?? false),
                    'apply_sibling_discount' => (bool) ($validated['apply_sibling_discount'] ?? true),
                ],
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with(
            'success',
            "اكتمل الإصدار الجماعي: تم إنشاء {$result['created_count']} فاتورة وتخطي {$result['skipped_count']} طالباً."
        );
    }

    public function showStudent(Request $request, Student $student)
    {
        $student->load([
            'user:id,name,username,email,phone,branch_id',
            'parents:id,name,phone',
            'currentEnrollment.division.grade.section',
            'currentEnrollment.academicYear:id,name',
            'currentEnrollment.financialBlockOverrideBy:id,name',
        ]);

        $branchId = (int) ($student->user?->branch_id ?? $this->resolveFinanceBranchId($request));
        $this->authorizeFinanceBranch($branchId);

        $invoices = $student->invoices()
            ->withoutGlobalScope('branch_isolation')
            ->with([
                'academicYear:id,name',
                'installmentPlan:id,name',
                'items',
                'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
                'discounts' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->with('approvedBy:id,name'),
            ])
            ->orderByDesc('id')
            ->get();

        $payments = $student->payments()
            ->withoutGlobalScope('branch_isolation')
            ->with(['allocations', 'receivedBy:id,name', 'voidedBy:id,name'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $bankTransfers = $student->bankTransferSubmissions()
            ->withoutGlobalScope('branch_isolation')
            ->with(['parentUser:id,name', 'reviewedBy:id,name'])
            ->orderByDesc('id')
            ->get();

        $statement = $this->ledgerService->getStudentStatement($student->id);
        $setting = $this->settingsService->getForBranch($branchId);

        $discountRules = DiscountRule::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $installmentPlans = InstallmentPlan::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'academic_year_id', 'is_default')
            ->get();

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $sponsorships = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->with(['sponsor:id,name,code', 'invoice:id,invoice_number', 'academicYear:id,name'])
            ->where('branch_id', $branchId)
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Finance/Students/Show', [
            'student' => $student,
            'invoices' => $invoices,
            'payments' => $payments,
            'bankTransfers' => $bankTransfers,
            'sponsorships' => $sponsorships,
            'statement' => $statement,
            'setting' => $setting,
            'discountRules' => $discountRules,
            'feeTypes' => $feeTypes,
            'installmentPlans' => $installmentPlans,
            'academicYears' => $academicYears,
            'can' => $this->resolveInvoicePermissions(),
        ]);
    }

    public function addDiscount(Request $request, StudentInvoice $invoice)
    {
        $this->authorizeFinanceBranch((int) $invoice->branch_id);

        $validated = $request->validate([
            'discount_rule_id' => ['nullable', 'exists:discount_rules,id'],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'auto_approve' => ['boolean'],
        ]);

        $canApproveDiscount = (bool) (auth()->user()?->hasPermission(FinancePermissions::MANAGE_DISCOUNTS));
        $validated['auto_approve'] = $canApproveDiscount && (bool) ($validated['auto_approve'] ?? false);

        try {
            $discount = $this->billingService->addDiscount($invoice, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = $discount->status === 'approved'
            ? 'تم تطبيق الخصم واعتماده وتحديث الفاتورة والأقساط بنجاح.'
            : 'تم تسجيل طلب الخصم وإرساله للاعتماد.';

        return redirect()->back()->with('success', $msg);
    }

    public function revokeDiscount(Request $request, StudentDiscount $discount)
    {
        $this->authorizeFinanceBranch((int) $discount->branch_id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->billingService->revokeApprovedDiscount($discount, auth()->id(), $validated['reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم عكس الخصم المعتمد وإعادة احتساب صافي الفاتورة والأقساط ودفتر الأستاذ بنجاح.');
    }

    public function cancel(Request $request, StudentInvoice $invoice)
    {
        $this->authorizeFinanceBranch((int) $invoice->branch_id);

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->billingService->cancelInvoice($invoice, auth()->id(), $validated['cancel_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم إلغاء الفاتورة رقم {$invoice->invoice_number} وعكس قيدها المحاسبي بنجاح.");
    }

    public function grantHoldOverride(Request $request, Enrollment $enrollment)
    {
        $enrollment->loadMissing('division');
        $branchId = (int) ($enrollment->division?->branch_id ?? 0);
        $this->authorizeFinanceBranch($branchId);

        $validated = $request->validate([
            'financial_block_override_reason' => ['required', 'string', 'max:1000'],
            'financial_block_override_until' => ['nullable', 'date'],
        ]);

        $this->holdService->grantOverride(
            $enrollment,
            auth()->id(),
            $validated['financial_block_override_reason'],
            $validated['financial_block_override_until'] ?? null
        );

        return redirect()->back()->with('success', 'تم منح استثناء فك الحجب المالي بنجاح.');
    }

    public function revokeHoldOverride(Enrollment $enrollment)
    {
        $enrollment->loadMissing('division');
        $branchId = (int) ($enrollment->division?->branch_id ?? 0);
        $this->authorizeFinanceBranch($branchId);

        $this->holdService->revokeOverride($enrollment);

        return redirect()->back()->with('success', 'تم إلغاء الاستثناء وإعادة تقييم الحجب المالي للطالب.');
    }

    public function pdf(StudentInvoice $invoice)
    {
        $this->authorizeFinanceBranch((int) $invoice->branch_id);

        $invoice->load([
            'student.user:id,name,username,phone',
            'enrollment.division.grade.section',
            'academicYear:id,name',
            'installmentPlan:id,name',
            'items',
            'installments' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->orderBy('installment_number'),
            'discounts' => fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('status', 'approved'),
        ]);

        $design = ReportDesignService::getDesignConfig((int) $invoice->branch_id);
        $setting = $this->settingsService->getForBranch((int) $invoice->branch_id);

        return Pdf::view('pdf.finance.invoice', [
            'invoice' => $invoice,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("invoice_{$invoice->invoice_number}.pdf");
    }

    public function statementPdf(Request $request, Student $student)
    {
        $student->load([
            'user:id,name,username,phone,branch_id',
            'currentEnrollment.division.grade.section',
        ]);

        $branchId = (int) ($student->user?->branch_id ?? $this->resolveFinanceBranchId($request));
        $this->authorizeFinanceBranch($branchId);

        $statement = $this->ledgerService->getStudentStatement(
            $student->id,
            $request->filled('academic_year_id') ? (int) $request->academic_year_id : null,
            $request->input('from_date'),
            $request->input('to_date')
        );

        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.statement', [
            'student' => $student,
            'statement' => $statement,
            'design' => $design,
            'setting' => $setting,
            'filters' => [
                'from_date' => $request->input('from_date'),
                'to_date' => $request->input('to_date'),
            ],
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("statement_student_{$student->id}.pdf");
    }
}
