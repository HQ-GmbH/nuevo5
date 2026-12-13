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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Commands;

use RuntimeException;
use Shopware\Components\Theme\Installer;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ThemeInitializeCommand extends ShopwareCommand
{
    /**
     * @var \Doctrine\DBAL\Connection
     */
    private $conn;

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->setName('sw:theme:initialize')
            ->setDescription('Initializes themes. Enables the theme nuevo5 for the default shop.');
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var Installer $themeInstaller */
        $themeInstaller = $this->container->get(\Shopware\Components\Theme\Installer::class);
        $themeInstaller->synchronize();

        $this->conn = $this->container->get(\Doctrine\DBAL\Connection::class);

        // nuevo5: new installations use the theme nuevo5 (documents keep the templates of Responsive/Bare)
        $this->updateDefaultTemplateId($this->getTemplateId('Nuevo5') ?? $this->getResponsiveTemplateId(), $this->getResponsiveTemplateId());

        $output->writeln('Themes initialized');

        return 0;
    }

    /**
     * @return int
     */
    private function getResponsiveTemplateId()
    {
        $templateId = $this->getTemplateId('Responsive');

        if (!$templateId) {
            throw new RuntimeException('Could not get id for default template');
        }

        return (int) $templateId;
    }

    private function getTemplateId(string $template): ?int
    {
        $templateId = $this->conn->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [$template]);

        return $templateId === false ? null : (int) $templateId;
    }

    private function updateDefaultTemplateId(int $templateId, int $documentTemplateId): void
    {
        $sql = <<<'EOF'
UPDATE s_core_shops
SET template_id = :templateId,
    document_template_id = :documentTemplateId
WHERE `default` = 1
EOF;

        $this->conn->executeStatement($sql, ['templateId' => $templateId, 'documentTemplateId' => $documentTemplateId]);
    }
}
