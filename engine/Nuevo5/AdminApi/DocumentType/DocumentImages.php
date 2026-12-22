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

namespace Nuevo5\AdminApi\DocumentType;

use Doctrine\DBAL\Connection;
use Shopware\Components\Pdf\HtmlToPdfRenderer;

/**
 * Finds images the PDF will not show: files of the shop that do not exist, and addresses of other servers that are not
 * permitted (pdf.allowedRemoteHosts). Nothing is loaded for this.
 *
 * @phpstan-type Image array{url: string, reason: 'host'|'missing'}
 */
final class DocumentImages
{
    private const MAX = 20;

    public function __construct(private readonly HtmlToPdfRenderer $renderer, private readonly Connection $connection)
    {
    }

    /**
     * @return list<Image>
     */
    public function unavailable(string $html): array
    {
        // Addresses of existing files of the shops become paths of files here, the others stay
        $html = $this->renderer->localizeShopUrls($html);
        preg_match_all('#(?:<img\b[^>]*?\bsrc\s*=\s*["\']?|url\(\s*["\']?)((?:https?:)?//[^\s"\'<>()]+)#i', $html, $matches);
        $found = [];
        $shopHosts = null;
        foreach (array_unique($matches[1]) as $address) {
            $url = html_entity_decode($address, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $host = strtolower((string) parse_url(str_starts_with($url, '//') ? 'https:' . $url : $url, \PHP_URL_HOST));
            if (\in_array($host, $this->renderer->remoteHosts(), true)) {
                continue;
            }
            $shopHosts ??= $this->shopHosts();
            $found[] = ['url' => $url, 'reason' => \in_array($host, $shopHosts, true) ? 'missing' : 'host'];
            if (\count($found) === self::MAX) {
                break;
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function shopHosts(): array
    {
        $hosts = [];
        foreach ($this->connection->fetchAllAssociative('SELECT host, hosts FROM s_core_shops') as $row) {
            array_push($hosts, ...(preg_split('/\s+/', strtolower(trim($row['host'] . "\n" . $row['hosts']))) ?: []));
        }

        // A host can be stored with its port, the address above is compared without
        $hosts = array_map(static fn (string $host): string => (string) preg_replace('/:\d+$/', '', $host), $hosts);

        return array_values(array_filter(array_unique($hosts), static fn (string $host): bool => $host !== ''));
    }
}
