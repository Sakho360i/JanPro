<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = Carbon::today();

        // Strictement les enfants rattachés à ce compte.
        $children = Student::query()
            ->visibleTo($request->user())
            ->with([
                'classroom',
                'fees' => fn ($q) => $q->withSum('payments', 'amount')->orderByDesc('period')->limit(12),
                'receipts' => fn ($q) => $q->latest('paid_at')->limit(3),
                'attendanceRecords' => fn ($q) => $q->whereDate('date', $today->toDateString())->with('justification'),
            ])
            ->orderBy('first_name')
            ->get();

        return view('parent.home', compact('children', 'today'));
    }
}
