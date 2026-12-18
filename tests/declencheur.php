<?php
declare(strict_types=1);
// Bonus B : montre le déclencheur avec des INSERT directs. Lancer : php tests/declencheur.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));
$db->exec(file_get_contents(__DIR__ . '/../bonus-declencheur.sql'));

$echecs = 0;
/** Insertion brute, comme le ferait un autre programme : retourne le message d'erreur ou null si acceptée. */
function insererDirect(PDO $db, int $bungalow, string $arrivee, string $depart, string $statut = 'CONFIRMEE'): ?string
{
    try {
        $db->exec("INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
                   VALUES ($bungalow, 'Test', 't@exemple.mg', '$arrivee', '$depart', 2, 0, '$statut', 1, 1, 1, '2026-12-18')");
        return null;
    } catch (PDOException $e) {
        return $e->errorInfo[2] ?? $e->getMessage();
    }
}
function verifier(string $nom, ?string $obtenu, ?string $attendu): void
{
    global $echecs;
    $ok = $obtenu === $attendu;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-62s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $obtenu ?? 'accepté');
}

verifier('INSERT Ylang 16 -> 18 janvier (arrivée le jour d\'un départ)', insererDirect($db, 1, '2027-01-16', '2027-01-18'), null);
verifier('INSERT Ylang 13 -> 15 janvier (nuits communes)',               insererDirect($db, 1, '2027-01-13', '2027-01-15'), 'CHEVAUCHEMENT');
verifier('INSERT identique à une réservation existante',                 insererDirect($db, 1, '2027-01-14', '2027-01-16'), 'CHEVAUCHEMENT');
verifier('INSERT ANNULEE sur une période occupée : accepté',             insererDirect($db, 1, '2027-01-13', '2027-01-15', 'ANNULEE'), null);
verifier('INSERT sur un AUTRE bungalow, mêmes dates : accepté',          insererDirect($db, 3, '2027-01-13', '2027-01-15'), null);

// UPDATE : repasser une réservation annulée à CONFIRMEE alors que la place est prise
$db->exec("UPDATE reservation SET statut = 'ANNULEE' WHERE id = 3");      // libère Ylang 10 -> 14
verifier('(nouvelle réservation sur la place libérée)', insererDirect($db, 1, '2027-01-10', '2027-01-14'), null);
try {
    $db->exec("UPDATE reservation SET statut = 'CONFIRMEE' WHERE id = 3");
    verifier('UPDATE : réactiver la réservation n° 3 (place reprise)', null, 'CHEVAUCHEMENT');
} catch (PDOException $e) {
    verifier('UPDATE : réactiver la réservation n° 3 (place reprise)', $e->errorInfo[2] ?? '', 'CHEVAUCHEMENT');
}

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
