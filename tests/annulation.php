<?php
declare(strict_types=1);
// Essais de l'annulation (R13, R14) : jeux d'essai du §5. Lancer : php tests/annulation.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Annulation;
use Bungalows\Base;

$echecs = 0;
function verifier(string $nom, mixed $obtenu, mixed $attendu): void
{
    global $echecs;
    $ok = $obtenu === $attendu;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-56s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $ok ? '' : json_encode($obtenu) . ' au lieu de ' . json_encode($attendu));
}
/** Base neuve avec les données de démonstration. */
function neuve(): PDO
{
    $db = Base::enMemoire();
    $db->exec(file_get_contents(__DIR__ . '/../seed.sql'));
    return $db;
}
/** Annule et retourne [pénalité, remboursement, reste dû] (ou le premier refus). */
function annuler(PDO $db, int $id, string $jour): array
{
    $r = Annulation::annuler($db, $id, $jour);
    return $r['ok'] ? [$r['calcul']['penalite'], $r['calcul']['remboursement'], $r['calcul']['reste_du']] : [$r['erreurs'][0]];
}

// Rakoto, Ylang du 10 au 14 janvier 2027 (n° 3 dans le jeu de démonstration) : net 456 000, versé 137 000
verifier('14 jours avant : 0 %',                annuler(neuve(), 3, '2026-12-27'), [0, 137000, 0]);
verifier('7 jours avant : 30 % = 136 800',      annuler(neuve(), 3, '2027-01-03'), [136800, 200, 0]);
verifier('5 jours avant : 70 % = 319 200',      annuler(neuve(), 3, '2027-01-05'), [319200, 0, 182200]);

// Haute saison : Vanille du 10 au 15 août 2027, net 1 458 000, versé 438 000 (inséré directement)
function hauteSaison(): PDO
{
    $db = neuve();
    $db->exec("INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
               VALUES (2, 'Inconnu', 'inconnu@exemple.mg', '2027-08-10', '2027-08-15', 2, 0, 'CONFIRMEE', 1458000, 20000, 438000, '2026-12-18')");
    return $db; // la réservation porte le n° 11
}
verifier('haute saison, 28 jours : 0 %',        annuler(hauteSaison(), 11, '2027-07-13'), [0, 438000, 0]);
verifier('haute saison, 13 jours : 70 %',       annuler(hauteSaison(), 11, '2027-07-28'), [1020600, 0, 582600]);
verifier('haute saison, 4 jours : 70 %',        annuler(hauteSaison(), 11, '2027-08-06'), [1020600, 0, 582600]);
verifier('haute saison, 3 jours : 100 %',       annuler(hauteSaison(), 11, '2027-08-07'), [1458000, 0, 1020000]);

// Seuils exacts (arrivée hors haute saison : 2027-02-10)
foreach ([[14, 0], [13, 30], [7, 30], [6, 70], [2, 70], [1, 100], [0, 100], [-3, 100]] as [$jours, $pct]) {
    verifier("hors haute saison, $jours jour(s) : $pct %", Annulation::pourcentagePenalite($jours, '2027-02-10'), $pct);
}
// Seuils exacts en haute saison (arrivée 2027-08-10)
foreach ([[28, 0], [27, 30], [14, 30], [13, 70], [4, 70], [3, 100], [0, 100], [-1, 100]] as [$jours, $pct]) {
    verifier("haute saison, $jours jour(s) : $pct %", Annulation::pourcentagePenalite($jours, '2027-08-10'), $pct);
}

// R14 : seule la nuit d'ARRIVÉE compte. Arrivée le 14 juillet (moyenne) : seuils normaux, 13 jours -> 30 %
// Arrivée le 15 juillet (haute) : seuils doublés, 13 jours -> 70 %   (Question 5)
verifier('arrivée 14 juillet, 13 jours : 30 % (moyenne)', Annulation::pourcentagePenalite(13, '2027-07-14'), 30);
verifier('arrivée 15 juillet, 13 jours : 70 % (haute)',   Annulation::pourcentagePenalite(13, '2027-07-15'), 70);
// Séjour qui SORT de la haute saison (arrivée 4 sept., fin après le 15) : seule l'arrivée compte
verifier('arrivée 14 sept. : seuils hautes (28 j -> 0 %)',  Annulation::pourcentagePenalite(28, '2027-09-14'), 0);
verifier('arrivée 16 sept. : seuils normaux (14 j -> 0 %)', Annulation::pourcentagePenalite(14, '2027-09-16'), 0);

// Arrondi : 0,5 vers le haut (net 1 001, 30 % = 300,3 -> 300 ; net 1 005, 30 % = 301,5 -> 302)
verifier('arrondi 300,3 -> 300', Annulation::calculer(1001, 0, '2027-02-10', '2027-02-01')['penalite'], 300);
verifier('arrondi 301,5 -> 302', Annulation::calculer(1005, 0, '2027-02-10', '2027-02-01')['penalite'], 302);

// Refus
$db = neuve();
verifier('annulation normale acceptée', annuler($db, 3, '2027-01-03')[0], 136800);
verifier('déjà annulée : refus',        annuler($db, 3, '2027-01-04'), ['Cette réservation est déjà annulée.']);
verifier('réservation inconnue : refus', annuler(neuve(), 999, '2027-01-01'), ['Réservation inconnue.']);
verifier('date = départ : refus (terminé)', str_starts_with(annuler(neuve(), 3, '2027-01-14')[0], 'Séjour terminé') , true);
verifier('date après le départ : refus',    str_starts_with(annuler(neuve(), 3, '2027-02-01')[0], 'Séjour terminé') , true);
verifier('date invalide : refus',           annuler(neuve(), 3, '2027-02-30'), ['La date d\'annulation est invalide.']);
// Pendant le séjour (arrivée dépassée mais départ pas encore atteint) : 100 %
verifier('séjour en cours (12 janvier) : 100 %', annuler(neuve(), 3, '2027-01-12'), [456000, 0, 319000]);

// Suppression LOGIQUE : la ligne reste, avec statut, pénalité, remboursement et date
$db = neuve();
annuler($db, 3, '2027-01-03');
$ligne = $db->query('SELECT statut, penalite, remboursement, annulee_le FROM reservation WHERE id = 3')->fetch();
verifier('la ligne reste (ANNULEE + pénalité + date)', array_values($ligne), ['ANNULEE', 136800, 200, '2027-01-03']);

// Une réservation annulée ne bloque plus le bungalow
$libre = (new Bungalows\Disponibilite($db))->estLibre(1, '2027-01-10', '2027-01-14');
verifier('Ylang 10 -> 14 janvier libre après annulation', $libre, true);

// R9 : un séjour annulé ne compte pas comme terminé
$db = neuve();
$db->exec("UPDATE reservation SET statut = 'ANNULEE' WHERE email = 'rakoto@exemple.mg' AND depart = '2026-03-05'");
verifier('séjour annulé non compté (Rakoto : 1 au lieu de 2)', Bungalows\Clients::sejoursTermines($db, 'rakoto@exemple.mg', '2026-12-18'), 1);

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
