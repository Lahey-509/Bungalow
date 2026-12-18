-- BONUS B : la base se défend elle-même.
-- Un déclencheur (TRIGGER) refuse toute réservation CONFIRMEE qui chevauche une autre
-- réservation CONFIRMEE du même bungalow, même si l'INSERT est écrit à la main
-- ou envoyé par un autre programme que l'application.
--
-- Chevauchement : même condition que dans l'application (R2), deux comparaisons strictes :
--   existante.arrivee < nouvelle.depart  ET  existante.depart > nouvelle.arrivee

CREATE TRIGGER IF NOT EXISTS refuse_chevauchement_insert
BEFORE INSERT ON reservation
WHEN NEW.statut = 'CONFIRMEE'
 AND EXISTS (SELECT 1 FROM reservation r
              WHERE r.id_bungalow = NEW.id_bungalow
                AND r.statut = 'CONFIRMEE'
                AND r.arrivee < NEW.depart
                AND r.depart  > NEW.arrivee)
BEGIN
    SELECT RAISE(ABORT, 'CHEVAUCHEMENT');
END;

-- Même contrôle si on modifie une réservation existante (par exemple en la repassant à CONFIRMEE
-- ou en changeant ses dates). On s'exclut soi-même : r.id <> NEW.id.
CREATE TRIGGER IF NOT EXISTS refuse_chevauchement_update
BEFORE UPDATE OF statut, arrivee, depart, id_bungalow ON reservation
WHEN NEW.statut = 'CONFIRMEE'
 AND EXISTS (SELECT 1 FROM reservation r
              WHERE r.id <> NEW.id
                AND r.id_bungalow = NEW.id_bungalow
                AND r.statut = 'CONFIRMEE'
                AND r.arrivee < NEW.depart
                AND r.depart  > NEW.arrivee)
BEGIN
    SELECT RAISE(ABORT, 'CHEVAUCHEMENT');
END;

-- DÉMONSTRATION (à lancer après avoir chargé schema.sql, seed.sql et ce fichier ; ou : php tests/declencheur.php)
--
-- 1) Accepté : Ylang du 16 au 18 janvier 2027 (arrivée le jour d'un départ).
-- INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
-- VALUES (1, 'Test A', 'a@exemple.mg', '2027-01-16', '2027-01-18', 2, 0, 'CONFIRMEE', 1, 1, 1, '2026-12-18');
--
-- 2) Refusé avec « CHEVAUCHEMENT » : Ylang du 13 au 15 janvier 2027 (nuits communes avec Rakoto et Rasoa).
-- INSERT INTO reservation (id_bungalow, nom_client, email, arrivee, depart, adultes, enfants, statut, net, taxe, verse, cree_le)
-- VALUES (1, 'Test B', 'b@exemple.mg', '2027-01-13', '2027-01-15', 2, 0, 'CONFIRMEE', 1, 1, 1, '2026-12-18');
