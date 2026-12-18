<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Dashboard', [
            'now' => Date::now('UTC')->toIso8601ZuluString(),
        ]);
    }
}
