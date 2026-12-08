<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Column;
use App\Services\ColumnService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ColumnSettingsController extends Controller
{
    public function __construct(private readonly ColumnService $columnService) {}

    public function index(Request $request): Response
    {
        $this->authorize('manageSettings', Column::class);

        return Inertia::render('settings/Columns', [
            'columns' => $this->columnService->listForTeam($request->user()->team_id),
        ]);
    }
}
