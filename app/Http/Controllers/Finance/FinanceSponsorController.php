<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceBranch;
use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\FinanceSponsor;
use App\Models\FinanceSponsorPayment;
use App\Models\FinanceSponsorStudent;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Services\Finance\FinanceSettingsService;
use App\Services\Finance\SponsorService;
use App\Services\ReportDesignService;
use App\Support\FinancePermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceSponsorController extends Controller
{
    use ResolvesFinanceBranch;

    public function __construct(
        private readonly SponsorService $sponsorService,
        private readonly FinanceSettingsService $settingsService
    ) {
    }

    public function index(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $user = auth()->user();

        $academicYears = AcademicYear::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->select('id', 'name', 'is_active')
            ->orderByDesc('start_date')
            ->get();

        $activeYear = $academicYears->firstWhere('is_active', true) ?? $academicYears->first();
        $selectedYearId = $request->filled('academic_year_id')
            ? (int) $request->academic_year_id
            : $activeYear?->id;

        $allowedTabs = ['sponsors', 'students', 'summary', 'detailed'];
        $activeTab = in_array($request->input('tab'), $allowedTabs, true)
            ? $request->input('tab')
            : 'sponsors';

        $search = trim((string) $request->input('search', ''));
        $sponsorType = trim((string) $request->input('sponsor_type', ''));
        $filterSponsorId = $request->filled('sponsor_id') ? (int) $request->sponsor_id : null;
        $statusFilter = trim((string) $request->input('status', ''));
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));

        $sponsors = FinanceSponsor::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->orderBy('name')
            ->get();

        $sponsorsById = $sponsors->keyBy('id');

        $summaryStatement = $this->sponsorService->getSummaryStatement($branchId, [
            'academic_year_id' => $selectedYearId,
            'search' => $search,
            'sponsor_type' => $sponsorType,
        ]);

        $summaryStatement['rows'] = array_map(function (array $row) use ($sponsorsById) {
            $cap = $sponsorsById->get($row['sponsor_id'])?->annual_budget_cap;
            $capFloat = $cap !== null && (float) $cap > 0 ? round((float) $cap, 2) : null;
            $used = round((float) ($row['total_sponsored'] ?? 0), 2);
            $row['annual_budget_cap'] = $capFloat;
            $row['budget_used'] = $used;
            $row['budget_remaining'] = $capFloat !== null ? max(0, round($capFloat - $used, 2)) : null;
            $row['budget_percent'] = $capFloat !== null ? round(min(999, ($used / $capFloat) * 100), 1) : null;

            return $row;
        }, $summaryStatement['rows'] ?? []);

        $sponsorships = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->with([
                'sponsor:id,name,code',
                'student.user:id,name,username',
                'invoice:id,invoice_number,net_total,remaining_balance',
                'academicYear:id,name',
            ])
            ->where('branch_id', $branchId)
            ->when($selectedYearId, fn ($q) => $q->where('academic_year_id', $selectedYearId))
            ->when($filterSponsorId, fn ($q) => $q->where('sponsor_id', $filterSponsorId))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereHas('student.user', fn ($uq) => $uq->where('name', 'like', $like))
                        ->orWhereHas('sponsor', fn ($sq) => $sq->where('name', 'like', $like));
                });
            })
            ->orderByDesc('id')
            ->take(200)
            ->get();

        $detailedSponsorId = $filterSponsorId ?: ($sponsors->first()?->id);
        $detailedStatement = $detailedSponsorId
            ? $this->sponsorService->getDetailedStatement($branchId, (int) $detailedSponsorId, [
                'academic_year_id' => $selectedYearId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ])
            : null;

        $studentInvoices = StudentInvoice::withoutGlobalScope('branch_isolation')
            ->with(['items:id,invoice_id,fee_type_id,line_total'])
            ->where('branch_id', $branchId)
            ->where('status', '!=', StudentInvoice::STATUS_CANCELLED)
            ->where('remaining_balance', '>', 0)
            ->select('id', 'student_id', 'academic_year_id', 'invoice_number', 'net_total', 'paid_total', 'remaining_balance')
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($list) => $list->values())
            ->all();

        $studentSponsorshipAgg = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('status', '!=', FinanceSponsorStudent::STATUS_CANCELLED)
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as active_count, COALESCE(SUM(sponsored_amount), 0) as total_sponsored')
            ->get()
            ->keyBy('student_id');

        $students = Student::with('user:id,name,username,branch_id')
            ->whereHas('user', fn ($q) => $q->withoutGlobalScope('branch_isolation')->where('branch_id', $branchId))
            ->get()
            ->map(function (Student $s) use ($studentSponsorshipAgg) {
                $agg = $studentSponsorshipAgg->get($s->id);

                return [
                    'id' => $s->id,
                    'name' => $s->user?->name ?? ('طالب #' . $s->id),
                    'username' => $s->user?->username,
                    'active_sponsorships_count' => (int) ($agg->active_count ?? 0),
                    'active_sponsored_total' => round((float) ($agg->total_sponsored ?? 0), 2),
                ];
            })
            ->sortBy('name')
            ->values();

        $feeTypes = FeeType::withoutGlobalScope('branch_isolation')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->select('id', 'name', 'code')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $activeSponsorshipsBySponsor = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->with(['student.user:id,name', 'invoice:id,invoice_number'])
            ->where('branch_id', $branchId)
            ->where('status', FinanceSponsorStudent::STATUS_ACTIVE)
            ->where('remaining_amount', '>', 0)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->groupBy('sponsor_id')
            ->map(fn ($list) => $list->map(fn (FinanceSponsorStudent $sp) => [
                'id' => $sp->id,
                'academic_year_id' => $sp->academic_year_id,
                'student_name' => $sp->student?->user?->name ?? ('طالب #' . $sp->student_id),
                'invoice_number' => $sp->invoice?->invoice_number ?? '—',
                'remaining_amount' => round((float) $sp->remaining_amount, 2),
            ])->values())
            ->all();

        $setting = $this->settingsService->getForBranch($branchId);

        return Inertia::render('Finance/Sponsors/Index', [
            'sponsors' => $sponsors,
            'sponsorships' => $sponsorships,
            'summaryStatement' => $summaryStatement,
            'detailedStatement' => $detailedStatement,
            'students' => $students,
            'studentInvoices' => $studentInvoices,
            'feeTypes' => $feeTypes,
            'activeSponsorshipsBySponsor' => $activeSponsorshipsBySponsor,
            'academicYears' => $academicYears,
            'setting' => $setting,
            'branches' => $this->getAvailableFinanceBranches(),
            'canSwitchBranches' => $this->canSwitchFinanceBranches(),
            'canManage' => (bool) ($user && $user->hasPermission(FinancePermissions::MANAGE_SPONSORS)),
            'can' => [
                'manage_sponsors' => (bool) ($user && $user->hasPermission(FinancePermissions::MANAGE_SPONSORS)),
                'manage_sponsorships' => (bool) ($user && (
                    $user->hasPermission(FinancePermissions::MANAGE_SPONSORSHIPS)
                    || $user->hasPermission(FinancePermissions::MANAGE_SPONSORS)
                )),
                'manage_payments' => (bool) ($user && (
                    $user->hasPermission(FinancePermissions::MANAGE_SPONSOR_PAYMENTS)
                    || $user->hasPermission(FinancePermissions::MANAGE_SPONSORS)
                )),
            ],
            'filters' => [
                'branch_id' => $branchId,
                'tab' => $activeTab,
                'academic_year_id' => $selectedYearId,
                'sponsor_id' => $detailedSponsorId,
                'sponsor_type' => $sponsorType,
                'status' => $statusFilter,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'search' => $search,
            ],
        ]);
    }

    public function storeSponsor(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:50'],
            'sponsor_type' => ['required', 'in:charity,company,government,individual'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'annual_budget_cap' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $sponsor = $this->sponsorService->createSponsor($branchId, $validated, auth()->id());

        return redirect()->back()->with('success', "تم تسجيل الجهة المانحة ({$sponsor->name}) بنجاح.");
    }

    public function updateSponsor(Request $request, FinanceSponsor $sponsor)
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:50'],
            'sponsor_type' => ['required', 'in:charity,company,government,individual'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'annual_budget_cap' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->sponsorService->updateSponsor($sponsor, $validated);

        return redirect()->back()->with('success', 'تم تحديث بيانات الجهة المانحة بنجاح.');
    }

    public function toggleSponsor(FinanceSponsor $sponsor)
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);
        $sponsor->update(['is_active' => !$sponsor->is_active]);

        return redirect()->back()->with('success', $sponsor->is_active ? 'تم تفعيل الجهة المانحة.' : 'تم إيقاف الجهة المانحة مؤقتاً.');
    }

    public function assignStudent(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'sponsor_id' => ['required', 'exists:finance_sponsors,id'],
            'student_id' => ['required', 'exists:students,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'invoice_id' => ['nullable', 'exists:student_invoices,id'],
            'coverage_type' => ['required', 'in:percentage,fixed'],
            'coverage_value' => ['required', 'numeric', 'gt:0'],
            'applicable_fee_type_ids' => ['nullable', 'array'],
            'applicable_fee_type_ids.*' => ['integer'],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $sponsorship = $this->sponsorService->assignStudentToSponsor($branchId, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم ربط الطالب بالجهة المانحة بمبلغ ({$sponsorship->sponsored_amount}) وتحديث فاتورته بنجاح.");
    }

    public function bulkAssignStudents(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);

        $validated = $request->validate([
            'sponsor_id' => ['required', 'exists:finance_sponsors,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'coverage_type' => ['required', 'in:percentage,fixed'],
            'coverage_value' => ['required', 'numeric', 'gt:0'],
            'applicable_fee_type_ids' => ['nullable', 'array'],
            'applicable_fee_type_ids.*' => ['integer'],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->sponsorService->bulkAssignStudentsToSponsor($branchId, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = "تم ربط {$result['created_count']} طالب/طلاب بإجمالي كفالات ({$result['total_sponsored']}).";
        if ($result['skipped_count'] > 0) {
            $sampleReasons = collect($result['skipped_details'])
                ->take(3)
                ->map(fn (array $row) => "{$row['student_name']}: {$row['reason']}")
                ->implode(' | ');
            $msg .= " تم تخطي {$result['skipped_count']} ({$sampleReasons}).";
        }

        return redirect()->back()->with($result['created_count'] > 0 ? 'success' : 'error', $msg);
    }

    public function toggleSuspend(FinanceSponsorStudent $sponsorship)
    {
        $this->authorizeFinanceBranch((int) $sponsorship->branch_id);

        try {
            $updated = $this->sponsorService->toggleSponsorshipSuspend($sponsorship);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $msg = $updated->status === FinanceSponsorStudent::STATUS_SUSPENDED
            ? 'تم تعليق كفالة الطالب مؤقتاً (لن تشملها توزيعات الدفعات التلقائية حتى استئنافها).'
            : 'تم استئناف تفعيل كفالة الطالب بنجاح.';

        return redirect()->back()->with('success', $msg);
    }

    public function cancelSponsorship(Request $request, FinanceSponsorStudent $sponsorship)
    {
        $this->authorizeFinanceBranch((int) $sponsorship->branch_id);

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->sponsorService->cancelSponsorship($sponsorship, auth()->id(), $validated['cancel_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'تم إلغاء كفالة الطالب وعكس أثرها على الفاتورة ودفتر أستاذ الجهة المانحة.');
    }

    public function storePayment(Request $request, FinanceSponsor $sponsor)
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);

        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'sponsorship_id' => ['nullable', 'integer', 'exists:finance_sponsor_students,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:cash,bank_transfer,pos_card,cheque,online'],
            'payment_date' => ['required', 'date'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $payment = $this->sponsorService->recordSponsorPayment((int) $sponsor->branch_id, $sponsor, $validated, auth()->id());
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $message = "تم إصدار سند قبض الجهة المانحة رقم {$payment->receipt_number} بنجاح.";
        $advance = round((float) ($payment->meta['unallocated_advance'] ?? 0), 2);
        if ($advance > 0) {
            $message .= " تنبيه: يوجد مبلغ فائض غير موزع (رصيد مقدم للجهة المانحة) قدره {$advance}.";
        }

        return redirect()->back()->with('success', $message);
    }

    public function voidPayment(Request $request, FinanceSponsorPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);

        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->sponsorService->voidSponsorPayment($payment, auth()->id(), $validated['void_reason']);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "تم إلغاء سند الجهة المانحة رقم {$payment->receipt_number} بنجاح.");
    }

    public function receiptPdf(FinanceSponsorPayment $payment)
    {
        $this->authorizeFinanceBranch((int) $payment->branch_id);
        $payment->load(['sponsor', 'receivedBy:id,name', 'academicYear:id,name']);
        $design = ReportDesignService::getDesignConfig((int) $payment->branch_id);
        $setting = $this->settingsService->getForBranch((int) $payment->branch_id);

        return Pdf::view('pdf.finance.sponsor-receipt', [
            'payment' => $payment,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("sponsor_receipt_{$payment->receipt_number}.pdf");
    }

    public function summaryPdf(Request $request)
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $statement = $this->sponsorService->getSummaryStatement($branchId, $request->only(['academic_year_id', 'search', 'sponsor_type']));
        $design = ReportDesignService::getDesignConfig($branchId);
        $setting = $this->settingsService->getForBranch($branchId);

        return Pdf::view('pdf.finance.sponsors-summary-statement', [
            'statement' => $statement,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download('sponsors_summary_' . now()->format('Ymd') . '.pdf');
    }

    public function summaryCsv(Request $request): StreamedResponse
    {
        $branchId = $this->resolveFinanceBranchId($request);
        $statement = $this->sponsorService->getSummaryStatement($branchId, $request->only(['academic_year_id', 'search', 'sponsor_type']));

        return response()->streamDownload(function () use ($statement) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الجهة المانحة', 'الكود', 'النوع', 'الهاتف', 'عدد الطلاب', 'إجمالي الكفالات', 'المدفوع', 'المتبقي', 'نسبة التحصيل %']);
            foreach ($statement['rows'] as $row) {
                fputcsv($out, [
                    $row['name'],
                    $row['code'] ?? '',
                    $row['sponsor_type'],
                    $row['phone'] ?? '',
                    $row['students_count'],
                    $row['total_sponsored'],
                    $row['total_paid'],
                    $row['total_remaining'],
                    $row['collection_rate'],
                ]);
            }
            fclose($out);
        }, 'sponsors_summary_' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function detailedPdf(Request $request, FinanceSponsor $sponsor)
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);
        $statement = $this->sponsorService->getDetailedStatement((int) $sponsor->branch_id, $sponsor->id, $request->only(['academic_year_id', 'from_date', 'to_date']));
        $design = ReportDesignService::getDesignConfig((int) $sponsor->branch_id);
        $setting = $this->settingsService->getForBranch((int) $sponsor->branch_id);

        return Pdf::view('pdf.finance.sponsor-detailed-statement', [
            'statement' => $statement,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("sponsor_statement_{$sponsor->id}_" . now()->format('Ymd') . '.pdf');
    }

    public function studentsListPdf(Request $request, FinanceSponsor $sponsor)
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);

        $academicYearId = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $statusFilter = trim((string) $request->input('status', ''));

        $sponsorships = FinanceSponsorStudent::withoutGlobalScope('branch_isolation')
            ->with([
                'student.user:id,name,username',
                'student.currentEnrollment.division.grade:id,name',
                'invoice:id,invoice_number,net_total,remaining_balance',
                'academicYear:id,name',
            ])
            ->where('branch_id', (int) $sponsor->branch_id)
            ->where('sponsor_id', $sponsor->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('id')
            ->get();

        $academicYear = $academicYearId
            ? AcademicYear::withoutGlobalScope('branch_isolation')->where('branch_id', (int) $sponsor->branch_id)->find($academicYearId)
            : null;

        $design = ReportDesignService::getDesignConfig((int) $sponsor->branch_id);
        $setting = $this->settingsService->getForBranch((int) $sponsor->branch_id);

        return Pdf::view('pdf.finance.sponsor-students-list', [
            'sponsor' => $sponsor,
            'sponsorships' => $sponsorships,
            'academicYear' => $academicYear,
            'design' => $design,
            'setting' => $setting,
        ])
            ->format('a4')
            ->landscape()
            ->margins(10, 10, 15, 10)
            ->footerView('pdf.finance.partials.page-footer-chromium', ['design' => $design])
            ->download("sponsor_students_{$sponsor->id}_" . now()->format('Ymd') . '.pdf');
    }

    public function detailedCsv(Request $request, FinanceSponsor $sponsor): StreamedResponse
    {
        $this->authorizeFinanceBranch((int) $sponsor->branch_id);
        $statement = $this->sponsorService->getDetailedStatement((int) $sponsor->branch_id, $sponsor->id, $request->only(['academic_year_id', 'from_date', 'to_date']));

        return response()->streamDownload(function () use ($statement) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['التاريخ', 'نوع الحركة', 'البيان', 'الطالب', 'مدين', 'دائن', 'الرصيد التراكمي']);
            foreach ($statement['entries'] as $e) {
                fputcsv($out, [
                    $e->entry_date?->format('Y-m-d') ?? '',
                    $e->entry_type,
                    $e->description,
                    $e->student?->user?->name ?? '—',
                    $e->debit,
                    $e->credit,
                    $e->running_balance,
                ]);
            }
            fclose($out);
        }, "sponsor_statement_{$sponsor->id}_" . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
