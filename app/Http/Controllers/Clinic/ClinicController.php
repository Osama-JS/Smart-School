<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\ClinicVisit;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class ClinicController extends Controller
{
    /**
     * Display the clinic dashboard.
     */
    public function index(Request $request)
    {
        $recentVisits = ClinicVisit::with(['student.user', 'nurse:id,name'])
            ->latest('visited_at')
            ->take(10)
            ->get()
            ->map(function ($visit) {
                return [
                    'id' => $visit->id,
                    'student_id' => $visit->student_id,
                    'visited_at' => $visit->visited_at,
                    'symptoms' => $visit->symptoms,
                    'action_taken' => $visit->action_taken,
                    'status' => $visit->status,
                    'nurse_name' => $visit->nurse?->name,
                    'student' => [
                        'name' => $visit->student->user->name ?? 'غير معروف',
                    ],
                ];
            });

        $todayVisitsCount = ClinicVisit::whereDate('visited_at', today())->count();
        $monthEmergenciesCount = ClinicVisit::where('status', 'emergency')
            ->whereMonth('visited_at', now()->month)
            ->whereYear('visited_at', now()->year)
            ->count();
        $monthSentHomeCount = ClinicVisit::where('status', 'sent_home')
            ->whereMonth('visited_at', now()->month)
            ->whereYear('visited_at', now()->year)
            ->count();

        return Inertia::render('Clinic/Index', [
            'recentVisits' => $recentVisits,
            'todayVisitsCount' => $todayVisitsCount,
            'monthEmergenciesCount' => $monthEmergenciesCount,
            'monthSentHomeCount' => $monthSentHomeCount,
        ]);
    }
    
    /**
     * API endpoint to search students for clinic.
     */
    public function searchStudents(Request $request)
    {
        try {
            $search = trim((string) $request->query('query', ''));
            
            if (empty($search) || mb_strlen($search) < 2) {
                return response()->json([]);
            }

            $user = auth()->user();
            $isSystemAdmin = $user?->role?->name === 'مدير النظام';
            $activeBranchId = ($isSystemAdmin && session()->has('active_branch_id'))
                ? session('active_branch_id')
                : ($isSystemAdmin ? null : $user?->branch_id);

            $students = Student::whereHas('user', function ($q) use ($search, $activeBranchId) {
                    if ($activeBranchId !== null) {
                        $q->where('branch_id', $activeBranchId);
                    }
                    $q->where(function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%")
                           ->orWhere('username', 'like', "%{$search}%");
                    });
                })
                ->with(['user', 'currentEnrollment.division.grade', 'medicalRecord'])
                ->take(10)
                ->get();

            $formatted = $students->map(function ($student) {
                $enrollment = $student->currentEnrollment;
                return [
                    'id' => $student->id,
                    'name' => $student->user->name ?? 'غير معروف',
                    'national_id' => $student->user->username ?? '---',
                    'grade' => $enrollment && $enrollment->division && $enrollment->division->grade ? ['name' => $enrollment->division->grade->name] : null,
                    'division' => $enrollment && $enrollment->division ? ['name' => $enrollment->division->name] : null,
                    'medical_record' => $student->medicalRecord ? clone $student->medicalRecord : null,
                ];
            });

            return response()->json($formatted);
        } catch (\Throwable $e) {
            Log::error('Clinic student search failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'تعذر البحث عن الطلاب حالياً.',
            ], 500);
        }
    }

    /**
     * تقرير السجلات الطبية والزيارات اليومية
     */
    public function getClinicReportFilterData(Request $request)
    {
        $query = ClinicVisit::with([
            'student.user',
            'student.currentEnrollment.division.grade',
            'student.medicalRecord',
            'nurse:id,name',
        ]);

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $status = $request->query('status'); // returned_to_class | sent_home | emergency

        if ($startDate) {
            $query->whereDate('visited_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('visited_at', '<=', $endDate);
        }
        if ($status) {
            $query->where('status', $status);
        }

        $visits = $query->orderBy('visited_at', 'desc')->get();

        $stats = [
            'total' => $visits->count(),
            'returned_to_class' => $visits->where('status', 'returned_to_class')->count(),
            'sent_home' => $visits->where('status', 'sent_home')->count(),
            'emergency' => $visits->where('status', 'emergency')->count(),
        ];

        return [
            'visits' => $visits,
            'stats' => $stats,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $status,
            ],
        ];
    }

    public function report(Request $request)
    {
        $data = $this->getClinicReportFilterData($request);
        return Inertia::render('Clinic/Report', $data);
    }

    public function downloadClinicReportPdf(Request $request)
    {
        $data = $this->getClinicReportFilterData($request);
        
        $printSettings = json_decode($request->input('printSettings', '{}'), true) ?: [];
        $paperSize = $printSettings['paperSize'] ?? 'A4';
        $brandColor = $printSettings['brandColor'] ?? '#558A2A';
        $orientation = $printSettings['orientation'] ?? 'landscape';
        $marginSetting = $printSettings['margins'] ?? 'normal';
        
        $margins = match ($marginSetting) {
            'none' => [0, 0, 0, 0],
            '1cm' => [10, 10, 10, 10],
            '2cm' => [20, 20, 20, 20],
            default => [12, 12, 12, 12],
        };

        $paperSize = \Spatie\LaravelPdf\Enums\Format::tryFrom(strtolower($paperSize)) ?? \Spatie\LaravelPdf\Enums\Format::A4;

        $data['printSettings'] = $printSettings;
        $data['brandColor'] = $brandColor;
        $data['watermark'] = $printSettings['watermark'] ?? 'none';
        $data['orientation'] = $orientation;
        $data['schoolName'] = \App\Models\Setting::get('school_name', 'مدارس القيم الأهلية');

        $footerHtml = '
            <div style="width: 100%; padding: 0 32px 8px 32px; margin: 0; font-family: Tahoma, Arial, sans-serif; direction: rtl; box-sizing: border-box;">
                <div style="border-top: 1px solid #c9dbb9; padding-top: 6px; display: flex; justify-content: space-between; align-items: center; width: 100%; font-size: 9px; color: #495057;">
                    <div style="width: 33%; text-align: right;">
                        <strong style="color: #1e3a0e;">' . e($data['schoolName']) . '</strong> — العيادة المدرسية
                    </div>
                    <div style="width: 33%; text-align: center; color: #6c757d;">
                        طُبع بتاريخ: ' . now()->format('Y-m-d H:i') . '
                    </div>
                    <div style="width: 33%; text-align: left;">
                        <span style="background-color: #f0f7eb; border: 1px solid #c9dbb9; padding: 2px 8px; border-radius: 4px; font-weight: bold; color: #325518; display: inline-block;">
                            صفحة <span class="pageNumber"></span> / <span class="totalPages"></span>
                        </span>
                    </div>
                </div>
            </div>
        ';

        $pdf = \Spatie\LaravelPdf\Facades\Pdf::view('pdf.clinic.visits-report', $data)
            ->format($paperSize)
            ->margins($margins[0], $margins[1], $margins[2] + 10, $margins[3])
            ->footerHtml($footerHtml);

        if ($orientation === 'landscape') {
            $pdf->landscape();
        }

        return $pdf->download('clinic_visits_report.pdf');
    }
}
