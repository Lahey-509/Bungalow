<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Disponibilité d'un bungalow (R2).
 *
 * Deux séjours [a1, d1) et [a2, d2) se chevauchent s'ils ont au moins une nuit
 * en commun, c'est-à-dire :   a1 < d2  ET  a2 < d1
 * (deux comparaisons strictes : départ le jour J et arrivée le jour J ne se chevauchent pas).
 */
final class Disponibilite
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Nombre de lignes en conflit avec le séjour demandé : réservations CONFIRMEE
     * + périodes de fermeture. Une SEULE requête SQL, paramètres liés (pas de boucle PHP).
     *
     * @param int|null $ignorerReservation numéro d'une réservation à ne pas compter
     *                                     (utile pour modifier un séjour existant)
     */
    public function nombreDeConflits(int $idBungalow, string $arrivee, string $depart, ?int $ignorerReservation = null): int
    {
        $sql = '
            SELECT
              (SELECT COUNT(*) FROM reservation
                WHERE id_bungalow = :b1
                  AND statut = \'CONFIRMEE\'
                  AND arrivee < :depart1       -- l\'existante commence avant mon départ
                  AND depart  > :arrivee1      -- et finit après mon arrivée
                  AND (:ignorer IS NULL OR id <> :ignorer2))
            + (SELECT COUNT(*) FROM fermeture
                WHERE id_bungalow = :b2
                  AND debut < :depart2
                  AND fin   > :arrivee2)
            AS conflits';
        $st = $this->db->prepare($sql);
        $st->execute([
            ':b1' => $idBungalow, ':b2' => $idBungalow,
            ':arrivee1' => $arrivee, ':arrivee2' => $arrivee,
            ':depart1' => $depart, ':depart2' => $depart,
            ':ignorer' => $ignorerReservation, ':ignorer2' => $ignorerReservation,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Vrai si le bungalow est libre pour toutes les nuits du séjour. */
    public function estLibre(int $idBungalow, string $arrivee, string $depart, ?int $ignorerReservation = null): bool
    {
        return $this->nombreDeConflits($idBungalow, $arrivee, $depart, $ignorerReservation) === 0;
    }

    /**
     * BONUS A : première date d'arrivée (à partir de $debut, incluse) où $nuits nuits
     * consécutives sont libres, ou null si rien dans les $horizonJours jours qui suivent.
     * Réutilise estLibre() : une requête SQL par date essayée.
     */
    public function prochaineArrivee(int $idBungalow, int $nuits, string $debut, int $horizonJours = 365): ?string
    {
        for ($i = 0; $i <= $horizonJours; $i++) {
            $arrivee = Dates::ajouter($debut, $i);
            $depart = Dates::ajouter($arrivee, $nuits);
            if ($this->estLibre($idBungalow, $arrivee, $depart)) {
                return $arrivee;
            }
        }
        return null;
    }
}
