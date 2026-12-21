# Contribuer à 3omar

Les [règles de travail](AGENTS.md) précisent les responsabilités, la reprise après interruption et les contrôles propres à 3omar. Pour démarrer et tester le projet, suivre le [guide de développement](docs/DEVELOPPEMENT.md).

## Issues et PR

Chercher d’abord une issue couvrant le même besoin. Résumer en tête le comportement observé, le résultat attendu et la prochaine action. Ajouter les précisions utiles à l’issue existante. Conserver les décisions datées en commentaire et actualiser les critères quand elles changent.

- Utiliser `needs:product-owner` pour une décision à prendre, `needs-legal-review` pour une validation métier et `status:blocked` pour un obstacle concret. Indiquer la question ou la dépendance, puis retirer l’étiquette une fois le point résolu.
- Donner priorité à un incident de `main`, aux corrections de calcul et aux travaux interrompus avant d’ouvrir de nouveaux chantiers. L’âge d’une issue ne suffit pas à la fermer.
- Pour un signalement public, utiliser uniquement des cas fictifs. Signaler une faille en privé selon [SECURITY.md](SECURITY.md).

Une branche et une PR par sujet. Branche `<type>/<issue>-<sujet>`, par exemple `fix/214-resumes-traduits`. Utiliser `feat`, `fix`, `docs`, `test`, `ci`, `chore`, `refactor` ou `research`. Écrire les commits et titres de PR en français, sans point final, par exemple `fix(calcul): corrige l’arrondi du plafond (#214)`. Éviter le tiret cadratin et les émojis dans tous les contenus.

Dans la [PR](.github/PULL_REQUEST_TEMPLATE.md), utiliser `Closes #123` lorsque la fusion satisfait tous les critères. Utiliser `Refs #123` si une preuve, un déploiement ou une décision reste en attente. Ne garder que les vérifications pertinentes. Après chaque nouveau commit, vérifier que les preuves correspondent encore à la révision proposée.

Le propriétaire fusionne après une approbation et un `gate` vert sur la dernière révision à jour avec `main`. Au-delà de 15 fichiers hors tests et traductions, justifier le découpage et faire relire l’ensemble. Une modification sensible demande une relecture indépendante, même sur une seule ligne. Supprimer la branche après fusion.

## Documentation

Décrire le comportement livré dans le guide concerné, dans la même PR. Ailleurs, renvoyer à cette section. Préserver les notes des versions passées.

Avant la revue, rechercher dans les autres guides les mentions de l’ancien comportement. Comparer les indications au code et au test qui couvre le cas. Par exemple, vérifier séparément un formulaire neuf, un lien historique et une requête API sans exercice. Pour une procédure modifiée, vérifier les liens et essayer les commandes dans un environnement jetable. Préciser dans la PR si le contrôle se limite à la syntaxe ou à des doublures.

| Besoin | Référence |
|---|---|
| Présentation et accès aux guides de démarrage | [README](README.md), sans numéro de version, compteur ou suivi d’issue |
| Configuration locale, architecture et tests | [Développement](docs/DEVELOPPEMENT.md) |
| Image, variables et exploitation | [Déploiement](docs/DEPLOIEMENT.md) |
| Formules, hypothèses et exercices | [Calcul](docs/CALCUL.md) |
| Contrat public | [API](docs/API.md) et [OpenAPI](public/api/docs/openapi.json) |
| Traductions, interface et accessibilité | [Internationalisation](docs/I18N.md) et [UX](docs/UX.md) |
| Historique | [Versions](docs/RELEASES.md) |

## Docker et CI

Le [workflow CI](.github/workflows/ci.yml) s’exécute sur les PR vers `main`, les mises à jour de `main` et chaque jour sur la branche principale. Le contrôle quotidien a son propre groupe de concurrence. En cas d’échec, vérifier la cause sur le commit concerné avant de reprendre les fusions.

Le job d’audit vérifie aussi les dépendances de développement du harnais navigateur sur chaque push de `main`, chaque jour et sur les PR modifiant le manifeste npm, le verrou, la configuration npm ou ce contrôle. Pour le reproduire avec Node.js et npm, lancer `node .github/scripts/audit-npm.js` à la racine, sans installation. Le code 0 indique une consultation réussie sans avis bloquant. Les avis de gravité inférieure restent visibles. Le code 1 signale un avis `high` ou `critical`. Le code 2 indique une consultation impossible ou un rapport inexploitable. Les deux derniers cas bloquent `gate`. Tester ces réponses hors ligne avec `node --test .github/scripts/audit-npm.test.js`.

`gate` est le seul contrôle requis par `protect-main`. Garder ce nom et intégrer tout nouveau contrôle obligatoire dans ses dépendances. Préserver les actions épinglées par SHA et les permissions minimales. Tester la version PHP livrée. Les images de développement et de production ont des rôles distincts. Vérifier ensemble les changements de version qui les concernent toutes deux.

Les deux Dockerfiles et la variable `COMPOSER` de la CI utilisent le même tag d’image Composer. Dependabot regroupe dans une seule PR la montée d’une même image pour les deux Dockerfiles (#407), mais ignore cette variable : l’aligner dans cette PR. Les commandes locales, que reprend le job navigateur, gardent le tag flottant `composer:2` (#192).

Pour vérifier le style avant envoi, exécuter `bash .github/scripts/style-redactionnel.sh origin/main` après le commit. Pour retrouver les exécutions de la branche principale, utiliser `gh run list --workflow ci.yml --branch main`.

### Contrôles exécutés sur une PR

Le job de style compare le résultat de fusion à sa base. Il compte les deux chemins d’un renommage. PHPUnit vérifie les exemples de `docs/API.md` même sur une PR documentaire.

| Fichiers modifiés | Contrôles attendus avant `gate` |
|---|---|
| Uniquement les guides racine, le Markdown de `docs/`, les PNG de `docs/ux/` ou la charte HTML | Style, PHPUnit et audit |
| Code, tests ou autres fichiers, même avec de la documentation | Les précédents, Pint, image de production et navigateur |
| Au moins un chemin sous `.github/` ou `docker/`, ou bien `.dockerignore`, `config/app.php`, `docs/RELEASES.md` | Tous, y compris les quatre contrôles de tags |

Un diff vide, un push sur `main` et la CI quotidienne déclenchent tous les contrôles. Une erreur de lecture du diff fait échouer la CI. [Le script de sélection](.github/scripts/ci-scope.js) précise les chemins et vérifie les résultats. Tout échec, annulation ou saut imprévu bloque `gate`. Après une modification de ce script, lancer `node --test .github/scripts/ci-scope.test.js`.

## Releases

Seul Daemon publie les releases via le compte machine `zakmaf-bot` dans les cas ci-dessous. Les agents de développement ne publient jamais. La release GitHub crée le tag sur le commit choisi de `main` et déclenche le [workflow de publication](.github/workflows/docker-release.yml). Ne pas pousser de tag à la main ni ajouter de déclenchement manuel. Le propriétaire ou son opérateur autorisé assure séparément le déploiement.

| Cas | Accord et préparation |
|---|---|
| Stable `vX.Y.Z` | Accord explicite du propriétaire pour la préparation et la publication. Faire fusionner la PR de préparation, puis publier la stable comme « Latest ». |
| Développement `vX.Y.Z-dev.N` | Uniquement sur demande du propriétaire. Marquer la release comme pré-release, jamais « Latest ». |
| Correctif de sécurité livré | La fusion par le propriétaire de la PR `security` vaut accord selon les conditions ci-dessous. |

### États de publication

Vérifier séparément le commit sur `main`, la release GitHub, l’image sur GHCR et l’instance déployée. Une version annoncée par l’API ne suffit pas à identifier l’image. Consulter les [tags et digests attendus](docs/DEPLOIEMENT.md#tags-publiés-par-mode-de-release).

### Checklist pré-release

1. Pour une stable, aligner la version dans `config/app.php` et `public/api/docs/openapi.json`, puis ajouter les [notes de version](docs/RELEASES.md). Vérifier la PR de préparation avec `gh pr checks <numéro>`.
2. Avant toute publication, confirmer le commit de `main` à publier et le succès de `gate` sur ce SHA exact. Utiliser `gh run list --workflow ci.yml --branch main --event push --commit "$SHA"`. En l’absence de preuve, attendre.
3. Après publication, retrouver le run correspondant avec `gh run list --workflow docker-release.yml --event release --commit "$SHA"`. Vérifier le tag, le résultat et le tableau des digests du run. Une erreur pendant ou après le push peut laisser des tags modifiés. Contrôler le registre avant toute nouvelle tentative.
4. Après déploiement, l’opérateur vérifie l’accueil, `/api/v1/health`, le digest de l’image et l’absence de chaînes de requête et de référents dans les journaux d’accès.

### Pré-releases de développement

Utiliser la prochaine version prévue et un numéro `N` croissant à partir de 1. GitHub génère les notes. Aucune PR de préparation ni entrée dans l’historique des stables. Daemon peut proposer une pré-release après des changements visibles. Aucune publication planifiée ou automatique à la fusion.

### Correctif de sécurité : release immédiate

Le circuit accéléré concerne une vulnérabilité du code, du runtime, de l’image ou des dépendances de production. Pour un avis public, suivre le correctif dans une issue et une PR `security`. Garder les failles inédites dans le circuit privé. Une dépendance de test ou de CI seule ne déclenche aucune release.

Après la fusion du correctif par le propriétaire, Daemon prépare aussitôt la stable. L’approbation et la fusion de la PR de préparation restent obligatoires. Publier dès que le commit de `main` est vert, sans nouvel accord. Regrouper les correctifs du même jour. Incrémenter le correctif, ou la mineure si des fonctionnalités inédites figurent déjà sur `main`. Garder `main` publiable.

### Rédaction des release notes

En français, décrire l’effet visible en une ligne par changement, avec le numéro d’issue si disponible. Utiliser uniquement les rubriques renseignées parmi **Nouveautés**, **Améliorations**, **Correctifs**, **Sécurité** et **Mise à jour de la stack**. Terminer par **Migration**, avec la commande `docker pull ghcr.io/zakmaf/3omar:vX.Y.Z` au tag exact et les actions éventuelles pour l’opérateur.
