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

use Closure;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_TemplateMail;
use Shopware_Components_Translation;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Makes a mail of a template with invented data (MailSampleData), the way the shop makes its mails: with the settings,
 * the theme, the translation and the events of the chosen shop. Nothing is saved; the texts may differ from the stored
 * ones.
 */
class MailTemplateRenderer
{
    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Translation $translation,
        private readonly OrderLabels $labels,
    ) {
    }

    /**
     * @param array<string, string|bool> $values          fields that replace the stored ones
     * @param int|null                   $shopId          null: the default shop; also shops that are not active yet
     * @param bool                       $withAttachments only needed for a mail that is sent
     * @param array<string, mixed>       $data            replaces invented data
     */
    public function render(Mail $stored, array $values, ?int $shopId, bool $withAttachments, array $data = []): RenderedMail
    {
        $repository = $this->models->getRepository(Shop::class);
        $shop = $shopId === null ? $repository->getActiveDefault() : $repository->getById($shopId);
        if (!$shop instanceof Shop) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
        }

        // The core stores the data of every mail in the template. The copy is unknown to Doctrine, so they are not saved.
        $mail = self::detachedCopy($stored, $withAttachments);
        self::apply($mail, $values);
        $context = $data + $this->context($stored);

        try {
            $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
            $config = $this->config();
            $settings = $this->settings();

            $templateMail = clone $this->container->get('templatemail');
            \assert($templateMail instanceof Shopware_Components_TemplateMail);
            $templateMail->setStringCompiler(new MailStringCompiler(MailPreviewEngine::create($this->engine(), $settings)));

            $rendered = null;
            $error = null;
            try {
                $rendered = $templateMail->createMail($mail, ['sConfig' => $settings] + $context, $shop);
            } catch (Throwable $exception) {
                // Besides mistakes in the template e.g. a sender that is no mail address, or an event listener of a plugin
                $error = $exception instanceof MailTemplateError ? $exception : MailTemplateError::fromThrowable('', $exception);
            }

            return new RenderedMail(
                $rendered,
                $error,
                $settings->hidden(),
                $this->translatedFields($shop, (int) $stored->getId()),
                (int) $shop->getId(),
                (bool) $mail->isHtml(),
                (string) $config->get('mail'),
                (string) $config->get('shopName')
            );
        } finally {
            // Texts of the backend do not depend on a shop
            $this->container->get('snippets')->resetShop();
        }
    }

    /**
     * Subject and texts as they are stored for the shop, with its translation and before variables are filled in.
     *
     * @return list<string>
     */
    public function sources(Mail $mail, Shop $shop): array
    {
        $texts = $this->translations($shop, (int) $mail->getId()) + [
            'subject' => (string) $mail->getSubject(),
            'content' => (string) $mail->getContent(),
            'contentHtml' => (string) $mail->getContentHtml(),
        ];

        return [$texts['subject'], $texts['content'], ...($mail->isHtml() ? [$texts['contentHtml']] : [])];
    }

    /**
     * Checks syntax and commands with the rules the shop makes the mail with, so that only what fails there is reported.
     *
     * @param array<string, string> $values text by field
     *
     * @return list<MailTemplateError>
     */
    public function check(array $values, ?Mail $stored): array
    {
        $context = ['sShop' => '', 'sShopURL' => ''] + ($stored !== null ? $this->context($stored) : []);

        $engine = MailTemplateEngine::create($this->engine());
        try {
            return (new MailStringCompiler($engine, $context))->check($values);
        } finally {
            MailTemplateEngine::release($engine);
        }
    }

    /**
     * Invented data for the template.
     *
     * @return array<string, mixed>
     */
    public function context(Mail $mail): array
    {
        $name = (string) $mail->getName();
        $status = $mail->getStatus();
        $label = null;
        if ($status !== null) {
            $group = $status->getGroup() === 'payment' ? 'payment' : 'state';
            $label = $this->labels->states()[$group][(int) $status->getId()] ?? null;
        }
        $document = null;
        if (str_starts_with($name, 'document_')) {
            $document = $this->connection->fetchOne('SELECT name FROM s_core_documents WHERE `key` = ?', [substr($name, \strlen('document_'))]);
        }
        $stored = $mail->getContext();

        return MailSampleData::context($name, \is_array($stored) ? $stored : [], $label, \is_string($document) ? $document : null);
    }

    public function settings(): MailPreviewSettings
    {
        $config = $this->config();

        return new MailPreviewSettings(static fn (string $name): mixed => $config->get($name));
    }

    private function config(): Shopware_Components_Config
    {
        $config = $this->container->get('config');
        \assert($config instanceof Shopware_Components_Config);

        return $config;
    }

    private function engine(): Enlight_Template_Manager
    {
        $engine = $this->container->get('template');
        \assert($engine instanceof Enlight_Template_Manager);

        return $engine;
    }

    /**
     * @return list<string>
     */
    private function translatedFields(Shop $shop, int $id): array
    {
        return array_keys($this->translations($shop, $id));
    }

    /**
     * @return array<string, string> translated texts by field
     */
    private function translations(Shop $shop, int $id): array
    {
        $fallback = $shop->getFallback();
        $translation = $fallback !== null
            ? $this->translation->readWithFallback($shop->getId(), $fallback->getId(), 'config_mails', $id)
            : $this->translation->read($shop->getId(), 'config_mails', $id);

        $texts = [];
        foreach (MailStringCompiler::FIELDS as $field) {
            if (!empty($translation[$field])) {
                $texts[$field] = (string) $translation[$field];
            }
        }

        return $texts;
    }

    /**
     * @param array<string, string|bool> $values
     */
    private static function apply(Mail $mail, array $values): void
    {
        foreach ($values as $field => $value) {
            match ($field) {
                'fromMail' => $mail->setFromMail((string) $value),
                'fromName' => $mail->setFromName((string) $value),
                'subject' => $mail->setSubject((string) $value),
                'content' => $mail->setContent((string) $value),
                'contentHtml' => $mail->setContentHtml((string) $value),
                'isHtml' => $mail->setIsHtml((bool) $value),
                default => null,
            };
        }
    }

    /**
     * setAttachments() of the copy would empty the collection it shares with the stored template, and Doctrine would
     * delete the attachments; therefore the property is replaced.
     */
    private static function detachedCopy(Mail $stored, bool $withAttachments): Mail
    {
        $copy = clone $stored;
        if (!$withAttachments) {
            Closure::bind(static function (Mail $mail): void {
                $mail->attachments = new ArrayCollection();
            }, null, Mail::class)($copy);
        }

        return $copy;
    }
}
