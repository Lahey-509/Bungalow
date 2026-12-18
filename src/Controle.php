<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Enchaîne les contrôles d'une demande, dans l'ordre imposé par le §2.4 :
 *   1. validité (dates, durée, adulte, capacité) ;
 *   2. SEULEMENT si la demande est valide : disponibilité (et, au niveau 2, séjour minimal).
 */
final class Controle
{
    /** Retourne la liste des refus (vide = demande acceptable). */
    public static function erreurs(PDO $db, array $d, string $jour): array
    {
        // Ligne du bungalow demandé (null si le numéro n'existe pas).
        $st = $db->prepare('SELECT * FROM bungalow WHERE id = :id');
        $st->execute([':id' => $d['id_bungalow']]);
        $bungalow = $st->fetch() ?: null;

        $erreurs = Validation::erreurs($d, $bungalow, $jour);
        if ($erreurs !== []) {
            return $erreurs; // demande invalide : on ne regarde pas la disponibilité
        }

        // NIVEAU 2 : ici viendra le contrôle du séjour minimal (R7).

        $dispo = new Disponibilite($db);
        if (!$dispo->estLibre((int) $d['id_bungalow'], $d['arrivee'], $d['depart'])) {
            $erreurs[] = "Le bungalow {$bungalow['nom']} est occupé ou fermé sur au moins une nuit de ce séjour.";
        }
        return $erreurs;
    }
}
