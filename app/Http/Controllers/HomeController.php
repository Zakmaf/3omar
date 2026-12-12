<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;
use App\Services\PayrollCalculatorService;
use App\Services\SimulationProfileService;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(
        SimulationProfileService $profiles,
        ExercicesFiscaux $exercices,
        PayrollCalculatorService $calculator,
    ): View {
        $profile = $profiles->find('cadre');
        $input = $exercices->avecExercice($profile['input'], $exercices->nouvellesSimulations());

        return view('home', [
            'example' => $calculator->calculer($input),
            'profile' => $profile['slug'],
        ]);
    }
}
