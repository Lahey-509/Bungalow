<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Annulation;
use Bungalows\Base;
use Bungalows\Controle;
use Bungalows\Dates;
use Bungalows\Devis;
use Bungalows\Disponibilite;
use Bungalows\Reservation;

Flight::set('flight.views.path', __DIR__ . '/../app/views');

/**
 * Affiche la page. Variables transmises à la vue (toutes facultatives) :
 *   saisie    : tableau des champs du formulaire, pour les réafficher
 *   resultat  : ['erreurs' => [textes], 'lignes' => [[libellé, valeur], ...],
 *                'detail' => [[nuit, prix], ...], 'reservable' => true|false]
 *   message   : ['type' => 'ok' | 'erreur', 'texte' => '...']
 */
function page(array $extra = []): void
{
    $db = Base::ouvrir();
    Flight::render('accueil', $extra + [
        'bungalows' => $db->query('SELECT * FROM bungalow ORDER BY id')->fetchAll(),
        'reservations' => $db->query('SELECT r.*, b.nom AS bungalow FROM reservation r JOIN bungalow b ON b.id = r.id_bungalow ORDER BY r.arrivee, r.id')->fetchAll(),
        'jour' => jourDuFormulaire(),
        'saisie' => [],
        'resultat' => null,
        'message' => null,
    ]);
}

/** Lit les champs du formulaire de demande de séjour. */
function demande(): array
{
    $d = Flight::request()->data;
    return [
        'id_bungalow' => (int) $d->id_bungalow,
        'nom_client' => trim((string) $d->nom_client),
        'email' => trim((string) $d->email),
        'arrivee' => (string) $d->arrivee,
        'depart' => (string) $d->depart,
        'adultes' => (int) $d->adultes,
        'enfants' => (int) $d->enfants,
    ];
}

/** Date du jour du formulaire (simulation). Par défaut : la vraie date du jour. */
function jourDuFormulaire(): string
{
    $jour = (string) (Flight::request()->data->jour ?: Flight::request()->query->jour);
    return $jour !== '' ? $jour : date('Y-m-d');
}

Flight::route('GET /', fn () => page());

// POST /devis : contrôle la demande puis calcule le devis. Route courte : les règles sont dans src/.
Flight::route('POST /devis', function () {
    $d = demande();
    $jour = jourDuFormulaire();
    $db = Base::ouvrir();

    $controle = Controle::analyser($db, $d, $jour);
    if ($controle['erreurs'] !== []) {
        // BONUS A : si le bungalow est occupé, on propose la prochaine arrivée libre pour le même nombre de nuits.
        $lignes = [];
        if ($controle['occupe']) {
            $nuits = Dates::ecartJours($d['arrivee'], $d['depart']);
            $libre = (new Disponibilite($db))->prochaineArrivee($d['id_bungalow'], $nuits, $d['arrivee']);
            $lignes[] = ["Prochaine arrivée libre ($nuits nuit(s))", $libre ?? 'aucune dans l\'année à venir'];
        }
        page(['saisie' => $d, 'resultat' => [
            'erreurs' => $controle['erreurs'], 'lignes' => $lignes, 'detail' => [], 'reservable' => false,
        ]]);
        return;
    }

    $devis = Devis::pourDemande($db, $d, $jour);
    page(['saisie' => $d, 'resultat' => [
        'erreurs' => [],
        'lignes' => Devis::lignes($devis),
        'detail' => $devis['detail'],
        'reservable' => true, // le bouton « Réserver » apparaît
    ]]);
});

/** Montant entier en ariary, pour les messages : 1 458 000 Ar. */
function ariary(int $montant): string
{
    return number_format($montant, 0, ',', ' ') . ' Ar';
}

// POST /annuler/@id : annule une réservation (suppression logique). La « date du jour »
// du formulaire sert de date d'annulation.
Flight::route('POST /annuler/@id', function ($id) {
    $r = Annulation::annuler(Base::ouvrir(), (int) $id, jourDuFormulaire());
    if (!$r['ok']) {
        page(['message' => ['type' => 'erreur', 'texte' => implode(' ', $r['erreurs'])]]);
        return;
    }
    $c = $r['calcul'];
    page(['message' => ['type' => 'ok', 'texte' =>
        "Réservation n°$id annulée ({$c['jours']} jours avant l'arrivée). Pénalité : " . ariary($c['penalite'])
        . " ({$c['pourcentage']} %), remboursement : " . ariary($c['remboursement'])
        . ', reste dû : ' . ariary($c['reste_du']) . '.']]);
});

// POST /reserver : refait tous les contrôles et le calcul, puis enregistre (transaction BEGIN IMMEDIATE).
Flight::route('POST /reserver', function () {
    $d = demande();
    $r = Reservation::reserver(Base::ouvrir(), $d, jourDuFormulaire());
    if (!$r['ok']) {
        page(['saisie' => $d, 'resultat' => ['erreurs' => $r['erreurs'], 'lignes' => [], 'detail' => [], 'reservable' => false]]);
        return;
    }
    page(['message' => ['type' => 'ok', 'texte' =>
        "Réservation n°{$r['id']} enregistrée. Acompte versé : " . ariary($r['devis']['acompte'])
        . ', net : ' . ariary($r['devis']['net'])
        . ', taxe de séjour à payer sur place : ' . ariary($r['devis']['taxe']) . '.']]);
});

Flight::start();
