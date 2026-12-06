<?php

namespace App\Http\Middleware;

use App\Services\Accounting\AccountingContextService;
use App\Traits\HttpResponses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountingAccess
{
    use HttpResponses;

    public function __construct(protected AccountingContextService $accountingContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $this->error(null, 'Unauthenticated', 401);
        }

        if (! $this->accountingContext->isAccountingUser($user)) {
            return $this->error([
                'required_designations' => ['Admin', 'Account', 'Superadmin'],
            ], 'You do not have accounting access.', 403);
        }

        return $next($request);
    }
}
