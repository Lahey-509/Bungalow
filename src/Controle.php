<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Enchaîne les contrôles d'une demande, dans l'ordre imposé par le §2.4 :
 *   1. validité (dates, durée, adulte, capacité) : si elle échoue, on s'arrête là ;
 *   2. SEULEMENT si la demande est valide : séjour minimal (R7) ET disponibilité (R2).
 *      Ces deux refus peuvent s'afficher ensemble.
 */
final class Controle
{
    /** Retourne la liste des refus (vide = demande acceptable). */
    public static function erreurs(PDO $db, array $d, string $jour): array
    {
        return self::analyser($db, $d, $jour)['erreurs'];
    }

    /**
     * Comme erreurs(), mais indique aussi si le refus vient de l'occupation du bungalow
     * (utile pour proposer une autre date).
     *
     * @return array{erreurs: string[], occupe: bool}
     */
    public static function analyser(PDO $db, array $d, string $jour): array
    {
        // Ligne du bungalow demandé (null si le numéro n'existe pas).
        $st = $db->prepare('SELECT * FROM bungalow WHERE id = :id');
        $st->execute([':id' => $d['id_bungalow']]);
        $bungalow = $st->fetch() ?: null;

        $erreurs = Validation::erreurs($d, $bungalow, $jour);
        if ($erreurs !== []) {
            return ['erreurs' => $erreurs, 'occupe' => false]; // demande invalide : on s'arrête
        }

        // R7 : séjour minimal. Demande valide : le départ est après l'arrivée.
        $nuits = Dates::nuits($d['arrivee'], $d['depart']);
        $minimum = Tarif::sejourMinimal($nuits);
        if (count($nuits) < $minimum) {
            $erreurs[] = "Séjour minimal : $minimum nuits sur cette période (demandé : " . count($nuits) . ').';
        }

        // R2 : disponibilité (réservations confirmées et fermetures).
        $occupe = !(new Disponibilite($db))->estLibre((int) $d['id_bungalow'], $d['arrivee'], $d['depart']);
        if ($occupe) {
            $erreurs[] = "Le bungalow {$bungalow['nom']} est occupé ou fermé sur au moins une nuit de ce séjour.";
        }
        return ['erreurs' => $erreurs, 'occupe' => $occupe];
    }
}
