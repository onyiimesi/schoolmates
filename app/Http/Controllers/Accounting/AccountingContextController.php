<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountingContextController extends Controller
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    /**
     * Returns the accounting context for the authenticated user so the
     * frontend can decide whether to show the campus selector before the
     * period/term/session selectors.
     */
    public function context(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveListCampus($request, $user);

        return $this->success(
            $this->accountingContext->contextPayload($campus),
            'Accounting Context'
        );
    }

    /**
     * Classes available for invoice creation in the selected campus.
     */
    public function classes(Request $request)
    {
        $user = Auth::user();
        $this->accountingContext->assertAccountingRole($user);

        $campus = $this->accountingContext->resolveCampus($request, required: true);

        $classes = ClassModel::where('sch_id', $user->sch_id)
            ->where('campus', $campus)
            ->orderBy('class_name')
            ->get()
            ->map(fn (ClassModel $class) => [
                'id' => (string) $class->id,
                'campus' => (string) $class->campus,
                'class_name' => normalizeClassName((string) $class->class_name),
                'sub_class' => (string) $class->sub_class,
            ])
            ->values()
            ->all();

        return $this->success($classes, 'Class List');
    }
}
