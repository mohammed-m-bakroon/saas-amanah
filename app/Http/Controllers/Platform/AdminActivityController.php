<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Models\AdminAction;
use Illuminate\Contracts\View\View;

/**
 * FR-24: every Super Admin action on the platform, newest first (cursor pages).
 */
class AdminActivityController
{
    private const PER_PAGE = 25;

    public function __invoke(): View
    {
        return view('platform.activity', [
            'actions' => AdminAction::query()->with(['admin', 'charity'])
                ->orderByDesc('created_at')->orderByDesc('id')
                ->cursorPaginate(self::PER_PAGE),
        ]);
    }
}
