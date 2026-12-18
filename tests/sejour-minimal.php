<?php
declare(strict_types=1);
// Séjour minimal (R7) vu par la chaîne de contrôles complète. Lancer : php tests/sejour-minimal.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Controle;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));

// [arrivée, départ, texte attendu ou null si accepté, libellé]
$essais = [
    ['2027-12-24', '2027-12-27', '5 nuits',  '24 -> 27 décembre : 5 nuits minimum'],
    ['2027-07-14', '2027-07-16', '3 nuits',  '14 -> 16 juillet : 3 nuits minimum'],
    ['2027-12-20', '2027-12-23', null,       '20 -> 23 décembre : accepté'],
    ['2027-02-10', '2027-02-11', null,       '1 nuit hors haute saison : accepté'],
];
$echecs = 0;
foreach ($essais as [$a, $dep, $attendu, $nom]) {
    $d = ['id_bungalow' => 2, 'nom_client' => 'Test', 'email' => 'inconnu@exemple.mg',
          'arrivee' => $a, 'depart' => $dep, 'adultes' => 2, 'enfants' => 0];
    $texte = implode(' | ', Controle::erreurs($db, $d, '2026-12-18'));
    $ok = $attendu === null ? $texte === '' : str_contains($texte, $attendu);
    $echecs += $ok ? 0 : 1;
    printf("%s  %-40s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $texte ?: 'accepté');
}

// §2.4 : séjour minimal ET occupation peuvent s'afficher ensemble.
// On réserve Vanille du 23 au 30 décembre 2027, puis on redemande 1 nuit à Noël :
$db->exec("INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
           VALUES (2, 'Test', 'x@exemple.mg', '2027-12-23', '2027-12-30', 2, 0, 'CONFIRMEE', 1, 1, 1, '2026-12-18')");
$d = ['id_bungalow' => 2, 'nom_client' => 'Test', 'email' => 'inconnu@exemple.mg',
      'arrivee' => '2027-12-25', 'depart' => '2027-12-26', 'adultes' => 2, 'enfants' => 0];
$erreurs = Controle::erreurs($db, $d, '2026-12-18');
$ok = count($erreurs) === 2;
$echecs += $ok ? 0 : 1;
printf("%s  %-40s %s\n", $ok ? 'OK ' : 'ECHEC', 'minimum + occupé affichés ensemble', implode(' | ', $erreurs));

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
