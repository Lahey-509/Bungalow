<?php
declare(strict_types=1);
// Jeux d'essai du niveau 1 (tp-etudiant.md §3). Lancer : php tests/niveau1.php
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Controle;
use Bungalows\Dates;

$db = Base::enMemoire();                                  // base vide en mémoire...
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));   // ...avec les données de démonstration
$jour = '2026-12-18';                                     // date du jour simulée

// [bungalow, arrivée, départ, adultes, enfants, texte attendu dans un refus ou null si accepté, libellé]
$essais = [
    [1, '2027-02-10', '2027-02-13', 2, 1, 'Capacité',           'Ylang 2/1 : capacité'],
    [2, '2027-02-10', '2027-02-13', 2, 4, null,                 'Vanille 2/4 : accepté'],
    [2, '2027-02-10', '2027-02-13', 2, 5, 'Capacité',           'Vanille 2/5 : capacité'],
    [2, '2027-02-10', '2027-02-13', 0, 1, 'au moins un adulte', 'Vanille 0/1 : adulte'],
    [2, '2027-02-30', '2027-03-04', 2, 0, 'invalide',           '30 février : date invalide'],
    [2, '2027-02-10', '2027-02-10', 2, 0, 'strictement après',  'départ = arrivée'],
    [2, '2027-02-10', '2027-03-13', 2, 0, 'maximum 30',         'plus de 30 nuits'],
    [1, '2026-12-10', '2026-12-12', 2, 0, 'passé',              'arrivée dans le passé'],
    [1, '2027-01-14', '2027-01-16', 2, 0, 'occupé',             'Ylang = séjour de Rasoa'],
    [1, '2027-01-13', '2027-01-15', 2, 0, 'occupé',             'Ylang : une nuit en commun'],
    [1, '2027-01-12', '2027-01-16', 2, 0, 'occupé',             'Ylang : occupé'],
    [1, '2027-01-16', '2027-01-18', 2, 0, null,                 'Ylang : arrivée le jour d\'un départ'],
    [2, '2027-03-02', '2027-03-04', 2, 0, 'occupé',             'Vanille : fermeture'],
    [2, '2027-02-27', '2027-03-01', 2, 0, null,                 'Vanille : départ le jour de la fermeture'],
    [2, '2027-03-08', '2027-03-10', 2, 0, null,                 'Vanille : arrivée à la réouverture'],
    // Compléments (cas limites)
    [9, '2027-02-10', '2027-02-13', 2, 0, 'n\'existe pas',      'bungalow inexistant'],
    [2, '2027-2-5',   '2027-02-08', 2, 0, 'invalide',           'date 2027-2-5 refusée (format strict)'],
    [2, '2026-12-18', '2026-12-21', 2, 0, null,                 'arrivée le jour même : permise (3 nuits : haute saison)'],
];

$echecs = 0;
foreach ($essais as [$b, $a, $dep, $ad, $en, $attendu, $nom]) {
    $d = ['id_bungalow' => $b, 'nom_client' => 'Test', 'email' => 't@exemple.mg',
          'arrivee' => $a, 'depart' => $dep, 'adultes' => $ad, 'enfants' => $en];
    $erreurs = Controle::erreurs($db, $d, $jour);
    $texte = implode(' | ', $erreurs);
    $ok = $attendu === null ? $erreurs === [] : (count($erreurs) >= 1 && stripos($texte, $attendu) !== false);
    $echecs += $ok ? 0 : 1;
    printf("%s  %-42s %s\n", $ok ? 'OK ' : 'ECHEC', $nom, $texte === '' ? 'accepté' : $texte);
}
echo $echecs === 0 ? "\nTous les essais passent.\n" : "\n$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
