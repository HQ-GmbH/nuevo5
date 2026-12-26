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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\Components\Mail\BlockedMailCommandException;
use Nuevo5\Components\Template\StoredTemplates;
use Nuevo5\Components\Template\StorefrontTexts;

/**
 * Finds texts other than mail templates that are stored in the database, run as a template and use a command that is
 * not allowed there. Nothing is run. Mail templates: {@see \Nuevo5\AdminApi\MailTemplate\BlockedMailTexts}.
 */
final class StoredTexts
{
    /**
     * Settings with the addresses for search engines
     */
    private const SEO = [
        'routerarticletemplate', 'routercategorytemplate', 'seoSupplierRouteTemplate', 'routerblogtemplate',
        'routercampaigntemplate', 'seoCustomSiteRouteTemplate', 'seoFormRouteTemplate', 'seostaticurls',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Template_Manager $template,
        private readonly ShopSettings $settings,
    ) {
    }

    /**
     * Documents, newsletters, product exports and addresses for search engines: they are not created with such a command.
     *
     * @return iterable<CheckFinding>
     */
    public function templates(): iterable
    {
        $engine = StoredTemplates::engine($this->template);

        $documents = $this->rows('SELECT documentID AS id, value AS text FROM s_core_documents_box WHERE value');
        foreach ($this->translations('documents') as [$id, $values]) {
            // Texts by name of the element, e.g. "Header_Value"
            foreach ($values as $name => $value) {
                if (str_ends_with($name, '_Value')) {
                    $documents[] = [$id, $value];
                }
            }
        }
        yield from $this->findings($engine, $documents, 'document', RecordLabels::DOCUMENT_TYPE, Severity::Error);

        // Sent ones do not matter any more
        $newsletters = [];
        foreach (['m.subject', 'm.sendermail', 'm.sendername'] as $column) {
            $newsletters[] = "SELECT m.id, $column AS text FROM s_campaigns_mailings m WHERE m.status < 2 AND $column";
        }
        $container = 'SELECT m.id, %1$s AS text FROM s_campaigns_mailings m INNER JOIN s_campaigns_containers c ON c.promotionID = m.id %2$s WHERE m.status < 2 AND %1$s';
        $newsletters[] = \sprintf($container, 'c.description', '');
        $newsletters[] = \sprintf($container, 'h.html', 'INNER JOIN s_campaigns_html h ON h.parentID = c.id');
        $newsletters[] = \sprintf($container, 'l.description', 'INNER JOIN s_campaigns_links l ON l.parentID = c.id');
        yield from $this->findings($engine, $this->rows(...$newsletters), 'newsletter', RecordLabels::NEWSLETTER, Severity::Error);

        $exports = [
            ...$this->rows('SELECT id, header AS text FROM s_export WHERE active = 1 AND header'),
            // The body is run within a loop: {foreachelse} and the like are correct there
            ...array_map(static fn (array $row): array => [$row[0], '{foreach $sArticles as $sArticle}' . $row[1] . '{/foreach}'], $this->rows('SELECT id, body AS text FROM s_export WHERE active = 1 AND body')),
            ...$this->rows('SELECT id, footer AS text FROM s_export WHERE active = 1 AND footer'),
        ];
        yield from $this->findings($engine, $exports, 'product_export', RecordLabels::PRODUCT_EXPORT, Severity::Error);

        yield from $this->findings($engine, $this->settings(self::SEO), 'setting', RecordLabels::SETTING, Severity::Error);

        yield from $this->findings($engine, $this->contentTypes(), 'content_type', RecordLabels::CONTENT_TYPE, Severity::Error);
    }

    /**
     * Texts within a page: the page appears without the command.
     *
     * @return iterable<CheckFinding>
     */
    public function onPages(): iterable
    {
        if (!StorefrontTexts::hasRules($this->template)) {
            return;
        }
        $engine = StorefrontTexts::engine($this->template);

        $countries = [...$this->rows('SELECT id, notice AS text FROM s_core_countries WHERE notice'), ...$this->translated('config_countries', 'notice')];
        yield from $this->findings($engine, $countries, 'country', RecordLabels::COUNTRY);

        $payments = [
            ...$this->rows('SELECT id, additionaldescription AS text FROM s_core_paymentmeans WHERE additionaldescription'),
            ...$this->translated('config_payment', 'additionalDescription'),
            ...$this->translated('config_payment', 'additionaldescription'),
        ];
        yield from $this->findings($engine, $payments, 'payment_method', RecordLabels::PAYMENT_METHOD);

        yield from $this->findings($engine, $this->codeElements(), 'emotion', RecordLabels::EMOTION);

        $pages = [];
        foreach ([1, 2, 3] as $number) {
            foreach ($this->rows("SELECT id, tpl{$number}path AS text FROM s_cms_static WHERE tpl{$number}path") as [$id, $path]) {
                if (preg_match('/^(?:snippet:)*(?:string|eval):(.*)$/s', $path, $text) === 1) {
                    $pages[] = [$id, $text[1]];
                }
            }
        }
        yield from $this->findings($engine, $pages, 'shop_page', RecordLabels::SHOP_PAGE);

        yield from $this->findings($engine, $this->settings(['mainFeatures']), 'setting', RecordLabels::SETTING);

        yield from $this->findings($engine, $this->rows('SELECT id, value AS text FROM s_core_snippets WHERE value'), 'snippet', RecordLabels::SNIPPET, isSnippet: true);
    }

    /**
     * One finding for each record.
     *
     * @param iterable<array{0: int, 1: string}> $texts id of the record and text
     *
     * @return iterable<CheckFinding>
     */
    private function findings(Enlight_Template_Manager $engine, iterable $texts, string $code, string $record, Severity $severity = Severity::Warning, bool $isSnippet = false): iterable
    {
        $found = [];
        foreach ($texts as [$id, $text]) {
            $blocked = isset($found[$id]) ? null : StorefrontTexts::firstBlocked($engine, $text, $isSnippet);
            if ($blocked instanceof BlockedMailCommandException) {
                $found[$id] = true;
                // Another mistake in the record is a new finding
                $reason = $code . '_' . substr(sha1($blocked->command . '|' . $blocked->templateLine), 0, 12);
                yield new CheckFinding($reason, $severity, $code, $id, $record, params: ['line' => $blocked->templateLine ?? 1]);
            }
        }
    }

    /**
     * @param string ...$queries columns "id" and "text", ending with the name of the column of the text
     *
     * @return list<array{0: int, 1: string}> without texts that have no command
     */
    private function rows(string ...$queries): array
    {
        $rows = [];
        foreach ($queries as $query) {
            foreach ($this->connection->fetchAllAssociative($query . " LIKE '%{%'") as $row) {
                $rows[] = [(int) $row['id'], (string) $row['text']];
            }
        }

        return $rows;
    }

    /**
     * Templates for the addresses of the entries of content types.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function contentTypes(): array
    {
        $texts = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, config FROM s_content_types') as $id => $config) {
            $type = json_decode((string) $config, true);
            $template = \is_array($type) && !empty($type['showInFrontend']) ? $type['seoUrlTemplate'] ?? null : null;
            if (\is_string($template) && $template !== '') {
                $texts[] = [(int) $id, $template];
            }
        }

        return $texts;
    }

    /**
     * Code elements of shopping worlds, with their translations.
     *
     * @return list<array{0: int, 1: string}> with the id of the shopping world
     */
    private function codeElements(): array
    {
        $texts = [];
        foreach ($this->rows(
            "SELECT e.id, v.value AS text FROM s_emotion_element_value v
             INNER JOIN s_library_component_field f ON f.id = v.fieldID AND f.name = 'smarty'
             INNER JOIN s_emotion_element l ON l.id = v.elementID
             INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL WHERE v.value"
        ) as [$id, $text]) {
            $texts[] = [$id, self::element($text)];
        }
        $emotions = $this->connection->fetchAllKeyValue('SELECT l.id, e.id FROM s_emotion_element l INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL');
        foreach ($this->translated('emotionElement', 'smarty') as [$elementId, $text]) {
            if (isset($emotions[$elementId])) {
                $texts[] = [(int) $emotions[$elementId], $text];
            }
        }

        return $texts;
    }

    /**
     * Some versions of the classic backend stored the texts of elements as JSON.
     */
    private static function element(string $text): string
    {
        $decoded = str_starts_with($text, '"') ? json_decode($text, true) : null;

        return \is_string($decoded) ? $decoded : $text;
    }

    /**
     * @param list<string> $names
     *
     * @return list<array{0: int, 1: string}> with the id of the setting
     */
    private function settings(array $names): array
    {
        $texts = [];
        foreach ($names as $name) {
            $id = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
            foreach (array_unique(array_filter($this->settings->ofActiveShops($name), \is_string(...))) as $text) {
                $texts[] = [$id, $text];
            }
        }

        return $texts;
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    private function translated(string $type, string $field): array
    {
        $texts = [];
        foreach ($this->translations($type) as [$id, $values]) {
            if (isset($values[$field])) {
                $texts[] = [$id, $values[$field]];
            }
        }

        return $texts;
    }

    /**
     * Texts of the translations of a type, of the collective ones (key 1, records within) as well.
     *
     * @return list<array{0: int, 1: array<array-key, string>}> id of the record and texts by field
     */
    private function translations(string $type): array
    {
        $rows = $this->connection->fetchAllAssociative("SELECT objectkey, objectdata FROM s_core_translations WHERE objecttype = ? AND objectdata LIKE '%{%'", [$type]);
        $translations = [];
        foreach ($rows as $row) {
            $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
            if (!\is_array($data)) {
                continue;
            }
            $values = array_filter($data, \is_string(...));
            if ($values !== []) {
                $translations[] = [(int) $row['objectkey'], $values];
            }
            foreach (array_filter($data, \is_array(...)) as $id => $record) {
                $translations[] = [(int) $id, array_filter($record, \is_string(...))];
            }
        }

        return $translations;
    }
}
