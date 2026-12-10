<?php

namespace App\Http\Controllers\Enseignant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $classrooms = $request->user()->classrooms()->withCount('students')->orderBy('name')->get();

        return view('enseignant.home', compact('classrooms'));
    }
}
