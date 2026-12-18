<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;
use PDOException;

/**
 * Enregistrement d'une réservation (R15 : réservation sûre).
 *
 * Le contrôle de disponibilité et l'insertion se font dans UNE SEULE transaction,
 * ouverte par BEGIN IMMEDIATE (verrou d'écriture pris dès le début). Deux clients
 * simultanés ne peuvent donc pas obtenir le même bungalow.
 */
final class Reservation
{
    /**
     * Refait TOUS les contrôles et le calcul du devis, puis enregistre.
     * L'acompte est enregistré comme somme déjà VERSÉE.
     *
     * @return array{ok: bool, erreurs: string[], id?: int, devis?: array}
     */
    public static function reserver(PDO $db, array $d, string $jour): array
    {
        try {
            return Transaction::immediate($db, function () use ($db, $d, $jour): array {
                // 1. Tous les contrôles (validité, séjour minimal, disponibilité) : DANS le verrou.
                $erreurs = Controle::erreurs($db, $d, $jour);
                if ($erreurs !== []) {
                    return ['ok' => false, 'erreurs' => $erreurs];
                }

                // 2. Le devis, recalculé côté serveur (on ne fait jamais confiance au navigateur).
                $devis = Devis::pourDemande($db, $d, $jour);

                // 3. L'insertion, dans la même transaction que le contrôle.
                $st = $db->prepare(
                    'INSERT INTO reservation
                       (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants,
                        statut, net, taxe, verse, cree_le)
                     VALUES
                       (:b, :nom, :email, :arrivee, :depart, :adultes, :enfants,
                        \'CONFIRMEE\', :net, :taxe, :verse, :cree)'
                );
                $st->execute([
                    ':b' => $d['id_bungalow'], ':nom' => $d['nom_client'], ':email' => $d['email'],
                    ':arrivee' => $d['arrivee'], ':depart' => $d['depart'],
                    ':adultes' => $d['adultes'], ':enfants' => $d['enfants'],
                    ':net' => $devis['net'], ':taxe' => $devis['taxe'],
                    ':verse' => $devis['acompte'], // l'acompte est considéré comme versé
                    ':cree' => $jour,
                ]);

                return ['ok' => true, 'erreurs' => [], 'id' => (int) $db->lastInsertId(), 'devis' => $devis];
            });
        } catch (PDOException $e) {
            // Une autre connexion tient le verrou d'écriture : on refuse proprement (pas de page blanche).
            if (Transaction::estVerrou($e)) {
                return ['ok' => false, 'erreurs' => ['Une autre réservation est en cours d\'enregistrement : réessayez dans un instant.']];
            }
            throw $e;
        }
    }
}
