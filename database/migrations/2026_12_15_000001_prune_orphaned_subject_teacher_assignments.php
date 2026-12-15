<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove subject teacher assignments whose owning staff (or parent
     * subject_teachers record) no longer exists. These orphaned rows were left
     * behind when staff records were deleted and incorrectly triggered
     * "already assigned" conflicts.
     */
    public function up(): void
    {
        DB::table('subject_teacher_subjects')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('subject_teachers')
                    ->whereColumn('subject_teachers.id', 'subject_teacher_subjects.subject_teacher_id')
                    ->whereExists(function ($staffQuery) {
                        $staffQuery->selectRaw('1')
                            ->from('staff')
                            ->whereColumn('staff.id', 'subject_teachers.staff_id');
                    });
            })
            ->delete();

        DB::table('subject_teacher_subjects')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('staff')
                    ->whereColumn('staff.id', 'subject_teacher_subjects.staff_id');
            })
            ->delete();

        DB::table('subject_teachers')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('staff')
                    ->whereColumn('staff.id', 'subject_teachers.staff_id');
            })
            ->delete();
    }

    public function down(): void
    {
        // Irreversible data cleanup.
    }
};
