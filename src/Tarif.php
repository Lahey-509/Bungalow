<?php
declare(strict_types=1);

namespace Bungalows;

/**
 * Prix d'une nuit (R5, R6) et séjour minimal (R7).
 *
 * Tout est calculé en ENTIERS (jamais de float) : pourcentages exprimés en entiers
 * (100 = 100 %, 150 = 150 %), arrondi « à l'entier le plus proche, 0,5 vers le haut »
 * obtenu avec intdiv(valeur + moitié_du_diviseur, diviseur).
 *
 * Une nuit est désignée par la date du SOIR (ex. '2027-02-05').
 */
final class Tarif
{
    public const HAUTE = 150;
    public const MOYENNE = 120;
    public const BASSE = 100;
    public const WEEKEND = 120;

    /**
     * Coefficient de saison (en %) d'une nuit : 150, 120 ou 100 (R5).
     * On compare « MM-JJ » (texte) : l'année ne compte pas, et les bornes sont incluses.
     */
    public static function saison(string $nuit): int
    {
        $md = substr($nuit, 5); // '2027-02-05' -> '02-05'

        // Haute : 15/07 -> 15/09 ; et 15/12 -> 05/01 (à cheval sur deux années : « OU », pas « ET »)
        if (($md >= '07-15' && $md <= '09-15') || $md >= '12-15' || $md <= '01-05') {
            return self::HAUTE;
        }
        // Moyenne : 01/05 -> 14/07 ; et 16/09 -> 30/11
        if (($md >= '05-01' && $md <= '07-14') || ($md >= '09-16' && $md <= '11-30')) {
            return self::MOYENNE;
        }
        // Basse : le reste (06/01 -> 30/04 et 01/12 -> 14/12)
        return self::BASSE;
    }

    public static function estHauteSaison(string $nuit): bool
    {
        return self::saison($nuit) === self::HAUTE;
    }

    /** Majoration week-end (en %) : 120 pour les nuits du vendredi et du samedi, 100 sinon (R6). */
    public static function majorationWeekEnd(string $nuit): int
    {
        $jourSemaine = (int) Dates::lire($nuit)->format('N'); // 1 = lundi ... 5 = vendredi, 6 = samedi, 7 = dimanche
        return ($jourSemaine === 5 || $jourSemaine === 6) ? self::WEEKEND : 100;
    }

    /**
     * Prix d'une nuit = base × saison% × week-end% / 10 000, arrondi à l'ariary le plus proche.
     * Les deux majorations se MULTIPLIENT.
     */
    public static function prixNuit(int $prixBase, string $nuit): int
    {
        $produit = $prixBase * self::saison($nuit) * self::majorationWeekEnd($nuit);
        return intdiv($produit + 5000, 10000); // + moitié du diviseur : arrondi 0,5 vers le haut
    }

    /** Détail nuit par nuit : liste de paires [nuit, prix]. */
    public static function detail(int $prixBase, array $nuits): array
    {
        $detail = [];
        foreach ($nuits as $nuit) {
            $detail[] = [$nuit, self::prixNuit($prixBase, $nuit)];
        }
        return $detail;
    }

    /**
     * Séjour minimal en nuits (R7). L'exigence la plus forte s'applique :
     *   5 nuits si une nuit tombe entre le 24/12 et le 01/01 (inclus) ;
     *   sinon 3 nuits si une nuit est de haute saison ;
     *   sinon 1 nuit.
     * Le test porte sur TOUTES les nuits du séjour.
     */
    public static function sejourMinimal(array $nuits): int
    {
        $minimum = 1;
        foreach ($nuits as $nuit) {
            $md = substr($nuit, 5);
            if ($md >= '12-24' || $md <= '01-01') {
                return 5; // la plus forte : inutile de continuer
            }
            if (self::estHauteSaison($nuit)) {
                $minimum = 3;
            }
        }
        return $minimum;
    }
}
