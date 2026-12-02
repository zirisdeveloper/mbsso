<?php
declare(strict_types=1);

/**
 * Dictionnaire de langue française pour MBSSO.
 */
return [
    'auth.title' => 'Connexion au portail',
    'auth.subtitle' => 'Authentifiez-vous avec vos identifiants Active Directory',
    'auth.username' => 'Nom d\'utilisateur',
    'auth.username_placeholder' => 'Ex. : j.dupont',
    'auth.password' => 'Mot de passe',
    'auth.password_placeholder' => 'Saisissez votre mot de passe',
    'auth.submit' => 'Se connecter',
    'auth.processing' => 'Connexion en cours...',
    'auth.invalid_credentials' => 'Identifiant ou mot de passe incorrect.',
    'auth.account_disabled' => 'Ce compte Active Directory est désactivé ou verrouillé.',
    'auth.empty_fields' => 'Veuillez saisir votre nom d\'utilisateur et votre mot de passe.',
    'auth.rate_limited' => 'Trop de tentatives infructueuses. Veuillez patienter :seconds secondes avant de réessayer.',
    'auth.offline_unknown_user' => 'Utilisateur inexistant',
    'auth.offline_redirect_notice' => 'Le serveur Active Directory est actuellement injoignable. Vous serez redirigé vers le portail en mode déconnecté.',
    'auth.session_expired' => 'Votre session a expiré. Veuillez vous reconnecter.',
    'auth.csrf_invalid' => 'Jeton de sécurité invalide ou expiré. Veuillez recharger la page.',
    'auth.logout_success' => 'Vous avez été déconnecté avec succès.',

    'mode.online.badge' => 'MODE CONNECTÉ – AD',
    'mode.offline.badge' => 'MODE DÉCONNECTÉ – AD INDISPONIBLE',
    'mode.offline.banner' => 'Le contrôleur Active Directory est indisponible. La connexion unique (SSO) est désactivée : chaque application vous demandera ses identifiants locaux.',

    'home.title' => 'Portail des applications',
    'home.welcome' => 'Bienvenue, :name',
    'home.search_placeholder' => 'Rechercher une application ou une catégorie...',
    'home.access_sso' => 'Accéder (SSO)',
    'home.access_local' => 'Accéder (Login local)',
    'home.no_apps' => 'Aucune application active n\'est disponible pour le moment.',
    'home.connected_at' => 'Connecté le',
    'home.logout' => 'Déconnexion',
    'home.admin' => 'Administration',

    'admin.title' => 'Administration',
    'admin.dashboard' => 'Tableau de bord',
    'admin.applications' => 'Applications',
    'admin.categories' => 'Catégories',
    'admin.logs' => 'Journaux d\'activité',
    'admin.stats' => 'Statistiques',
    'admin.ad_status' => 'État Active Directory',
    'admin.config' => 'Configuration',
    'admin.back_home' => 'Retour au portail',
];

