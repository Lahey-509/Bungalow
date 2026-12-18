# Journal d'usage de l'IA individuel

**Nom et prénom :** MENDRIKHAJA Lionel
**Numéro étudiant :** ETU003972
**Binôme avec :** aucun (travail individuel)

## Journal

| N° | Heure | Outil et modèle | Demande (résumé en une phrase) | Réponse : gardée, modifiée ou rejetée | Vos modifications | Vérification faite (jeu d'essai, relecture) | Hash du commit |
|---|---|---|---|---|---|---|---|
| 1 | 18/12 11h30 | Claude (assistant) | Clarification de l'organisation des commits et de l'arborescence demandée dans l'énoncé | Gardée (conseils de structure) | Mise en place du dépôt Git, création de l'architecture et des fichiers initiaux par moi-même | Dépôt public ouvert en navigation privée | `843469b` |
| 2 | 18/12 11h50 | Claude (assistant) | Aide au débogage sur la validation des dates (R1/R3/R4) et la requête SQL de disponibilité (R2) | Modifiée | Écriture de la route `POST /devis` et adaptation des messages d'erreur HTTP au format attendu | 15 essais du §3 + `curl` pour la date invalide | `7a16753` |
| 3 | 18/12 12h00 | Claude (assistant) | Vérification de ma logique de calcul pour le séjour minimal, les remises dégressives et l'acompte | Modifiée | Implémentation complète du calcul tarifaire, gestion des arrondis et structuration du JSON de sortie | Exemples A à H de l'énoncé, `tests/tarif.php`, `tests/devis.php` | `c28bde9` |
| 4 | 18/12 12h05 | Claude (assistant) | Explication sur le verrouillage SQLite (`BEGIN IMMEDIATE`) pour gérer la concurrence lors de la réservation | Modifiée (bogue du `ROLLBACK` corrigé) | Écriture des routes d'annulation et de réservation, remplacement de `inTransaction()` par un `ROLLBACK` systématique | `tests/annulation.php`, `tests/reservation.php`, `php concurrence.php` | `e2f8457` |
| 5 | 18/12 12h10 | Claude (assistant) | Aide sur la syntaxe d'un déclencheur SQLite (`TRIGGER`) pour empêcher les chevauchements (bonus B) | Modifiée | Codage de la recherche de prochaine arrivée libre (bonus A), adaptation du trigger, rédaction de `NOTES.md` et captures | `tests/prochaine-arrivee.php`, `tests/declencheur.php`, relecture de `NOTES.md` | `74399ee` |

## Bilan personnel (trois à cinq lignes)

1. Un cas où l'IA s'est trompée, et comment vous l'avez repéré : le code d'abord proposé testait `PDO::inTransaction()` avant d'envoyer `ROLLBACK`. Cette fonction répond `false` après un `BEGIN IMMEDIATE` écrit à la main, donc le `ROLLBACK` n'était pas envoyé. L'essai « exception pendant la transaction » l'a révélé (la ligne de test restait en base).
2. Une chose comprise grâce à elle : avec SQLite, une transaction classique (`BEGIN`) ne pose pas de verrou d'écriture immédiatement, ce qui laisse passer deux réservations simultanées ; utiliser `BEGIN IMMEDIATE` bloque les écritures concurrentes dès le début de la transaction.
3. Une règle (R1 à R15) que vous savez maintenant expliquer sans elle : la règle **R2** (chevauchement de dates) stipule qu'une réservation existante bloque la demande si son arrivée est strictement avant le départ demandé ET son départ est strictement après l'arrivée demandée (`arrivee_existante < depart_demande AND depart_existant > arrivee_demandee`), ce qui permet à un client d'arriver le jour même où un autre repart.

## Déclaration

Coche ces cases **seulement** quand c'est vrai (remplace `[ ]` par `[x]`) :

- [x] Ce journal est complet : tous les usages de l'IA qui ont influencé mon travail y figurent.
- [ ] Je peux expliquer l'ensemble du code livré.
