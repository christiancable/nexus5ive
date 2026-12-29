<?php

namespace App\Http\Controllers\Nexus;

use App\Helpers\ActivityHelper;
use App\Helpers\BreadcrumbHelper;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        ActivityHelper::recordActivity($request->user(), 'Checking out', 'who else is online', route('here.index'));
        $activities = ActivityHelper::recentActivities();
        $breadcrumbs = BreadcrumbHelper::breadcrumbForUtility('Who is Online');

        $activityWindow = Carbon::now()->subMinutes(config('nexus.recent_activity'));

        return view('nexus.activities.index', compact('activities', 'breadcrumbs', 'activityWindow'));
    }
}
