# UX & accessibilité

## Principes appliqués

- **Divulgation progressive** : les options avancées du formulaire sont masquées par défaut pour réduire la charge cognitive.
- **Hiérarchie claire** : la page résultat présente d'abord les montants clés, puis le diagnostic, l'explication, la répartition et enfin les tableaux détaillés.
- **Accessibilité** : focus clavier visible (`:focus-visible`), cibles tactiles ≥ 44 px, libellés associés aux champs, erreurs avec focus automatique.
  Dans l'assistant du formulaire (#286), chaque bouton désigne sa rubrique (`aria-controls`) et annonce son état réel, ouvert ou fermé (`aria-expanded`), même quand plusieurs rubriques sont ouvertes, et une rubrique fermée renseignée est décrite par « Rubrique renseignée » : le contrat navigateur `assistant-accessibilite` le vérifie en français (bureau et mobile) et en arabe RTL (mobile), avec des captures dans l'artefact `preuves-assistant`.
- **Mouvement réduit** : toutes les animations respectent `prefers-reduced-motion`.
- **Source unique** : les taux et paramètres viennent de `config/payroll.php` — pas de duplication dans les vues ou le JavaScript.

## Décisions d'interface intégrées

- Le message principal promet une compréhension pédagogique, sans présenter les hypothèses comme certifiées.
- Le formulaire propose un parcours simple centré sur le salaire de base ; les compléments sont affichés à la demande.
- La page documentation distingue paramètres, hypothèses et références citées.
- Le mode net → brut (V1.1) utilise le même formulaire avec un sélecteur de mode en tête — pas de page séparée.

## Couleurs du texte (#458)

Utiliser `--ink` ou `--ink-2` pour un texte, jamais `--ink-3`. Pour un texte
d'avertissement, `--s-warn-ink` : `--s-warn` reste réservé aux icônes et aux
bordures. Sur un fond de couleur portant du texte blanc, choisir une couleur
fixe, car les couleurs sémantiques s'éclaircissent en thème sombre. Le contrat
`pages-publiques` le vérifie sur cinq pages dans les deux thèmes.

## Classes communes (#59)

`layouts/app.blade.php` définit les classes à réutiliser. Bootstrap reste la base.

| Besoin | Classe |
|---|---|
| Action principale | `btn btn-brand` |
| Action secondaire | `btn btn-brand-outline` |
| Action neutre | `btn btn-line` |
| Couleur de texte ou d’icône | `text-tone-*`, par exemple `text-tone-muted`, `text-tone-tax`, `text-tone-link` |
| Fond plein ou clair | `bg-tone-*`, `bg-soft-*` |
| Bordure | `line-soft`, `line-strong`, `line-brand` |
| Police des titres ou du code | `font-display`, `font-code` |

- Choisir la classe selon le rôle, pas la teinte : les deux thèmes suivent alors sans règle en plus.
- `text-tone-warn` convient à une icône. Pour un texte, utiliser `text-tone-warn-ink`, plus contrasté.
- Un style en ligne reste admis pour une dimension propre à un seul élément.
- `StylesCommunsTest` refuse une couleur commune écrite en ligne dans une vue.

## Aperçu de l’accueil (#114)

« Et en net, ça fait combien ? » est la question de départ. Salma, salariée
fictive, change de tranche d’ancienneté. Le lecteur voit la hausse de sa
prime et celle de son virement. « Où passe la différence ? » explique la
variation des cotisations et de l’impôt et donne le net avant et après.

Le serveur calcule deux bulletins avec le profil Cadre et l’exercice
courant. Seule l’ancienneté change. Le premier bulletin
utilise le début de la tranche précédente. Le second reprend le profil
du formulaire. Le [comparateur](../app/Services/SimulationComparator.php)
fournit les écarts. L’exercice et le statut de sa source accompagnent le bulletin.
L’exercice figure aussi sous le bouton principal, lu dans la configuration.
Les guides salarié et employeur suivent le même [exercice](CALCUL.md#exercices-fiscaux-281).

« Refaire le calcul de Salma » ouvre le profil fictif modifiable.
« Simuler mon bulletin » ouvre le formulaire habituel. Une fois le calcul
terminé, l’en-tête donne le brut et le net du visiteur. Le lien de comparaison
reprend ses chiffres pour essayer une augmentation ou un autre net.

Le [test du récit](../tests/Feature/HomePreviewTest.php) fait varier la prime
et vérifie les montants dans les quatre langues. Le [contrat navigateur](../tests/browser/contracts/home-preview.spec.js)
couvre le volet au clavier et la concordance entre l’exemple et le résultat.
Captures de [l’accueil sur ordinateur](ux/522-messages/fr1440-home.png),
sur [mobile](ux/522-messages/fr390-home.png) et en [arabe](ux/522-messages/ar390-home.png), du [détail du calcul](ux/383-salma/fr390-open.png),
du [formulaire](ux/383-salma/fr390-calc.png) et du [résultat](ux/383-salma/fr390-result.png).
Voir aussi [l’arabe RTL](ux/383-salma/ar390-open.png) et [l’espagnol en thème sombre](ux/383-salma/es320-home.png).

### Rédiger les textes du parcours (#383)

Partir d’une phrase qu’une personne pourrait prononcer en regardant son
virement ou en négociant une offre. Pour expliquer une retenue, donner
son nom et montrer ce qu’elle change en dirhams. Les montants viennent du
simulateur. Un cas fictif reste identifiable comme tel.

Avant de publier, lire ensemble la question, la réponse, le bouton et la
première phrase de la page suivante. Si le lecteur vient de choisir un
net, lui parler du brut à négocier. S’il cherche à vérifier une prime,
lui indiquer la rubrique à modifier. Retirer les phrases qui vantent la
clarté du service sans aider à lire une ligne ou à faire le prochain calcul.
Adapter les formulations à chaque langue et garder les mêmes chiffres.
Écrire ce que la page montre. Le bulletin affiche la base, le taux, le montant
et, selon la ligne, une référence légale. Les sources et leur date de
vérification sont dans les règles de calcul. Un texte qui cite un bouton
reprend son libellé exact dans chaque langue et le sens de calcul où il
apparaît. En arabe, le bulletin se nomme toujours « ورقة الأداء ».

## Page résultat (#122)

La page suit un ordre de lecture unique, identique à toutes les largeurs. Chaque
section porte un attribut `data-result-section` que les contrats navigateur vérifient.

| Ordre | Section | Contenu |
|---|---|---|
| 1 | `synthese` | Salaire brut, net à payer (mis en avant), coût total employeur. Bloc net vers brut si ce mode est actif. |
| 2 | `diagnostic` | Avertissements réglementaires, trois ratios (taux effectif, net / brut, surcoût employeur), points clés. |
| 3 | `projection-ir` | Si une projection est disponible, IR mensuel, économies et net indicatif à brut constant par année. |
| 4 | `explication` | Du brut au net en étapes : brut imposable, cotisations, IR, puis indemnités exonérées et retenues quand elles existent, jusqu'au net. Le coût employeur est lu à part. |
| 5 | `repartition` | Donut décoratif et tableau accessible qui sert de légende. |
| 6 | `details` | Bulletin du salarié (pleine largeur), coût employeur détaillé et barème IR. |
| 7 | `actions` | Partage, comparaison et liens secondaires. Masqué à l'impression. |

Dans ces actions, « Modifier ma simulation » reprend la saisie du résultat courant par le même lien que le partage. « Nouvelle simulation » ouvre le calculateur sans reprise. Le bouton d’en-tête « Modifier la simulation » et les liens « Modifier le salaire de base » et « Simuler une cotisation CIMR » reprennent aussi la saisie. Ces actions ne changent ni la règle de confidentialité du lien, ni le calcul.

Règles de composition :

- **Rangées flexibles, pas de colonnes imbriquées.** Chaque bloc déclare une largeur de
  base cohérente avec sa densité (`--res-basis`). Une rangée incomplète s'étire au lieu de
  laisser une colonne vide à côté d'une colonne comprimée.
- **Montants insécables.** Tout montant est rendu dans un `.num` : pas de retour à la ligne
  à l'intérieur du nombre, chiffres tabulaires, isolation LTR. Sans cette isolation, un
  paragraphe arabe inverse les groupes de chiffres séparés par une espace
  (`254,50 14` au lieu de `14 254,50`). Les montants insérés dans une traduction passent
  par le même traitement.
- **Autres pages (#440).** Un montant sans isolation LTR, dans une cellule ou une phrase
  traduite, sépare ses milliers par une espace insécable (U+00A0). Les écarts signés de la
  comparaison et les nombres décimaux des avertissements du moteur sont isolés dans
  `<bdi dir="ltr">`, ce qui garde aussi le signe à gauche. Le contrat navigateur
  `montants-rtl` mesure la position des groupes en français et en arabe.
- **L'unité peut passer à la ligne, pas le nombre.** Dans les tableaux, l'unité figure dans
  l'en-tête de colonne et n'est pas répétée sur les totaux.
- **Tableaux denses.** Sous 768 px (téléphone, tablette portrait, zoom 200 %), les tableaux
  à 4 colonnes passent en mode compact pour garder la colonne Montant visible. Chaque
  tableau reste dans une zone défilante nommée et atteignable au clavier, en dernier recours.
- **Prose bornée.** Paragraphes et listes limités à 75 caractères de large.
- **Contraste.** Les montants employeur utilisent une variante foncée de l'orange
  (`--res-warn-ink`) et le taux marginal une variante foncée du rouge (`--res-tax-ink`).
  `--ink-3` n'est pas utilisé sur cette page.
- **Mouvement réduit.** Le donut n'est pas animé quand `prefers-reduced-motion` est actif.

## Projection de l’IR sur le résultat simple (#526)

Sous les montants clés, le résumé indique la première baisse mensuelle et
l’année à partir de laquelle l’IR se stabilise, ou la baisse à la dernière
échéance. Il distingue un IR nul d’un montant positif inchangé au centime.
Il rappelle la limite d’un net garanti en net vers brut. En l’absence de
convergence, ni le résumé ni le détail ne s’affichent.

Le lien du résumé mène à `#projection-ir`, après le diagnostic. Les avertissements
restent ainsi proches des montants clés. Le lien vers les règles publiques reste
distinct. Le graphique compare les IR mensuels sur la même échelle. Chaque
ligne est un bouton radio avec l’année et le montant. La touche de tabulation
rejoint le choix actif et les flèches changent l’année. Le net indicatif associé
est décrit par `aria-describedby`. La sélection fonctionne sans JavaScript,
sans stockage et sans transmettre de montant dans l’URL.

Le tableau reste visible et prend toute la largeur disponible sur téléphone.
Sa légende donne l’exercice de référence et les en-têtes indiquent les unités.
Les grands montants restent lisibles dans une zone défilante nommée, accessible
au clavier. Le catalogue `lang/{locale}/projection.php` fournit les textes.
Les nombres sont isolés par `<bdi dir="ltr">`. Le bulletin imprimé reste limité
à la simulation de référence.

Voir les [hypothèses de calcul](CALCUL.md#projection-personnalisée-de-lir-526)
et le [contrat navigateur](../tests/browser/contracts/projection-ir.spec.js)
pour les quatre langues, les deux thèmes, le clavier et les largeurs de 320,
390 et 1 280 px.

## Coût employeur incomplet (#208)

Quand une charge patronale est déclarée inconnue, le total n'est qu'un minimum. Le statut
vient du moteur (`cout_employeur_partiel`) ; la liste `champs_employeur_inconnus` sert
seulement à nommer les charges et à choisir les liens.

- **Statut visible partout où le total apparaît.** La carte de synthèse porte un badge
  « Incomplet » ; la carte, le rappel « Côté employeur » (sous-total et total), le ratio de
  surcoût et la ligne total du bulletin sont précédés de « Au moins ». Aucune valeur n'est
  modifiée, le montant garde son isolement LTR en arabe.
- **Charges nommées.** La carte liste les charges non renseignées avec le libellé de leur
  ligne dans le détail employeur, jamais une charge connue.
- **Une action par rubrique utile.** « Compléter la rubrique » renvoie au formulaire avec la
  simulation d'origine (`s` du lien de partage) puis l'ancre `#step-employeur`, qui réunit
  toutes les charges patronales et ouvre la rubrique par l'assistant actuel.
  Le point clé du diagnostic renvoie à la carte au lieu d'un formulaire vide.
- **Impression.** Le gabarit dédié garde le statut, le minimum et les charges non renseignées.
- **Messages classés à la source.** Le moteur fixe la catégorie de chaque message, réservée au
  rendu web et absente de l'API : règles légales (SMIG, plafonds, indemnités) sous
  « Avertissements réglementaires », cohérence du résultat et limites de modélisation
  (dont la retraite) sous « Points à vérifier », choix de saisie (AMO personnalisée, charges inconnues)
  dans le bloc informatif « Hypothèses de votre simulation ». La comparaison A/B garde sa
  liste agrégée sous le titre neutre « Remarques sur la simulation ».

## Commencer par le salaire (#377)

Sur un formulaire neuf, le visiteur choisit le brut ou le net et voit le
montant mensuel sans défiler à 390 × 844 dans les quatre langues. Deux
volets donnent accès aux six profils modifiables et aux explications.
Le formulaire annonce le profil chargé. Une erreur ou une reprise conserve
son message avant le choix du mode.

Le premier bouton de calcul suit le montant, le lien sur le barème et la
catégorie. La confidentialité et les limites restent accessibles à côté.
Le second bouton et la remise à zéro restent en fin de formulaire, sans
recouvrir la saisie sur mobile. Le nom accessible de chaque raccourci
mobile comporte le numéro affiché et le libellé de la rubrique.

Le [contrat navigateur](../tests/browser/contracts/calculator-start.spec.js)
vérifie les deux sens de saisie, le clavier, les profils et les contrastes
du formulaire mobile. Captures de la première vue avec des données fictives
en [français avant](ux/377-saisie/avant-fr390.png) et
[après](ux/377-saisie/fr390.png), en [arabe](ux/377-saisie/ar390.png),
en [espagnol sombre](ux/377-saisie/es320.png) et
[sur ordinateur](ux/377-saisie/fr1440.png).

## Parcours de saisie par public (#212, #48, #129)

« Vous êtes » propose Salarié, RH ou paie, et Employeur. `ParcoursSaisie::NIVEAUX` range chaque
rubrique dans l'un des trois niveaux suivants.

| Niveau | Affichage |
|---|---|
| `direct` | Rubrique ouverte |
| `question` | Rubrique repliée, présentée par une question en langage courant |
| `autres` | Rangée derrière « Afficher les autres rubriques » |

- **Le public ne change jamais le calcul**, ni le lien partagé. Il voyage dans `public`, à part de `s`.
- **Une saisie reste visible.** Une rubrique renseignée n'est jamais rangée, même après un changement de public.
- **Une charge employeur est inconnue par défaut** sur un formulaire neuf : le coût est annoncé comme
  incomplet. Un ancien lien garde son sens.
- **Pour l'employeur**, le coût total vient en premier dans le résultat.
- **« Je recopie mon bulletin »** relie neuf lignes courantes à leur rubrique.
- **Sans JavaScript**, toutes les rubriques sont visibles.

Toute nouvelle rubrique doit être classée pour les trois publics : `ParcoursSaisieTest` le vérifie.
Captures : [mobile](ux/212-parcours/fr-390.png), [bureau](ux/212-parcours/fr-1440.png),
[aide en arabe](ux/212-parcours/ar-390-bulletin.png).

## Retours de navigation sans référent (#295)

Les pages du calculateur et le changement de langue utilisent `Referrer-Policy: no-referrer`.
Chaque onglet transmet sa propre cible dans `retour`. Ouvrir une autre page dans un
second onglet ne modifie donc pas la destination du premier.

- **Erreur de validation** : le formulaire porte un champ caché `retour` (son adresse :
  `/calculateur` et ses seuls paramètres `s`, `a`, `profil`). Le serveur revient à ce
  formulaire, avec les erreurs, la saisie et le scénario A d'une comparaison en cours.
  Si la cible manque ou échoue à la validation, le serveur accepte un référent valide du
  même hôte vers le calculateur. À défaut, il utilise le formulaire vide `/calculateur`.
- **Changement de langue** : chaque lien du sélecteur porte `retour`, l'adresse de sa
  page. Une page obtenue par POST n'est pas rejouable : depuis un résultat, la langue
  recharge le calculateur avec la saisie (`/calculateur?s=...`, le lien partagé) ;
  depuis une comparaison postée, elle revient à son adresse partageable
  (`/calculateur/comparer?a=...&b=...`). Une cible explicite refusée conduit à l’accueil.
  Pour un ancien lien sans `retour`, le serveur vérifie la page précédente (référent,
  puis session en son absence) et exige la même origine, port et schéma compris.

[RetourNavigation](../app/Services/RetourNavigation.php) exige un chemin relatif interne
(ni autre site, ni `//`, ni antislash, ni caractère de contrôle, y compris encodés),
qui désigne une page GET rejouable. Le serveur reconstruit son adresse avec les seuls
paramètres utiles. Une page éditoriale écarte ainsi les données de simulation des liens de langue.
Les tests couvrent les [anciens clients](../tests/Feature/RetourNavigationCompatibiliteTest.php)
et [deux onglets réels](../tests/browser/contracts/retour-multi-onglets.spec.js).

### Corriger un champ refusé (#324, #442)

Après un refus du serveur, le résumé reçoit le focus et relie chaque message
au champ concerné, lignes répétables comprises. Activer le lien ouvre la
rubrique et place le focus sur ce champ, qui annonce son aide puis le message
affiché dessous. Les autres champs restent inchangés.

Pour un nouveau champ de saisie, ajouter son nom à `$champsRelies` dans la vue
du calculateur, `{{ $ariaChamp('nom', 'idAide') }}` sur le champ et le composant
`x-erreur-champ` après lui. `ErreursChampsCalculateurTest` vérifie les
champs reliés dans les quatre langues. Les contrats navigateur `erreurs-champs` et
`erreurs-heures` vérifient le retour sur mobile en français et en arabe RTL.

## Lignes répétables du formulaire (#57)

Sur écran large, une ligne d’indemnité garde le type, le montant et la
suppression sur le même bas. L’aide du plafond s’affiche dessous, sur toute
la largeur, et décrit le type et le montant pour les lecteurs d’écran. Sous
768 px, le type occupe toute la largeur, puis le montant et la suppression
partagent une ligne. Les lignes d’heures supplémentaires suivent la même grille.

Chaque rubrique a un seul bouton d’ajout, nommé d’après elle et placé sous la
liste. Dans l’état vide, il suit directement le message, et une nouvelle ligne
apparaît juste au-dessus de lui. L’ajout place le focus sur le type de la
nouvelle ligne, la suppression le rend au bouton d’ajout. Le contrat
`ajout-lignes` le vérifie dans les quatre langues, ligne restituée comprise.

Le contrat navigateur `lignes-repetables` mesure les lignes restituées par le
lien « Modifier » et celles ajoutées par le bouton, à 320, 360, 390, 768 et
1 280 px dans les quatre langues. Il vérifie l’alignement, la position de
l’aide, la lisibilité d’un montant de huit caractères, la suppression dans sa
carte et la description accessible. Ses captures sont publiées dans
l’artefact CI `preuves-assistant`.

Après un refus du serveur, les lignes restituées gardent leurs clés, même
avec un trou laissé par une ligne supprimée : chaque erreur reste sur sa
ligne. Une ligne ajoutée ensuite prend la clé qui suit la plus grande clé
restituée, jamais celle d’une ligne existante. Sinon, deux lignes partagent
un nom de champ et le serveur n’en garde qu’une. Le contrat `erreurs-heures`
vérifie que chaque libellé, aide et erreur désigne un champ de sa propre
ligne, puis que les lignes restituées et ajoutée sont toutes envoyées.

Le message d’erreur numérote la ligne selon sa position à l’écran, pas
selon sa clé : avec les clés 0 et 2, la seconde ligne est annoncée « ligne 2 »
dans le résumé et sous le champ. Le test `NumeroLigneErreursTest` le vérifie
dans les quatre langues, et `erreurs-heures` dans le navigateur.

## Lire les règles sur mobile (#58)

Dans la documentation, la CNSS et l’AMO présentent la part du salarié et
celle de l’employeur côte à côte. Chaque note accompagne la ligne concernée.
Les montants et les références de ces deux tableaux gardent leur sens de
lecture en arabe. La base de calcul suit la définition de
[l’assiette sociale](CALCUL.md#avantages-cnss-exonérés-v12).

Le [test de largeur](../tests/browser/contracts/documentation-tables.spec.js)
vérifie chaque tableau dans sa carte, y compris quand la page tient dans
l’écran, à 320, 360 et 390 px dans les quatre langues. Le contrôle porte
aussi sur les en-têtes de ligne et de colonne de la CNSS et de l’AMO.

Comparer la même rubrique en anglais [avant](ux/58-regles/avant-en390.png)
et [après](ux/58-regles/en390.png). Autres vues en
[français](ux/58-regles/fr390.png), en [arabe](ux/58-regles/ar390.png),
en [espagnol à 320 px](ux/58-regles/es320.png) et
[sur ordinateur](ux/58-regles/fr1440.png).

Chaque règle a son ancre, un titre, sa source, son effet sur le résultat et un lien vers sa rubrique.
`ui.documentation.rules` fournit l'accès direct et l'effet, dans l'ordre de la page.

Après un résultat, ce lien rouvre la simulation de l'onglet au lieu d'un formulaire vide. Le lien est
gardé dans `sessionStorage` et n'est jamais ajouté à l'adresse de la documentation : il contient la
saisie. Ouvrir un formulaire neuf l'efface. Le contrat `regles-retour` couvre ce trajet.

## Gabarit d'impression (#211)

Le résultat s'imprime avec un gabarit dédié, `calculator/_impression.blade.php`. La page web, elle,
ne sort pas : ni explication, ni graphique, ni navigation.

- **Une seule liste de lignes.** `BulletinImprime` lit le résultat du moteur. Les gains moins les
  cotisations, l'IR et les retenues donnent le net. Ajouter toute nouvelle ligne du bulletin ici aussi.
- **Chaque page se suffit.** Le logo, l'adresse, la date, l'exercice, le statut de la loi et la mention
  « Simulation pédagogique » se répètent, car une page peut circuler seule.
- **Aucun lien vers la simulation.** Le papier ne transmet que ce qu'il affiche.
- **Un montant inconnu** s'écrit « Non renseigné », jamais zéro.

Captures : [français](ux/211-impression/fr.png), [arabe](ux/211-impression/ar.png), cas chargé
[page 1](ux/211-impression/charge-1.png) et [page 2](ux/211-impression/charge-2.png).

## Thème sombre et impression (#456)

Bootstrap garde `table-light`, `table-danger` et `table-warning` clairs en thème
sombre. Le layout leur donne un fond et une encre du thème : ne pas fixer de
couleur dans la vue. L'impression passe en thème clair, car les navigateurs
n'impriment pas les fonds, puis rend le thème affiché sans modifier la préférence
du visiteur. Le contrat `theme-sombre` mesure le contraste de ces lignes et
imprime une page de résultat.

## Harnais de vérification navigateur

Les exigences de mise en page et d'accessibilité sont vérifiées par mesure dans un
navigateur réel, pas par relecture de capture. Playwright et axe sont épinglés par
`package-lock.json` et exécutés dans une image Playwright épinglée. Commandes et mise en
route : [DEVELOPPEMENT.md](DEVELOPPEMENT.md), section « Tests navigateur ».

### Ce qui est mesuré

Les [contrats navigateur](../tests/browser/contracts/) vérifient aussi le formulaire, les retours de navigation, la comparaison fiscale, les règles de calcul et la page Confidentialité. Chaque parcours définit ses propres cas. Le tableau ci-dessous décrit les contrôles de mise en page de la page résultat.

| Contrat | Propriété vérifiée |
|---|---|
| `result-composition` | Aucune bande multi-colonnes ne laisse plus de 15 % de sa surface vide. Aucun montant ni pourcentage coupé par un retour à la ligne. |
| `result-responsive` | Absence de défilement horizontal du document, ordre de lecture des sections, largeur des tableaux denses (140 px par colonne sur grand écran) ou débordement local focusable, longueur de ligne de prose. |
| `result-accessibility` | axe sans violation `critical` ou `serious`, indicateur de focus visible à chaque arrêt de tabulation, hiérarchie de titres sans saut de niveau. |
| `result-print` | Vrai PDF A4 : une page pour un cas courant dans les quatre langues, deux au plus pour un cas chargé, noir sur blanc, aucun lien ni débordement. |
| `result-structure` | Instantané textuel du squelette de la page, comparé à la référence versionnée de `tests/browser/__structure__/`. |

La régression est **structurelle** et non pixel : un squelette comparé ligne à ligne se
relit dans un diff et désigne exactement ce qui a bougé, là où une référence PNG rejouerait
le bruit des polices et du canvas.

### Matrice de largeurs et de locales

Les tests de la page résultat utilisent la [matrice de référence](../tests/browser/helpers/matrix.js).

| Cellule | Largeur | Locale |
|---|---|---|
| Desktop | 1440x900 | fr |
| Portable | 1280x800 | en, es (libellés les plus longs) |
| Tablette | 768x1024 | fr |
| Mobile | 390x844 | fr |
| Zoom 200 % | 720x450 | fr |
| RTL mobile | 390x844 | ar |
| RTL desktop | 1440x900 | ar |

Le zoom 200 % est reproduit par la réduction équivalente du viewport CSS : un écran
1440x900 zoomé à 200 % expose exactement 720x450 pixels CSS. C'est la méthode retenue,
faute de pilotage du zoom natif par Playwright.

### Données et captures

Utiliser uniquement des données synthétiques. Les captures de référence de la page résultat
reprennent la [simulation de test](../tests/browser/helpers/simulation.js).

Les captures durables et leur inventaire sont dans
[ux/122-result-layout/](ux/122-result-layout/INVENTAIRE.md).

## Suivi recommandé

- Tester le parcours avec de vrais salariés, gestionnaires de paie et utilisateurs mobiles.
- Mesurer le taux d'abandon du formulaire sans collecter de données salariales.
- Décider du jeton `--ink-3` dans la charte : il plafonne à 3,7:1 sur fond blanc. Les vues l’ont abandonné pour le texte (#458) et le gardent pour les bordures et les icônes décoratives.
- Mesurer l'impact du toggle brut/net sur la complétion du formulaire.
