<?php

namespace App\Http\Controllers;

use App\Services\ExercicesFiscaux;
use App\Services\PresentationIndemnites;

class DocumentationController extends Controller
{
    public function index(ExercicesFiscaux $exercices)
    {
        return view('documentation.index', [
            'payroll' => config('payroll'),
            'baremes' => config('payroll.ir.baremes'),
            'plafond_frais_pro' => $exercices->plafondFraisProMensuel($exercices->defaut()),
            'indemnites_config' => app(PresentationIndemnites::class)->toutes(),
        ]);
    }
}
