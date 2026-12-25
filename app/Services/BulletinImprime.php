<?php

namespace App\Services;

/**
 * Lignes du bulletin imprimé (#211, #49), lues dans un résultat du moteur. Rien
 * n'est recalculé : les gains moins les cotisations, l'IR et les retenues
 * donnent le net. Une valeur null est un montant inconnu, jamais un zéro.
 */
class BulletinImprime
{
    /**
     * @return array{gains: list<array>, cotisations: list<array>, impot: list<array>, retenues: list<array>, employeur: list<array>}
     */
    public function lignes(array $r): array
    {
        $heures = app(PresentationHeures::class)->toutes();

        return [
            'gains' => $this->nonNulles([
                $this->ligne(__('ui.result.base_salary'), $r['input']['salaire_base'] ?? 0),
                $this->ligne(__('ui.result.seniority_bonus', ['years' => $r['nb_annees_anciennete']]), $r['prime_anciennete'], $r['input']['salaire_base'] ?? 0, $r['taux_anciennete']),
                $this->ligne(__('ui.result.year_bonus'), $r['prime_bilan']),
                $this->ligne(__('ui.result.performance_bonus'), $r['prime_rendement']),
                $this->ligne(__('ui.result.other_taxable_bonuses'), $r['autres_primes']),
                ...array_map(fn (array $hs): array => $this->ligne(__('ui.result.overtime_line', ['label' => $heures[$hs['type']]]).' ('.__('ui.overtime.hours', ['hours' => str_replace('.', ',', (string) $hs['nb_heures'])]).')', $hs['montant']), $r['detail_hs']),
                $this->ligne(__('ui.result.cnss_exempt_line'), $r['total_avantages_cnss_exoneres']),
                ...array_map(fn (array $i): array => $this->ligne(__("ui.allowances.types.{$i['type']}.label"), $i['declare']) + [
                    // Parts soumises, seulement si l'une dépasse son plafond.
                    'soumis' => $i['excedent'] > 0 || $i['excedent_social'] > 0 ? ['ir' => $i['excedent'], 'social' => $i['excedent_social']] : null,
                ], $r['detail_indemnites']),
            ]),
            'cotisations' => $this->nonNulles([
                $this->ligne(__('ui.result.cnss_employee'), $r['cotisation_cnss'], $r['assiette_cnss'], config('payroll.cnss.taux')),
                $this->ligne(__('ui.result.amo_employee'), $r['cotisation_amo'], $r['assiette_sociale'], $r['amo_taux_salarie']),
                $this->ligne(__('ui.result.cimr_employee'), $r['cotisation_cimr'], $r['sbi'], $r['cimr_taux']),
            ]),
            // L'IR figure toujours, même nul : son absence ferait douter du calcul.
            'impot' => [$this->ligne(__('ui.result.ir_net_withheld'), $r['ir_net'])],
            'retenues' => $this->nonNulles([
                $this->ligne(__('ui.result.rc_withheld'), $r['rc_prelevee']),
                $this->ligne(__('ui.result.mutual_employee'), $r['mutuelle_salarie']),
                $this->ligne(__('ui.result.prevoyance_employee'), $r['prevoyance_salarie']),
                $this->ligne(__('ui.result.retenues_exonerees_ir_withheld_line'), $r['retenues_exonerees_ir']),
                $this->ligne(__('ui.result.other_deductions_line'), $r['retenues_imposees_ir']),
                $this->ligne(__('ui.result.in_kind_line'), $r['total_avantages_nature']),
            ]),
            'employeur' => $this->nonNulles([
                $this->ligne(__('ui.result.cnss_employer'), $r['cout_cnss_patronal'], $r['assiette_cnss'], config('payroll.cnss.taux_patronal')),
                $this->ligne(__('ui.result.amo_employer'), $r['cout_amo_patronal'], $r['assiette_sociale'], $r['amo_taux_patronal']),
                $this->ligne(__('ui.result.family_allowances'), $r['cout_af_patronal'], $r['assiette_sociale'], config('payroll.allocations_familiales.taux_patronal')),
                $this->ligne(__('ui.result.tfp'), $r['cout_tfp_patronal'], $r['assiette_sociale'], config('payroll.taxe_formation.taux_patronal')),
                $this->ligne(__('ui.result.cimr_employer'), $this->connu($r, 'cimr_taux_employeur', 'cotisation_cimr_patronale')),
                $this->ligne(__('ui.result.rc_employer'), $this->connu($r, 'rc_part_employeur', 'rc_part_employeur')),
                $this->ligne(__('ui.result.mutual_employer'), $this->connu($r, 'mutuelle_patronale', 'mutuelle_patronale')),
                $this->ligne(__('ui.result.assurance_at_line'), $this->connu($r, 'assurance_at_taux', 'assurance_at')),
                $this->ligne(__('ui.result.assurance_rc_pro_line'), $this->connu($r, 'assurance_rc_pro', 'assurance_rc_pro')),
            ]),
        ];
    }

    /** @return array{label: string, montant: float|null, base: float|null, taux: float|null} */
    private function ligne(string $label, int|float|null $montant, int|float|null $base = null, ?float $taux = null): array
    {
        return ['label' => $label, 'montant' => $montant === null ? null : (float) $montant, 'base' => $base === null ? null : (float) $base, 'taux' => $taux];
    }

    private function connu(array $r, string $champ, string $cle): ?float
    {
        return in_array($champ, $r['champs_employeur_inconnus'], true) ? null : (float) $r[$cle];
    }

    /**
     * @param  list<array>  $lignes
     * @return list<array>
     */
    private function nonNulles(array $lignes): array
    {
        return array_values(array_filter($lignes, fn (array $ligne): bool => $ligne['montant'] !== 0.0));
    }
}
