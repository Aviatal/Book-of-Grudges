<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class CriticalHitsController extends Controller
{
    public function index(): View
    {
        return view('Pages.critical-hits', ['criticalHits' => config('critical-hits')]);
    }
}
