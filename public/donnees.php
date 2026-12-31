<?php
declare(strict_types=1);
// Page « Vos données » : ce que l'application conserve, pourquoi, combien de temps, et vos droits
require __DIR__ . '/../app/bootstrap.php';
$user = current_user();
$contact = (string)config('app.contact_email', '');
$sessionDays = max(1, (int)config('app.session_days', 30));

render_header('Vos données', $user, 'donnees');
?>
<div class="<?= $user ? 'form-wide' : '' ?> prose-page">
<div class="card">
  <h1>Vos données</h1>
  <p><?= e(app_name()) ?> conserve uniquement ce qu'il faut pour afficher votre emploi du temps et vous envoyer vos rappels. Rien n'est vendu, et aucun outil de publicité ni de mesure d'audience n'est utilisé.</p>

  <h2>Ce qui est conservé</h2>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Données conservées">
    <table class="table">
      <thead><tr><th>Donnée</th><th>Pourquoi</th><th>Combien de temps</th></tr></thead>
      <tbody>
        <tr><td>Nom, adresse email, préférences d'affichage</td><td>Votre compte et l'envoi des emails</td><td>Jusqu'à la suppression du compte</td></tr>
        <tr><td>Mot de passe</td><td>Connexion. Il est stocké <strong>chiffré de façon irréversible</strong> (bcrypt) : personne ne peut le relire</td><td>Jusqu'à la suppression du compte</td></tr>
        <tr><td>Créneaux, catégories, tâches</td><td>Votre emploi du temps</td><td>Jusqu'à ce que vous les supprimiez, ou le compte</td></tr>
        <tr><td>Appareils abonnés aux notifications</td><td>Vous envoyer les rappels : adresse technique fournie par le navigateur et type d'appareil</td><td>Jusqu'à la désactivation, ou la désinstallation de l'appareil</td></tr>
        <tr><td>Clés API et lien d'abonnement agenda</td><td>Les applications que vous y avez connectées. Stockés sous forme d'empreinte, illisibles</td><td>Jusqu'à leur révocation</td></tr>
        <tr><td>Session de connexion</td><td>Rester connecté</td><td><?= $sessionDays ?> jours sans visite</td></tr>
        <tr><td>Tentatives de connexion et demandes d'email (adresse email, adresse IP)</td><td>Bloquer les essais de mots de passe et les envois abusifs</td><td>1 jour</td></tr>
        <tr><td>Adresses IP de vos connexions réussies, sous forme d'empreinte illisible</td><td>Vous laisser entrer même si quelqu'un essaie de deviner votre mot de passe</td><td>90 jours après la dernière connexion depuis cette adresse</td></tr>
        <tr><td>Journal des échecs d'envoi (adresse email masquée)</td><td>Réparer les problèmes d'envoi</td><td>30 jours</td></tr>
        <tr><td>Consultations de votre compte par l'administration (date, administrateur)</td><td>Que vous sachiez qui a consulté votre compte</td><td>1 an</td></tr>
        <tr><td>Sauvegardes de la base</td><td>Pouvoir tout restaurer après une panne</td><td>14 jours</td></tr>
      </tbody>
    </table>
  </div>

  <h2>Qui d'autre les voit</h2>
  <ul>
    <li><strong>Brevo</strong>, le service qui envoie les emails (confirmation, mot de passe oublié, rappels) : votre nom, votre adresse email et le contenu de l'email.</li>
    <li><strong>Le service de notification de votre navigateur</strong> (Google pour Chrome et Android, Apple pour Safari et iPhone, Mozilla pour Firefox) transmet les rappels à votre appareil. Le contenu est <strong>chiffré</strong> : ce service ne peut pas le lire.</li>
    <li><strong>L'hébergeur</strong> du site stocke la base de données et les sauvegardes.</li>
    <li><strong>Les administrateurs du site</strong> peuvent consulter, sans pouvoir les modifier, toutes les informations de votre compte : profil, catégories, créneaux (avec lieux et notes), tâches, appareils abonnés, noms des clés API et échecs de connexion. Chaque consultation est enregistrée pendant un an, et vous la voyez dans Compte &gt; Mes données. Personne ne peut voir votre mot de passe.</li>
  </ul>

  <h2>Vos droits</h2>
  <ul>
    <li><strong>Consulter et récupérer</strong> votre profil, vos catégories, créneaux et tâches : <?= $user ? '<a href="' . url('account') . '">Compte</a>' : 'Compte' ?> &gt; Mes données &gt; Télécharger mes données (fichier JSON).</li>
    <li><strong>Corriger</strong> votre nom et vos préférences dans Compte, vos créneaux et tâches directement dans l'application.</li>
    <li><strong>Tout effacer</strong> : Compte &gt; Supprimer mon compte. Le compte et tout son contenu sont supprimés aussitôt ; ils disparaissent des sauvegardes au bout de 14 jours.</li>
<?php if ($contact !== ''): ?>
    <li>Une question sur vos données : <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.</li>
<?php endif; ?>
  </ul>
</div>
</div>
<?php render_footer();
