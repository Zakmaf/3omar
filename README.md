# 3omar · Le salaire marocain, du brut au net, ligne par ligne

![Logotype 3omar](public/img/logo_banner_1200x630.png)

3omar est un simulateur pédagogique qui aide à comprendre les principaux calculs d'un salaire marocain. Chaque simulation affiche les taux, assiettes et références réglementaires utilisés. Les simulations ne sont pas enregistrées dans une base de données ; la page [Confidentialité](https://3omar.ma/confidentialite) détaille les données traitées.

> **Pourquoi « 3omar » ?** En darija marocaine, عمر (Omar) s'écrit « 3omar », le chiffre 3 dessine le ع.

Les résultats restent une simulation. Pour un bulletin de paie officiel ou une situation particulière, consultez votre employeur ou un professionnel.

Version en ligne : [3omar.ma](https://3omar.ma)

## Fonctionnalités

- **Brut → Net** : CNSS, AMO, CIMR, IR progressif, frais professionnels, charges de famille, prime d'ancienneté, heures supplémentaires, indemnités exonérées.
- **Net → Brut** : reconstitution du salaire de base à partir d'un net à payer cible, avec les mêmes hypothèses que le mode direct.
- **Coût employeur** : cotisations patronales, coût total et détail complet des retenues, avec leurs références réglementaires.
- **Parcours guidé** : saisie par étapes avec récapitulatif en temps réel.
- **Profils prêts à l'emploi** : profils pédagogiques chargeables en un clic, puis librement modifiables.
- **Comparaison de scénarios** : deux simulations côte à côte, avec écarts absolus et relatifs sur le net, l'IR, les cotisations et le coût employeur.
- **Règles applicables** : chaque simulation suit l'exercice fiscal courant et cite la loi publiée au Bulletin officiel. Consultez les [hypothèses de calcul](docs/CALCUL.md#exercices-fiscaux-281) pour connaître la source et les limites.
- **Partage par lien** : une simulation ou une comparaison se retrouve et se transmet via son URL, sans base de données ; l'URL contient les valeurs saisies, encodées mais non chiffrées.
- **Règles ouvertes** : la page [Règles de calcul](https://3omar.ma/documentation) publie les taux, les plafonds, les textes officiels et la date de vérification de chaque règle.
- **Guides thématiques** : salaire net, coût employeur, CNSS et AMO, prime d'ancienneté, chacun illustré par un exemple calculé et un lien vers le simulateur prérempli.
- **API REST** : endpoints JSON publics sous `/api/v1/` pour intégrer la simulation dans d'autres applications.
- **Interface** : français, anglais, arabe (RTL) et espagnol, mode sombre automatique ou manuel.

La feuille de route est gérée dans les [issues GitHub](https://github.com/Zakmaf/3omar/issues). Les changements de chaque version sont décrits dans l'[historique des versions](docs/RELEASES.md).

## Démarrage rapide

**Développement.** Suivre le [démarrage local avec Docker Compose](docs/DEVELOPPEMENT.md#lancer-lenvironnement) pour accéder au simulateur sur [localhost:49173](http://localhost:49173).

**Production.** Suivre le [démarrage de l’image Docker](docs/DEPLOIEMENT.md#démarrage-rapide) pour choisir une version stable, préparer la clé une seule fois et configurer le reverse proxy.

## Documentation

| Document | Audience |
|----------|----------|
| [Développement](docs/DEVELOPPEMENT.md) | Développeurs : setup local, architecture, tests |
| [Déploiement](docs/DEPLOIEMENT.md) | Ops : image Docker, variables, reverse proxy |
| [Règles de calcul](docs/CALCUL.md) | Développeurs & RH : formules, solver net→brut |
| [API REST](docs/API.md) | Développeurs : endpoints, requêtes, réponses |
| [Internationalisation](docs/I18N.md) | Développeurs : conventions de traduction |
| [UX & accessibilité](docs/UX.md) | Product & design : principes, suivi recommandé |
| [Historique des versions](docs/RELEASES.md) | Tous : notes de chaque release |

## Contribution

Voir [CONTRIBUTING.md](CONTRIBUTING.md) pour les conventions de contribution, le format des commits et des release notes.

Les corrections de calcul doivent inclure un scénario de test reproductible (voir [docs/CALCUL.md](docs/CALCUL.md)).
Les changements visuels doivent respecter la [charte de marque](docs/charte-graphique-editoriale.html).
Pour signaler une vulnérabilité, suivre la procédure décrite dans [SECURITY.md](SECURITY.md).

## Licence

Le code est distribué sous licence [MIT](LICENSE).
Le nom « 3omar », les logos et la charte graphique sont soumis à des conditions distinctes : voir [LICENSE-ASSETS.md](LICENSE-ASSETS.md).
