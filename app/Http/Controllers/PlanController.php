<?php

namespace App\Http\Controllers;

use App\Services\TeacherPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The demo checkout for a teacher's plan (TeacherPlanService, config/plans.php). Pretend money only. */
class PlanController extends Controller
{
    public function pay(Request $request, TeacherPlanService $plans): RedirectResponse
    {
        $data = $request->validate($plans->payRules(), ['plan.in' => 'Choose one of the plans.', 'method.in' => 'Choose how to pay.']);

        $plans->pay($request->user()->teacher, $data['plan'], $data['method']);

        return back()->with('unlock', 'paid')->with('status', 'Your plan is active. Demo payment, pretend money.');
    }
}
