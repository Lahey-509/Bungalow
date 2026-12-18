<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Annulation d'une réservation (R13, R14).
 *
 * Table de décision (jours entre la date d'annulation et l'ARRIVÉE) :
 *
 *   pénalité | hors haute saison | haute saison (nuit d'arrivée à 150 %)
 *   ---------+-------------------+--------------------------------------
 *      0 %   |   14 jours ou +   |   28 jours ou +
 *     30 %   |   7 à 13          |   14 à 27
 *     70 %   |   2 à 6           |   4 à 13
 *    100 %   |   0 ou 1, ou < 0  |   0 à 3, ou < 0 (arrivée dépassée)
 */
final class Annulation
{
    /**
     * Pourcentage de pénalité. Seule la NUIT D'ARRIVÉE décide de la haute saison (R14),
     * pas le reste du séjour. En haute saison, les seuils sont doublés.
     */
    public static function pourcentagePenalite(int $joursAvantArrivee, string $arrivee): int
    {
        $haute = Tarif::estHauteSaison($arrivee);
        // Seuils [0 %, 30 %, 70 %] : jours à partir desquels le palier s'applique.
        [$seuil0, $seuil30, $seuil70] = $haute ? [28, 14, 4] : [14, 7, 2];

        if ($joursAvantArrivee >= $seuil0) {
            return 0;
        }
        if ($joursAvantArrivee >= $seuil30) {
            return 30;
        }
        if ($joursAvantArrivee >= $seuil70) {
            return 70;
        }
        return 100; // dernier palier, y compris si l'arrivée est dépassée (jours négatifs)
    }

    /**
     * Calcule pénalité, remboursement et reste dû. Fonction PURE (aucune base, aucune horloge).
     *
     * @return array{jours: int, pourcentage: int, penalite: int, remboursement: int, reste_du: int}
     */
    public static function calculer(int $net, int $verse, string $arrivee, string $jourAnnulation): array
    {
        $jours = Dates::ecartJours($jourAnnulation, $arrivee);
        $pct = self::pourcentagePenalite($jours, $arrivee);
        $penalite = Devis::appliquerPourcentage($net, $pct); // arrondi 0,5 vers le haut, en entiers
        return [
            'jours' => $jours,
            'pourcentage' => $pct,
            'penalite' => $penalite,
            'remboursement' => max(0, $verse - $penalite),
            'reste_du' => max(0, $penalite - $verse),
        ];
    }

    /**
     * Annule la réservation $id à la date $jour. Suppression LOGIQUE : la ligne reste,
     * son statut devient ANNULEE, et pénalité / remboursement / date sont enregistrés.
     *
     * @return array{ok: bool, erreurs: string[], calcul?: array}
     */
    public static function annuler(PDO $db, int $id, string $jour): array
    {
        if (Dates::lire($jour) === null) {
            return ['ok' => false, 'erreurs' => ['La date d\'annulation est invalide.']];
        }

        // Lecture et mise à jour dans la MÊME transaction : on ne peut pas annuler deux fois.
        return Transaction::immediate($db, function () use ($db, $id, $jour): array {
            $st = $db->prepare('SELECT * FROM reservation WHERE id = :id');
            $st->execute([':id' => $id]);
            $r = $st->fetch();

            if (!$r) {
                return ['ok' => false, 'erreurs' => ['Réservation inconnue.']];
            }
            if ($r['statut'] === 'ANNULEE') {
                return ['ok' => false, 'erreurs' => ['Cette réservation est déjà annulée.']];
            }
            if ($jour >= $r['depart']) {
                return ['ok' => false, 'erreurs' => ['Séjour terminé : on ne peut plus l\'annuler (date d\'annulation égale ou postérieure au départ).']];
            }

            $calcul = self::calculer((int) $r['net'], (int) $r['verse'], $r['arrivee'], $jour);
            $up = $db->prepare(
                'UPDATE reservation
                    SET statut = \'ANNULEE\', penalite = :p, remboursement = :r, annulee_le = :j
                  WHERE id = :id'
            );
            $up->execute([':p' => $calcul['penalite'], ':r' => $calcul['remboursement'], ':j' => $jour, ':id' => $id]);

            return ['ok' => true, 'erreurs' => [], 'calcul' => $calcul];
        });
    }
}
