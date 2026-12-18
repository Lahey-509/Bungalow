<?php
declare(strict_types=1);

namespace Bungalows;

/**
 * Validation d'une demande de séjour (niveau 1 : R1, R3, R4 + bungalow inexistant).
 *
 * Cette classe ne touche PAS à la base : elle reçoit tout en paramètre
 * (la demande, la ligne du bungalow, la date du jour). Elle est donc
 * facile à tester.
 */
final class Validation
{
    /** Durée maximale d'un séjour, en nuits (R4). */
    public const NUITS_MAX = 30;

    /**
     * Retourne la liste des refus (textes). Liste vide = demande valide.
     *
     * @param array      $d        la demande (voir demande() dans index.php)
     * @param array|null $bungalow ligne de la table bungalow, ou null si le numéro n'existe pas
     * @param string     $jour     date du jour (AAAA-MM-JJ), passée en paramètre : jamais date() ici
     */
    public static function erreurs(array $d, ?array $bungalow, string $jour): array
    {
        // --- Bungalow inconnu : on ne peut rien contrôler d'autre (pas de capacité) ---
        if ($bungalow === null) {
            return ['Ce bungalow n\'existe pas.'];
        }

        // --- R1 : dates valides. Si l'une est invalide, c'est le SEUL refus (§2.4) ---
        // Dates::lire refuse « 2027-02-30 » et aussi « 2027-2-5 » (format strict).
        $erreursDates = [];
        if (Dates::lire($d['arrivee']) === null) {
            $erreursDates[] = 'La date d\'arrivée est invalide (format AAAA-MM-JJ attendu).';
        }
        if (Dates::lire($d['depart']) === null) {
            $erreursDates[] = 'La date de départ est invalide (format AAAA-MM-JJ attendu).';
        }
        if (Dates::lire($jour) === null) {
            $erreursDates[] = 'La date du jour (simulation) est invalide.';
        }
        if ($erreursDates !== []) {
            return $erreursDates;
        }

        $erreurs = [];

        // --- R1 : arrivée pas dans le passé (le jour même est permis) ---
        // Comparaison de textes AAAA-MM-JJ : valable grâce au format (voir §1.7).
        if ($d['arrivee'] < $jour) {
            $erreurs[] = 'La date d\'arrivée est dans le passé.';
        }

        // --- R1 : départ STRICTEMENT après l'arrivée ---
        $departOk = $d['depart'] > $d['arrivee'];
        if (!$departOk) {
            $erreurs[] = 'Le départ doit être strictement après l\'arrivée.';
        }

        // --- R4 : 30 nuits au plus (n'a de sens que si le départ est après l'arrivée) ---
        if ($departOk) {
            $nuits = Dates::ecartJours($d['arrivee'], $d['depart']);
            if ($nuits > self::NUITS_MAX) {
                $erreurs[] = "Le séjour dure $nuits nuits : maximum " . self::NUITS_MAX . ' nuits.';
            }
        }

        // --- R4 : au moins un adulte ---
        if ($d['adultes'] < 1) {
            $erreurs[] = 'Il faut au moins un adulte.';
        }
        if ($d['enfants'] < 0) {
            $erreurs[] = 'Le nombre d\'enfants ne peut pas être négatif.';
        }

        // --- R3 : capacité. Deux enfants = une place, arrondi à l'entier SUPÉRIEUR ---
        // intdiv(n + 1, 2) = n/2 arrondi au-dessus, en entiers (pas de float).
        $enfants = max(0, $d['enfants']);
        $places = max(0, $d['adultes']) + intdiv($enfants + 1, 2);
        if ($places > (int) $bungalow['capacite']) {
            $erreurs[] = "Capacité dépassée : $places places nécessaires pour {$bungalow['capacite']} dans le bungalow {$bungalow['nom']}.";
        }

        return $erreurs;
    }
}
