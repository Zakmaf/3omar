<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayrollValidation;
use App\Services\ExercicesFiscaux;
use App\Services\ParcoursSaisie;
use App\Services\PayrollCalculatorService;
use App\Services\PresentationHeures;
use App\Services\PresentationIndemnites;
use App\Services\RetourNavigation;
use App\Services\SimulationCodec;
use App\Services\SimulationComparator;
use App\Services\SimulationProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CalculatorController extends Controller
{
    public function __construct(
        private PayrollCalculatorService $calculator,
        private SimulationCodec $codec,
        private SimulationComparator $comparator,
        private SimulationProfileService $profiles,
        private ExercicesFiscaux $exercices,
        private RetourNavigation $navigation,
    ) {}

    public function index(Request $request)
    {
        $prefill = null;
        $profileLoaded = null;
        $restored = false;
        $sBranchTaken = false;

        // Profil prêt à l'emploi (issue #51) ou simulation reprise depuis une URL
        // partagée (issue #50). Un profil explicite est prioritaire sur un payload.
        $profilQuery = $this->stringQuery($request, 'profil');
        $sQuery = $this->stringQuery($request, 's');
        $aQuery = $this->stringQuery($request, 'a');

        if ($this->profiles->exists($profilQuery)) {
            $profileLoaded = $profilQuery;
            $prefill = $this->exercices->avecExercice($this->profiles->find($profileLoaded)['input']);
        } elseif ($request->filled('s')) {
            $sBranchTaken = true;
            $prefill = $this->codec->decode($sQuery);
            $restored = $prefill !== null;
        }

        // Scénario mémorisé pour une comparaison (issue #47) : il reste dans un
        // champ caché du formulaire tant que l'utilisateur construit le scénario B.
        $comparisonA = $request->filled('a') && $this->codec->decode($aQuery) !== null
            ? $aQuery
            : null;

        // Le formulaire lit ses valeurs via old() : on injecte le préremplissage
        // dans l'ancien input, uniquement pour cette requête (session()->now).
        // Un retour d'erreur de validation reste prioritaire sur le préremplissage.
        $injected = $prefill !== null && ! $request->session()->hasOldInput();

        if ($injected) {
            $request->session()->now('_old_input', $prefill);
        }

        // $restored reste un signal pur de succès de décodage (utilisé par
        // share_payload_invalid, indépendant du fait que l'injection ait eu
        // lieu). Les bannières de préremplissage, elles, ne s'affichent que
        // si l'injection a effectivement eu lieu (sinon l'ancien input a
        // gagné et rien n'a réellement été chargé dans le formulaire).
        return view('calculator.index', [
            'indemnites_config' => app(PresentationIndemnites::class)->toutes(),
            'hs_labels' => app(PresentationHeures::class)->toutes(),
            // Public du formulaire (#212) : la saisie renvoyée prime sur l'URL.
            'public' => ParcoursSaisie::choisir($request->session()->getOldInput('public'), $request->query('public')),
            'profiles' => $this->profiles->all(),
            'profile_loaded' => $injected ? $profileLoaded : null,
            'simulation_restored' => $injected && $restored,
            // Lien émis sans exercice ou sous un exercice retiré (#297).
            'simulation_recalculee' => $injected && $restored && $this->codec->estRecalcule($sQuery),
            'share_payload_invalid' => $sBranchTaken && ! $restored,
            'comparison_a' => $comparisonA,
            // Cible de retour d'une erreur de validation, propre à ce formulaire (#295).
            'retour_formulaire' => $this->navigation->formulaire($request),
            'exercice_formulaire' => $this->exerciceFormulaire($request),
            // URL à état (revue de la PR 352) : une saisie ou un scénario porté
            // par s, a ou b, lisible ou non, n'est jamais indexé. Le
            // calculateur neuf reste indexable.
            'url_a_etat' => $this->urlAEtat($request),
        ]);
    }

    /**
     * Vrai si l'URL du calculateur transporte un état de simulation (s, a ou
     * b), quelle que soit sa valeur.
     */
    private function urlAEtat(Request $request): bool
    {
        foreach (['s', 'a', 'b'] as $parametre) {
            if ($request->query->has($parametre)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Exercice porté par le formulaire (#349) : une seule année, fixe et
     * visible, jamais une liste. Un exercice renvoyé non calculable, retiré ou
     * inconnu est refusé, et la prochaine soumission est annoncée
     * explicitement sous l'exercice par défaut.
     *
     * @return array{exercice: int, statut: string, refuse: ?string, reference: array, charges: array, plafond_fp: float}
     */
    private function exerciceFormulaire(Request $request): array
    {
        $exercice = $this->exercices->defaut();
        $ancien = $request->session()->getOldInput('exercice');
        $demande = $this->exercices->resoudre($ancien);
        $refuse = null;

        if ($demande === null || ! $this->exercices->existe($demande) || ! $this->exercices->calculable($demande)) {
            $refuse = is_scalar($ancien) ? (string) $ancien : '';
        } else {
            $exercice = $demande;
        }

        $reference = $this->exercices->referenceFiscale($exercice);

        return [
            'exercice' => $exercice,
            'statut' => (string) $reference['statut'],
            'refuse' => $refuse,
            'reference' => $reference,
            'charges' => $this->exercices->chargesFamille($exercice),
            'plafond_fp' => $this->exercices->plafondFraisProMensuel($exercice),
        ];
    }

    public function resultatIndisponible()
    {
        return redirect()
            ->route('calculator.index')
            ->with('calculator_notice', 'ui.calculator.result_direct_access_notice');
    }

    public function calculer(Request $request)
    {
        // Un mode absent ou vide vaut brut vers net. Un mode malformé suit les mêmes
        // règles : la validation le refuse sur son champ.
        $mode = $request->input('mode');
        $mode = is_string($mode) ? $mode : 'gross_to_net';

        // Retour d'erreur vers le formulaire d'origine (#295) : sa cible postée,
        // revalidée, jamais la dernière URL de la session partagée entre onglets.
        $retour = $this->navigation->retourFormulaire(
            $request->input(RetourNavigation::PARAMETRE),
            $request->headers->get('referer'),
            $request->getHost(),
        );

        // Soumission sans exercice : exercice par défaut, inscrit avant la
        // validation. Le formulaire envoie toujours son exercice.
        PayrollValidation::normaliserExercice($request);

        $validator = Validator::make(
            $request->all(),
            PayrollValidation::webRules($mode),
            PayrollValidation::webMessages(),
            PayrollValidation::webAttributes($request->all()),
        );
        PayrollValidation::formaterBornes($validator);

        // Négociation standard du framework : 422 JSON pour un client JSON ou
        // XHR, sinon redirection vers la cible revalidée de l'onglet.
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($retour);
        }

        $input = $request->only(PayrollValidation::webFields());

        // Un scénario A mémorisé transforme ce calcul en comparaison directe.
        $payloadA = $this->stringValue($request->input('comparer_a'));
        $scenarioA = $this->codec->decode($payloadA);

        try {
            if ($scenarioA !== null) {
                // Page obtenue par POST : la langue revient à son URL rejouable.
                return $this->rendreComparaison($scenarioA, $input, $this->codec->estRecalcule($payloadA))->with('retour_langue', route('calculator.comparer', [
                    'a' => $this->codec->encode($scenarioA),
                    'b' => $this->codec->encode($input),
                ], false));
            }

            $result = $this->executer($input, $mode);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->to($retour)
                ->withInput()
                ->withErrors(['calculator' => $e->getMessage()]);
        }

        $sharePayload = $this->codec->encode($input);
        $public = ParcoursSaisie::choisir($request->input('public'));

        return view('calculator.result', [
            'r' => $result,
            'projectionIr' => $this->calculator->projectionIr($result),
            'indemnites_config' => app(PresentationIndemnites::class)->toutes(),
            'hs_labels' => app(PresentationHeures::class)->toutes(),
            'share_payload' => $sharePayload,
            'public' => $public,
            // Page obtenue par POST, non rejouable : la langue recharge le
            // calculateur avec la saisie, par son lien partagé (#295).
            'retour_langue' => route('calculator.index', ['s' => $sharePayload] + ParcoursSaisie::parametre($public), false),
        ]);
    }

    /**
     * Comparaison de deux scénarios portés par l'URL (issue #47). L'URL est donc
     * partageable et rejouable, sans stockage serveur.
     */
    public function comparer(Request $request)
    {
        $payloadA = $this->stringQuery($request, 'a');
        $payloadB = $this->stringQuery($request, 'b');
        $scenarioA = $this->codec->decode($payloadA);
        $scenarioB = $this->codec->decode($payloadB);

        if ($scenarioA === null || $scenarioB === null) {
            return redirect()
                ->route('calculator.index')
                ->with('calculator_notice', 'ui.calculator.comparison_invalid_notice');
        }

        try {
            return $this->rendreComparaison(
                $scenarioA,
                $scenarioB,
                $this->codec->estRecalcule($payloadA) || $this->codec->estRecalcule($payloadB),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->route('calculator.index')
                ->withErrors(['calculator' => $e->getMessage()]);
        }
    }

    /**
     * Ancienne page de comparaison entre deux exercices, retirée (#297). Ses
     * liens déjà partagés ouvrent le calculateur avec la même saisie.
     */
    public function gain2027(Request $request)
    {
        return redirect()->route('calculator.index', array_filter(['s' => $this->stringQuery($request, 's')]));
    }

    private function rendreComparaison(array $scenarioA, array $scenarioB, bool $recalculee)
    {
        $resultatA = $this->executer($scenarioA, $scenarioA['mode'] ?? 'gross_to_net');
        $resultatB = $this->executer($scenarioB, $scenarioB['mode'] ?? 'gross_to_net');

        return view('calculator.comparison', [
            // Un scénario au moins vient d'un lien émis sous un exercice retiré (#297).
            'simulation_recalculee' => $recalculee,
            'a' => $resultatA,
            'b' => $resultatB,
            'metrics' => $this->comparator->metrics($resultatA, $resultatB),
            'highlights' => $this->comparator->highlights($resultatA, $resultatB),
            'differences' => $this->comparator->inputDifferences($scenarioA, $scenarioB),
            'payload_a' => $this->codec->encode($scenarioA),
            'payload_b' => $this->codec->encode($scenarioB),
        ]);
    }

    private function executer(array $input, string $mode): array
    {
        if ($mode === 'net_to_gross') {
            return $this->calculator->resoudreDepuisNet($input);
        }

        $result = $this->calculator->calculer($input);
        $result['mode'] = 'gross_to_net';

        return $result;
    }

    /**
     * Lit un paramètre de requête (query string) en le traitant comme absent
     * s'il n'est pas une chaîne scalaire (issue #152 : ?profil[]=x, ?s[]=x...).
     */
    private function stringQuery(Request $request, string $key): ?string
    {
        return $this->stringValue($request->query($key));
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
