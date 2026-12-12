<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;
use App\Services\PayrollCalculatorService;
use App\Services\SimulationComparator;
use App\Services\SimulationProfileService;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(
        SimulationProfileService $profiles,
        ExercicesFiscaux $exercices,
        PayrollCalculatorService $calculator,
        SimulationComparator $comparator,
    ): View {
        $profile = $profiles->find('cadre');
        $input = $exercices->avecExercice($profile['input'], $exercices->nouvellesSimulations());

        // Même bulletin et même exercice. Seule la tranche d’ancienneté change.
        $before = $input;
        $before['nb_annees_anciennete'] = collect(config('payroll.anciennete.tranches'))
            ->where('min_annees', '<', $input['nb_annees_anciennete'])
            ->max('min_annees') ?? 0;
        $previous = $calculator->calculer($before);
        $example = $calculator->calculer($input);

        return view('home', [
            'example' => $example,
            'previousNet' => $previous['salaire_net'],
            'changes' => array_column($comparator->metrics($previous, $example), 'ecart', 'key'),
            'profile' => $profile['slug'],
        ]);
    }
}
