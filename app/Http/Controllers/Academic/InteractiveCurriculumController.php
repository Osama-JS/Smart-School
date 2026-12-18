<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\LibraryItem;
use App\Services\InteractiveCurriculumService;
use Illuminate\Http\Request;

class InteractiveCurriculumController extends Controller
{
    public function catalog(InteractiveCurriculumService $service)
    {
        $result = $service->fetchCatalog();

        $importedSlugs = LibraryItem::where('external_provider', 'smart_online_school')
            ->whereNotNull('external_lesson_slug')
            ->pluck('external_lesson_slug')
            ->unique()
            ->values()
            ->all();

        return response()->json([
            'status' => $result['ok'] ? 'success' : 'error',
            'configured' => $service->isConfigured(),
            'message' => $result['message'] ?? null,
            'partner' => $result['partner'] ?? null,
            'curricula' => $result['curricula'] ?? [],
            'imported_slugs' => $importedSlugs,
        ], $result['ok'] ? 200 : ($result['status'] ?: 422));
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'subject_id' => 'required|exists:subjects,id',
            'target_audience' => 'required|array|min:1',
            'target_audience.*' => 'in:students,teachers,parents',
            'curricula' => 'required|array|min:1',
            'curricula.*.slug' => 'required|string|max:191',
            'curricula.*.title' => 'required|string|max:255',
        ]);

        $audience = count($validated['target_audience']) >= 2
            ? 'all'
            : $validated['target_audience'][0];
        $count = 0;

        foreach ($validated['curricula'] as $curriculum) {
            $item = LibraryItem::updateOrCreate(
                [
                    'external_provider' => 'smart_online_school',
                    'external_lesson_slug' => $curriculum['slug'],
                    'grade_id' => $validated['grade_id'],
                    'subject_id' => $validated['subject_id'],
                ],
                [
                    'uploader_id' => auth()->id(),
                    'title' => $curriculum['title'],
                    'item_type' => 'interactive',
                    'category' => 'explanation',
                    'target_audience' => $audience,
                ]
            );

            $item->update([
                'external_url' => route('academic.library.digital.interactive.launch', ['libraryItem' => $item->id]),
            ]);

            $count++;
        }

        return response()->json([
            'status' => 'success',
            'message' => $count === 1
                ? 'تم استيراد منهج المادة الكامل إلى المكتبة بنجاح.'
                : "تم استيراد {$count} مناهج تفاعلية كاملة إلى المكتبة بنجاح.",
            'imported_count' => $count,
        ]);
    }

    public function launch(Request $request, LibraryItem $libraryItem, InteractiveCurriculumService $service)
    {
        if ($libraryItem->external_provider !== 'smart_online_school' || empty($libraryItem->external_lesson_slug)) {
            abort(404, 'هذا المورد ليس منهجاً تفاعلياً مرتبطاً.');
        }

        $libraryItem->increment('views_count');

        $user = auth()->user();
        $result = $service->requestLaunchUrl($libraryItem->external_lesson_slug, [
            'external_user_id' => $user ? (string) $user->id : null,
            'external_user_name' => $user?->name,
            'external_role' => $user?->role?->name ?? 'student',
            'embed' => $request->boolean('embed', true),
        ]);

        if (!$result['ok'] || empty($result['launch_url'])) {
            abort(502, $result['message'] ?? 'تعذر فتح المنهج التفاعلي.');
        }

        return redirect()->away($result['launch_url']);
    }

    public function launchSigned(Request $request, LibraryItem $libraryItem, InteractiveCurriculumService $service)
    {
        if ($libraryItem->external_provider !== 'smart_online_school' || empty($libraryItem->external_lesson_slug)) {
            abort(404, 'هذا المورد ليس منهجاً تفاعلياً مرتبطاً.');
        }

        $libraryItem->increment('views_count');

        $uid = $request->query('uid');
        $user = $uid ? \App\Models\User::with('role')->find($uid) : null;

        $result = $service->requestLaunchUrl($libraryItem->external_lesson_slug, [
            'external_user_id' => $user ? (string) $user->id : ($uid ? (string) $uid : null),
            'external_user_name' => $user?->name,
            'external_role' => $user?->role?->name ?? 'student',
            'embed' => true,
        ]);

        if (!$result['ok'] || empty($result['launch_url'])) {
            abort(502, $result['message'] ?? 'تعذر فتح المنهج التفاعلي.');
        }

        return redirect()->away($result['launch_url']);
    }
}
