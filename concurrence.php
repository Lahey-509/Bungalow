<?php
declare(strict_types=1);

/**
 * Preuve de concurrence (R15, Question 7).
 *
 * Deux connexions SQLite sur le MÊME fichier jouent deux clients simultanés.
 *   (a) sans verrou : vérification puis insertion -> la double réservation passe ;
 *   (b) avec BEGIN IMMEDIATE (Reservation::reserver) : la seconde demande est refusée
 *       tant que la première est en cours, puis refusée pour « occupé » une fois finie.
 *
 * Lancer :  php concurrence.php
 */
require __DIR__ . '/vendor/autoload.php';

use Bungalows\Disponibilite;
use Bungalows\Reservation;

/** Ouvre une connexion SQLite sur le fichier, SANS attente : un verrou refusé échoue tout de suite. */
function connexion(string $fichier): PDO
{
    $db = new PDO('sqlite:' . $fichier);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->setAttribute(PDO::ATTR_TIMEOUT, 0); // pas d'attente : on veut VOIR le refus
    return $db;
}

/** Fichier de base neuf (schéma + données de démonstration), dans le dossier temporaire. */
function baseNeuve(): string
{
    $fichier = sys_get_temp_dir() . '/concurrence-' . uniqid() . '.sqlite';
    $db = new PDO('sqlite:' . $fichier);
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $db->exec(file_get_contents(__DIR__ . '/seed.sql'));
    return $fichier;
}

/** Nombre de réservations confirmées de Vanille qui touchent l'été 2027 (relu sur une connexion neuve). */
function nombreDeReservations(string $fichier): int
{
    return (int) connexion($fichier)->query(
        "SELECT COUNT(*) FROM reservation WHERE id_bungalow = 2 AND statut = 'CONFIRMEE' AND arrivee = '2027-08-10'"
    )->fetchColumn();
}

/** Insertion brute d'une réservation Vanille du 10 au 15 août 2027. */
function inserer(PDO $db, string $nom): void
{
    $st = $db->prepare(
        "INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
         VALUES (2, :nom, :mail, '2027-08-10', '2027-08-15', 2, 0, 'CONFIRMEE', 1458000, 20000, 438000, '2026-12-18')"
    );
    $st->execute([':nom' => $nom, ':mail' => strtolower($nom) . '@exemple.mg']);
}

$jour = '2026-12-18';
$demande = fn (string $nom): array => [
    'id_bungalow' => 2, 'nom_client' => $nom, 'email' => strtolower($nom) . '@exemple.mg',
    'arrivee' => '2027-08-10', 'depart' => '2027-08-15', 'adultes' => 2, 'enfants' => 0,
];

echo "=== (a) SANS verrou : vérifier, puis insérer ===\n";
$fichier = baseNeuve();
$A = connexion($fichier);
$B = connexion($fichier);

// Séquence qui produit la double réservation (entrelacement des deux clients) :
$libreA = (new Disponibilite($A))->estLibre(2, '2027-08-10', '2027-08-15');   // 1. A vérifie : libre
$libreB = (new Disponibilite($B))->estLibre(2, '2027-08-10', '2027-08-15');   // 2. B vérifie : libre aussi (A n'a encore rien écrit)
echo 'A voit le bungalow libre : ' . ($libreA ? 'oui' : 'non') . "\n";
echo 'B voit le bungalow libre : ' . ($libreB ? 'oui' : 'non') . "\n";
if ($libreA) {
    inserer($A, 'Rakoto');                                                    // 3. A insère
}
if ($libreB) {
    inserer($B, 'Rasoa');                                                     // 4. B insère aussi : DOUBLE RÉSERVATION
}
$n = nombreDeReservations($fichier);
echo "Réservations CONFIRMEE de Vanille du 10 au 15 août 2027 : $n  -> " . ($n > 1 ? "DOUBLE RÉSERVATION (le problème est prouvé)\n" : "pas de problème ?!\n");
$resultatA = $n > 1;
unset($A, $B);
unlink($fichier);

echo "\n=== (b) AVEC BEGIN IMMEDIATE (Reservation::reserver) ===\n";
$fichier = baseNeuve();
$A = connexion($fichier);
$B = connexion($fichier);

// A commence sa réservation : BEGIN IMMEDIATE prend le verrou d'écriture, puis A vérifie la disponibilité.
$A->exec('BEGIN IMMEDIATE');
$libreA = (new Disponibilite($A))->estLibre(2, '2027-08-10', '2027-08-15');
echo 'A (transaction en cours) voit le bungalow libre : ' . ($libreA ? 'oui' : 'non') . "\n";

// Pendant ce temps, B essaie de réserver avec la méthode protégée : le verrou est refusé.
$rB = Reservation::reserver($B, $demande('Rasoa'), $jour);
echo 'B demande pendant que A est en cours -> ' . ($rB['ok'] ? 'ACCEPTÉ (anormal)' : 'REFUSÉ : ' . $rB['erreurs'][0]) . "\n";
$refusePendant = !$rB['ok'];

// A termine : il insère et valide.
inserer($A, 'Rakoto');
$A->exec('COMMIT');
echo "A a inséré et validé (COMMIT).\n";

// B réessaie : le verrou est libre, mais le bungalow est maintenant occupé.
$rB2 = Reservation::reserver($B, $demande('Rasoa'), $jour);
echo 'B réessaie après le COMMIT de A -> ' . ($rB2['ok'] ? 'ACCEPTÉ (anormal)' : 'REFUSÉ : ' . $rB2['erreurs'][0]) . "\n";
$refuseApres = !$rB2['ok'];

$n = nombreDeReservations($fichier);
echo "Réservations CONFIRMEE de Vanille du 10 au 15 août 2027 : $n  -> " . ($n === 1 ? "une seule : pas de double réservation\n" : "PROBLÈME\n");
$resultatB = $refusePendant && $refuseApres && $n === 1;
unset($A, $B);
unlink($fichier);

echo "\n=== Bilan ===\n";
echo '(a) sans verrou, double réservation obtenue : ' . ($resultatA ? 'OUI' : 'NON') . "\n";
echo '(b) avec BEGIN IMMEDIATE, seconde demande refusée : ' . ($resultatB ? 'OUI' : 'NON') . "\n";
exit($resultatA && $resultatB ? 0 : 1);
