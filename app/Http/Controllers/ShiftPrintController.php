<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Support\Pos\ShiftManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Rekap shift kasir dalam tata letak siap cetak (kertas struk), dibuka di tab baru lalu dicetak otomatis.
 * Halaman terpisah agar bisa dicetak dari browser HP maupun desktop tanpa ikut mencetak sidebar/menu.
 */
class ShiftPrintController extends Controller
{
    public function show(Request $request, CashShift $shift, ShiftManager $shifts): View
    {
        Gate::authorize('view', $shift);

        $shift->loadMissing(['outlet.business', 'user', 'closer', 'movements']);

        return view('receipts.shift', [
            'shift' => $shift,
            'summary' => $shifts->summary($shift),
            'tz' => $shift->outlet->business->timezone ?: config('app.timezone'),
            'paperWidth' => $shift->outlet->receipt_paper_width,
            'autoPrint' => $request->boolean('print', true),
        ]);
    }
}
