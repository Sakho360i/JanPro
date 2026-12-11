<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EnrolmentApplication;
use App\Services\AdminDashboard;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $today = Carbon::today();
        $dash = new AdminDashboard($today);
        $lateStudents = $dash->lateStudents($dash->overdueFees());

        return view('admin.dashboard', [
            'today' => $today,
            'enrolment' => $dash->enrolment(),
            'attendance' => $dash->attendanceToday(),
            'collection' => $dash->collection(),
            'late' => $dash->lateFamilies($lateStudents),
            'lateStudents' => $lateStudents->take(5),
            'methods' => $dash->paymentMethods(),
            'months' => $dash->monthlyFeeStatus(),
            'activity' => $dash->recentActivity(),
            'pendingEnrolments' => EnrolmentApplication::pending()->count(),
        ]);
    }
}
