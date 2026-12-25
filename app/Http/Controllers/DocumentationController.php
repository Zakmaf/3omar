<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;
use App\Services\PresentationHeures;
use App\Services\PresentationIndemnites;

class DocumentationController extends Controller
{
    public function index(ExercicesFiscaux $exercices)
    {
        return view('documentation.index', [
            'payroll' => config('payroll'),
            'baremes' => config('payroll.ir.baremes'),
            'plafond_frais_pro' => $exercices->plafondFraisProMensuel($exercices->defaut()),
            'hs_labels' => app(PresentationHeures::class)->toutes(),
            'indemnites_config' => app(PresentationIndemnites::class)->toutes(),
        ]);
    }
}
