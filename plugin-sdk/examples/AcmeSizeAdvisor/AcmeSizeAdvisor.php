<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\Connection;
use Shopware\Components\Plugin;
use Shopware\Components\Plugin\Context\ActivateContext;
use Shopware\Components\Plugin\Context\DeactivateContext;
use Shopware\Components\Plugin\Context\InstallContext;
use Shopware\Components\Plugin\Context\UninstallContext;
use Shopware\Components\Plugin\Context\UpdateContext;

class AcmeSizeAdvisor extends Plugin
{
    private const TABLES = [
        'acme_size_table' => 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            UNIQUE KEY name (name)',
        'acme_size_row' => 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            table_id INT UNSIGNED NOT NULL,
            size VARCHAR(20) NOT NULL,
            chest_from SMALLINT UNSIGNED NOT NULL, chest_to SMALLINT UNSIGNED NOT NULL,
            waist_from SMALLINT UNSIGNED NOT NULL, waist_to SMALLINT UNSIGNED NOT NULL,
            hip_from SMALLINT UNSIGNED NOT NULL, hip_to SMALLINT UNSIGNED NOT NULL,
            KEY table_id (table_id)',
        'acme_size_table_article' => 'article_id INT UNSIGNED NOT NULL PRIMARY KEY,
            table_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            KEY table_id (table_id),
            KEY created_at (created_at)',
    ];

    /**
     * The shop uses Resources/views/ only with this
     */
    protected $autoloadViews = true;

    public function install(InstallContext $context): void
    {
        // The tables may still be there from an installation whose data were kept
        foreach (self::TABLES as $name => $columns) {
            $this->connection()->executeStatement('CREATE TABLE IF NOT EXISTS ' . $name . ' (' . $columns . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }

        $element = $this->container->get('shopware.emotion_component_installer')->createOrUpdate($this->getName(), 'Größentabelle', [
            'name' => 'Größentabelle',
            'xtype' => 'acme-size-table',
            'template' => 'component_acme_size_table',
            'cls' => 'acme-size-table-element',
        ]);
        $element->createTextField(['name' => 'headline', 'fieldLabel' => 'Überschrift', 'allowBlank' => true]);
        $element->createNumberField(['name' => 'table_id', 'fieldLabel' => 'Größentabelle', 'allowBlank' => false]);
    }

    public function activate(ActivateContext $context): void
    {
        // Templates, scripts and styles of the shop change
        $context->scheduleClearCache(ActivateContext::CACHE_LIST_ALL);
    }

    public function update(UpdateContext $context): void
    {
        $context->scheduleClearCache(UpdateContext::CACHE_LIST_ALL);
    }

    public function deactivate(DeactivateContext $context): void
    {
        $context->scheduleClearCache(DeactivateContext::CACHE_LIST_ALL);
    }

    public function uninstall(UninstallContext $context): void
    {
        if (!$context->keepUserData()) {
            // Element, rights and the secret of the webhook are removed by the shop
            $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', array_keys(self::TABLES)));
        }
        $context->scheduleClearCache(UninstallContext::CACHE_LIST_ALL);
    }

    private function connection(): Connection
    {
        return $this->container->get('dbal_connection');
    }
}
