<?php
declare(strict_types=1);
// Bonus A : prochaine arrivée libre. Lancer : php tests/prochaine-arrivee.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Disponibilite;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));
$dispo = new Disponibilite($db);

$echecs = 0;
function verifier(string $nom, ?string $obtenu, ?string $attendu): void
{
    global $echecs;
    $ok = $obtenu === $attendu;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-60s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $obtenu ?? 'aucune');
}
verifier('Ylang, 2 nuits depuis le 10 janvier 2027 -> 16 janvier', $dispo->prochaineArrivee(1, 2, '2027-01-10'), '2027-01-16');
verifier('Ylang, 2 nuits depuis le 2 janvier -> 2 janvier (2 -> 4 libre)', $dispo->prochaineArrivee(1, 2, '2027-01-02'), '2027-01-02');
verifier('Ylang, 8 nuits depuis le 2 janvier -> 2 janvier (2 -> 10 juste libre)', $dispo->prochaineArrivee(1, 8, '2027-01-02'), '2027-01-02');
verifier('Ylang, 9 nuits depuis le 2 janvier -> 16 janvier', $dispo->prochaineArrivee(1, 9, '2027-01-02'), '2027-01-16');
verifier('Vanille, 3 nuits depuis le 27 février -> 8 mars (fermeture)', $dispo->prochaineArrivee(2, 3, '2027-02-27'), '2027-03-08');
verifier('Vanille, 3 nuits depuis le 27 février, horizon 0 -> aucune', $dispo->prochaineArrivee(2, 3, '2027-02-27', 0), null);
// Aucune date libre : le bungalow est fermé presque toujours
$db->exec("INSERT INTO fermeture (id_bungalow, debut, fin, motif) VALUES (3, '2027-01-01', '2029-01-01', 'Test')");
verifier('Baobab fermé 2 ans : aucune date dans l\'année', $dispo->prochaineArrivee(3, 2, '2027-06-01'), null);
echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
