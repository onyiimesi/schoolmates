<?php

namespace App\Console\Commands;

use App\Models\Result;
use App\Models\StudentScore;
use App\Models\SubjectClass;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportResultScores extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'results:import-scores
        {file? : Path to CSV/XLSX file to import}
        {--sch_id= : School ID}
        {--campus= : Campus name}
        {--class= : Class name (required for --template; optional filter for import)}
        {--session= : Session (required for --template; optional filter for import)}
        {--subjects= : Comma-separated subject names to include/allow}
        {--template : Generate an import template CSV instead of importing}
        {--output= : Template output path (default storage/app/result_scores_import_template.csv)}
        {--commit : Apply the import. Without this, it is a dry run.}
        {--overwrite : Allow updating existing subject scores that differ from the file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a result score import template or safely import scores from CSV/XLSX';

    /**
     * @var list<string>
     */
    private const array HEADERS = [
        'result_id',
        'admission_number',
        'student_fullname',
        'class_name',
        'session',
        'term',
        'period',
        'result_type',
        'subject',
        'score',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    private array $classSubjectCache = [];

    /**
     * @var array<int, Result>
     */
    private array $resultCache = [];

    /**
     * @var array<string, Result|null>
     */
    private array $resultKeyCache = [];

    public function handle(): int
    {
        $schId = trim((string) $this->option('sch_id'));
        $campus = trim((string) $this->option('campus'));

        if ($schId === '' || $campus === '') {
            $this->error('The --sch_id and --campus options are required.');

            return self::FAILURE;
        }

        if ($this->option('template')) {
            return $this->generateTemplate($schId, $campus);
        }

        $file = trim((string) $this->argument('file'));

        if ($file === '' || ! is_file($file)) {
            $this->error('Provide a readable CSV/XLSX file to import.');

            return self::FAILURE;
        }

        return $this->importFile($schId, $campus, $file);
    }

    private function generateTemplate(string $schId, string $campus): int
    {
        $className = trim((string) $this->option('class'));
        $session = trim((string) $this->option('session'));

        if ($className === '' || $session === '') {
            $this->error('The --class and --session options are required with --template.');

            return self::FAILURE;
        }

        $classSubjects = $this->getSubjectMapForClass($schId, $campus, $className, $session);

        if ($classSubjects === []) {
            $this->error("No subject_classes rows found for {$className} ({$session}).");

            return self::FAILURE;
        }

        $requestedSubjects = $this->parseSubjectsOption();
        $targetSubjects = [];

        if ($requestedSubjects !== []) {
            foreach ($requestedSubjects as $subject) {
                $key = $this->subjectKey($subject);

                if ($key === '') {
                    continue;
                }

                $targetSubjects[$key] = $classSubjects[$key] ?? $subject;
            }
        } else {
            $targetSubjects = $classSubjects;
        }

        if ($targetSubjects === []) {
            $this->error('No target subjects found for the template.');

            return self::FAILURE;
        }

        $results = Result::query()
            ->with('studentScores')
            ->where('sch_id', $schId)
            ->where('campus', $campus)
            ->whereClass('class_name', $className)
            ->where('session', $session)
            ->orderBy('student_fullname')
            ->orderBy('term')
            ->orderBy('period')
            ->orderBy('result_type')
            ->orderBy('id')
            ->get();

        $outputPath = $this->resolveOutputPath(
            (string) ($this->option('output') ?: storage_path('app/result_scores_import_template.csv'))
        );

        $directory = dirname($outputPath);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            $this->error("Unable to create directory: {$directory}");

            return self::FAILURE;
        }

        $handle = fopen($outputPath, 'w');

        if ($handle === false) {
            $this->error("Unable to write template: {$outputPath}");

            return self::FAILURE;
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::HEADERS, ',', '"', '');

        $rowCount = 0;

        foreach ($results as $result) {
            $existingKeys = [];

            foreach ($result->studentScores as $score) {
                $existingKeys[$this->subjectKey((string) $score->subject)] = true;
            }

            foreach ($targetSubjects as $key => $subjectName) {
                if (isset($existingKeys[$key])) {
                    continue;
                }

                fputcsv($handle, [
                    $result->id,
                    $result->admission_number,
                    $result->student_fullname,
                    $result->class_name,
                    $result->session,
                    $result->term,
                    $result->period,
                    $result->result_type,
                    $subjectName,
                    '',
                ], ',', '"', '');
                $rowCount++;
            }
        }

        fclose($handle);

        $this->info("Template written to: {$outputPath}");
        $this->line('Results inspected: '.$results->count());
        $this->line('Missing subject rows: '.$rowCount);
        $this->line('Fill the score column and run: php artisan results:import-scores "'.$outputPath.'" --sch_id="'.$schId.'" --campus="'.$campus.'" --commit');

        return self::SUCCESS;
    }

    private function importFile(string $schId, string $campus, string $filePath): int
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $th) {
            $this->error('Unable to read file: '.$th->getMessage());

            return self::FAILURE;
        }

        if ($rows === [] || ! isset($rows[0])) {
            $this->error('The import file is empty.');

            return self::FAILURE;
        }

        $headerRow = array_shift($rows);
        $headers = [];

        foreach ($headerRow as $index => $value) {
            $header = $this->normalizeHeader((string) ($value ?? ''));

            if ($header !== '') {
                $headers[$header] = $index;
            }
        }

        $requiredHeaders = ['admission_number', 'class_name', 'session', 'term', 'result_type', 'subject', 'score'];
        $missingHeaders = array_values(array_diff($requiredHeaders, array_keys($headers)));

        if ($missingHeaders !== []) {
            $this->error('Missing required header column(s): '.implode(', ', $missingHeaders));

            return self::FAILURE;
        }

        $allowedSubjects = [];

        foreach ($this->parseSubjectsOption() as $subject) {
            $allowedSubjects[$this->subjectKey($subject)] = true;
        }

        $classFilter = trim((string) $this->option('class'));
        $sessionFilter = trim((string) $this->option('session'));
        $overwrite = (bool) $this->option('overwrite');

        $inserts = [];
        $updates = [];
        $unchanged = 0;
        $blankSkipped = 0;
        $seen = [];
        $errors = [];
        $processed = 0;

        foreach ($rows as $offset => $row) {
            $rowNumber = $offset + 2;
            $values = [];

            foreach ($headers as $header => $column) {
                $value = $row[$column] ?? null;
                $values[$header] = is_string($value) ? trim($value) : trim((string) ($value ?? ''));
            }

            if (implode('', $values) === '') {
                continue;
            }

            $processed++;
            $resultId = $values['result_id'] ?? '';
            $admissionNumber = $values['admission_number'] ?? '';
            $rowClassName = $values['class_name'] ?? '';
            $rowSession = $values['session'] ?? '';
            $rowTerm = $values['term'] ?? '';
            $rowPeriod = $values['period'] ?? '';
            $rowResultType = $values['result_type'] ?? '';
            $subjectName = $values['subject'] ?? '';
            $scoreValue = $values['score'] ?? '';

            if ($resultId === '' && $admissionNumber === '') {
                $errors[] = "Row {$rowNumber}: result_id or admission_number is required.";

                continue;
            }

            if ($rowClassName === '' || $rowSession === '' || $rowTerm === '' || $rowResultType === '') {
                $errors[] = "Row {$rowNumber}: class_name, session, term and result_type are required.";

                continue;
            }

            if ($subjectName === '') {
                $errors[] = "Row {$rowNumber}: subject is required.";

                continue;
            }

            if ($scoreValue === '') {
                $blankSkipped++;

                continue;
            }

            if (! is_numeric($scoreValue)) {
                $errors[] = "Row {$rowNumber}: score must be numeric.";

                continue;
            }

            if ((float) $scoreValue < 0) {
                $errors[] = "Row {$rowNumber}: score cannot be negative.";

                continue;
            }

            $subjectKey = $this->subjectKey($subjectName);

            if ($allowedSubjects !== [] && ! isset($allowedSubjects[$subjectKey])) {
                $errors[] = "Row {$rowNumber}: subject '{$subjectName}' is not in --subjects.";

                continue;
            }

            if ($classFilter !== '' && classNameLookupKey($rowClassName) !== classNameLookupKey($classFilter)) {
                $errors[] = "Row {$rowNumber}: class '{$rowClassName}' does not match --class '{$classFilter}'.";

                continue;
            }

            if ($sessionFilter !== '' && ! sameAcademicSession($rowSession, $sessionFilter)) {
                $errors[] = "Row {$rowNumber}: session '{$rowSession}' does not match --session '{$sessionFilter}'.";

                continue;
            }

            $result = $resultId !== ''
                ? $this->findResultById($schId, $campus, $resultId)
                : $this->findResultByKey(
                    $schId,
                    $campus,
                    $admissionNumber,
                    $rowClassName,
                    $rowSession,
                    $rowTerm,
                    $rowPeriod,
                    $rowResultType,
                );

            if (! $result instanceof Result) {
                $errors[] = "Row {$rowNumber}: result not found for {$admissionNumber} / {$rowClassName} / {$rowSession} / {$rowTerm} / {$rowResultType}.";

                continue;
            }

            if (classNameLookupKey($result->class_name) !== classNameLookupKey($rowClassName)) {
                $errors[] = "Row {$rowNumber}: class_name does not match result #{$result->id}.";

                continue;
            }

            if (! sameAcademicSession($result->session, $rowSession)) {
                $errors[] = "Row {$rowNumber}: session does not match result #{$result->id}.";

                continue;
            }

            if (
                strcasecmp(trim((string) $result->term), $rowTerm) !== 0
                || strcasecmp(trim((string) $result->result_type), $rowResultType) !== 0
                || ($rowPeriod !== '' && strcasecmp(trim((string) $result->period), $rowPeriod) !== 0)
            ) {
                $errors[] = "Row {$rowNumber}: term/period/result_type does not match result #{$result->id}.";

                continue;
            }

            if ($classFilter !== '' && classNameLookupKey($result->class_name) !== classNameLookupKey($classFilter)) {
                $errors[] = "Row {$rowNumber}: result #{$result->id} is outside --class filter.";

                continue;
            }

            if ($sessionFilter !== '' && ! sameAcademicSession($result->session, $sessionFilter)) {
                $errors[] = "Row {$rowNumber}: result #{$result->id} is outside --session filter.";

                continue;
            }

            $canonicalSubject = $this->resolveClassSubject(
                $schId,
                $campus,
                (string) $result->class_name,
                (string) $result->session,
                $subjectKey,
            );

            if ($canonicalSubject === null) {
                $errors[] = "Row {$rowNumber}: subject '{$subjectName}' is not assigned to {$result->class_name} for {$result->session}.";

                continue;
            }

            $rowKey = $result->id.'|'.$subjectKey;

            if (isset($seen[$rowKey])) {
                $errors[] = "Row {$rowNumber}: duplicate row for result #{$result->id} and subject '{$canonicalSubject}'.";

                continue;
            }

            $seen[$rowKey] = true;

            $existing = $this->findExistingScore($result, $subjectKey);

            if ($existing instanceof StudentScore) {
                if (is_numeric($existing->score) && (float) $existing->score === (float) $scoreValue) {
                    $unchanged++;

                    continue;
                }

                if (! $overwrite) {
                    $errors[] = "Row {$rowNumber}: result #{$result->id} already has score {$existing->score} for '{$canonicalSubject}'. Use --overwrite to replace it.";

                    continue;
                }

                $updates[] = [
                    'score_id' => $existing->id,
                    'score' => $scoreValue,
                ];

                continue;
            }

            $inserts[] = [
                'result' => $result,
                'subject' => $canonicalSubject,
                'score' => $scoreValue,
            ];
        }

        if ($errors !== []) {
            $this->error('Import validation failed. No changes were made.');

            foreach (array_slice($errors, 0, 50) as $error) {
                $this->line(' - '.$error);
            }

            if (count($errors) > 50) {
                $this->line(' - ... and '.(count($errors) - 50).' more.');
            }

            return self::FAILURE;
        }

        $this->info('Rows processed: '.$processed);
        $this->line('New score rows to insert: '.count($inserts));
        $this->line('Existing score rows to update: '.count($updates));
        $this->line('Unchanged rows skipped: '.$unchanged);
        $this->line('Blank score rows skipped: '.$blankSkipped);

        if (! $this->option('commit')) {
            $this->warn('Dry run only. Re-run with --commit to apply these changes.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($inserts, $updates) {
            foreach ($updates as $update) {
                StudentScore::whereKey($update['score_id'])->update(['score' => $update['score']]);
            }

            foreach ($inserts as $insert) {
                /** @var Result $result */
                $result = $insert['result'];

                $result->studentScores()->create([
                    'subject' => $insert['subject'],
                    'score' => $insert['score'],
                ]);
            }
        });

        $this->info('Import committed successfully.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function parseSubjectsOption(): array
    {
        $value = $this->option('subjects');

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            fn (string $subject) => $subject !== ''
        ));
    }

    /**
     * @return array<string, string>
     */
    private function getSubjectMapForClass(
        string $schId,
        string $campus,
        string $className,
        string $session,
    ): array {
        $cacheKey = implode('|', [
            $schId,
            $campus,
            (string) classNameLookupKey($className),
            strtoupper(trim($session)),
        ]);

        if (array_key_exists($cacheKey, $this->classSubjectCache)) {
            return $this->classSubjectCache[$cacheKey];
        }

        $map = [];

        $subjects = SubjectClass::query()
            ->where('sch_id', $schId)
            ->where('campus', $campus)
            ->where('session', $session)
            ->whereClass('class_name', $className)
            ->pluck('subject');

        foreach ($subjects as $subject) {
            $subjectName = trim((string) $subject);
            $key = $this->subjectKey($subjectName);

            if ($key !== '' && ! isset($map[$key])) {
                $map[$key] = $subjectName;
            }
        }

        return $this->classSubjectCache[$cacheKey] = $map;
    }

    private function resolveClassSubject(
        string $schId,
        string $campus,
        string $className,
        string $session,
        string $subjectKey,
    ): ?string {
        return $this->getSubjectMapForClass($schId, $campus, $className, $session)[$subjectKey] ?? null;
    }

    private function findResultById(string $schId, string $campus, string $resultId): ?Result
    {
        if (! ctype_digit($resultId)) {
            return null;
        }

        $resultIdInt = (int) $resultId;

        if (isset($this->resultCache[$resultIdInt])) {
            return $this->resultCache[$resultIdInt];
        }

        $result = Result::query()
            ->with('studentScores')
            ->where('sch_id', $schId)
            ->where('campus', $campus)
            ->whereKey($resultIdInt)
            ->first();

        if ($result !== null) {
            $this->resultCache[$resultIdInt] = $result;
        }

        return $result;
    }

    private function findResultByKey(
        string $schId,
        string $campus,
        string $admissionNumber,
        string $className,
        string $session,
        string $term,
        string $period,
        string $resultType,
    ): ?Result {
        $cacheKey = implode('|', [
            $schId,
            $campus,
            $admissionNumber,
            (string) classNameLookupKey($className),
            strtoupper(trim($session)),
            strtolower(trim($term)),
            strtolower(trim($period)),
            strtolower(trim($resultType)),
        ]);

        if (array_key_exists($cacheKey, $this->resultKeyCache)) {
            return $this->resultKeyCache[$cacheKey];
        }

        $query = Result::query()
            ->with('studentScores')
            ->where('sch_id', $schId)
            ->where('campus', $campus)
            ->where('admission_number', $admissionNumber)
            ->where('session', $session)
            ->where('term', $term)
            ->where('result_type', $resultType)
            ->whereClass('class_name', $className);

        if ($period !== '') {
            $query->where('period', $period);
        }

        $results = $query->limit(2)->get();

        $result = $results->count() === 1 ? $results->first() : null;

        return $this->resultKeyCache[$cacheKey] = $result;
    }

    private function findExistingScore(Result $result, string $subjectKey): ?StudentScore
    {
        foreach ($result->studentScores as $score) {
            if ($this->subjectKey((string) $score->subject) === $subjectKey) {
                return $score;
            }
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = strtolower(trim($header));
        $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? $header;

        return trim($header, '_');
    }

    private function subjectKey(string $subject): string
    {
        return strtoupper(trim($subject));
    }

    private function resolveOutputPath(string $path): string
    {
        if ($path === '') {
            return $path;
        }

        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }
}
