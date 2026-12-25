<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;
use App\Services\PresentationHeures;
use App\Services\PresentationIndemnites;
use App\Services\ReglesDePaie;
use Illuminate\View\View;

class DocumentationController extends Controller
{
    public function index(ExercicesFiscaux $exercices, ReglesDePaie $regles): View
    {
        return view('documentation.index', [
            'payroll' => config('payroll'),
            'regles' => $regles->toutes(),
            'baremes' => config('payroll.ir.baremes'),
            'plafond_frais_pro' => $exercices->plafondFraisProMensuel($exercices->defaut()),
            'charges' => $exercices->chargesFamille($exercices->defaut()),
            'hs_labels' => app(PresentationHeures::class)->toutes(),
            'indemnites_config' => app(PresentationIndemnites::class)->toutes(),
            'trajectoire' => $exercices->trajectoire(),
        ]);
    }
}
