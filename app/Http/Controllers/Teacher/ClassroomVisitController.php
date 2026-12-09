<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\ClassroomVisit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;

class ClassroomVisitController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new \Illuminate\Routing\Controllers\Middleware('permission:عرض زياراتي الصفية', only: ['index', 'sign']),
        ];
    }

    public function index(Request $request)
    {
        // عرض زيارات المعلم سواء كان معلماً مستضافاً أو معلماً زائراً في زيارة تبادلية
        $userId = Auth::id();
        $visits = ClassroomVisit::with(['teacher', 'visitingTeacher', 'supervisor', 'grade', 'division'])
            ->where(function ($q) use ($userId) {
                $q->where('teacher_id', $userId)
                  ->orWhere('visiting_teacher_id', $userId);
            })
            ->latest('visit_date')
            ->paginate(15);

        return Inertia::render('Teacher/ClassroomVisits/Index', [
            'visits' => $visits
        ]);
    }

    public function sign(Request $request, ClassroomVisit $classroomVisit)
    {
        $userId = Auth::id();
        $isHost = (int) $classroomVisit->teacher_id === (int) $userId;
        $isVisitor = $classroomVisit->visit_type === 'تبادلية' && (int) $classroomVisit->visiting_teacher_id === (int) $userId;

        if (!$isHost && !$isVisitor) {
            abort(403);
        }

        if ($classroomVisit->is_approved) {
            return back()->with('error', 'الزيارة معتمدة مسبقاً.');
        }

        $request->validate([
            'teacher_signature' => 'required|string', // Base64
        ]);

        if ($request->filled('teacher_signature') && str_starts_with($request->teacher_signature, 'data:image')) {
            $field = $isVisitor ? 'visiting_teacher_signature' : 'teacher_signature';
            $prefix = $isVisitor ? 'visits_visiting_teacher_' : 'visits_teacher_';

            if ($classroomVisit->{$field}) {
                Storage::disk('public')->delete($classroomVisit->{$field});
            }
            $imageParts = explode(";base64,", $request->teacher_signature);
            if (count($imageParts) == 2) {
                $imageTypeAux = explode("image/", $imageParts[0]);
                $imageType = $imageTypeAux[1] ?? 'png';
                $imageBase64 = base64_decode($imageParts[1]);
                $fileName = 'signatures/' . $prefix . time() . '_' . uniqid() . '.' . $imageType;
                Storage::disk('public')->put($fileName, $imageBase64);
                $classroomVisit->{$field} = $fileName;
                $classroomVisit->save();
            }
        }

        return back()->with('success', 'تم التوقيع على الزيارة الصفية بنجاح.');
    }
}
