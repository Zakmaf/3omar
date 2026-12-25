# Travailler sur 3omar

Ces règles s’appliquent à toute intervention sur 3omar. Choisir librement les
outils adaptés au travail. Aucun fournisseur, modèle ou numéro de version n’est
imposé. Une reprise avec un autre outil conserve les mêmes droits, les mêmes
preuves attendues et la même exigence de relecture.

Ce fichier fait foi pour le dépôt. Lors d’une mise à jour du
[standard commun](https://github.com/Zakmaf/engineering), comparer les changements
avant de les intégrer pour préserver ce choix.

## Avant de modifier

1. Lire ce fichier et vérifier `git status --short --branch`. Préserver le travail en cours.
2. Retrouver l’issue et la dernière décision. Les comparer aux PR fusionnées et aux tests de `main`. Préciser ce qui reste dans le suivi existant. Si une décision manque, indiquer quelle réponse débloque le travail.
3. Partir de `origin/main` à jour sur `<type>/<issue>-<sujet>`. Vérifier les PR ouvertes. Un seul auteur actif par branche et par répertoire de travail. Coordonner les changements du moteur, de la configuration et des vues communes.
4. Définir le résultat attendu. Pour un bug, reproduire l’échec avant de corriger. Rester dans le périmètre de l’issue.

## Droits et limites

- Utiliser le compte machine pour les interventions automatisées. Ne jamais emprunter les identifiants du propriétaire.
- Ne pas travailler ni pousser sur `main`, réécrire l’historique partagé ou effectuer un nettoyage Docker global.
- Le propriétaire garde la fusion, les réglages et le contrôle du déploiement. Seul le responsable de publication désigné intervient dans les [cas autorisés](CONTRIBUTING.md#releases). Une CI verte ne vaut pas autorisation.
- Utiliser des données synthétiques. Garder les secrets, bulletins réels, liens de simulation personnels et rapports de faille hors des échanges publics. Voir [SECURITY.md](SECURITY.md).

## Contrôles selon le changement

- **Paie.** Les paramètres applicatifs vivent dans [config/payroll.php](config/payroll.php). Garder les calculs dans le [moteur](app/Services/PayrollCalculatorService.php). Vérifier l’exercice et les deux sens du calcul. Documenter la source, sa vérification ou l’hypothèse dans [CALCUL.md](docs/CALCUL.md). Mettre à jour [le registre des règles publiées](config/regles.php) dans la même PR, après [relecture de la source et des textes](docs/DEVELOPPEMENT.md#garder-la-page-publique-à-jour). Toute modification du moteur requiert des tests unitaires, dont les limites et les arrondis. Un test indépendant peut fixer les résultats ou barèmes de référence en citant la source.
- **API et liens.** Préserver le sens des anciennes requêtes et simulations, notamment sans exercice. Vérifier [le contrat](public/api/docs/openapi.json), la [documentation](docs/API.md) et la validation à la restauration. Toute rupture exige un arbitrage explicite.
- **Interface.** Utiliser les clés des [quatre langues](docs/I18N.md) FR, EN, AR et ES. Vérifier le rendu mobile et arabe de droite à gauche. Joindre les captures des changements visuels. Pour le préremplissage, la saisie après erreur prime sur le profil ou le lien. L’ancienneté doit correspondre à une option du formulaire.
- **Exploitation.** Préserver les valeurs sûres par défaut. Vérifier l’image avec les contrôles du [workflow](.github/workflows/ci.yml). Couvrir tout comportement de production nouveau dans la même PR.

## Livraison et reprise

- Suivre le [guide de développement](docs/DEVELOPPEMENT.md). Rapporter uniquement les vérifications exécutées, avec résultat ou lien. Signaler toute limite qui empêche de les réaliser.
- Après chaque étape cohérente, vérifier le diff et sauvegarder les changements utiles sur la branche distante autorisée. Garder la PR en brouillon jusqu’au succès de `gate` sur sa dernière révision. Si la sauvegarde échoue, préciser ce qui reste local.
- En cas d’interruption, indiquer dans la PR le dernier commit disponible, le blocage et la prochaine action. À la reprise, comparer l’état local et distant avant toute synchronisation.
- Toute modification non triviale exige une relecture indépendante, notamment pour le calcul, la sécurité ou l’image de production. L’auteur ne valide pas son propre travail.
- Actualiser et vérifier les [guides concernés](CONTRIBUTING.md#documentation), puis compléter le [compte rendu](.github/PULL_REQUEST_TEMPLATE.md). Arrêter les environnements de la session, sauf aperçu conservé pour la revue. Signaler les fichiers modifiés, les tests et les risques restants.

Pour le code PHP, suivre les conventions Laravel et PSR-12 avec Pint. Garder les contrôleurs centrés sur la validation et l’orchestration.

Respecter les [conventions de contribution](CONTRIBUTING.md), y compris l’absence de tirets cadratins et d’émojis.
