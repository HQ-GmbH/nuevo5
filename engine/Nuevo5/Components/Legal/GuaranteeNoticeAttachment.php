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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\Components\Pdf\DocumentLanguage;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Throwable;

/**
 * PDF with the harmonised notice on the legal guarantee and the harmonised labels of durability guarantees for the
 * order confirmation mail (docs/ROADMAP.md, phase R2).
 *
 * In Germany the confirmation of a distance contract on a durable medium has to contain the information of
 * Art. 246a EGBGB (§ 312f Abs. 2 BGB), among them the notice (Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 EGBGB) and the
 * label (Nr. 11a), unless it was provided on a durable medium before. Design and content of both are laid down in
 * Annexes I and II of Implementing Regulation (EU) 2025/1960; for contracts concluded via an online interface they
 * are in colour. The graphics are stored by the operator and embedded unchanged.
 *
 * The PDF is created only if the option "nuevo5GuaranteeNoticeOrderMail" is on and the notice or the labels are
 * shown in the shop (nuevo5GuaranteeNoticeActive, nuevo5GuaranteeLabelActive). Plugins change the document with the
 * events EVENT_FILTER_HTML and EVENT_FILTER_ATTACHMENT.
 */
class GuaranteeNoticeAttachment
{
    /**
     * Filter of the HTML before rendering. Return value: string. Arguments: orderNumber, notice (bool), labels
     * (list of array{ordernumber: string, name: string, years: string}), variables (variables of the order mail).
     */
    public const EVENT_FILTER_HTML = 'Nuevo5_Legal_GuaranteeNotice_FilterHtml';

    /**
     * Filter of the attachment. Return value: array{filename: string, content: string, mimeType: string}, or false to
     * send the mail without it (null is ignored by Enlight filters). Arguments as EVENT_FILTER_HTML.
     */
    public const EVENT_FILTER_ATTACHMENT = 'Nuevo5_Legal_GuaranteeNotice_FilterAttachment';

    public const SNIPPET_NAMESPACE = 'frontend/detail/legal_info';

    /**
     * Image types embedded in the PDF (Dompdf reads them without further extensions).
     */
    private const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif'];

    private const MAX_IMAGE_BYTES = 10485760;

    public function __construct(
        private readonly Shopware_Components_Config $config,
        private readonly Connection $connection,
        private readonly MediaServiceInterface $mediaService,
        private readonly HtmlToPdfRenderer $renderer,
        private readonly Enlight_Event_EventManager $events,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly LoggerInterface $logger,
        private readonly ?ContextServiceInterface $contextService = null
    ) {
    }

    /**
     * True if the PDF may be created in the current shop (switch on and notice or labels shown).
     */
    public function isEnabled(): bool
    {
        if (!$this->config->get('nuevo5GuaranteeNoticeOrderMail')) {
            return false;
        }

        return (bool) $this->config->get('nuevo5GuaranteeNoticeActive') || (bool) $this->config->get('nuevo5GuaranteeLabelActive');
    }

    /**
     * Creates the attachment for the order confirmation, or null if there is nothing to send (switched off, no notice
     * image stored and no article with a label) or the PDF could not be created. Errors are logged; the order mail is
     * sent in any case.
     *
     * @param array<string, mixed> $variables variables of the order mail (sOrder::sendMail)
     *
     * @return array{filename: string, content: string, mimeType: string}|null
     */
    public function create(array $variables): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $orderNumber = (string) ($variables['ordernumber'] ?? '');

        try {
            $notice = null;
            if ($this->config->get('nuevo5GuaranteeNoticeActive')) {
                $notice = $this->imageDataUri((string) $this->config->get('nuevo5GuaranteeNoticeImage'));
            }

            $labels = [];
            if ($this->config->get('nuevo5GuaranteeLabelActive')) {
                $labels = $this->labels($variables['sOrderDetails'] ?? []);
            }

            if ($notice === null && $labels === []) {
                return null;
            }

            $arguments = [
                'subject' => $this,
                'orderNumber' => $orderNumber,
                'notice' => $notice !== null,
                'labels' => array_map(
                    static fn (array $label): array => ['ordernumber' => $label['ordernumber'], 'name' => $label['name'], 'years' => $label['years']],
                    $labels
                ),
                'variables' => $variables,
            ];

            $html = GuaranteeNoticeDocument::html(
                $this->texts($orderNumber, (string) ($variables['sOrderDay'] ?? '')),
                $notice,
                $labels,
                trim((string) $this->config->get('nuevo5GuaranteeNoticeAlt'))
            );
            $html = (string) $this->events->filter(self::EVENT_FILTER_HTML, $html, $arguments);
            $html = DocumentLanguage::declare($html, $this->locale());

            $attachment = [
                'filename' => GuaranteeNoticeDocument::filename($this->snippet('GuaranteeDocumentFilename'), $orderNumber),
                'content' => $this->renderer->render($html, ['format' => 'A4', 'orientation' => 'P', 'margin_top' => 15, 'margin_right' => 15, 'margin_bottom' => 15, 'margin_left' => 15]),
                'mimeType' => 'application/pdf',
            ];

            $attachment = $this->filterAttachment($attachment, $arguments);
        } catch (Throwable $e) {
            $this->logger->error('Guarantee notice PDF for order ' . $orderNumber . ' could not be created: ' . $e->getMessage(), ['exception' => $e]);

            return null;
        }

        if (!\is_array($attachment) || !\is_string($attachment['content'] ?? null) || $attachment['content'] === '') {
            return null;
        }

        return [
            'filename' => \is_string($attachment['filename'] ?? null) && $attachment['filename'] !== '' ? $attachment['filename'] : GuaranteeNoticeDocument::filename('', $orderNumber),
            'content' => $attachment['content'],
            'mimeType' => \is_string($attachment['mimeType'] ?? null) && $attachment['mimeType'] !== '' ? $attachment['mimeType'] : 'application/pdf',
        ];
    }

    /**
     * Labels of the ordered articles (positions of mode 0), one per article number, in the order of the positions.
     * The attributes are read per variant, as on the product and the last order page.
     *
     * @return list<array{ordernumber: string, name: string, years: string, image: string}>
     */
    private function labels(mixed $details): array
    {
        if (!\is_array($details)) {
            return [];
        }

        $positions = [];
        foreach ($details as $detail) {
            if (!\is_array($detail) || (int) ($detail['modus'] ?? 0) !== 0) {
                continue;
            }
            $number = trim((string) ($detail['ordernumber'] ?? ''));
            if ($number !== '' && !isset($positions[$number])) {
                $positions[$number] = (string) ($detail['articlename'] ?? $number);
            }
        }
        if ($positions === []) {
            return [];
        }

        /** @var array<string, array{label: string|null, years: string|null}> $attributes */
        $attributes = $this->connection->fetchAllAssociativeIndexed(
            'SELECT d.ordernumber, a.nuevo5_guarantee_label AS label, a.nuevo5_guarantee_years AS years
             FROM s_articles_details d
             INNER JOIN s_articles_attributes a ON a.articledetailsID = d.id
             WHERE d.ordernumber IN (:numbers)',
            ['numbers' => array_map('strval', array_keys($positions))],
            ['numbers' => ArrayParameterType::STRING]
        );

        $labels = [];
        foreach ($positions as $number => $name) {
            $number = (string) $number;
            $path = trim((string) ($attributes[$number]['label'] ?? ''));
            if ($path === '') {
                continue;
            }
            $image = $this->imageDataUri($path);
            if ($image === null) {
                continue;
            }
            $labels[] = [
                'ordernumber' => $number,
                'name' => $name,
                'years' => trim((string) ($attributes[$number]['years'] ?? '')),
                'image' => $image,
            ];
        }

        return $labels;
    }

    /**
     * Image of the media storage as data URI, or null (no path, file missing, not an image of IMAGE_TYPES, too large).
     * No remote requests: the file is read from the shop's media storage.
     */
    private function imageDataUri(string $path): ?string
    {
        $path = trim($path);
        if ($path === '' || str_contains($path, '..') || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1) {
            return null;
        }

        if (!$this->mediaService->has($path)) {
            $this->logger->warning('Guarantee notice PDF: image not found in the media storage: ' . $path);

            return null;
        }

        $content = $this->mediaService->read($path);
        if (!\is_string($content) || $content === '' || \strlen($content) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $type = GuaranteeNoticeDocument::imageType($content);
        if (!\in_array($type, self::IMAGE_TYPES, true)) {
            $this->logger->warning('Guarantee notice PDF: unsupported image type for ' . $path);

            return null;
        }

        return 'data:' . $type . ';base64,' . base64_encode($content);
    }

    /**
     * @return array{title: string, intro: string, noticeTitle: string, labelsTitle: string, articleNumber: string, years: string}
     */
    private function texts(string $orderNumber, string $orderDay): array
    {
        return [
            'title' => $this->snippet('GuaranteeDocumentTitle'),
            'intro' => strtr($this->snippet('GuaranteeDocumentIntro'), ['%orderNumber%' => $orderNumber, '%orderDate%' => $orderDay]),
            'noticeTitle' => $this->snippet('GuaranteeDocumentNoticeTitle'),
            'labelsTitle' => $this->snippet('GuaranteeDocumentLabelsTitle'),
            'articleNumber' => $this->snippet('GuaranteeDocumentArticleNumber'),
            'years' => $this->snippet('GuaranteeDocumentYears'),
        ];
    }

    /**
     * Language for screen readers; "" if the mail is sent without a shop, e.g. on the command line
     */
    private function locale(): string
    {
        try {
            return (string) $this->contextService?->getShopContext()->getShop()->getLocale()?->getLocale();
        } catch (Throwable) {
            return '';
        }
    }

    private function snippet(string $name): string
    {
        $value = $this->snippets->getNamespace(self::SNIPPET_NAMESPACE)->get($name, GuaranteeNoticeDocument::DEFAULT_TEXTS[$name] ?? '');

        return \is_string($value) ? $value : '';
    }

    /**
     * Plugins may return anything: the caller checks the result.
     *
     * @param array<string, mixed> $attachment
     * @param array<string, mixed> $arguments
     */
    private function filterAttachment(array $attachment, array $arguments): mixed
    {
        return $this->events->filter(self::EVENT_FILTER_ATTACHMENT, $attachment, $arguments);
    }
}
