<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/**
 * Calcul complet d'un devis (R5 à R12).
 *
 * Vocabulaire : sous-total = somme des prix des nuits ; net = sous-total - remise ;
 * total = net + taxe. Tous les montants sont des ENTIERS en ariary.
 *
 * Ordre de calcul :
 *   nuits -> prix de chaque nuit -> sous-total
 *         -> remise de durée ? remise de fidélité (sauf haute saison) ? -> la plus forte
 *         -> net -> taxe -> total -> acompte
 */
final class Devis
{
    public const TAXE_PAR_ADULTE_ET_NUIT = 2000;
    public const TAXE_NUITS_MAX = 7;

    /** Pourcentage de la remise de longue durée (R8). */
    public static function pourcentageDuree(int $nbNuits): int
    {
        if ($nbNuits >= 14) {
            return 15;
        }
        return $nbNuits >= 7 ? 10 : 0;
    }

    /** Pourcentage de la remise de fidélité (R9) : 0 en haute saison, quel que soit le client. */
    public static function pourcentageFidelite(int $sejoursTermines, bool $hauteSaison): int
    {
        if ($hauteSaison) {
            return 0; // « non APPLICABLE » : la remise n'existe pas du tout
        }
        if ($sejoursTermines >= 5) {
            return 8;
        }
        return $sejoursTermines >= 2 ? 5 : 0;
    }

    /** Pourcentage × montant, arrondi à l'ariary le plus proche (0,5 vers le haut), en entiers. */
    public static function appliquerPourcentage(int $montant, int $pourcentage): int
    {
        return intdiv($montant * $pourcentage + 50, 100);
    }

    /**
     * Calcule le devis. Fonction PURE : aucune lecture de la base ni de l'horloge.
     *
     * @param int    $prixBase         prix de base d'une nuit du bungalow
     * @param array  $d                la demande (arrivee, depart, adultes)
     * @param string $jour             date du jour (paramètre)
     * @param int    $sejoursTermines  nombre de séjours terminés du client
     */
    public static function calculer(int $prixBase, array $d, string $jour, int $sejoursTermines): array
    {
        $nuits = Dates::nuits($d['arrivee'], $d['depart']);
        $nbNuits = count($nuits);
        $detail = Tarif::detail($prixBase, $nuits);

        $sousTotal = 0;
        foreach ($detail as [, $prix]) {
            $sousTotal += $prix;
        }

        // « Au moins une nuit » de haute saison : on teste TOUTES les nuits (R9)
        $hauteSaison = false;
        foreach ($nuits as $nuit) {
            if (Tarif::estHauteSaison($nuit)) {
                $hauteSaison = true;
                break;
            }
        }

        // R10 : les remises ne se cumulent pas, on applique la plus forte ;
        // à égalité de pourcentage, la remise de longue durée est retenue.
        $pctDuree = self::pourcentageDuree($nbNuits);
        $pctFidelite = self::pourcentageFidelite($sejoursTermines, $hauteSaison);
        if ($pctFidelite > $pctDuree) {
            $type = 'fidélité';
            $pct = $pctFidelite;
        } elseif ($pctDuree > 0) {
            $type = 'longue durée';
            $pct = $pctDuree;
        } else {
            $type = 'aucune';
            $pct = 0;
        }
        $remise = self::appliquerPourcentage($sousTotal, $pct);
        $net = $sousTotal - $remise;

        // R11 : 2 000 Ar par ADULTE et par nuit, sur les 7 PREMIÈRES nuits seulement.
        // Enfants exonérés ; la taxe n'est jamais remisée et se paie sur place.
        $taxe = self::TAXE_PAR_ADULTE_ET_NUIT * $d['adultes'] * min($nbNuits, self::TAXE_NUITS_MAX);
        $total = $net + $taxe;

        // R12 : acompte = 30 % du net arrondi au millier SUPÉRIEUR, sans dépasser le net.
        // Arrivée dans moins de 7 jours : le net entier est exigé.
        $joursAvantArrivee = Dates::ecartJours($jour, $d['arrivee']);
        if ($joursAvantArrivee < 7) {
            $acompte = $net;
        } else {
            $acompte = min($net, intdiv($net * 30 + 99999, 100000) * 1000);
        }

        return [
            'nuits' => $nbNuits,
            'detail' => $detail,
            'haute_saison' => $hauteSaison,
            'sous_total' => $sousTotal,
            'remise_type' => $type,
            'remise_pourcentage' => $pct,
            'remise' => $remise,
            'net' => $net,
            'taxe' => $taxe,
            'total' => $total,
            'acompte' => $acompte,
            'acompte_integral' => $joursAvantArrivee < 7,
        ];
    }

    /** Calcul pour une demande déjà validée : va chercher le prix de base et les séjours terminés. */
    public static function pourDemande(PDO $db, array $d, string $jour): array
    {
        $st = $db->prepare('SELECT prix_base FROM bungalow WHERE id = :id');
        $st->execute([':id' => $d['id_bungalow']]);
        $prixBase = (int) $st->fetchColumn();
        $termines = Clients::sejoursTermines($db, $d['email'], $jour);
        return self::calculer($prixBase, $d, $jour, $termines);
    }

    /** Lignes à afficher dans la page : paires [libellé, valeur] (entier = montant en Ar, texte sinon). */
    public static function lignes(array $v): array
    {
        $libelleRemise = $v['remise_type'] === 'aucune'
            ? 'Remise (aucune)'
            : "Remise {$v['remise_type']} {$v['remise_pourcentage']} %";
        return [
            ['Nombre de nuits', $v['nuits'] . ' nuit(s)'],
            ['Sous-total', $v['sous_total']],
            [$libelleRemise, $v['remise']],
            ['Net (nuits après remise)', $v['net']],
            ['Taxe de séjour (à payer sur place)', $v['taxe']],
            ['Total', $v['total']],
            [$v['acompte_integral'] ? 'Acompte en ligne (net entier : arrivée dans moins de 7 jours)' : 'Acompte en ligne', $v['acompte']],
        ];
    }
}
