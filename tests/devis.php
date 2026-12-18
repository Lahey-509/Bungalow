<?php
declare(strict_types=1);
// Essais du devis complet : exemples A à H de l'énoncé (§4). Lancer : php tests/devis.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Devis;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));

// [nom, bungalow, arrivée, départ, courriel, adultes, enfants, jour,
//  nuits, sous-total, type de remise, remise, net, taxe, acompte]
$cas = [
 ['A',  2, '2027-02-04', '2027-02-07', 'inconnu@exemple.mg', 2, 0, '2026-12-18', 3,  612000, 'aucune',       0,      612000,  12000, 184000],
 ['B',  2, '2027-02-08', '2027-02-15', 'inconnu@exemple.mg', 2, 0, '2026-12-18', 7, 1332000, 'longue durée', 133200, 1198800, 28000, 360000],
 ['C',  2, '2027-02-08', '2027-02-15', 'faly@exemple.mg',    2, 0, '2026-12-18', 7, 1332000, 'longue durée', 133200, 1198800, 28000, 360000],
 ['D',  2, '2027-02-08', '2027-02-13', 'faly@exemple.mg',    3, 1, '2026-12-18', 5,  936000, 'fidélité',      74880,  861120, 30000, 259000],
 ['D2', 2, '2027-02-08', '2027-02-13', 'rakoto@exemple.mg',  2, 0, '2026-12-18', 5,  936000, 'fidélité',      46800,  889200, 20000, 267000],
 ['E',  2, '2027-07-13', '2027-07-18', 'faly@exemple.mg',    2, 0, '2026-12-18', 5, 1350000, 'aucune',            0, 1350000, 20000, 405000],
 ['F',  3, '2027-03-01', '2027-03-15', 'inconnu@exemple.mg', 2, 0, '2026-12-18', 14, 3700000, 'longue durée', 555000, 3145000, 28000, 944000],
 ['G',  3, '2027-03-01', '2027-03-11', 'inconnu@exemple.mg', 2, 0, '2027-02-26', 10, 2600000, 'longue durée', 260000, 2340000, 28000, 2340000],
 ['H',  2, '2027-12-28', '2028-01-03', 'inconnu@exemple.mg', 2, 2, '2026-12-18', 6, 1728000, 'aucune',            0, 1728000, 24000, 519000],
 // Cas limites supplémentaires
 ['M1 courriel en majuscules et espaces', 2, '2027-02-08', '2027-02-13', '  FALY@Exemple.MG ', 3, 1, '2026-12-18', 5, 936000, 'fidélité', 74880, 861120, 30000, 259000],
 ['M2 arrivée dans exactement 7 jours: 30 %', 2, '2027-02-04', '2027-02-07', 'inconnu@exemple.mg', 2, 0, '2027-01-28', 3, 612000, 'aucune', 0, 612000, 12000, 184000],
 ['M3 arrivée dans 6 jours : net entier',  2, '2027-02-04', '2027-02-07', 'inconnu@exemple.mg', 2, 0, '2027-01-29', 3, 612000, 'aucune', 0, 612000, 12000, 612000],
];

$echecs = 0;
foreach ($cas as [$nom, $b, $a, $dep, $mail, $ad, $en, $jour, $nuits, $sous, $type, $remise, $net, $taxe, $acompte]) {
    $prixBase = (int) $db->query("SELECT prix_base FROM bungalow WHERE id = $b")->fetchColumn();
    $d = ['id_bungalow' => $b, 'email' => $mail, 'arrivee' => $a, 'depart' => $dep, 'adultes' => $ad, 'enfants' => $en];
    $v = Devis::pourDemande($db, $d, $jour);
    $obtenu = [$v['nuits'], $v['sous_total'], $v['remise_type'], $v['remise'], $v['net'], $v['taxe'], $v['acompte']];
    $attendu = [$nuits, $sous, $type, $remise, $net, $taxe, $acompte];
    $ok = $obtenu === $attendu && $v['total'] === $net + $taxe;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-40s net %9d  taxe %6d  acompte %9d\n", $ok ? 'OK ' : 'ECHEC', $nom, $v['net'], $v['taxe'], $v['acompte']);
    if (!$ok) {
        echo '      obtenu  ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n      attendu " . json_encode($attendu, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

// R10 : durée 10 % contre fidélité 8 % -> la plus forte (durée) est retenue, sans cumul.
// (Avec les barèmes actuels, une égalité exacte de pourcentage ne peut pas se produire ;
//  le code prévoit quand même « durée » en cas d'égalité.)
$egalite = Devis::calculer(180000, ['arrivee' => '2027-02-08', 'depart' => '2027-02-15', 'adultes' => 2], '2026-12-18', 5);
$ok = $egalite['remise_type'] === 'longue durée' && $egalite['remise_pourcentage'] === 10;
$echecs += $ok ? 0 : 1;
printf("%s  %-40s %s\n", $ok ? 'OK ' : 'ECHEC', 'R10 la plus forte l\'emporte', $egalite['remise_type']);

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
