<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

/** Questions posées à la base au sujet d'un client. */
final class Clients
{
    /**
     * Nombre de séjours terminés d'un client (R9) : réservations CONFIRMEE dont le départ
     * est à la date du jour ou avant. Les séjours annulés ou à venir ne comptent pas.
     * Le courriel identifie le client, majuscules et espaces autour ignorés.
     *
     * La date du jour est un PARAMÈTRE (jamais date() ici).
     */
    public static function sejoursTermines(PDO $db, string $email, string $jour): int
    {
        $st = $db->prepare(
            'SELECT COUNT(*) FROM reservation
              WHERE LOWER(TRIM(email)) = :email
                AND statut = \'CONFIRMEE\'
                AND depart <= :jour'
        );
        $st->execute([':email' => mb_strtolower(trim($email)), ':jour' => $jour]);
        return (int) $st->fetchColumn();
    }
}
