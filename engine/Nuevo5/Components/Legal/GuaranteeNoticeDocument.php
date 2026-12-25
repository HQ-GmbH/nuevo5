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

namespace Nuevo5\Components\Legal;

/**
 * HTML of the guarantee notice PDF (GuaranteeNoticeAttachment). The EU graphics are embedded unchanged and in full
 * width of the column (no element of the notice is editable, Annex I of Implementing Regulation (EU) 2025/1960; the
 * label is shown complete and undistorted, Annex II); texts of the shop are escaped.
 */
final class GuaranteeNoticeDocument
{
    /**
     * German defaults of the snippets (namespace frontend/detail/legal_info), used if a snippet is missing.
     */
    public const DEFAULT_TEXTS = [
        'GuaranteeDocumentTitle' => 'Hinweis auf das gesetzliche Gewährleistungsrecht',
        'GuaranteeDocumentIntro' => 'Zu Ihrer Bestellung %orderNumber% vom %orderDate%',
        'GuaranteeDocumentNoticeTitle' => 'Harmonisierte Mitteilung über das gesetzliche Gewährleistungsrecht',
        'GuaranteeDocumentLabelsTitle' => 'Haltbarkeitsgarantie des Herstellers',
        'GuaranteeDocumentArticleNumber' => 'Artikelnummer',
        'GuaranteeDocumentYears' => 'Jahre',
        'GuaranteeDocumentFilename' => 'Gewaehrleistungshinweis',
    ];

    /**
     * @param array{title: string, intro: string, noticeTitle: string, labelsTitle: string, articleNumber: string, years: string} $texts
     * @param string|null                                                                                                         $notice    image of the notice as data URI
     * @param list<array{ordernumber: string, name: string, years: string, image: string}>                                        $labels
     * @param string                                                                                                              $noticeAlt text of the notice for screen readers, "" for its title
     */
    public static function html(array $texts, ?string $notice, array $labels, string $noticeAlt = ''): string
    {
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . self::escape($texts['title']) . '</title>'
            . '<style>'
            . 'body { font-family: "dejavu sans condensed", sans-serif; font-size: 10pt; color: #000; }'
            . 'h1 { font-size: 14pt; margin: 0 0 2mm 0; }'
            . 'h2 { font-size: 11pt; margin: 6mm 0 3mm 0; }'
            . 'p { margin: 0 0 2mm 0; }'
            . '.notice { page-break-inside: avoid; }'
            . '.notice img { width: 100%; }'
            . '.label { page-break-inside: avoid; margin: 0 0 6mm 0; }'
            . '.label img { width: 95mm; }'
            . '</style></head><body>'
            . '<h1>' . self::escape($texts['title']) . '</h1>'
            . '<p>' . self::escape($texts['intro']) . '</p>';

        if ($notice !== null) {
            $html .= '<div class="notice"><h2>' . self::escape($texts['noticeTitle']) . '</h2>'
                . '<img src="' . self::escape($notice) . '" alt="' . self::escape($noticeAlt !== '' ? $noticeAlt : $texts['noticeTitle']) . '"></div>';
        }

        if ($labels !== []) {
            $html .= '<h2>' . self::escape($texts['labelsTitle']) . '</h2>';
            foreach ($labels as $label) {
                $caption = $label['name'] . ' (' . $texts['articleNumber'] . ' ' . $label['ordernumber'] . ')';
                if ($label['years'] !== '') {
                    $caption .= ': ' . $label['years'] . ' ' . $texts['years'];
                }
                $html .= '<div class="label"><p>' . self::escape($caption) . '</p>'
                    . '<img src="' . self::escape($label['image']) . '" alt="' . self::escape($caption) . '"></div>';
            }
        }

        return $html . '</body></html>';
    }

    /**
     * File name of the attachment: base name and order number, reduced to letters, digits, "-" and "_".
     */
    public static function filename(string $base, string $orderNumber): string
    {
        $clean = static fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $value), '-');

        $base = $clean($base);
        if ($base === '') {
            $base = self::DEFAULT_TEXTS['GuaranteeDocumentFilename'];
        }
        $orderNumber = $clean($orderNumber);

        return $base . ($orderNumber !== '' ? '-' . $orderNumber : '') . '.pdf';
    }

    /**
     * MIME type of an image by its signature: image/png, image/jpeg, image/gif or "" (other content).
     */
    public static function imageType(string $content): string
    {
        if (str_starts_with($content, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if (str_starts_with($content, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($content, 'GIF87a') || str_starts_with($content, 'GIF89a')) {
            return 'image/gif';
        }

        return '';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
