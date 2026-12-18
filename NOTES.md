# Notes du TP : Bungalows de Nosy Be

**Travail individuel (pas de binôme)** : ETU003972
**Groupe / classe :** *(à compléter)*

## Répartition du travail

Le TP prévoit un binôme (personnes A et B). Ce projet est réalisé **seul** : les deux parties de chaque niveau sont faites par la même personne, dans l'ordre du tableau du §1.4. La « relecture croisée » est remplacée par une **relecture personnelle** en fin de niveau (voir `journal/`).

| Niveau | Partie A | Partie B | Fait par |
|---|---|---|---|
| 1 | Validation R1, R3, R4 | Disponibilité R2 | ETU003972 |
| 2 | Saisons, week-end, séjour minimal R5 à R7 | Remises, taxe, acompte R8 à R12 | ETU003972 |
| 3 | Annulation R13, R14 | Réservation sûre R9, R15 | ETU003972 |
| Bonus | A : prochaine arrivée libre | B : déclencheur SQL | ETU003972 |

Un assistant IA a été utilisé et il est déclaré dans `journal/journal-ia-ETU003972.md`.

## Architecture choisie

Les routes de `public/index.php` restent courtes ; les règles de gestion sont dans `src/` (espace de noms `Bungalows`).

| Classe | Rôle |
|---|---|
| `Base` (fourni) | Connexion SQLite ; j'y ai ajouté une attente de 5 s sur le verrou d'écriture |
| `Dates` (fourni) | Lire une date, écart en jours, ajouter des jours, liste des nuits |
| `Validation` | R1, R3, R4 et bungalow inexistant. **Aucun accès à la base** : tout est passé en paramètre (demande, bungalow, date du jour) |
| `Disponibilite` | R2 : **une requête SQL** qui compte les réservations `CONFIRMEE` et les fermetures en conflit, paramètres liés, avec option « ignorer une réservation ». Bonus A : `prochaineArrivee` |
| `Controle` | Enchaîne les contrôles dans l'ordre du §2.4 : validité d'abord ; puis séjour minimal et disponibilité ensemble |
| `Tarif` | Saison de chaque nuit (R5), prix d'une nuit en entiers (R6), séjour minimal (R7) |
| `Clients` | Nombre de séjours terminés d'un client (R9), par courriel et date du jour |
| `Devis` | Calcul complet (R8 à R12). `calculer` est une fonction **pure** (aucune base, aucune horloge) |
| `Annulation` | Pénalité, remboursement, reste dû (R13, R14) et annulation logique |
| `Transaction` | `BEGIN IMMEDIATE` puis `COMMIT` ou `ROLLBACK` dans tous les cas |
| `Reservation` | Contrôles, devis et insertion dans **une seule** transaction (R15) |

Principes : montants en **entiers** (aucun `float`) ; arrondi 0,5 vers le haut par `intdiv(valeur + moitié, diviseur)` ; la **date du jour est toujours un paramètre**, jamais `date()` dans une règle.

Essais automatiques (affichent `OK` ou `ECHEC`) : `php tests/niveau1.php`, `tarif.php`, `devis.php`, `sejour-minimal.php`, `annulation.php`, `reservation.php`, `prochaine-arrivee.php`, `declencheur.php`. Preuve de concurrence : `php concurrence.php`.

## Cas limites repérés (au moins 5)

| N° | Exigence | Cas limite | Décision prise | Comment vérifié |
|---|---|---|---|---|
| 1 | R2 | Départ le jour J et arrivée le jour J (Ylang 14 → 16 janvier puis 16 → 18) | Comparaisons **strictes** (`<` et `>`) : pas de chevauchement | `tests/niveau1.php` : « arrivée le jour d'un départ » accepté |
| 2 | R2 | Fermeture de Vanille du 1er au 8 mars (8 exclu) | La fermeture se comporte comme une réservation, mêmes bornes : départ le 1er accepté, arrivée le 8 acceptée, nuit du 2 refusée | `tests/niveau1.php` (3 essais) |
| 3 | R1 | `2027-02-30` et `2027-2-5` | Lecture **stricte** avec `Dates::lire` : date invalide, et seul ce refus s'affiche | `tests/niveau1.php` et essai `curl` sur `POST /devis` |
| 4 | R3 | 5 enfants = 2,5 places | Arrondi **supérieur** en entiers : `intdiv(enfants + 1, 2)` donne 3 places | Vanille 2 adultes + 5 enfants : refus, 2 + 4 : accepté |
| 5 | R5 | Bornes de saison, fin d'année à cheval sur deux années | Comparaison de « MM-JJ » avec **OU** (`>= 12-15` OU `<= 01-05`) | `tests/tarif.php` : 13 bornes, dont 2028-02-29 |
| 6 | R7 | Séjour 20 → 23 décembre | Haute saison mais pas de Noël : minimum **3** nuits, donc accepté | `tests/sejour-minimal.php` |
| 7 | R9 | Courriel `  FALY@Exemple.MG ` | Normalisé (`LOWER(TRIM())`) des deux côtés : même client | `tests/devis.php`, cas M1 |
| 8 | R9 | Client fidèle, séjour en haute saison | Remise **non applicable** (pourcentage forcé à 0), exemple E | `tests/devis.php` |
| 9 | R12 | Arrivée dans exactement 7 jours, puis 6 jours | 7 jours : acompte 30 % ; 6 jours : net entier (« moins de 7 jours ») | `tests/devis.php`, cas M2 et M3 |
| 10 | R14 | Arrivée le 14 juillet (moyenne) et le 15 (haute), annulées 13 jours avant | Seule la **nuit d'arrivée** décide : 30 % contre 70 % | `tests/annulation.php` |
| 11 | §2.4 | Annuler pendant le séjour (12 janvier, séjour 10 → 14) | Arrivée dépassée : 100 % ; annuler à la date du départ : refus | `tests/annulation.php` |

## Table de décision de l'annulation

Jours entre la date d'annulation et l'**arrivée**. En haute saison (nuit d'**arrivée** à 150 %), les seuils sont doublés.

| Palier | Jours avant l'arrivée, hors haute saison | Jours avant l'arrivée, haute saison | Pénalité (du net) |
|---|---|---|---|
| 1 | 14 ou plus | 28 ou plus | 0 % |
| 2 | 7 à 13 | 14 à 27 | 30 % |
| 3 | 2 à 6 | 4 à 13 | 70 % |
| 4 | 0 ou 1, ou négatif (arrivée dépassée) | 0 à 3, ou négatif | 100 % |

Cas de test déduits (un de chaque côté de chaque seuil) : hors haute saison 14, 13, 7, 6, 2, 1, 0, −3 jours ; haute saison 28, 27, 14, 13, 4, 3, 0, −1 jour. Ensuite : `pénalité = net × % / 100` arrondi, `remboursement = max(0, versé − pénalité)`, `reste dû = max(0, pénalité − versé)`.

Refus : réservation inconnue, déjà annulée, date d'annulation égale ou postérieure au départ.

## Réponses aux questions

**1.** Deux séjours [a1, d1) et [a2, d2) se chevauchent si `a1 < d2 ET a2 < d1`. Tableau : non, oui, oui, oui. Si l'une des deux comparaisons est fausse, un séjour finit avant que l'autre ne commence. Les comparaisons sont strictes, donc un départ et une arrivée le même jour ne se chevauchent pas.

**2.** Un client part à 10 h et le suivant arrive à 14 h le même jour. Le jour du départ n'est pas une nuit : le bungalow est libre le soir même. Refuser cette arrivée laisserait le bungalow vide pour rien.

**3.** « Non cumulable » (R10) : les deux remises existent, mais on n'applique que la plus forte (exemple C : 10 % de durée contre 8 % de fidélité, la fidélité est écartée). « Non applicable » (R9) : la remise n'existe pas du tout dans ce cas, quel que soit le client (exemple E : séjour en haute saison, 0 %).

**4.** La taxe est comptée sur les 7 premières nuits seulement : 2 adultes × 2 000 Ar × 7 nuits = 28 000 Ar, même pour 14 nuits.

**5.** Seule la nuit d'arrivée décide de la saison d'annulation (R14). Arrivée le 14 juillet : saison moyenne, seuils normaux, 13 jours tombent dans « 7 à 13 » : 30 %. Arrivée le 15 juillet : haute saison, seuils doublés, 13 jours tombent dans « 4 à 13 » : 70 %.

**6.** Un `DELETE` effacerait la trace de la réservation : on perdrait la **pénalité** facturée, le **remboursement** versé et la **date d'annulation** (et le montant versé à rembourser). La gérante ne pourrait plus justifier ses comptes ni savoir qu'un client a annulé.

**7.** Séquence qui produit la double réservation (sans verrou) :
1. le client A vérifie : le bungalow est libre ;
2. le client B vérifie : il est encore libre (A n'a rien écrit) ;
3. A insère sa réservation ;
4. B insère la sienne : **deux réservations confirmées** sur les mêmes nuits.

`BEGIN IMMEDIATE` prend le verrou d'écriture **avant** la vérification. B ne peut pas démarrer sa transaction tant que A n'a pas fait `COMMIT` ; quand B passe, sa vérification voit la réservation de A et refuse. `concurrence.php` le montre avec deux connexions.

**Question bonus.** Non, le déclencheur ne rend pas `BEGIN IMMEDIATE` inutile. Le déclencheur rend la double réservation impossible même pour un `INSERT` écrit à la main : c'est la dernière ligne de défense. Mais il ne couvre pas les fermetures, il ne dit au client que « CHEVAUCHEMENT » après coup (le devis a déjà été calculé), et `BEGIN IMMEDIATE` regroupe vérification, calcul et insertion dans un tout cohérent, avec un verrou pris dès le début. Les deux se complètent (défense en profondeur).

## Bogue le plus instructif

**Symptôme.** Un essai qui lève une exception au milieu d'une transaction : la ligne insérée était restée visible et la transaction restait ouverte.
**Cause.** Dans `Transaction::immediate`, j'avais écrit `if ($db->inTransaction()) { ROLLBACK }`. Or `PDO::inTransaction()` ne suit que les transactions ouvertes par `beginTransaction()` : après un `BEGIN IMMEDIATE` écrit à la main, il répond `false`, donc le `ROLLBACK` n'était jamais envoyé et la connexion gardait le verrou.
**Correction.** Envoyer toujours `ROLLBACK` dans le `catch` (dans un `try` pour ignorer l'erreur si la transaction est déjà fermée). Pour que l'essai détecte le bogue, j'ai aussi remplacé `inTransaction()` par un vrai test : tenter un second `BEGIN`.
**Leçon.** Ne pas se fier à l'état affiché par la bibliothèque ; vérifier avec la base elle-même. Un bogue du même genre, plus léger : l'essai « arrivée le jour même » du niveau 1 est devenu faux au niveau 2 (18 → 19 décembre est en haute saison : 3 nuits minimum). J'ai corrigé l'essai et non la règle.

## Captures d'écran

Dans `captures/` : `1-devis.png`, `2-refus.png`, `3-reservation.png`, `4-annulation.png`.
