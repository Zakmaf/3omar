<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ConfidentialiteController extends Controller
{
    public function index(): View
    {
        return view('confidentialite.index');
    }
}
