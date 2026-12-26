# Revue des hypothèses de paie

Périmètre : salarié du secteur privé marocain. Relevé documentaire du 15 décembre 2026 pour [#15](https://github.com/Zakmaf/3omar/issues/15), mis à jour le 22 décembre 2026 pour les règles d'IR de la loi de finances n° 60-26 ([#297](https://github.com/Zakmaf/3omar/issues/297)). Les renvois au CGI 2026 désignent la dernière édition consultée ; ils restent la source des articles que la loi ne modifie pas. Les valeurs du simulateur sont dans [la configuration](../config/payroll.php) et leur application dans [les règles de calcul](CALCUL.md).

**Montant recoupé** : la valeur du texte concorde avec la configuration et les cas chiffrés cités. **Référence recoupée, modèle partiel** : le texte établit une partie de la règle, pas toutes les conditions du bulletin. **Hypothèse de simulation** : le traitement ou son périmètre reste à confirmer. Ces statuts ne constituent ni un avis professionnel ni une garantie de conformité. La page publique affiche les sources et leur date de lecture, tirées du [registre des règles](../config/regles.php).

## Charges de famille

| Règle et source | Statut et comportement | Preuve et réserve |
|---|---|---|
| CGI art. 74-I modifié ([BO n° 7568 bis][bo], p. 9545) : réduction annuelle de 700 MAD par personne admissible, au plus 4 200 MAD (six personnes) | Montant recoupé. En situation stable sur douze mois, au plus 350 MAD par mois. La réduction diminue l’impôt, pas le revenu imposable. | [Plafond, arrondis, plancher d’IR et aller-retour](../tests/Unit/ChargesFamilleTest.php). |
| [CGI art. 74-II et 75, folios 125-126 (pages PDF 124-125)][famille] : conditions de charge et changement pris en compte à partir du premier mois suivant ; imputation sur la retenue à la source | Référence recoupée, modèle partiel. Le moteur compte les personnes déclarées sans vérifier leur admissibilité ni suivre les changements mensuels. | La revue ne tranche pas les justificatifs ni la gestion des enfants (revenu, âge, exception liée à l’infirmité), du conjoint et du mois d’effet. Les tests de montant ne couvrent pas ces décisions. |

## Indemnités et avantages

Le moteur applique un plafond distinct à l’IR et au social. Les conditions sont supposées remplies : toutes les lignes restent des **hypothèses de simulation**. « Annexe » désigne l’annexe de l’[arrêté n° 1314-25][arrete].

| Type du simulateur | IR | Social | Condition à vérifier |
|---|---|---|---|
| `transport`, `transport_hors_urbain` | [Note DGI][note], p. 5 : 500 ou 750 MAD par mois | Annexe, point 3 : 500 ou 750 MAD | Zone du lieu de travail, distance de 2 km, transport fourni. |
| `panier` | Note DGI, p. 8 : deux SMIG horaires par jour | Annexe, point 12 : identique | Jours travaillés, absence de cantine et de titre. |
| `titres_restaurant` | [CGI art. 57-13°][ir] : 40 MAD par jour, 20 % du SBI au plus | Annexe, point 13 : deux SMIG horaires par jour | Titres accordés à tous les salariés, sans panier. |
| `representation` | Note DGI, p. 7 : 10 % du salaire de base | Annexe, point 9 : 10 % | Fonction visée. L’intitulé du poste ne suffit pas. |
| `outillage` | Note DGI, p. 7 et 11 : 100 MAD, montant indexé | Annexe, point 29 : 7 SMIG horaires pour 26 jours | Outils personnels requis. Montant indexé actuel à confirmer. |
| `salissure`, `vestimentaire` | Note DGI, p. 7 et 11 : 210 MAD, usure comprise, montant indexé | Annexe, point 30 : 14 SMIG horaires pour 26 jours | Une seule enveloppe. Montant indexé actuel à confirmer. |
| `logement`, `logement_nature` | CGI art. 56 et 58-I : imposable, valeur réelle si fourni | Aucun forfait établi | Un hébergement de mission suit d’autres règles. |
| `voiture_fonction` | CGI art. 56 et 58-I : usage privé imposable | Annexe, point 5 : cas exclus sous conditions | Ne pas saisir une voiture de service restituée le soir. |
| `aide_sociale` | Note DGI, p. 9 : 2 500 MAD par an, toutes occasions | Annexe, point 17 : 5 000 MAD par an, toutes occasions | Nature de l’aide et cumul de l’année. |
| `avantages_cnss` | Imposable en totalité | Exclu en totalité | Total déclaré par l’utilisateur, sans contrôle de plafond. |

L’article 57-1° modifié s’applique aux revenus acquis à compter du 1er janvier 2030 ([Bulletin officiel n° 7568 bis](https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf), p. 9543 et 9566). Le simulateur ne l’applique pas.

## CIMR et assurance retraite

| Règle et source | Statut et comportement | Preuve et réserve |
|---|---|---|
| CIMR : [CGI art. 59-II-A, folios 99-100 (PDF 98-99)][cimr] et [note DGI 737, p. 12-13 (copie)][nc737] | Référence recoupée, modèle partiel. Deux taux saisis sur le SBI. La part salariale réduit le net et l’assiette IR dans le modèle ; la part employeur augmente le coût. 50 % dans la configuration CIMR est un seuil d’alerte technique, pas un taux légal. | [Tests moteur][moteur] sur les parts et le seuil. Faire qualifier le régime et l’assiette cotisable, le taux contractuel, le traitement de la part employeur et le cas des contrats collectifs CIMR visés par l’art. 28-III-A. |
| Assurance retraite : [CGI art. 28-III-A, folios 63-64 (PDF 62-63)][retraite] et [art. 59-II-A][cimr] | Référence recoupée, modèle partiel. Pour les revenus uniquement salariaux, l’art. 28-III-A limite la déduction à 50 % du salaire net imposable perçu régulièrement. Le moteur applique cette limite dans le scénario d’un seul contrat admissible : elle borne la déduction fiscale, pas la somme prélevée. Le renvoi à l’art. 59-II-A ne suffit pas à qualifier un contrat CIMR ni à déterminer l’ordre des déductions d’un bulletin. | [Tests des modes et seuils](../tests/Unit/RetraiteComplementaireTest.php) de la [PR fusionnée 393](https://github.com/Zakmaf/3omar/pull/393). Demander le contrat, les justificatifs de retenue et de versement, et des cas de prime irrégulière, de plusieurs contrats (dont CIMR collective), de part employeur et de régularisation. L’ordre et le cumul ne sont pas validés. Les règles applicables aux versements à compter du 1er janvier 2027 ([BO n° 7568 bis][bo], p. 9542-9543) sont modélisées en partie : plafond commun aux contrats et signalement de la part employeur, sans l’ajouter à l’impôt. Voir [les contrats d’assurance retraite en 2027](CALCUL.md#contrats-dassurance-retraite-en-2027-350). |

## Cotisations patronales

Pour la qualification des rémunérations, lire le dahir 1-72-184, art. 19, avec la [loi 02.24, BO 7383][loi02], le [décret 2.25.266, art. 3, BO 7399][decret] et l’[arrêté 1314.25][arrete]. Le simulateur part d’une assiette sociale commune, distincte du SBI, mais le recouvrement par un même organisme n’établit pas une assiette juridique commune.

| Prélèvement | Référence et traitement simulé | Statut, preuves et réserve |
|---|---|---|
| CNSS, court et long terme | [Décret 2-01-2723, art. 4][cnss] et [fiche ACAPS][cnss-acaps] : branches plafonnées à 6 000 MAD/mois ; 8,98 % employeur dans le modèle | Plafond recoupé. [Tests sous, au et au-dessus du plafond](../tests/Unit/CnssPlafondTest.php). La preuve ne tranche pas les inclusions, exclusions et cas atypiques. |
| AMO privée | [Loi 65-00, art. 106-2°][amo] : rémunérations visées par l’art. 19. [Barème ACAPS][amo-acaps] : 2,26 % employeur et 1,85 % de majoration. Le moteur utilise 4,11 % sans plafond. | Référence recoupée, modèle partiel. [Tests du régime standard et des taux saisis](../tests/Unit/AmoBulletinTest.php). L’exonération partielle déclarée limite la part patronale à la solidarité de 1,85 % ([CNSS](https://www.cnss.ma/fr/employeur/affilie/demarches-et-procedures/paiement-des-cotisations)). Les exclusions d’assiette restent à recouper. Un zéro saisi côté salarié ne prouve pas un zéro employeur. |
| Allocations familiales | [Décret 2-01-2723, art. 1][cnss] et [fiche ACAPS][cnss-acaps] : 6,40 % de la rémunération brute mensuelle, sans le plafond du court et long terme. | Référence recoupée, modèle partiel. Le [test CNSS](../tests/Unit/CnssPlafondTest.php) couvre l’absence du plafond. Vérifier le traitement des rémunérations atypiques et exclusions. |
| TFP | [Décret 2-73-633, art. 3 à 6][tfp] : 1,60 % et définition propre de la rémunération brute, qui cite notamment primes, indemnités et avantages. Le moteur applique 1,60 % à son assiette sociale sans plafond. | Hypothèse de simulation pour les exclusions. Le traitement d’une indemnité et d’un avantage exclus du social n’est pas établi pour la TFP. Un cas standard sans élément exclu ne départage pas les assiettes. |

## Conclusion de la revue

Le propriétaire de 3omar considère la revue documentaire du 15 décembre 2026 terminée, avec les limites indiquées dans la matrice. Aucun avis externe n’est exigé pour terminer cette revue. Les réserves décrivent les cas que les preuves ne couvrent pas ; elles ne sont ni des hypothèses validées ni des travaux commandés.

- **Suivi technique :** si une règle évolue, le mainteneur relie le changement à sa source, à sa configuration et aux tests de limite (sous, au et au-dessus du seuil, dans les deux sens pour tout changement de calcul). Un exemple testé ne valide que son périmètre.
- **Loi de finances n° 60-26 :** le rapprochement du 22 décembre 2026 couvre le barème de l’IR, les frais professionnels et les charges de famille. Il ne valide ni les indemnités ni la retraite. Voir la [provenance par exercice](CALCUL.md#exercices-fiscaux-281).

[famille]: https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=124
[bo]: https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf
[ir]: https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=88
[cimr]: https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=98
[retraite]: https://www.finances.gov.ma/Publication/dgi/2025/cgi-2026-fr.pdf#page=62
[note]: https://oecrsk.ma/docs/Social-Paie/Note%2Bde%2BService%2Brelative%2Baux%2Bindemnite%CC%81s%2Bexone%CC%81re%CC%81es.pdf
[nc737]: https://cabinetpfc.com/images/NOTE_CIRCULAIRE_DGI_LF_2026.pdf#page=12
[arrete]: https://www.sgg.gov.ma/BO/AR/3111/2025/BO_7443_Ar.pdf#page=4
[communique]: https://cnss.ma/fr/content/communiqu%C3%A9-relatif-%C3%A0-l%27assiette-de-cotisations-sociales-%C3%A0-compter-du-1er-octobre-2025?language_content_entity=fr
[loi02]: https://www.sgg.gov.ma/BO/AR/3111/2025/BO_7383_Ar.pdf#page=6
[decret]: https://www.sgg.gov.ma/BO/AR/3111/2025/BO_7399_Ar.pdf#page=4
[cnss]: https://www.acaps.ma/sites/default/files/publication_documents/decret_ndeg_2-01-2723.pdf
[cnss-acaps]: https://www.acaps.ma/fr/files/fichesynthetiquecnsspdf
[amo]: https://www.acaps.ma/sites/default/files/loi-65-00.pdf#page=41
[amo-acaps]: https://www.acaps.ma/fr/grand-public/sante/couverture-medicale-de-base-amo
[tfp]: https://www.acaps.ma/sites/default/files/publication_documents/decret_ndeg_2-73-633.pdf
[moteur]: ../tests/Unit/PayrollCalculatorServiceTest.php
