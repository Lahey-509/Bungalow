<?php
declare(strict_types=1);
// Essais de la réservation sûre (R9, R15) et du cycle réserver / annuler. Lancer : php tests/reservation.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Annulation;
use Bungalows\Base;
use Bungalows\Clients;
use Bungalows\Reservation;

$echecs = 0;
function verifier(string $nom, mixed $obtenu, mixed $attendu): void
{
    global $echecs;
    $ok = $obtenu === $attendu;
    $echecs += $ok ? 0 : 1;
    printf("%s  %-58s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $ok ? '' : json_encode($obtenu, JSON_UNESCAPED_UNICODE) . ' au lieu de ' . json_encode($attendu));
}
/** Vrai si une transaction est encore ouverte sur cette connexion (on essaie d'en ouvrir une autre). */
function transactionOuverte(PDO $db): bool
{
    try {
        $db->exec('BEGIN');
    } catch (PDOException) {
        return true; // « cannot start a transaction within a transaction »
    }
    $db->exec('ROLLBACK');
    return false;
}
function demande(array $surcharge = []): array
{
    return $surcharge + ['id_bungalow' => 2, 'nom_client' => 'Inconnu', 'email' => 'inconnu@exemple.mg',
                         'arrivee' => '2027-08-10', 'depart' => '2027-08-15', 'adultes' => 2, 'enfants' => 0];
}

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));
$jour = '2026-12-18';

// Réservation haute saison de l'énoncé : net 1 458 000, taxe 20 000, acompte versé 438 000
$r = Reservation::reserver($db, demande(), $jour);
verifier('réservation acceptée', $r['ok'], true);
$ligne = $db->query('SELECT net, taxe, verse, statut, cree_le FROM reservation WHERE id = ' . (int) $r['id'])->fetch();
verifier('enregistré : net, taxe, versé, statut, date', array_values($ligne), [1458000, 20000, 438000, 'CONFIRMEE', $jour]);
verifier('transaction fermée après succès', transactionOuverte($db), false);

// Même séjour une 2e fois : refusé (bungalow occupé)
$r2 = Reservation::reserver($db, demande(), $jour);
verifier('même séjour redemandé : refusé', [$r2['ok'], str_contains($r2['erreurs'][0], 'occupé')], [false, true]);
verifier('transaction fermée après refus', transactionOuverte($db), false);
verifier('une seule ligne enregistrée', (int) $db->query("SELECT COUNT(*) FROM reservation WHERE arrivee = '2027-08-10'")->fetchColumn(), 1);

// Demande invalide : refusée, rien d'enregistré
$r3 = Reservation::reserver($db, demande(['adultes' => 0]), $jour);
verifier('demande invalide : refusée', $r3['ok'], false);

// Annulation, puis la MÊME réservation est de nouveau acceptée
$a = Annulation::annuler($db, (int) $r['id'], '2027-07-28');
verifier('annulation du 28 juillet : pénalité 70 %', $a['calcul']['penalite'], 1020600);
$r4 = Reservation::reserver($db, demande(), $jour);
verifier('recréer la même réservation après annulation', $r4['ok'], true);

// Séjours terminés (R9) : annulé ou futur ne comptent pas
verifier('Faly : 5 séjours terminés (le séjour de février 2027 est futur)', Clients::sejoursTermines($db, 'faly@exemple.mg', $jour), 5);
verifier('Faly à une date où un séjour n\'est pas fini (2026-09-09)', Clients::sejoursTermines($db, 'faly@exemple.mg', '2026-09-09'), 4);

// Exception pendant la transaction : ROLLBACK, la transaction est bien fermée
try {
    Bungalows\Transaction::immediate($db, function () use ($db) {
        $db->exec("INSERT INTO bungalow (id, nom, capacite, prix_base) VALUES (99, 'Test', 2, 1)");
        throw new RuntimeException('panne simulée');
    });
} catch (RuntimeException) {
    // l'exception est relancée par Transaction::immediate, après le ROLLBACK
}
verifier('exception : ROLLBACK, transaction fermée', [transactionOuverte($db), (int) $db->query('SELECT COUNT(*) FROM bungalow WHERE id = 99')->fetchColumn()], [false, 0]);

echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
