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

namespace Shopware\Recovery\Install\Service;

use PDO;
use RuntimeException;
use Shopware\Components\Theme\Installer as ThemeInstaller;

class ThemeService
{
    /**
     * @var PDO
     */
    private $conn;

    /**
     * @var ThemeInstaller
     */
    private $themeInstaller;

    public function __construct(PDO $conn, ThemeInstaller $themeInstaller)
    {
        $this->themeInstaller = $themeInstaller;
        $this->conn = $conn;
    }

    /**
     * nuevo5: new installations use the theme nuevo5 (falls back to Responsive if the theme is missing);
     * documents keep the templates of Responsive/Bare. The method name is kept for compatibility.
     */
    public function activateResponsiveTheme()
    {
        $this->themeInstaller->synchronize();

        $responsiveId = $this->getTemplateId('Responsive');
        if ($responsiveId === null) {
            throw new RuntimeException('Could not get id for default template');
        }

        $this->updateDefaultTemplateId($this->getTemplateId('Nuevo5') ?? $responsiveId, $responsiveId);
    }

    private function getTemplateId(string $template): ?int
    {
        $statement = $this->conn->prepare('SELECT id FROM s_core_templates WHERE template = :template');
        $statement->execute(['template' => $template]);
        $templateId = $statement->fetchColumn(0);

        return $templateId ? (int) $templateId : null;
    }

    private function updateDefaultTemplateId(int $templateId, int $documentTemplateId): void
    {
        $sql = <<<'EOF'
UPDATE s_core_shops
SET template_id = :templateId,
    document_template_id = :documentTemplateId
WHERE `default` = 1
EOF;

        $statement = $this->conn->prepare($sql);
        $statement->execute(['templateId' => $templateId, 'documentTemplateId' => $documentTemplateId]);
    }
}
