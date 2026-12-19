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
        // Support both JSON and multipart/form-data (for optional cover thumbnail upload)
        $rawCurricula = $request->input('curricula');
        if (is_string($rawCurricula)) {
            $decoded = json_decode($rawCurricula, true);
            if (is_array($decoded)) {
                $request->merge(['curricula' => $decoded]);
            }
        }
        $rawAudience = $request->input('target_audience');
        if (is_string($rawAudience)) {
            $decodedAud = json_decode($rawAudience, true);
            if (is_array($decodedAud)) {
                $request->merge(['target_audience' => $decodedAud]);
            } elseif ($rawAudience === 'all') {
                $request->merge(['target_audience' => ['students', 'teachers', 'parents']]);
            } else {
                $request->merge(['target_audience' => array_filter(array_map('trim', explode(',', $rawAudience)))]);
            }
        }

        $validated = $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'subject_id' => 'required|exists:subjects,id',
            'item_type' => 'nullable|string|in:pdf,video,presentation,interactive,audio',
            'category' => 'nullable|string|max:100',
            'target_audience' => 'required|array|min:1',
            'target_audience.*' => 'in:all,students,teachers,parents',
            'thumbnail' => 'nullable|image|max:10240',
            'curricula' => 'required|array|min:1',
            'curricula.*.slug' => 'required|string|max:191',
            'curricula.*.title' => 'required|string|max:255',
        ]);

        $audienceList = $validated['target_audience'];
        $audience = (in_array('all', $audienceList, true) || count($audienceList) >= 2)
            ? 'all'
            : $audienceList[0];

        $thumbnailPath = null;
        if ($request->hasFile('thumbnail')) {
            $thumbnailPath = $request->file('thumbnail')->store('library_thumbnails', 'public');
        }

        $itemType = $validated['item_type'] ?? 'interactive';
        $category = array_key_exists('category', $validated) && $validated['category'] !== ''
            ? $validated['category']
            : 'explanation';

        $count = 0;

        foreach ($validated['curricula'] as $curriculum) {
            $updateData = [
                'uploader_id' => auth()->id(),
                'title' => $curriculum['title'],
                'item_type' => $itemType,
                'category' => $category,
                'target_audience' => $audience,
            ];
            if ($thumbnailPath !== null) {
                $updateData['thumbnail_path'] = $thumbnailPath;
            }

            $item = LibraryItem::updateOrCreate(
                [
                    'external_provider' => 'smart_online_school',
                    'external_lesson_slug' => $curriculum['slug'],
                    'grade_id' => $validated['grade_id'],
                    'subject_id' => $validated['subject_id'],
                ],
                $updateData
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
