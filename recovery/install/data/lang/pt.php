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

    'menuitem_language-selection' => 'Início',
    'menuitem_requirements' => 'Requisitos do sistema',
    'menuitem_database-configuration' => 'Base de dados',
    'menuitem_database-import' => 'Instalação',
    'menuitem_configuration' => 'Configuração',
    'menuitem_finish' => 'Terminado',
    'menuitem_license' => 'Licença',

    'license_incorrect' => 'Aparentemente o código da licença introduzido não é válido',
    'license_does_not_match' => 'O código de licença introduzido não corresponde a qualquer versão comercial',
    'license_domain_error' => 'O código de licença introduzido não é válido para o domínio: ',

    'version_text' => '<strong>Versão:</strong>',
    'back' => 'Anterior',
    'forward' => 'Seguinte',
    'start' => 'Iniciar',
    'start_installation' => 'Iniciar instalação',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Idioma do assistente de instalação',
    'language-selection_header' => 'A sua instalação do nuevo5',
    'language-selection_info_message' => 'O idioma aqui escolhido aplica-se apenas ao assistente de instalação; o idioma da sua loja pode ser definido posteriormente.',
    'language-selection_welcome_message' => <<<EOT
<p>
    Ficamos muito satisfeitos com a sua intenção de integrar a nossa Comunidade nuevo5, uma rede mundial impressionante.
</p>
<p>
    Fazemos um acompanhamento passo a passo ao longo de todo o processo de instalação. Caso tenha dúvidas, coloque-as nas <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">discussões do nuevo5 no GitHub</a>.
</p>
<p>
    <strong>Mãos à obra</strong>
</p>
EOT
    ,
    'requirements_header' => 'Requisitos do sistema',
    'requirements_header_files' => 'Ficheiros e diretórios',
    'requirements_header_system' => 'Sistema',
    'requirements_files_info' => 'Os ficheiros e diretórios mencionados em seguida devem estar disponíveis e dispor de direitos de escrita',
    'requirements_tablefiles_colcheck' => 'Ficheiro/diretório',
    'requirements_tablefiles_colstatus' => 'Estado',
    'requirements_error' => '<h3 class="alert-heading">Atenção!</h3>Não estão satisfeitos todos os requisitos necessários para uma instalação correta',
    'requirements_success' => '<h3 class="alert-heading">Parabéns!</h3>Estão satisfeitos todos os requisitos para uma instalação correta',
    'requirements_warning' => '<h3 class="alert-heading">Quase pronto</h3>Pode continuar. Alguns valores estão abaixo do recomendado e estão assinalados em baixo. Ajuste-os antes de colocar a loja em funcionamento.',
    'requirements_php_info' => 'O seu servidor deve satisfazer os seguintes requisitos de sistema para que possa executar o nuevo5',
    'requirements_php_max_compatible_version' => 'Esta versão do nuevo5 suporta PHP até a versão %s. A funcionalidade completa com versões mais recentes do PHP não pode ser garantida.',
    'requirements_system_colcheck' => 'Requisitos',
    'requirements_system_colrequired' => 'Necessário',
    'requirements_system_colfound' => 'O seu sistema',
    'requirements_system_colstatus' => 'Estado',
    'requirements_show_all' => '(mostrar tudo)',
    'requirements_hide_all' => '(ocultar tudo)',

    'license_agreement_header' => 'Licença',
    'license_agreement_info' => 'Este programa é software livre ao abrigo da GNU Affero General Public License, versão 3 (AGPL-3.0-only), com uma permissão adicional para plugins nos termos da secção 7. O texto completo da licença, incluindo a exclusão de garantia e de responsabilidade, encontra-se abaixo e no ficheiro license.txt; as informações sobre as bibliotecas incluídas estão em THIRD-PARTY-NOTICES.md. Não é necessário aceitar a licença para instalar ou utilizar o programa (AGPLv3 secção 9).',

    'database-configuration_header' => 'Configurar a base de dados',
    'database-configuration_field_host' => 'Servidor da base de dados:',
    'database-configuration_advanced_settings' => 'Apresentar configurações avançadas',
    'database-configuration_field_port' => 'Porta da base de dados:',
    'database-configuration_field_socket' => 'Socket da base de dados (opcional):',
    'database-configuration_field_user' => 'Utilizador da base de dados:',
    'database-configuration_field_password' => 'Palavra-passe da base de dados:',
    'database-configuration_field_database' => 'Nome da base de dados:',
    'database-configuration_info' => 'Para instalar o nuevo5 no seu sistema são necessários os dados de acesso à base de dados. Caso não tenha a certeza dos dados que deve introduzir, contacte o seu administrador/anfitrião.',
    'database-configuration_version_error' => 'O seu servidor de base de dados (%1$s) é demasiado antigo. O nuevo5 requer, no mínimo, MySQL %2$s ou MariaDB %3$s. Atualize o servidor de base de dados ou contacte o seu fornecedor de alojamento.',
    'database-configuration_error_access' => 'O utilizador ou a palavra-passe não está correto.',
    'database-configuration_error_rights' => 'O utilizador não pode usar esta base de dados. Verifique o nome da base de dados e os direitos do utilizador.',
    'database-configuration_error_missing' => 'Esta base de dados não existe. Verifique o nome ou crie-a primeiro.',
    'database-configuration_error_connection' => 'O servidor de base de dados não responde. Verifique o servidor e a porta.',
    'database-configuration_error_shop' => 'Esta base de dados já contém tabelas de uma loja. O instalador não substitui nenhuma loja. Utilize uma base de dados vazia.',
    'database-configuration-create_new_database' => 'Criar uma nova base de dados',

    'database-import_header' => 'Instalação',
    'database-import_progress' => 'Progresso: ',
    'database-import-hint' => 'A base de dados tem de estar vazia. O instalador não substitui uma loja existente.',
    'database-import_error_empty' => 'Entretanto a base de dados foi esvaziada. Recarregue a página para recomeçar a instalação.',
    'migration_counter_text_migrations' => 'A atualizar a base de dados',
    'migration_counter_text_snippets' => 'A atualizar os fragmentos de texto',
    'migration_update_success' => 'Base de dados importada com êxito!',

    'configuration_header' => 'Configurações iniciais da loja',
    'configuration_sconfig_text' => 'Falta pouco! Agora é necessário definir a configuração inicial da sua loja para concluir a instalação. Tudo o que for definido pode, obviamente, ser modificado posteriormente!',
    'configuration_examples' => 'Preencher com dados de exemplo (apenas para lojas de teste)',
    'configuration_examples_info' => 'Preenche os campos vazios com exemplos. O que já introduziu mantém-se. A palavra-passe é sempre definida por si.',
    'configuration_sconfig_name' => 'Nome da sua loja:',
    'configuration_sconfig_name_info' => 'Introduza o nome da sua loja',
    'configuration_sconfig_mail' => 'Endereço de correio eletrónico da sua loja:',
    'configuration_sconfig_mail_info' => 'Indique o endereço de correio eletrónico para envio de correio eletrónico',
    'configuration_sconfig_domain' => 'Domínio da loja:',
    'configuration_sconfig_language' => 'Idioma principal:',
    'configuration_sconfig_currency' => 'Moeda predefinida:',
    'configuration_sconfig_currency_info' => 'Esta moeda é utilizada por defeito ao definir o preço do artigo',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dólar americano (US)',
    'configuration_admin_currency_gbp' => 'Libra inglesa (GB)',
    'configuration_admin_username' => 'Nome de início de sessão do admin:',
    'configuration_admin_mail' => 'Endereço de correio eletrónico do admin:',
    'configuration_admin_name' => 'Nome do admin:',

    'configuration_admin_language_de' => 'Alemão',
    'configuration_admin_language_en' => 'Inglês',
    'configuration_admin_password' => 'Palavra passe do admin:',
    'configuration_admin_password_length' => 'A palavra-passe deve ter pelo menos %s caracteres.',

    'finish_header' => 'Instalação concluída',
    'finish_info' => 'Instalou o nuevo5 com êxito!',
    'finish_info_heading' => 'Parabéns!',
    'finish_first_steps' => 'Guia "Passos iniciais"',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Ir para front-end da loja',
    'finish_admin' => 'Abrir o novo back-end',
    'finish_backend' => 'Abrir o back-end clássico',
    'finish_demo_data' => 'Para experimentar, existem dados de exemplo: artigos, categorias e um mundo de compras. Se precisar deles, crie-os no <a href="%s" target="_blank">novo back-end, em “Setup”</a>; também os pode remover aí.',
    'finish_message' => '
<p>
    <strong>Seja bem vindo ao nuevo5,</strong>
</p>
<p>
    Ficamos muitos satisfeitos em recebê-lo na nossa comunidade. Instalou o nuevo5 com êxito.
<p>A sua loja está operacional. Caso esteja agora a começar a utilizar o nuevo5, recomendamos a leitura do guia <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Passos iniciais no nuevo5"</a>. Caso esteja a entrar pela primeira vez no back-end da loja, terá a ajuda do nosso assistente de primeira execução para o guiar durante o processo.</p>
<p>Esperamos que se divirta na nossa nova loja online!</p>',

    'error_required_fields' => 'Preencha todos os campos.',
    'error_title' => 'A instalação parou',
    'error_hint' => 'Corrija a causa e inicie novamente a instalação.',
    'error_details' => 'Detalhes técnicos',
    'leave_warning' => 'A instalação ainda está em curso.',
];
