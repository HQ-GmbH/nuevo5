<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\AdminApi\MailTemplate;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\SystemCheck\Check\ShopSettings;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Mail;

/**
 * Finds stored texts of mails that use a command not allowed in mail templates. Nothing is run. Syntax errors are left
 * out: a tag of a plugin that is registered in the shop only looks the same here.
 */
final class BlockedMailTexts
{
    /**
     * Settings that the mail templates include as a template
     */
    private const SETTINGS = ['emailheaderplain', 'emailfooterplain', 'emailheaderhtml', 'emailfooterhtml'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly MailTemplateRenderer $renderer,
        private readonly ShopSettings $settings,
    ) {
    }

    /**
     * @return array<int, array{error: MailTemplateError, shopId: int|null}> first mistake by id of the template, with
     *                                                                       the shop if it is in a translation
     */
    public function templates(): array
    {
        $translations = $this->translations();
        $found = [];
        foreach ($this->models->getRepository(Mail::class)->findBy([], ['id' => 'ASC']) as $mail) {
            $id = (int) $mail->getId();
            foreach ([[null, self::stored($mail)], ...($translations[$id] ?? [])] as [$shopId, $values]) {
                $error = $this->firstBlocked($values, $mail);
                if ($error !== null) {
                    $found[$id] = ['error' => $error, 'shopId' => $shopId];
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, string> label by name of the setting
     */
    public function settings(): array
    {
        $found = [];
        foreach (self::SETTINGS as $name) {
            foreach (array_unique(array_filter($this->settings->ofActiveShops($name), \is_string(...))) as $text) {
                if ($this->firstBlocked([$name => $text], null) !== null) {
                    $label = $this->connection->fetchOne('SELECT label FROM s_core_config_elements WHERE name = ?', [$name]);
                    $found[$name] = \is_string($label) && $label !== '' ? $label : $name;
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @param array<string, string> $values
     */
    private function firstBlocked(array $values, ?Mail $mail): ?MailTemplateError
    {
        foreach ($this->renderer->check($values, $mail) as $error) {
            if ($error->reason === 'blocked') {
                return $error;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> only what the shop sends
     */
    private static function stored(Mail $mail): array
    {
        $values = [
            'subject' => (string) $mail->getSubject(),
            'fromMail' => (string) $mail->getFromMail(),
            'fromName' => (string) $mail->getFromName(),
            'content' => (string) $mail->getContent(),
        ];

        return $mail->isHtml() ? $values + ['contentHtml' => (string) $mail->getContentHtml()] : $values;
    }

    /**
     * @return array<int, list<array{0: int, 1: array<string, string>}>> shop and texts by id of the template
     */
    private function translations(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT objectkey, objectlanguage, objectdata FROM s_core_translations WHERE objecttype = 'config_mails' ORDER BY objectkey, objectlanguage"
        );
        $translations = [];
        foreach ($rows as $row) {
            $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
            $values = array_filter(array_intersect_key(\is_array($data) ? $data : [], array_flip(MailStringCompiler::FIELDS)), \is_string(...));
            $translations[(int) $row['objectkey']][] = [(int) $row['objectlanguage'], $values];
        }

        return $translations;
    }
}
