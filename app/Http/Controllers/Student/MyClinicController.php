<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ClinicVisit;
use App\Models\Student;
use App\Models\StudentMedicalRecord;
use App\Traits\ResolvesStudent;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MyClinicController extends Controller
{
    use ResolvesStudent;

    public function index(Request $request)
    {
        [$student, $children] = $this->resolveStudent($request);
        $user = auth()->user();
        $isParent = in_array($user?->role?->name, ['ولي أمر', 'ولي امر'], true);

        if (!$student) {
            return Inertia::render('Student/Clinic/Index', [
                'student' => null,
                'children' => $children,
                'activeChildId' => null,
                'isParent' => $isParent,
                'medicalRecord' => null,
                'visits' => [],
            ]);
        }

        $student->load([
            'user:id,name',
            'currentEnrollment.division.grade',
            'medicalRecord',
        ]);

        $record = $student->medicalRecord;
        $medicalRecord = $record ? [
            'height' => $record->height,
            'weight' => $record->weight,
            'bmi' => $record->bmi,
            'blood_type' => $record->blood_type,
            'allergies' => $record->allergies,
            'chronic_diseases' => $record->chronic_diseases,
            'regular_medications' => $record->regular_medications,
            'past_surgeries' => $record->past_surgeries,
            'consent_given' => (bool) $record->consent_given,
            'updated_at' => $record->updated_at?->format('Y-m-d H:i'),
        ] : null;

        $visits = ClinicVisit::withoutGlobalScope('branch_isolation')
            ->with('nurse:id,name')
            ->where('student_id', $student->id)
            ->latest('visited_at')
            ->limit(50)
            ->get()
            ->map(fn (ClinicVisit $visit) => [
                'id' => $visit->id,
                'visited_at' => $visit->visited_at?->toIso8601String(),
                'symptoms' => $visit->symptoms,
                'action_taken' => $visit->action_taken,
                'status' => $visit->status,
                'nurse_name' => $visit->nurse?->name,
            ]);

        return Inertia::render('Student/Clinic/Index', [
            'student' => [
                'id' => $student->id,
                'name' => $student->user?->name ?? 'غير معروف',
                'grade' => $student->currentEnrollment?->division?->grade?->name,
                'division' => $student->currentEnrollment?->division?->name,
            ],
            'children' => $children,
            'activeChildId' => $student->id,
            'isParent' => $isParent,
            'medicalRecord' => $medicalRecord,
            'visits' => $visits,
        ]);
    }

    public function updateMedicalRecord(Request $request)
    {
        $user = auth()->user();
        if (!$user || !in_array($user->role?->name, ['ولي أمر', 'ولي امر'], true)) {
            abort(403, 'غير مصرح لك بتعديل الملف الطبي.');
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'height' => ['nullable', 'numeric', 'min:30', 'max:250'],
            'weight' => ['nullable', 'numeric', 'min:10', 'max:200'],
            'blood_type' => ['nullable', 'string', 'max:10'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'chronic_diseases' => ['nullable', 'string', 'max:2000'],
            'regular_medications' => ['nullable', 'string', 'max:2000'],
            'past_surgeries' => ['nullable', 'string', 'max:2000'],
            'consent_given' => ['boolean'],
        ]);

        /** @var Student|null $child */
        $child = $user->children()->where('students.id', (int) $validated['student_id'])->first();
        if (!$child) {
            abort(403, 'غير مصرح لك بتعديل الملف الطبي لهذا الطالب.');
        }

        $payload = collect($validated)->except('student_id')->all();

        StudentMedicalRecord::updateOrCreate(
            ['student_id' => $child->id],
            $payload
        );

        return back()->with('success', 'تم تحديث الملف الطبي بنجاح.');
    }
}
