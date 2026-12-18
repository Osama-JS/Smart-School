<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\ClassroomVisit;
use App\Models\User;
use App\Models\Grade;
use App\Models\Division;
use App\Models\AcademicYear;
use App\Models\Setting;
use App\Services\SupervisionScopeService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Spatie\LaravelPdf\Facades\Pdf;

class ClassroomVisitController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public function __construct(private SupervisionScopeService $scopeService)
    {
    }

    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:عرض الزيارات الصفية', only: ['index', 'show', 'exportPdf', 'exportSinglePdf']),
            new \Illuminate\Routing\Controllers\Middleware('permission:إضافة زيارة صفية', only: ['create', 'store']),
            new \Illuminate\Routing\Controllers\Middleware('permission:تعديل زيارة صفية', only: ['edit', 'update', 'teacherSign', 'visitingTeacherSign']),
            new \Illuminate\Routing\Controllers\Middleware('permission:حذف زيارة صفية', only: ['destroy']),
            new \Illuminate\Routing\Controllers\Middleware('permission:اعتماد زيارة صفية', only: ['approve']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $userBranchId = $user?->branch_id;
        $allowedTeacherIds = $user ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $allowedGradeIds = $user ? $this->scopeService->getAllowedGradeIds($user) : null;
        $allowedDivisionIds = $user ? $this->scopeService->getAllowedDivisionIds($user) : null;

        $query = $this->buildFilteredQuery($request);

        $tab = $request->input('tab', 'list');
        if (!in_array($tab, ['list', 'summary', 'peer_summary'], true)) {
            $tab = 'list';
        }

        $visitSummary = $this->buildVisitSummary($query);
        $peerVisitSummary = $this->buildPeerVisitSummary($query);

        $visits = $query->paginate(15)->withQueryString();
        
        // جلب المعلمين في نطاق المستخدم
        $teachersQuery = User::whereHas('role', function($q) {
            $q->where('name', 'like', '%معلم%')->orWhere('name', 'Teacher');
        });
        if ($userBranchId) {
            $teachersQuery->where('branch_id', $userBranchId);
        }
        if ($allowedTeacherIds !== null) {
            $teachersQuery->whereIn('id', $allowedTeacherIds);
        }
        $teachers = $teachersQuery->orderBy('name')->get(['id', 'name']);

        // جلب الصفوف والشعب في نطاق المستخدم
        $gradesQuery = Grade::with(['divisions' => function ($q) use ($allowedDivisionIds) {
            if ($allowedDivisionIds !== null) {
                $q->whereIn('id', $allowedDivisionIds);
            }
            $q->orderBy('name');
        }]);
        if ($userBranchId) {
            $gradesQuery->where('branch_id', $userBranchId);
        }
        if ($allowedGradeIds !== null) {
            $gradesQuery->whereIn('id', $allowedGradeIds);
        }
        $grades = $gradesQuery->get();

        // جلب الموجهين في نفس الفرع
        $supervisorsQuery = User::whereHas('role', function($q) {
            $q->where('name', '!=', 'طالب')->where('name', '!=', 'ولي أمر');
        });
        if ($userBranchId) {
            $supervisorsQuery->where('branch_id', $userBranchId);
        }
        $supervisors = $supervisorsQuery->get(['id', 'name']);

        return Inertia::render('Academic/ClassroomVisits/Index', [
            'activeTab' => $tab,
            'visits' => $visits,
            'visitSummary' => $visitSummary,
            'peerVisitSummary' => $peerVisitSummary,
            'teachers' => $teachers,
            'supervisors' => $supervisors,
            'grades' => $grades,
            'filters' => $request->only(['teacher_id', 'supervisor_id', 'grade_id', 'date_range'])
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'teacher_id' => 'required|exists:users,id',
            'visiting_teacher_id' => 'nullable|required_if:visit_type,تبادلية|exists:users,id|different:teacher_id',
            'grade_id' => 'required|exists:grades,id',
            'division_id' => 'required|exists:divisions,id',
            'visit_date' => 'required|date',
            'visit_type' => 'required|in:توجيهية,نموذجية,تبادلية',
            'discussed_points' => 'nullable|string',
            'notes' => 'nullable|string',
            'supervisor_signature' => 'nullable|string', // Base64
        ], [
            'visiting_teacher_id.required_if' => 'يرجى اختيار المعلم الزائر عند تحديد الزيارة التبادلية.',
            'visiting_teacher_id.different' => 'لا يمكن أن يكون المعلم الزائر هو نفسه المعلم المستضاف.',
        ]);

        if ($validated['visit_type'] !== 'تبادلية') {
            $validated['visiting_teacher_id'] = null;
        }

        if ($user = Auth::user()) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $validated['teacher_id']);
            $this->scopeService->assertCanAccessGrade($user, (int) $validated['grade_id']);
            $this->scopeService->assertCanAccessDivision($user, (int) $validated['division_id']);
        }

        $activeYear = AcademicYear::where('is_active', true)->first();

        $visit = new ClassroomVisit(collect($validated)->except('supervisor_signature')->toArray());
        $visit->supervisor_id = Auth::id();
        $visit->academic_year_id = $activeYear ? $activeYear->id : null;
        $visit->score = $request->input('score', 0);

        if ($request->filled('supervisor_signature')) {
            $savedPath = $this->storeBase64Signature($request->supervisor_signature, 'visits_supervisor');
            if ($savedPath) {
                $visit->supervisor_signature = $savedPath;
            }
        }

        $visit->save();

        return back()->with('success', 'تم تسجيل الزيارة الصفية بنجاح.');
    }

    public function update(Request $request, ClassroomVisit $classroomVisit)
    {
        if ($classroomVisit->is_approved) {
            return back()->with('error', 'لا يمكن تعديل زيارة معتمدة.');
        }

        $user = Auth::user();
        if ($user) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $classroomVisit->teacher_id);
            if ($classroomVisit->division_id) {
                $this->scopeService->assertCanAccessDivision($user, (int) $classroomVisit->division_id);
            }
        }

        $validated = $request->validate([
            'teacher_id' => 'required|exists:users,id',
            'visiting_teacher_id' => 'nullable|required_if:visit_type,تبادلية|exists:users,id|different:teacher_id',
            'grade_id' => 'required|exists:grades,id',
            'division_id' => 'required|exists:divisions,id',
            'visit_date' => 'required|date',
            'visit_type' => 'required|in:توجيهية,نموذجية,تبادلية',
            'discussed_points' => 'nullable|string',
            'notes' => 'nullable|string',
            'supervisor_signature' => 'nullable|string',
        ], [
            'visiting_teacher_id.required_if' => 'يرجى اختيار المعلم الزائر عند تحديد الزيارة التبادلية.',
            'visiting_teacher_id.different' => 'لا يمكن أن يكون المعلم الزائر هو نفسه المعلم المستضاف.',
        ]);

        if ($validated['visit_type'] !== 'تبادلية') {
            $validated['visiting_teacher_id'] = null;
            if ($classroomVisit->visiting_teacher_signature) {
                Storage::disk('public')->delete($classroomVisit->visiting_teacher_signature);
                $classroomVisit->visiting_teacher_signature = null;
            }
        }

        if ($user) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $validated['teacher_id']);
            $this->scopeService->assertCanAccessGrade($user, (int) $validated['grade_id']);
            $this->scopeService->assertCanAccessDivision($user, (int) $validated['division_id']);
        }

        $classroomVisit->fill(collect($validated)->except('supervisor_signature')->toArray());

        if ($request->filled('supervisor_signature') && str_starts_with($request->supervisor_signature, 'data:image')) {
            $savedPath = $this->storeBase64Signature(
                $request->supervisor_signature,
                'visits_supervisor',
                $classroomVisit->supervisor_signature
            );
            if ($savedPath) {
                $classroomVisit->supervisor_signature = $savedPath;
            }
        }

        $classroomVisit->save();

        return back()->with('success', 'تم تعديل الزيارة الصفية بنجاح.');
    }

    public function destroy(ClassroomVisit $classroomVisit)
    {
        if ($classroomVisit->is_approved) {
            return back()->with('error', 'لا يمكن حذف زيارة معتمدة.');
        }

        if ($user = Auth::user()) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $classroomVisit->teacher_id);
            if ($classroomVisit->division_id) {
                $this->scopeService->assertCanAccessDivision($user, (int) $classroomVisit->division_id);
            }
        }

        if ($classroomVisit->supervisor_signature) {
            Storage::disk('public')->delete($classroomVisit->supervisor_signature);
        }
        if ($classroomVisit->teacher_signature) {
            Storage::disk('public')->delete($classroomVisit->teacher_signature);
        }
        if ($classroomVisit->visiting_teacher_signature) {
            Storage::disk('public')->delete($classroomVisit->visiting_teacher_signature);
        }

        $classroomVisit->delete();

        return back()->with('success', 'تم حذف الزيارة الصفية.');
    }

    public function approve(Request $request, ClassroomVisit $classroomVisit)
    {
        if ($user = Auth::user()) {
            $this->scopeService->assertCanAccessTeacher($user, (int) $classroomVisit->teacher_id);
            if ($classroomVisit->division_id) {
                $this->scopeService->assertCanAccessDivision($user, (int) $classroomVisit->division_id);
            }
        }

        if (!$classroomVisit->teacher_signature) {
            return back()->with('error', 'لا يمكن اعتماد الزيارة قبل أن يقوم المعلم المستضاف بالتوقيع.');
        }

        if ($classroomVisit->visit_type === 'تبادلية') {
            if (!$classroomVisit->visiting_teacher_signature) {
                return back()->with('error', 'لا يمكن اعتماد الزيارة التبادلية قبل أن يقوم المعلم الزائر بالتوقيع.');
            }
            if (!$classroomVisit->supervisor_signature) {
                return back()->with('error', 'لا يمكن اعتماد الزيارة التبادلية قبل توقيع الموجه.');
            }
        }

        $request->validate([
            'score' => 'required|numeric|min:0|max:100',
        ]);

        $classroomVisit->score = $request->score;
        $classroomVisit->is_approved = true;
        $classroomVisit->save();

        return back()->with('success', 'تم اعتماد الزيارة وتقييم المعلم بنجاح. لا يمكن تعديلها بعد الآن.');
    }

    public function teacherSign(Request $request, ClassroomVisit $classroomVisit)
    {
        if ($classroomVisit->is_approved) {
            return back()->with('error', 'الزيارة معتمدة مسبقاً ولا يمكن تعديل توقيع المعلم.');
        }

        $request->validate([
            'teacher_signature' => 'required|string',
        ]);

        $savedPath = $this->storeBase64Signature(
            $request->teacher_signature,
            'visits_teacher',
            $classroomVisit->teacher_signature
        );

        if ($savedPath) {
            $classroomVisit->teacher_signature = $savedPath;
            $classroomVisit->save();

            return back()->with('success', 'تم حفظ توقيع المعلم المستضاف بنجاح.');
        }

        return back()->with('error', 'حدث خطأ أثناء حفظ التوقيع.');
    }

    public function visitingTeacherSign(Request $request, ClassroomVisit $classroomVisit)
    {
        if ($classroomVisit->is_approved) {
            return back()->with('error', 'الزيارة معتمدة مسبقاً ولا يمكن تعديل توقيع المعلم الزائر.');
        }

        if ($classroomVisit->visit_type !== 'تبادلية') {
            return back()->with('error', 'توقيع المعلم الزائر متاح للزيارات التبادلية فقط.');
        }

        $request->validate([
            'visiting_teacher_signature' => 'required|string',
        ]);

        $savedPath = $this->storeBase64Signature(
            $request->visiting_teacher_signature,
            'visits_visiting_teacher',
            $classroomVisit->visiting_teacher_signature
        );

        if ($savedPath) {
            $classroomVisit->visiting_teacher_signature = $savedPath;
            $classroomVisit->save();

            return back()->with('success', 'تم حفظ توقيع المعلم الزائر بنجاح.');
        }

        return back()->with('error', 'حدث خطأ أثناء حفظ التوقيع.');
    }

    private function storeBase64Signature(string $base64, string $prefix, ?string $oldPath = null): ?string
    {
        if (!str_starts_with($base64, 'data:image')) {
            return null;
        }

        $imageParts = explode(';base64,', $base64);
        if (count($imageParts) !== 2) {
            return null;
        }

        $imageTypeAux = explode('image/', $imageParts[0]);
        $imageType = $imageTypeAux[1] ?? 'png';
        $imageBase64 = base64_decode($imageParts[1]);
        $fileName = "signatures/{$prefix}_" . time() . '_' . uniqid() . '.' . $imageType;

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        Storage::disk('public')->put($fileName, $imageBase64);

        return $fileName;
    }

    public function exportPdf(Request $request)
    {
        $tab = $request->input('tab', 'list');
        if (!in_array($tab, ['list', 'summary', 'peer_summary'], true)) {
            $tab = 'list';
        }

        $query = $this->buildFilteredQuery($request);

        $rows = match ($tab) {
            'summary' => $this->buildVisitSummary($query),
            'peer_summary' => $this->buildPeerVisitSummary($query),
            default => $query->get(),
        };

        $reportTitles = [
            'list' => 'سجل الزيارات الصفية',
            'summary' => 'ملخص الزيارات الصفية',
            'peer_summary' => 'ملخص الزيارات التبادلية',
        ];

        $schoolName = Setting::get('school_name', config('app.name', 'مدارس القيم الأهلية'));
        $logoSetting = Setting::get('logo', 'images/logo.png');
        $logoDataUri = $this->imageToDataUri(public_path($logoSetting ?: 'images/logo.png'))
            ?? $this->imageToDataUri(public_path('images/logo.png'));

        $activeFilters = [];
        if ($request->filled('teacher_id')) {
            $activeFilters['المعلم'] = User::find($request->teacher_id)?->name ?? '—';
        }
        if ($request->filled('supervisor_id')) {
            $activeFilters['الموجه'] = User::find($request->supervisor_id)?->name ?? '—';
        }
        if ($request->filled('grade_id')) {
            $activeFilters['الصف'] = Grade::find($request->grade_id)?->name ?? '—';
        }
        if ($request->filled('date_range')) {
            $activeFilters['الفترة'] = $request->date_range;
        }

        $brandColor = '#5b8a2d';
        $pdf = Pdf::view('pdf.academic.classroom-visits', [
            'tab' => $tab,
            'title' => $reportTitles[$tab],
            'schoolName' => $schoolName,
            'logoDataUri' => $logoDataUri,
            'rows' => $rows,
            'activeFilters' => $activeFilters,
            'brandColor' => $brandColor,
            'printedAt' => now()->format('Y-m-d H:i'),
        ])
            ->format('a4')
            ->margins(14, 14, 24, 14)
            ->footerHtml($this->buildPdfFooterHtml($brandColor, $schoolName));

        if ($tab === 'list') {
            $pdf->landscape();
        }

        $filename = match ($tab) {
            'summary' => 'classroom_visits_summary_' . now()->format('Y-m-d') . '.pdf',
            'peer_summary' => 'peer_classroom_visits_summary_' . now()->format('Y-m-d') . '.pdf',
            default => 'classroom_visits_report_' . now()->format('Y-m-d') . '.pdf',
        };

        return $pdf->withBrowsershot(function ($browsershot) {
            $browsershot->setChromePath('C:\Program Files (x86)\Google\Chrome\Application\chrome.exe')
                ->noSandbox()
                ->showBackground()
                ->waitUntilNetworkIdle()
                ->delay(1000);
        })->download($filename);
    }

    public function exportSinglePdf(ClassroomVisit $classroomVisit)
    {
        $classroomVisit->load(['teacher', 'visitingTeacher', 'supervisor', 'grade', 'division', 'academicYear']);

        $schoolName = Setting::get('school_name', config('app.name', 'مدارس القيم الأهلية'));
        $logoSetting = Setting::get('logo', 'images/logo.png');
        $logoDataUri = $this->imageToDataUri(public_path($logoSetting ?: 'images/logo.png'))
            ?? $this->imageToDataUri(public_path('images/logo.png'));

        $supervisorSig = $classroomVisit->supervisor_signature
            ? $this->imageToDataUri(Storage::disk('public')->path($classroomVisit->supervisor_signature))
            : null;
        $teacherSig = $classroomVisit->teacher_signature
            ? $this->imageToDataUri(Storage::disk('public')->path($classroomVisit->teacher_signature))
            : null;
        $visitingTeacherSig = $classroomVisit->visiting_teacher_signature
            ? $this->imageToDataUri(Storage::disk('public')->path($classroomVisit->visiting_teacher_signature))
            : null;

        $brandColor = '#5b8a2d';
        $pdf = Pdf::view('pdf.academic.classroom-visit-single', [
            'visit' => $classroomVisit,
            'schoolName' => $schoolName,
            'logoDataUri' => $logoDataUri,
            'supervisorSig' => $supervisorSig,
            'teacherSig' => $teacherSig,
            'visitingTeacherSig' => $visitingTeacherSig,
            'brandColor' => $brandColor,
            'printedAt' => now()->format('Y-m-d H:i'),
        ])
            ->format('a4')
            ->margins(14, 14, 24, 14)
            ->footerHtml($this->buildPdfFooterHtml($brandColor, $schoolName));

        return $pdf->withBrowsershot(function ($browsershot) {
            $browsershot->setChromePath('C:\Program Files (x86)\Google\Chrome\Application\chrome.exe')
                ->noSandbox()
                ->showBackground()
                ->waitUntilNetworkIdle()
                ->delay(1000);
        })->download('classroom_visit_' . $classroomVisit->id . '.pdf');
    }

    private function buildFilteredQuery(Request $request)
    {
        $user = auth()->user();
        $userBranchId = $user?->branch_id;
        $allowedTeacherIds = $user ? $this->scopeService->getAllowedTeacherUserIds($user) : null;
        $allowedGradeIds = $user ? $this->scopeService->getAllowedGradeIds($user) : null;
        $allowedDivisionIds = $user ? $this->scopeService->getAllowedDivisionIds($user) : null;

        $query = ClassroomVisit::with(['teacher', 'visitingTeacher', 'supervisor', 'grade', 'division'])
            ->whereHas('grade', function ($q) use ($userBranchId) {
                if ($userBranchId) {
                    $q->where('branch_id', $userBranchId);
                }
            })
            ->when($allowedTeacherIds !== null, fn ($q) => $q->whereIn('teacher_id', $allowedTeacherIds))
            ->when($allowedGradeIds !== null, fn ($q) => $q->whereIn('grade_id', $allowedGradeIds))
            ->when($allowedDivisionIds !== null, fn ($q) => $q->whereIn('division_id', $allowedDivisionIds))
            ->latest('visit_date');

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->teacher_id);
        }

        if ($request->filled('supervisor_id')) {
            $query->where('supervisor_id', $request->supervisor_id);
        }

        if ($request->filled('grade_id')) {
            $query->where('grade_id', $request->grade_id);
        }

        if ($request->filled('date_range')) {
            $dates = explode(' to ', $request->date_range);
            if (count($dates) == 2) {
                $query->whereDate('visit_date', '>=', trim($dates[0]))
                    ->whereDate('visit_date', '<=', trim($dates[1]));
            } else {
                $query->whereDate('visit_date', trim($dates[0]));
            }
        }

        return $query;
    }

    private function buildVisitSummary($query)
    {
        return (clone $query)
            ->reorder()
            ->selectRaw('teacher_id, supervisor_id, grade_id, division_id, COUNT(*) as visits_count')
            ->groupBy('teacher_id', 'supervisor_id', 'grade_id', 'division_id')
            ->orderByDesc('visits_count')
            ->get()
            ->map(function ($row) {
                return [
                    'teacher_id' => $row->teacher_id,
                    'teacher_name' => $row->teacher?->name ?? '—',
                    'supervisor_id' => $row->supervisor_id,
                    'supervisor_name' => $row->supervisor?->name ?? '—',
                    'grade_id' => $row->grade_id,
                    'grade_name' => $row->grade?->name ?? '—',
                    'division_id' => $row->division_id,
                    'division_name' => $row->division?->name ?? '—',
                    'visits_count' => (int) $row->visits_count,
                ];
            })
            ->values();
    }

    private function buildPeerVisitSummary($query)
    {
        return (clone $query)
            ->where('visit_type', 'تبادلية')
            ->reorder()
            ->selectRaw('teacher_id, visiting_teacher_id, supervisor_id, COUNT(*) as visits_count')
            ->groupBy('teacher_id', 'visiting_teacher_id', 'supervisor_id')
            ->orderByDesc('visits_count')
            ->get()
            ->map(function ($row) {
                return [
                    'teacher_id' => $row->teacher_id,
                    'teacher_name' => $row->teacher?->name ?? '—',
                    'visiting_teacher_id' => $row->visiting_teacher_id,
                    'visiting_teacher_name' => $row->visitingTeacher?->name ?? '—',
                    'supervisor_id' => $row->supervisor_id,
                    'supervisor_name' => $row->supervisor?->name ?? '—',
                    'visits_count' => (int) $row->visits_count,
                ];
            })
            ->values();
    }

    private function imageToDataUri(?string $absolutePath): ?string
    {
        if (!$absolutePath || !is_file($absolutePath)) {
            return null;
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION)) ?: 'png';
        if ($ext === 'jpg') {
            $ext = 'jpeg';
        }
        $mime = $ext === 'svg' ? 'image/svg+xml' : "image/{$ext}";

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($absolutePath));
    }

    private function buildPdfFooterHtml(string $brandColor, string $schoolName): string
    {
        $escapedSchool = htmlspecialchars($schoolName, ENT_QUOTES, 'UTF-8');
        $printedAt = now()->format('Y-m-d H:i');

        return '
            <div style="width: 100%; padding: 0 36px 8px 36px; margin: 0; font-family: tahoma, arial, sans-serif; direction: rtl; box-sizing: border-box;">
                <div style="border-top: 1px solid #e2e8f0; padding-top: 6px; display: flex; justify-content: space-between; align-items: center; width: 100%; font-size: 9px; color: #64748b;">
                    <div style="width: 35%; text-align: right;">
                        <strong style="color: ' . $brandColor . ';">' . $escapedSchool . '</strong> — الشؤون الأكاديمية
                    </div>
                    <div style="width: 30%; text-align: center; color: #94a3b8;">
                        طُبع بتاريخ: ' . $printedAt . '
                    </div>
                    <div style="width: 35%; text-align: left;">
                        <span style="background-color: #f1f5f9; padding: 3px 10px; border-radius: 10px; font-weight: bold; color: #475569; display: inline-block;">
                            صفحة <span class="pageNumber"></span> / <span class="totalPages"></span>
                        </span>
                    </div>
                </div>
            </div>
        ';
    }
}
