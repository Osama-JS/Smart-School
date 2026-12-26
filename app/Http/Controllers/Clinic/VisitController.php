<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\ClinicVisit;
use App\Models\Student;
use App\Services\AutomaticNotificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VisitController extends Controller
{
    public function __construct(
        private readonly AutomaticNotificationService $autoNotify
    ) {
    }

    private function ensureStudentBranchAccess(Student $student): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        if ($user->role?->name === 'مدير النظام') {
            return;
        }

        $student->loadMissing('user');
        $studentBranchId = $student->user?->branch_id;
        if ($studentBranchId !== null && (int) $studentBranchId !== (int) $user->branch_id) {
            abort(403, 'غير مصرح لك بتسجيل زيارة لطالب من فرع آخر.');
        }
    }

    /**
     * Show form to create a visit.
     */
    public function create(Request $request)
    {
        $studentId = $request->query('student_id');
        $formattedStudent = null;
        if ($studentId) {
            $student = Student::with('medicalRecord', 'currentEnrollment.division.grade', 'user')->findOrFail($studentId);
            $this->ensureStudentBranchAccess($student);
            $enrollment = $student->currentEnrollment;
            $formattedStudent = [
                'id' => $student->id,
                'name' => $student->user->name ?? 'غير معروف',
                'national_id' => $student->user->username ?? '---',
                'grade' => $enrollment && $enrollment->division && $enrollment->division->grade ? ['name' => $enrollment->division->grade->name] : null,
                'division' => $enrollment && $enrollment->division ? ['name' => $enrollment->division->name] : null,
                'medical_record' => $student->medicalRecord ? clone $student->medicalRecord : null,
            ];
        }

        return Inertia::render('Clinic/Visits/Create', [
            'student' => $formattedStudent ? (object) $formattedStudent : null,
        ]);
    }

    private function ensureVisitBranchAccess(ClinicVisit $visit): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        if ($user->role?->name === 'مدير النظام') {
            return;
        }

        $visit->loadMissing('student.user');
        $visitBranchId = $visit->branch_id ?? $visit->student?->user?->branch_id;
        if ($visitBranchId !== null && (int) $visitBranchId !== (int) $user->branch_id) {
            abort(403, 'غير مصرح لك بالوصول إلى زيارة لطالب من فرع آخر.');
        }
    }

    /**
     * Show details of a clinic visit (JSON or redirect to edit page).
     */
    public function show(Request $request, ClinicVisit $visit)
    {
        $this->ensureVisitBranchAccess($visit);

        $visit->load([
            'student.user:id,name,username,branch_id',
            'student.currentEnrollment.division.grade',
            'student.medicalRecord',
            'nurse:id,name',
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'visit' => [
                    'id' => $visit->id,
                    'student_id' => $visit->student_id,
                    'visited_at' => $visit->visited_at?->toIso8601String(),
                    'symptoms' => $visit->symptoms,
                    'action_taken' => $visit->action_taken,
                    'status' => $visit->status,
                    'nurse_name' => $visit->nurse?->name,
                    'student' => [
                        'id' => $visit->student?->id,
                        'name' => $visit->student?->user?->name ?? 'غير معروف',
                        'national_id' => $visit->student?->user?->username ?? '---',
                        'grade' => $visit->student?->currentEnrollment?->division?->grade?->name,
                        'division' => $visit->student?->currentEnrollment?->division?->name,
                    ],
                ],
            ]);
        }

        return redirect()->route('clinic.visits.edit', $visit->id);
    }

    /**
     * Show form to edit an existing clinic visit.
     */
    public function edit(ClinicVisit $visit)
    {
        $this->ensureVisitBranchAccess($visit);

        $visit->load([
            'student.user:id,name,username,branch_id',
            'student.currentEnrollment.division.grade',
            'student.medicalRecord',
            'nurse:id,name',
        ]);

        $enrollment = $visit->student?->currentEnrollment;

        return Inertia::render('Clinic/Visits/Edit', [
            'visit' => [
                'id' => $visit->id,
                'student_id' => $visit->student_id,
                'visited_at' => $visit->visited_at?->format('Y-m-d\TH:i'),
                'symptoms' => $visit->symptoms ?? '',
                'action_taken' => $visit->action_taken ?? '',
                'status' => $visit->status,
                'nurse_name' => $visit->nurse?->name,
                'student' => [
                    'id' => $visit->student?->id,
                    'name' => $visit->student?->user?->name ?? 'غير معروف',
                    'national_id' => $visit->student?->user?->username ?? '---',
                    'grade' => $enrollment?->division?->grade?->name,
                    'division' => $enrollment?->division?->name,
                    'medical_record' => $visit->student?->medicalRecord ? clone $visit->student->medicalRecord : null,
                ],
            ],
        ]);
    }

    /**
     * Store a new clinic visit.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'symptoms' => 'required|string',
            'action_taken' => 'required|string',
            'status' => 'required|in:returned_to_class,sent_home,emergency',
        ]);

        $student = Student::with(['parents', 'user'])->findOrFail($validated['student_id']);
        $this->ensureStudentBranchAccess($student);

        $visit = ClinicVisit::create([
            'branch_id' => $student->user?->branch_id ?? auth()->user()?->branch_id,
            'student_id' => $validated['student_id'],
            'user_id' => auth()->id(),
            'visited_at' => now(),
            'symptoms' => $validated['symptoms'],
            'action_taken' => $validated['action_taken'],
            'status' => $validated['status'],
        ]);

        $this->autoNotify->notifyClinicVisit($visit);

        return redirect()->route('clinic.index')->with('success', 'تم تسجيل الزيارة وإشعار ولي الأمر بنجاح.');
    }

    /**
     * Update an existing clinic visit.
     */
    public function update(Request $request, ClinicVisit $visit)
    {
        $this->ensureVisitBranchAccess($visit);

        $validated = $request->validate([
            'visited_at' => 'nullable|date',
            'symptoms' => 'required|string',
            'action_taken' => 'required|string',
            'status' => 'required|in:returned_to_class,sent_home,emergency',
            'notify_parent' => 'nullable|boolean',
        ]);

        $previousStatus = $visit->status;

        $visit->update([
            'visited_at' => !empty($validated['visited_at']) ? $validated['visited_at'] : $visit->visited_at,
            'symptoms' => $validated['symptoms'],
            'action_taken' => $validated['action_taken'],
            'status' => $validated['status'],
        ]);

        $escalated = in_array($validated['status'], ['emergency', 'sent_home'], true)
            && $validated['status'] !== $previousStatus;

        if ($request->boolean('notify_parent') || $escalated) {
            $this->autoNotify->notifyClinicVisit($visit);
        }

        return redirect()->route('clinic.index')->with('success', 'تم تحديث بيانات زيارة العيادة بنجاح.');
    }

    /**
     * Delete a clinic visit record.
     */
    public function destroy(ClinicVisit $visit)
    {
        $this->ensureVisitBranchAccess($visit);

        $visit->delete();

        return redirect()->back()->with('success', 'تم حذف سجل الزيارة بنجاح.');
    }
}
