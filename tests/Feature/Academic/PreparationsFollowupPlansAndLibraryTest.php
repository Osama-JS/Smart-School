<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Branch;
use App\Models\Grade;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\StudyPlanTemplate;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PreparationsFollowupPlansAndLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(Branch $branch, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name' => 'مدير النظام'], ['is_system_role' => true, 'access_type' => 'both']);
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName], ['module' => 'academic']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'name' => 'Admin',
            'username' => 'lib_' . uniqid(),
            'email' => 'lib_' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    public function test_preparations_followup_books_and_study_plan_templates(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, [
            'إدارة دفاتر التحضير', 'عرض دفاتر التحضير',
            'إدارة دفاتر المتابعة', 'عرض دفاتر المتابعة',
            'إدارة خطط الدراسة', 'عرض الخطط الدراسية',
        ]);

        $year = AcademicYear::create([
            'branch_id' => $branch->id, 'name' => '2026-2027',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(8)->toDateString(), 'is_active' => true,
        ]);

        $this->actingAs($admin);

        $this->get(route('academic.lesson-preparations'))->assertOk();
        $this->get(route('academic.followup-books.index'))->assertOk();
        $this->get(route('academic.study-plans.analytics'))->assertOk();
        $this->get(route('academic.study-plan-templates.index'))->assertOk();

        $this->post(route('academic.study-plan-templates.store'), [
            'name' => 'قالب خطة شهر محرم',
            'month' => 'محرم',
            'academic_year_id' => $year->id,
            'columns' => [
                ['id' => 'col_lesson', 'label' => 'عنوان الدرس', 'type' => 'text'],
            ],
            'weeks' => [
                ['name' => 'الأسبوع الأول'],
            ],
        ])->assertRedirect();

        $this->assertTrue(StudyPlanTemplate::where('name', 'قالب خطة شهر محرم')->exists());
    }

    public function test_library_books_borrow_return_and_digital_item(): void
    {
        $branch = Branch::create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $admin = $this->makeAdmin($branch, ['إدارة المكتبة', 'عرض المكتبة الرقمية', 'إضافة للمكتبة الرقمية']);

        $stuRole = Role::firstOrCreate(['name' => 'طالب'], ['is_system_role' => false, 'access_type' => 'both']);
        $studentUser = User::create([
            'branch_id' => $branch->id, 'role_id' => $stuRole->id,
            'name' => 'طالب مستعير', 'username' => 'bor_' . uniqid(),
            'email' => 'bor_' . uniqid() . '@example.com', 'password' => Hash::make('password'), 'is_active' => true,
        ]);

        $section = Section::create(['branch_id' => $branch->id, 'name' => 'ابتدائي']);
        $grade = Grade::create(['section_id' => $section->id, 'name' => 'الأول']);
        $subject = Subject::create(['branch_id' => $branch->id, 'name' => 'لغتي']);

        $this->actingAs($admin);

        // 1. Add physical book
        $this->post(route('academic.library.books.store'), [
            'title' => 'أساسيات الرياضيات',
            'author' => 'د. أحمد',
            'isbn' => 'ISBN-' . uniqid(),
            'shelf_location' => 'A-1',
            'total_copies' => 3,
        ])->assertRedirect();

        $book = Book::where('title', 'أساسيات الرياضيات')->firstOrFail();
        $this->assertEquals(3, $book->available_copies);

        // 2. Borrow book -> available_copies decrements
        $this->post(route('academic.library.borrowings.store'), [
            'book_id' => $book->id,
            'student_id' => $studentUser->id,
            'borrowed_at' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $borrowing = Borrowing::where('book_id', $book->id)->where('student_id', $studentUser->id)->firstOrFail();
        $this->assertEquals(2, $book->fresh()->available_copies);

        // 3. Return book -> available_copies increments back
        $this->post(route('academic.library.borrowings.return', $borrowing->id))->assertRedirect();
        $this->assertEquals('returned', $borrowing->fresh()->status);
        $this->assertEquals(3, $book->fresh()->available_copies);

        // 4. Add digital library item via external URL
        $this->post(route('academic.library.digital.store'), [
            'title' => 'ملخص لغتي التفاعلي',
            'grade_id' => $grade->id,
            'subject_id' => $subject->id,
            'external_url' => 'https://example.com/resource',
            'item_type' => 'link',
            'target_audience' => ['students'],
        ])->assertRedirect();
    }
}
