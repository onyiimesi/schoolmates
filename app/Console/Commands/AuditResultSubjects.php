<?php

namespace App\Console\Commands;

use App\Models\ClassModel;
use App\Models\Result;
use App\Models\StudentScore;
use App\Models\Subject;
use App\Models\SubjectClass;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;

class AuditResultSubjects extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'results:audit-subjects
        {--sch_id= : School ID}
        {--campus= : Campus name}
        {--class= : Class name}
        {--session= : Session}
        {--term= : Optional term to narrow recorded result subjects}
        {--reference-session= : Optional session to copy missing class subject assignments from}
        {--fix : Restore missing subject_classes rows}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit and restore missing class subject assignments for recorded results';

    public function handle(): int
    {
        $schId = (string) $this->option('sch_id');
        $campus = (string) $this->option('campus');
        $className = (string) $this->option('class');
        $session = (string) $this->option('session');
        $term = $this->option('term');
        $referenceSession = $this->option('reference-session');

        if ($schId === '' || $campus === '' || $className === '' || $session === '') {
            $this->error('The --sch_id, --campus, --class and --session options are required.');

            return self::FAILURE;
        }

        $classModels = ClassModel::where('sch_id', $schId)
            ->where('campus', $campus)
            ->whereClass('class_name', $className)
            ->get();

        $classModel = $classModels->first();
        $rawClassName = $classModel
            ? (string) DB::table('class_models')->where('id', $classModel->id)->value('class_name')
            : normalizeClassName($className);
        $className = $rawClassName !== '' ? $rawClassName : normalizeClassName($className);

        if ($classModels->count() > 1) {
            $this->warn('Multiple class records match this class name: '.$classModels->pluck('id')->implode(', '));
        }

        $targetSubjects = SubjectClass::where('sch_id', $schId)
            ->where('campus', $campus)
            ->where('session', $session)
            ->whereClass('class_name', $className)
            ->pluck('subject')
            ->map(fn ($subject) => trim((string) $subject))
            ->filter()
            ->unique(fn ($subject) => strtoupper($subject))
            ->values();

        $resultQuery = fn () => Result::query()
            ->where('sch_id', $schId)
            ->where('campus', $campus)
            ->whereClass('class_name', $className)
            ->where('session', $session)
            ->when($term, fn ($query) => $query->where('term', $term));

        $resultRows = $resultQuery()->count();
        $studentCount = $resultQuery()->distinct()->count('student_id');

        $recordedSubjects = StudentScore::query()
            ->whereHas('result', function ($query) use ($schId, $campus, $className, $session, $term) {
                $query->where('sch_id', $schId)
                    ->where('campus', $campus)
                    ->whereClass('class_name', $className)
                    ->where('session', $session)
                    ->when($term, fn ($query) => $query->where('term', $term));
            })
            ->distinct()
            ->pluck('subject')
            ->map(fn ($subject) => trim((string) $subject))
            ->filter()
            ->unique(fn ($subject) => strtoupper($subject))
            ->values();

        $targetKeys = $targetSubjects->map(fn ($subject) => strtoupper($subject))->all();

        $missingFromClass = $recordedSubjects
            ->reject(fn ($subject) => in_array(strtoupper($subject), $targetKeys, true))
            ->values();

        $masterSubjects = Subject::where('sch_id', $schId)
            ->where('campus', $campus)
            ->pluck('subject')
            ->map(fn ($subject) => trim((string) $subject))
            ->filter()
            ->unique(fn ($subject) => strtoupper($subject))
            ->values();
        $masterKeys = $masterSubjects->map(fn ($subject) => strtoupper($subject))->all();

        $missingFromMaster = $recordedSubjects
            ->reject(fn ($subject) => in_array(strtoupper($subject), $masterKeys, true))
            ->values();

        $referenceMissing = collect();

        if ($referenceSession) {
            $referenceSubjects = SubjectClass::where('sch_id', $schId)
                ->where('campus', $campus)
                ->where('session', $referenceSession)
                ->whereClass('class_name', $className)
                ->pluck('subject')
                ->map(fn ($subject) => trim((string) $subject))
                ->filter()
                ->unique(fn ($subject) => strtoupper($subject))
                ->values();

            $referenceMissing = $referenceSubjects
                ->reject(fn ($subject) => in_array(strtoupper($subject), $targetKeys, true))
                ->values();
        }

        $this->info("Class: {$className}");
        $this->line("Session: {$session}".($term ? " / Term: {$term}" : ''));
        $this->line('Class model: '.($classModel ? "#{$classModel->id}" : 'NOT FOUND'));
        $this->line('Result rows: '.$resultRows);
        $this->line('Students with results: '.$studentCount);
        $this->line('Subject classes for session: '.$targetSubjects->count());
        $this->line('Recorded result subjects: '.$recordedSubjects->count());
        $this->line('Missing from subject_classes: '.($missingFromClass->isEmpty() ? 'none' : $missingFromClass->implode(', ')));
        $this->line('Missing from master subjects: '.($missingFromMaster->isEmpty() ? 'none' : $missingFromMaster->implode(', ')));

        if ($referenceSession) {
            $this->line("Missing from reference session {$referenceSession}: ".($referenceMissing->isEmpty() ? 'none' : $referenceMissing->implode(', ')));
        }

        $this->auditHistory($schId, $campus);

        if ($this->option('fix')) {
            if (! $classModel) {
                $this->error('Cannot restore subject_classes without a matching class model.');

                return self::FAILURE;
            }

            $toRestore = $missingFromClass
                ->merge($referenceMissing)
                ->unique(fn ($subject) => strtoupper($subject))
                ->values();

            $inserted = 0;

            foreach ($toRestore as $subjectName) {
                $exists = SubjectClass::where('sch_id', $schId)
                    ->where('campus', $campus)
                    ->where('session', $session)
                    ->whereClass('class_name', $className)
                    ->whereRaw('UPPER(TRIM(subject)) = ?', [strtoupper($subjectName)])
                    ->exists();

                if ($exists) {
                    continue;
                }

                SubjectClass::create([
                    'sch_id' => $schId,
                    'campus' => $campus,
                    'session' => $session,
                    'class_id' => $classModel->id,
                    'class_name' => $className,
                    'subject' => $subjectName,
                ]);
                $inserted++;
            }

            $this->info("Restored {$inserted} subject_classes row(s).");
        }

        return self::SUCCESS;
    }

    private function auditHistory(string $schId, string $campus): void
    {
        $deletedClasses = Audit::query()
            ->where('event', 'deleted')
            ->where('auditable_type', ClassModel::class)
            ->orderByDesc('created_at')
            ->limit(2000)
            ->get()
            ->filter(fn (Audit $audit) => ($audit->old_values['sch_id'] ?? null) === $schId
                && ($audit->old_values['campus'] ?? null) === $campus)
            ->take(10);

        if ($deletedClasses->isNotEmpty()) {
            $this->newLine();
            $this->warn('Deleted class records for this campus (deleting a class clears that class id\'s subject_classes rows):');

            foreach ($deletedClasses as $audit) {
                $this->line(sprintf(
                    '- %s (class #%s) deleted at %s',
                    $audit->old_values['class_name'] ?? 'unknown',
                    $audit->auditable_id,
                    $audit->created_at?->toDateTimeString(),
                ));
            }
        }

        $deletedSubjects = Audit::query()
            ->where('event', 'deleted')
            ->where('auditable_type', Subject::class)
            ->orderByDesc('created_at')
            ->limit(2000)
            ->get()
            ->filter(fn (Audit $audit) => ($audit->old_values['sch_id'] ?? null) === $schId
                && ($audit->old_values['campus'] ?? null) === $campus)
            ->take(10);

        if ($deletedSubjects->isNotEmpty()) {
            $this->newLine();
            $this->warn('Deleted master subjects for this campus:');

            foreach ($deletedSubjects as $audit) {
                $this->line(sprintf(
                    '- %s (subject #%s) deleted at %s',
                    $audit->old_values['subject'] ?? 'unknown',
                    $audit->auditable_id,
                    $audit->created_at?->toDateTimeString(),
                ));
            }
        }

        $this->newLine();
        $this->comment('Note: SubjectClass and StudentScore bulk deletes are not individually audited.');
    }
}
