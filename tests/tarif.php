<?php
declare(strict_types=1);
// Essais du prix d'une nuit, des saisons et du séjour minimal. Lancer : php tests/tarif.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Dates;
use Bungalows\Tarif;

$echecs = 0;
function verifier(string $nom, mixed $obtenu, mixed $attendu): void
{
    global $echecs;
    $ok = $obtenu === $attendu;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-52s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $ok ? '' : "obtenu " . var_export($obtenu, true) . ", attendu " . var_export($attendu, true));
}

// Prix d'une nuit (Vanille, 180 000 Ar) : exemples de l'énoncé
verifier('jeudi 2027-02-04', Tarif::prixNuit(180000, '2027-02-04'), 180000);
verifier('vendredi 2027-02-05 (week-end)', Tarif::prixNuit(180000, '2027-02-05'), 216000);
verifier('vendredi 2027-07-16 (haute x week-end)', Tarif::prixNuit(180000, '2027-07-16'), 324000);

// Bornes de saison (incluses)
$bornes = [
    '2027-01-05' => 150, '2027-01-06' => 100, '2027-04-30' => 100, '2027-05-01' => 120,
    '2027-07-14' => 120, '2027-07-15' => 150, '2027-09-15' => 150, '2027-09-16' => 120,
    '2027-11-30' => 120, '2027-12-01' => 100, '2027-12-14' => 100, '2027-12-15' => 150,
    '2028-02-29' => 100, // année bissextile
];
foreach ($bornes as $nuit => $attendu) {
    verifier("saison de $nuit", Tarif::saison($nuit), $attendu);
}

// Arrondi à l'entier le plus proche, 0,5 vers le haut
verifier('arrondi 1 Ar x 150 % x 120 % = 1,8 -> 2', Tarif::prixNuit(1, '2027-07-16'), 2);
verifier('arrondi 1 Ar x 120 % = 1,2 -> 1', Tarif::prixNuit(1, '2027-05-04'), 1);
verifier('arrondi 5 Ar x 150 % = 7,5 -> 8 (0,5 vers le haut)', Tarif::prixNuit(5, '2027-07-20'), 8);

// Séjour minimal (Vanille, client inconnu)
verifier('24 -> 27 déc. : 5 nuits', Tarif::sejourMinimal(Dates::nuits('2027-12-24', '2027-12-27')), 5);
verifier('14 -> 16 juil. : 3 nuits (la nuit du 15 est haute)', Tarif::sejourMinimal(Dates::nuits('2027-07-14', '2027-07-16')), 3);
verifier('20 -> 23 déc. : 3 nuits (haute saison, pas de Noël)', Tarif::sejourMinimal(Dates::nuits('2027-12-20', '2027-12-23')), 3);
verifier('10 -> 11 févr. : 1 nuit', Tarif::sejourMinimal(Dates::nuits('2027-02-10', '2027-02-11')), 1);
verifier('31 déc. -> 2 janv. : 5 nuits', Tarif::sejourMinimal(Dates::nuits('2027-12-31', '2028-01-02')), 5);
verifier('1er -> 3 janv. : nuit du 1er incluse -> 5', Tarif::sejourMinimal(Dates::nuits('2028-01-01', '2028-01-03')), 5);
verifier('2 -> 4 janv. : seulement haute saison -> 3', Tarif::sejourMinimal(Dates::nuits('2028-01-02', '2028-01-04')), 3);

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
