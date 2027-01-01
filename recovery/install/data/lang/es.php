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

    'menuitem_language-selection' => 'Inicio',
    'menuitem_requirements' => 'Requisitos del sistema',
    'menuitem_database-configuration' => 'Base de datos',
    'menuitem_database-import' => 'Instalación',
    'menuitem_configuration' => 'Configuración',
    'menuitem_finish' => 'Listo',
    'menuitem_license' => 'Licencia',

    'license_incorrect' => 'Parece que la clave de licencia introducida no es válida',
    'license_does_not_match' => 'La clave de licencia introducida no coincide con ninguna versión comercial',
    'license_domain_error' => 'La clave de licencia introducida no es válida para el dominio: ',

    'version_text' => '<strong>Versión:</strong>',
    'back' => 'Atrás',
    'forward' => 'Siguiente',
    'start' => 'Iniciar',
    'start_installation' => 'Iniciar instalación',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Asistente de instalación de idioma',
    'language-selection_header' => 'Tu instalación de nuevo5',
    'language-selection_info_message' => 'El idioma que debe seleccionarse aquí es únicamente para el asistente de instalación; el idioma de tu tienda puedes definirlo en otro momento.',
    'language-selection_welcome_message' => <<<EOT
<p>
    Nos alegramos de que quieras formar parte de la fantástica comunidad mundial de nuevo5.
</p>
<p>
    Te acompañaremos paso a paso por el proceso de instalación. Si tienes preguntas, plantéalas en las <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">discusiones de nuevo5 en GitHub</a>.
</p>
<p>
    <strong>Vamos allá</strong>
</p>
EOT
    ,
    'requirements_header' => 'Requisitos del sistema',
    'requirements_header_files' => 'Archivos y directorios',
    'requirements_header_system' => 'Sistema',
    'requirements_files_info' => 'Debes crear los siguientes archivos y directorios, y tener derechos de escritura',
    'requirements_tablefiles_colcheck' => 'Archivo/Directorio',
    'requirements_tablefiles_colstatus' => 'Estado',
    'requirements_error' => '<h3 class="alert-heading">¡Atención!</h3>No se cumplen todos los requisitos necesarios para una instalación correcta',
    'requirements_success' => '<h3 class="alert-heading">¡Felicidades!</h3>Se cumplen todos los requisitos necesarios para una instalación correcta',
    'requirements_warning' => '<h3 class="alert-heading">Casi listo</h3>Puedes continuar. Algunos valores están por debajo de lo recomendado y aparecen marcados abajo. Ajústalos antes de poner la tienda en marcha.',
    'requirements_php_info' => 'Tu servidor debe cumplir los siguientes requisitos del sistema para que nuevo5 sea ejecutable',
    'requirements_php_max_compatible_version' => 'Esta versión de nuevo5 soporta PHP hasta la versión %s. No se puede garantizar la funcionalidad completa con las versiones más nuevas de PHP.',
    'requirements_system_colcheck' => 'Requisito',
    'requirements_system_colrequired' => 'Obligatorio',
    'requirements_system_colfound' => 'Tu sistema',
    'requirements_system_colstatus' => 'Estado',
    'requirements_show_all' => '(mostrar todo)',
    'requirements_hide_all' => '(ocultar todo)',

    'license_agreement_header' => 'Licencia',
    'license_agreement_info' => 'Este programa es software libre bajo la GNU Affero General Public License, versión 3 (AGPL-3.0-only), con un permiso adicional para complementos según la sección 7. El texto completo de la licencia, incluida la exclusión de garantía y responsabilidad, se muestra a continuación y en el archivo license.txt; la información sobre las bibliotecas incluidas está en THIRD-PARTY-NOTICES.md. No es necesario aceptar la licencia para instalar o utilizar el programa (AGPLv3 sección 9).',

    'database-configuration_header' => 'Configurar la base de datos',
    'database-configuration_field_host' => 'Servidor de la base de datos:',
    'database-configuration_advanced_settings' => 'Mostrar más ajustes',
    'database-configuration_field_port' => 'Puerto de la base de datos:',
    'database-configuration_field_socket' => 'Socket de la base de datos (opcional):',
    'database-configuration_field_user' => 'Usuario de la base de datos:',
    'database-configuration_field_password' => 'Contraseña de la base de datos:',
    'database-configuration_field_database' => 'Nombre de la base de datos:',
    'database-configuration_info' => 'Para poder instalar nuevo5 en tu sistema se requieren los datos de acceso a la base de datos. Si no estás seguro de los datos que debes introducir, ponte en contacto con tu administrador o proveedor de servicios de hosting.',
    'database-configuration_version_error' => 'Tu servidor de base de datos (%1$s) es demasiado antiguo. nuevo5 requiere como mínimo MySQL %2$s o MariaDB %3$s. Actualiza el servidor de base de datos o ponte en contacto con tu proveedor de servicios de hosting.',
    'database-configuration_error_access' => 'El usuario o la contraseña no son correctos.',
    'database-configuration_error_rights' => 'El usuario no puede utilizar esta base de datos. Comprueba el nombre de la base de datos y los permisos del usuario.',
    'database-configuration_error_missing' => 'Esta base de datos no existe. Comprueba el nombre o créala primero.',
    'database-configuration_error_connection' => 'El servidor de base de datos no responde. Comprueba el servidor y el puerto.',
    'database-configuration_error_shop' => 'Esta base de datos ya contiene tablas de una tienda. El instalador no sustituye ninguna tienda. Utiliza una base de datos vacía.',
    'database-configuration-create_new_database' => 'Crear nueva base de datos',

    'database-import_header' => 'Instalación',
    'database-import_progress' => 'Progreso: ',
    'database-import-hint' => 'La base de datos debe estar vacía. El instalador no sustituye una tienda existente.',
    'database-import_error_empty' => 'Entretanto se ha vaciado la base de datos. Vuelve a cargar la página para empezar de nuevo la instalación.',
    'migration_counter_text_migrations' => 'Se actualizará la base de datos',
    'migration_counter_text_snippets' => 'Se actualizarán los bloques de texto',
    'migration_update_success' => 'La base de datos se ha importado correctamente.',

    'configuration_header' => 'Configuración inicial de la tienda',
    'configuration_sconfig_text' => '¡Ya casi lo tienes! Ahora solo debes definir algunos ajustes básicos para tu tienda y habrás finalizado la instalación. Todo lo que introduzcas aquí lo puedes modificar siempre que quieras.',
    'configuration_examples' => 'Rellenar con datos de ejemplo (solo para tiendas de prueba)',
    'configuration_examples_info' => 'Rellena los campos vacíos con ejemplos. Lo que ya has introducido se conserva. La contraseña siempre la eliges tú.',
    'configuration_sconfig_name' => 'Nombre de tu tienda:',
    'configuration_sconfig_name_info' => 'Introduce el nombre de tu tienda',
    'configuration_sconfig_mail' => 'Dirección de correo electrónico de la tienda:',
    'configuration_sconfig_mail_info' => 'Introduce tu dirección de correo electrónico para los correos electrónicos salientes',
    'configuration_sconfig_domain' => 'Dominio de la tienda:',
    'configuration_sconfig_language' => 'Idioma principal:',
    'configuration_sconfig_currency' => 'Moneda predeterminada:',
    'configuration_sconfig_currency_info' => 'Esta moneda se utilizará de forma predeterminada al definir los precios de los artículos',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dólar (EE. UU.)',
    'configuration_admin_currency_gbp' => 'Libra esterlina (Reino Unido)',
    'configuration_admin_username' => 'Nombre de inicio de sesión del administrador:',
    'configuration_admin_mail' => 'Dirección de correo electrónico del administrador:',
    'configuration_admin_name' => 'Nombre del administrador:',

    'configuration_admin_language_de' => 'Alemán',
    'configuration_admin_language_en' => 'Inglés',
    'configuration_admin_password' => 'Contraseña del administrador:',
    'configuration_admin_password_length' => 'La contraseña debe tener al menos %s caracteres.',

    'finish_header' => 'Instalación finalizada',
    'finish_info' => 'Has instalado nuevo5 correctamente.',
    'finish_info_heading' => '¡Hurra!',
    'finish_first_steps' => 'Guía de "primeros pasos"',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Ir al front-end de la tienda',
    'finish_admin' => 'Abrir el nuevo back-end',
    'finish_backend' => 'Abrir el back-end clásico',
    'finish_demo_data' => 'Para hacer pruebas hay datos de ejemplo: artículos, categorías y un mundo de compras. Si los necesitas, créalos en el <a href="%s" target="_blank">nuevo back-end, en «Setup»</a>; allí también puedes eliminarlos.',
    'finish_message' => '
<p>
    <strong>Bienvenido a nuevo5:</strong>
</p>
<p>
    Nos complace poder darte la bienvenida a nuestra comunidad. Has instalado nuevo5 correctamente.
<p>Ya puedes empezar a utilizar tu tienda. Si eres nuevo en nuevo5, te recomendamos que leas la guía <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Primeros pasos en nuevo5"</a>. Cuando te registres por primera vez en el back-end de la tienda, nuestro asistente de instalación te guiará para que definas los ajustes básicos.</p>
<p>¡Disfruta mucho de tu nueva tienda online!</p>',

    'error_required_fields' => 'Rellena todos los campos.',
    'error_title' => 'La instalación se ha detenido',
    'error_hint' => 'Corrige la causa y vuelve a iniciar la instalación.',
    'error_details' => 'Detalles técnicos',
    'leave_warning' => 'La instalación sigue en curso.',
];
