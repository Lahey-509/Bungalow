<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;
use Throwable;

/** Transactions SQLite. */
final class Transaction
{
    /**
     * Exécute $travail dans une transaction « BEGIN IMMEDIATE ».
     *
     * BEGIN IMMEDIATE prend le verrou d'ÉCRITURE dès le début : tant qu'une transaction
     * est en cours, une autre connexion ne peut pas la démarrer (elle attend, puis échoue
     * avec « database is locked »). Entre « vérifier » et « insérer », personne ne peut donc
     * s'intercaler (R15).
     *
     * La transaction est TOUJOURS terminée : COMMIT si le travail réussit,
     * ROLLBACK s'il lève une exception (puis l'exception est relancée).
     */
    public static function immediate(PDO $db, callable $travail): mixed
    {
        $db->exec('BEGIN IMMEDIATE'); // si le verrou est refusé, l'exception sort ici : rien à annuler
        try {
            $resultat = $travail();
            $db->exec('COMMIT');
            return $resultat;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    /** Vrai si l'exception signifie « base verrouillée par une autre connexion » (SQLITE_BUSY / LOCKED). */
    public static function estVerrou(Throwable $e): bool
    {
        $code = $e instanceof \PDOException ? ($e->errorInfo[1] ?? 0) : 0;
        return in_array($code, [5, 6], true) || str_contains($e->getMessage(), 'locked');
    }
}
