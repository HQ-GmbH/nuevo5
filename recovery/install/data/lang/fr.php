<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

return [
    // Preselected in the basic settings; the shop itself comes in German and English
    'locale' => 'en_GB',
    'currency' => 'EUR',

    'menuitem_language-selection' => 'Démarrage',
    'menuitem_requirements' => 'Configuration requise',
    'menuitem_database-configuration' => 'Base de données',
    'menuitem_database-import' => 'Installation',
    'menuitem_configuration' => 'Configuration',
    'menuitem_finish' => 'Terminé',
    'menuitem_license' => 'Licence',

    'license_incorrect' => 'Échec de la vérification de la clé de licence saisie',
    'license_does_not_match' => 'La clé de licence saisie ne correspond à aucune version commerciale',
    'license_domain_error' => 'La clé de licence saisie n\'est pas valable pour ce domaine: ',

    'version_text' => '<strong>Version:</strong>',
    'back' => 'Retour',
    'forward' => 'Continuer',
    'start' => 'Démarrer',
    'start_installation' => 'Démarrer l\'installation',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Assistant d\'installation des langues',
    'language-selection_header' => 'Ton installation nuevo5',
    'language-selection_info_message' => 'La langue à sélectionner ici se rapporte uniquement aux assistants d\'installation; tu pourras définir la langue de ta boutique ultérieurement.',
    'language-selection_welcome_message' => <<<EOT
<p>
    Notre formidable communauté nuevo5 mondiale se réjouit de ta venue.
</p>
<p>
    Nous t'accompagnons pas à pas tout au long du processus d'installation. Pour toute question, pose-la dans les <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">discussions nuevo5 sur GitHub</a>.
</p>
<p>
    <strong>C'est parti</strong>
</p>
EOT
    ,
    'requirements_header' => 'Configuration requise',
    'requirements_header_files' => 'Fichiers et répertoires',
    'requirements_header_system' => 'Système',
    'requirements_files_info' => 'Les fichiers et répertoires suivants doivent être disponibles et posséder des droits d\'écriture',
    'requirements_tablefiles_colcheck' => 'Fichier/Répertoire',
    'requirements_tablefiles_colstatus' => 'Statut',
    'requirements_error' => '<h3 class="alert-heading">Attention!</h3>L\'installation ne peut être réalisée car la configuration requise n\'est pas satisfaite',
    'requirements_success' => '<h3 class="alert-heading">Félicitations!</h3>L\'installation peut être réalisée car la configuration requise est satisfaite',
    'requirements_warning' => '<h3 class="alert-heading">Presque prêt</h3>Tu peux continuer. Certaines valeurs sont inférieures aux recommandations, elles sont signalées ci-dessous. Corrige-les avant la mise en service de la boutique.',
    'requirements_php_info' => 'Afin que nuevo5 soit fonctionnel, ton serveur doit disposer de la configuration requise suivante',
    'requirements_php_max_compatible_version' => 'Cette version de nuevo5 supporte PHP jusqu\'à la version %s. La fonctionnalité complète avec les plus nouvelles versions de PHP ne peut être garantie.',
    'requirements_system_colcheck' => 'Configuration requise',
    'requirements_system_colrequired' => 'Nécessaire',
    'requirements_system_colfound' => 'Ton système',
    'requirements_system_colstatus' => 'Statut',
    'requirements_show_all' => '(Tout afficher)',
    'requirements_hide_all' => '(Tout masquer)',

    'license_agreement_header' => 'Licence',
    'license_agreement_info' => 'Ce programme est un logiciel libre distribué sous la GNU Affero General Public License, version 3 (AGPL-3.0-only), avec une autorisation supplémentaire pour les plugins selon la section 7. Le texte complet de la licence, y compris l\'exclusion de garantie et de responsabilité, figure ci-dessous et dans le fichier license.txt ; les informations sur les bibliothèques intégrées se trouvent dans THIRD-PARTY-NOTICES.md. Il n\'est pas nécessaire d\'accepter la licence pour installer ou utiliser le programme (AGPLv3 section 9).',

    'database-configuration_header' => 'Configurer la base de données',
    'database-configuration_field_host' => 'Serveur de la base de données:',
    'database-configuration_advanced_settings' => 'Afficher les paramètres avancés',
    'database-configuration_field_port' => 'Port de la base de données:',
    'database-configuration_field_socket' => 'Prise de la base de données (facultatif):',
    'database-configuration_field_user' => 'Utilisateur de la base de données:',
    'database-configuration_field_password' => 'Mot de passe de la base de données:',
    'database-configuration_field_database' => 'Nom de la base de données:',
    'database-configuration_info' => 'Pour installer nuevo5 sur ton système, les informations de connexion à la base de données sont nécessaires. Si tu n\'es pas sûr de ce que tu dois saisir, contacte ton administrateur/hôte.',
    'database-configuration_version_error' => 'Ton serveur de base de données (%1$s) est trop ancien. nuevo5 nécessite au minimum MySQL %2$s ou MariaDB %3$s. Mets à jour le serveur de base de données ou contacte ton hébergeur.',
    'database-configuration_error_access' => 'L\'utilisateur ou le mot de passe est incorrect.',
    'database-configuration_error_rights' => 'L\'utilisateur n\'a pas accès à cette base de données. Vérifie le nom de la base de données et les droits de l\'utilisateur.',
    'database-configuration_error_missing' => 'Cette base de données n\'existe pas. Vérifie le nom ou crée-la d\'abord.',
    'database-configuration_error_connection' => 'Le serveur de base de données ne répond pas. Vérifie le serveur et le port.',
    'database-configuration_error_shop' => 'Cette base de données contient déjà des tables d\'une boutique. Le programme d\'installation ne remplace aucune boutique. Utilise une base de données vide.',
    'database-configuration-create_new_database' => 'Créer une nouvelle base de données',

    'database-import_header' => 'Installation',
    'database-import_progress' => 'Progression: ',
    'database-import-hint' => 'La base de données doit être vide. Le programme d\'installation ne remplace pas une boutique existante.',
    'database-import_error_empty' => 'La base de données a été vidée entre-temps. Rechargez la page pour recommencer l’installation.',
    'migration_counter_text_migrations' => 'Mise à jour de la base de données',
    'migration_counter_text_snippets' => 'Mise à jour des modules de textes',
    'migration_update_success' => 'Base de données importée!',

    'configuration_header' => 'Configuration de base de la boutique',
    'configuration_sconfig_text' => 'Presque terminé! Pour terminer l\'installation, tu dois déterminer les paramètres de base de ta boutique. Tu peux modifier ultérieurement tout ce que tu saisis ici!',
    'configuration_examples' => 'Saisir des données d’exemple (uniquement pour les boutiques de test)',
    'configuration_examples_info' => 'Remplit les champs vides avec des exemples. Ce que tu as déjà saisi est conservé. Tu choisis toujours toi-même le mot de passe.',
    'configuration_sconfig_name' => 'Nom de ta boutique:',
    'configuration_sconfig_name_info' => 'Saisis ici le nom de ta boutique',
    'configuration_sconfig_mail' => 'Adresse e-mail de ta boutique:',
    'configuration_sconfig_mail_info' => 'Saisis ici ton adresse e-mail pour les e-mails sortants',
    'configuration_sconfig_domain' => 'Domaine de ta boutique:',
    'configuration_sconfig_language' => 'Langue principale:',
    'configuration_sconfig_currency' => 'Devise par défaut:',
    'configuration_sconfig_currency_info' => 'Cette devise sera utilisée par défaut pour définir le prix d\'un article',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dollar (US)',
    'configuration_admin_currency_gbp' => 'Livre britannique (GB)',
    'configuration_admin_username' => 'Identifiant de l\'administrateur:',
    'configuration_admin_mail' => 'E-mail de l\'administrateur:',
    'configuration_admin_name' => 'Nom de l\'administrateur:',

    'configuration_admin_language_de' => 'Allemand',
    'configuration_admin_language_en' => 'Anglais',
    'configuration_admin_password' => 'Mot de passe de l\'administrateur:',
    'configuration_admin_password_length' => 'Le mot de passe doit contenir au moins %s caractères.',

    'finish_header' => 'Installation terminée',
    'finish_info' => 'nuevo5 a été installé!',
    'finish_info_heading' => 'Ouah!',
    'finish_first_steps' => '"Premiers pas" - Guide',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Vers le frontend de la boutique',
    'finish_admin' => 'Ouvrir le nouveau backend',
    'finish_backend' => 'Ouvrir le backend classique',
    'finish_demo_data' => 'Pour faire des essais, il existe des données d\'exemple : des articles, des catégories et un monde d\'achat. Si tu en as besoin, crée-les dans le <a href="%s" target="_blank">nouveau backend, sous « Setup »</a> ; tu peux aussi les y supprimer.',
    'finish_message' => '
<p>
    <strong>Bienvenue sur nuevo5,</strong>
</p>
<p>
    Nous nous réjouissons de t\'accueillir dans notre communauté. nuevo5 a été installé.
<p>Ta boutique est maintenant opérationnelle. Si tu utilises nuevo5 pour la première fois, nous te conseillons de consulter le guide <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Premiers pas sur nuevo5"</a>. Si tu te connectes pour la première fois au backend de la boutique, notre "First Run Wizard" t\'accompagnera à travers l\'installation de base.</p>
<p>Profite bien de ta nouvelle boutique en ligne!</p>',

    'error_required_fields' => 'Remplis tous les champs.',
    'error_title' => 'L\'installation s\'est arrêtée',
    'error_hint' => 'Corrige la cause, puis relance l\'installation.',
    'error_details' => 'Détails techniques',
    'leave_warning' => 'L\'installation est encore en cours.',
];
