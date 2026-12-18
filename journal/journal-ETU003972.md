# Journal de bord individuel

**Nom et prénom :** MENDRIKHAJA Lionel
**Numéro étudiant :** ETU003972
**Binôme avec :** aucun (travail individuel)

Les hashs et les heures sont ceux de mes commits (`git log --oneline`), visibles dans l'historique du dépôt public.

## Journal

| N° | Date et heure | Niveau | Tâche réalisée | Hash du commit | Jeu d'essai vérifié | Remarque |
|---|---|---|---|---|---|---|
| 1 | 18/12 13h31 | 1 | Validation de la demande (R1, R3, R4) | `5dd5a5f` | Lu avec les essais du niveau 1 (lancés à l'étape 3) | Classe sans accès à la base : tout passe en paramètre |
| 2 | 18/12 13h37 | 1 | Disponibilité (R2), une requête SQL | `2ea0d0d` | Tableau de chevauchement fait à la main (4 cas) | Deux comparaisons strictes ; paramètre pour ignorer une réservation |
| 3 | 18/12 13h37 | 1 | Route `POST /devis`, chaîne de contrôles | `7a16753` | 15 essais du §3 + 3 cas limites ; date invalide testée avec `curl` | Tous réussis |
| 4 | 18/12 14h46 | 2 | Saisons, week-end, prix d'une nuit, séjour minimal (R5 à R7) | `79c2e68` | `tests/tarif.php` : 3 prix de l'énoncé, 13 bornes, arrondis, 7 séjours minimaux | Haute saison de fin d'année : `OU`, pas `ET` |
| 5 | 18/12 14h47 | 2 | Remises, taxe, acompte (R8 à R12) | `893b122` | `tests/devis.php` : exemples A, B, C, D, D2, E, F, G, H + 3 cas limites | Calcul en entiers, aucun `float` |
| 6 | 18/12 14h48 | 2 | Séjour minimal dans les contrôles, devis affiché | `c28bde9` | `tests/niveau1.php` et `tests/sejour-minimal.php` | L'essai « arrivée le jour même » du niveau 1 est devenu faux (haute saison : 3 nuits) : essai corrigé |
| 7 | 18/12 16h12 | 3 | Annulation (R13, R14), suppression logique | `9405547` | `tests/annulation.php` : 7 cas de l'énoncé, seuils exacts, refus | Seule la nuit d'arrivée décide de la haute saison |
| 8 | 18/12 16h12 | 3 | Réservation dans une transaction `BEGIN IMMEDIATE` (R9, R15) | `9242bdc` | `tests/reservation.php` | Bogue : `inTransaction()` renvoyait `false`, le `ROLLBACK` n'était pas envoyé (voir `NOTES.md`) |
| 9 | 18/12 16h13 | 3 | Script `concurrence.php` | `e2f8457` | `php concurrence.php` : (a) 2 réservations, (b) la seconde refusée | |
| 10 | 18/12 16h17 | Bonus | Prochaine arrivée libre | `bf1341e` | `tests/prochaine-arrivee.php` | |
| 11 | 18/12 16h17 | Bonus | Déclencheur SQL | `ec820b8` | `tests/declencheur.php` : INSERT directs accepté / refusé | |
| 12 | 18/12 16h17 | Fin | `NOTES.md` et 4 captures | `74399ee` | Relecture des réponses aux questions 1 à 7 | |

## Relectures croisées

Travail **individuel** : il n'y a pas de binôme. À la place, j'ai relu mon propre code à la fin de chaque niveau.

| Niveau | Hash relu | Remarque faite à l'autre | Suite donnée (hash) |
|---|---|---|---|
| 1 | `7a16753` | (relecture personnelle) Validation sans accès à la base, bonne séparation. À surveiller : un essai du niveau 1 dépend de la date du jour simulée | `c28bde9` |
| 2 | `c28bde9` | (relecture personnelle) Les seuils 7, 14 et 5, 8 sont écrits en dur dans `Devis` : acceptable ici, à mettre en constantes si les règles changent | aucune |
| 3 | `e2f8457` | (relecture personnelle) Le `ROLLBACK` doit toujours être envoyé : corrigé avant le commit de la réservation | `9242bdc` |

## Étiquettes de fin de niveau posées par moi

| Niveau | Étiquette Git | Hash |
|---|---|---|
| 1 | `niveau-1` | `7a16753` |
| 2 | `niveau-2` | `c28bde9` |
| 3 | `niveau-3` | `e2f8457` |
