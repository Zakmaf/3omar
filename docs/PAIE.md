# Revue des hypothèses de paie

Périmètre : salarié du secteur privé marocain. Relevé documentaire du 15 décembre 2026 pour [#15](https://github.com/Zakmaf/3omar/issues/15), mis à jour le 22 décembre 2026 pour les règles d'IR de la loi de finances n° 60-26 ([#297](https://github.com/Zakmaf/3omar/issues/297)). Les renvois au CGI 2026 désignent la dernière édition consultée ; ils restent la source des articles que la loi ne modifie pas. Les valeurs du simulateur sont dans [la configuration](../config/payroll.php) et leur application dans [les règles de calcul](CALCUL.md).

**Montant recoupé** : la valeur du texte concorde avec la configuration et les cas chiffrés cités. **Référence recoupée, modèle partiel** : le texte établit une partie de la règle, pas toutes les conditions du bulletin. **Hypothèse de simulation** : le traitement ou son périmètre reste à confirmer. Ces statuts ne constituent ni un avis professionnel ni une validation des badges de la page Fiabilité.

## Charges de famille

| Règle et source | Statut et comportement | Preuve et réserve |
|---|---|---|
| CGI art. 74-I modifié ([BO n° 7568 bis][bo], p. 9545) : réduction annuelle de 700 MAD par personne admissible, au plus 4 200 MAD (six personnes) | Montant recoupé. En situation stable sur douze mois, au plus 350 MAD par mois. La réduction diminue l’impôt, pas le revenu imposable. | [Plafond, arrondis, plancher d’IR et aller-retour](../tests/Unit/ChargesFamilleTest.php). |
| [CGI art. 74-II et 75, folios 125-126 (pages PDF 124-125)][famille] : conditions de charge et changement pris en compte à partir du premier mois suivant ; imputation sur la retenue à la source | Référence recoupée, modèle partiel. Le moteur compte les personnes déclarées sans vérifier leur admissibilité ni suivre les changements mensuels. | La revue ne tranche pas les justificatifs ni la gestion des enfants (revenu, âge, exception liée à l’infirmité), du conjoint et du mois d’effet. Les tests de montant ne couvrent pas ces décisions. |

## Indemnités et avantages

L’[art. 57-1° du CGI, folio 89 (PDF 88)][ir] exige que les frais professionnels soient justifiés et exclut les bénéficiaires des forfaits de l’art. 59-I-B et C. Cette rédaction reste applicable aux revenus acquis jusqu’au 31 décembre 2029 ([BO n° 7568 bis][bo], art. 7-IV-6, p. 9566). La [note de service DGI du 13 mars 2017][note] est une doctrine fiscale historique, consultée sur le site de l’Ordre régional des experts-comptables. Les références sociales ci-dessous proviennent de l’[arrêté 1314.25 du 19 mai 2025][arrete], BO 7443 du 29 septembre 2025, applicable selon le [communiqué CNSS du 1er octobre 2025][communique]. Les montants IR et sociaux ne se déduisent pas les uns des autres.

Le moteur applique actuellement un seul plafond par indemnité aux deux assiettes. Pour `avantages_cnss` il reçoit un total, sans nature ni plafond légal. Toutes les lignes restent des **hypothèses de simulation**. Les limites citées de la note DGI décrivent la note, non une confirmation de leur applicabilité actuelle.

| Rubrique et plafond simulé | IR : texte ou doctrine à rapprocher | Social : annexe de l’arrêté (pages imprimées) | Cas non couverts par la preuve |
|---|---|---|---|
| `transport` : 500 MAD/mois | Note DGI, p. 3 : 500 MAD en ville ou 750 MAD hors périmètre urbain, avec conditions | N° 3, p. 7326 : 500 ou 750 MAD/mois ; distance d’au moins 2 km ; conditions si transport assuré ou véhicule fourni | Ville/hors ville, distance limite, transport fourni et exception du point de ramassage. Le [test moteur][moteur] couvre le plafond unique et les doublons, pas ces conditions. |
| `panier` : 35,84 MAD/jour travaillé | Note DGI, p. 6 : deux fois le SMIG horaire et non-cumul avec les bons | N° 12-14, p. 7327 : panier à deux fois le SMIG horaire par jour travaillé, sous conditions de cantine et de bons | Jours réels, cantine, bons et non-cumul. Le [test moteur][moteur] couvre la multiplication par les jours travaillés. |
| `representation` : 10 % du salaire de base | Note DGI, p. 5 : même taux pour les fonctions visées | N° 9, p. 7327 : 10 % du salaire de base pour les fonctions visées | Fonctions éligibles séparément dans chaque régime ; juste en dessous, au plafond et au-dessus. |
| `salissure` : 200 MAD/mois | Note DGI, p. 5 : 210 MAD/mois pour certains travaux ; montant actualisé à confirmer | N° 30, p. 7330 : salissure et usure des vêtements, 14 fois le minimum horaire légal pour 26 jours de travail, sous conditions | Nature des travaux, jours et éventuel partage du plafond avec l’usure. |
| `outillage` : 200 MAD/mois | Note DGI, p. 5 : 100 MAD/mois pour les ouvriers propriétaires ; montant actualisé à confirmer | N° 29, p. 7330 : 7 fois le minimum horaire légal pour 26 jours de travail, avec outillage personnel utilisé | Propriété et usage requis, proratisation et deux plafonds distincts. |
| `vestimentaire` : 200 MAD/mois | La note DGI, p. 5, rapproche l’usure des vêtements de la salissure, pas de toute prime vestimentaire | N° 30, p. 7330 : vise le travail salissant et l’usure, pas un deuxième plafond générique | Distinguer vêtement fourni, indemnité et usure ; tester un cumul avec `salissure`. |
| `logement` : 10 % du salaire de base | [CGI art. 56 et 57][ir] : distinguer avantage, indemnité et exonérations spécifiques. La note DGI, p. 7, vise notamment des intérêts de prêt, pas un forfait général de logement. | Le n° 22, p. 7328, vise les intérêts de prêts, pas ce forfait générique. | Qualifier espèces, nature ou prêt ; pas de preuve identifiée pour une exonération générale à 10 %. |
| `voiture_fonction` : 10 % du salaire de base | Note DGI, p. 4 : distingue service et fonction et conditionne le traitement aux fonctions du bénéficiaire | N° 5, p. 7326 : usage professionnel et restitution, ou mise à disposition permanente sous conditions ; pas de forfait général à 10 %. | Fonction, affectation, usage et non-cumul ; distinguer avantage en nature et montant versé. |
| `avantages_cnss` : total mensuel déclaré pour les primes de scolarité, d’Aïd, de naissance ou assimilées | CGI art. 57 et note DGI, p. 7 : 2 500 MAD/an toutes occasions réunies pour les gratifications sociales admissibles. Le moteur ne distingue pas cette catégorie et intègre le total au SBI. | N° 17, p. 7328 : 5 000 MAD/an par salarié, toutes occasions visées réunies. Le modèle exclut le total déclaré sans vérifier le cumul. | Tester les deux seuils annuels et les événements cumulés ; ne pas diviser chaque prime en douze pour en déduire son admissibilité. Les [tests actuels][moteur] couvrent le routage du montant, pas le cumul. |

## CIMR et assurance retraite

| Règle et source | Statut et comportement | Preuve et réserve |
|---|---|---|
| CIMR : [CGI art. 59-II-A, folios 99-100 (PDF 98-99)][cimr] et [note DGI 737, p. 12-13 (copie)][nc737] | Référence recoupée, modèle partiel. Deux taux saisis sur le SBI. La part salariale réduit le net et l’assiette IR dans le modèle ; la part employeur augmente le coût. 50 % dans la configuration CIMR est un seuil d’alerte technique, pas un taux légal. | [Tests moteur][moteur] sur les parts et le seuil. Faire qualifier le régime et l’assiette cotisable, le taux contractuel, le traitement de la part employeur et le cas des contrats collectifs CIMR visés par l’art. 28-III-A. |
| Assurance retraite : [CGI art. 28-III-A, folios 63-64 (PDF 62-63)][retraite] et [art. 59-II-A][cimr] | Référence recoupée, modèle partiel. Pour les revenus uniquement salariaux, l’art. 28-III-A limite la déduction à 50 % du salaire net imposable perçu régulièrement. Le moteur applique cette limite dans le scénario d’un seul contrat admissible : elle borne la déduction fiscale, pas la somme prélevée. Le renvoi à l’art. 59-II-A ne suffit pas à qualifier un contrat CIMR ni à déterminer l’ordre des déductions d’un bulletin. | [Tests des modes et seuils](../tests/Unit/RetraiteComplementaireTest.php) de la [PR fusionnée 393](https://github.com/Zakmaf/3omar/pull/393). Demander le contrat, les justificatifs de retenue et de versement, et des cas de prime irrégulière, de plusieurs contrats (dont CIMR collective), de part employeur et de régularisation. L’ordre et le cumul ne sont pas validés. Les règles applicables aux versements à compter du 1er janvier 2027 ([BO n° 7568 bis][bo], p. 9542-9543) ne sont pas modélisées ([#350](https://github.com/Zakmaf/3omar/issues/350)). |

## Cotisations patronales

Pour la qualification des rémunérations, lire le dahir 1-72-184, art. 19, avec la [loi 02.24, BO 7383][loi02], le [décret 2.25.266, art. 3, BO 7399][decret] et l’[arrêté 1314.25][arrete]. Le simulateur part d’une assiette commune (SBI moins le total `avantages_cnss`), mais le recouvrement par un même organisme n’établit pas une assiette juridique commune.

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
