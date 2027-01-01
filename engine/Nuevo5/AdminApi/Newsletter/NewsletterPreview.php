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

namespace Nuevo5\AdminApi\Newsletter;

use Closure;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailPreviewEngine;
use Nuevo5\AdminApi\MailTemplate\MailPreviewSettings;
use Nuevo5\AdminApi\MailTemplate\MailSampleData;
use Nuevo5\AdminApi\MailTemplate\MailStringCompiler;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\MailTemplate\RenderedMail;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Nuevo5\Components\Newsletter\NewsletterHeadline;
use Nuevo5\Components\Newsletter\NewsletterTracking;
use Shopware\Components\DependencyInjection\Container as ShopContainer;
use Shopware\Models\Newsletter\Container;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Controllers_Backend_Newsletter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Makes a newsletter as the shop does, with an invented recipient and an example code instead of a voucher code. The
 * texts may differ from the stored ones; nothing is saved and nothing is counted.
 */
class NewsletterPreview
{
    /**
     * Texts whose mistakes are looked for one by one, so that the message names the field
     */
    private const TEXTS = ['subject', 'senderName', 'headline', 'content'];

    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly NewsletterShop $shop,
    ) {
    }

    /**
     * @param array<string, mixed>               $fields all fields of the newsletter, see NewsletterDetails::fields()
     * @param int|null                           $id     stored newsletter the fields belong to
     * @param (Closure(RenderedMail): void)|null $then   called while the shop is active, e.g. to send the mail
     */
    public function render(array $fields, ?int $id, ?Closure $then = null): RenderedMail
    {
        return $this->shop->in((int) $fields['shopId'], (string) $fields['customerGroup'], function (Shop $shop, array $group) use ($fields, $id, $then): RenderedMail {
            $config = $this->container->get('config');
            \assert($config instanceof Shopware_Components_Config);
            $settings = new MailPreviewSettings(static fn (string $name): mixed => $config->get($name));
            $mail = null;
            $error = null;
            $level = ob_get_level();
            try {
                $mail = $this->mail($fields, $id, $shop, $group, $settings);
            } catch (Throwable $exception) {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
                // The text is included by a template of the theme, so its line is only known when it is checked alone
                $error = $this->check(array_filter(array_intersect_key($fields, array_flip(self::TEXTS)), is_string(...)) + NewsletterElements::texts($fields['elements']))[0] ?? MailTemplateError::fromThrowable('content', $exception);
            }
            $rendered = new RenderedMail($mail, $error, $settings->hidden(), [], (int) $shop->getId(), !$fields['plainText'], (string) $config->get('mail'), (string) $config->get('shopName'));
            if ($then !== null) {
                $then($rendered);
            }

            return $rendered;
        }) ?? throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
    }

    /**
     * Checks the Smarty syntax with the policy of the shop.
     *
     * @param array<string, string> $texts by field
     *
     * @return list<MailTemplateError>
     */
    public function check(array $texts): array
    {
        return (new MailStringCompiler(MailTemplateEngine::create($this->engine()), []))->check(array_filter($texts, static fn (string $text): bool => $text !== ''));
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $group
     */
    private function mail(array $fields, ?int $id, Shop $shop, array $group, MailPreviewSettings $settings): Enlight_Components_Mail
    {
        $template = $this->connection->fetchOne('SELECT path FROM s_campaigns_templates WHERE id = ?', [$fields['templateId']]);
        if (!\is_string($template)) {
            throw ProblemException::invalidFields([['field' => 'templateId', 'code' => 'not_found']]);
        }
        $controller = clone $this->container->get('shopware_controllers_backend_newsletter');
        \assert($controller instanceof Shopware_Controllers_Backend_Newsletter);
        \assert($this->container instanceof ShopContainer);
        $controller->setContainer($this->container);
        $engine = MailPreviewEngine::create($this->engine(), $settings);
        $theme = $shop->getTemplate();
        \assert($theme !== null);
        $campaign = $this->campaign($controller, $fields, $id, $shop);
        $voucherId = NewsletterElements::voucherId($fields['elements']);
        $engine->assign([
            'sUser' => self::recipient(),
            'sCampaignHash' => '',
            'sRecommendations' => [],
            'sVoucher' => $voucherId !== null ? $controller->findVoucher($voucherId, $fields['scheduledAt']) : false,
            'sCampaign' => $campaign,
            'sConfig' => $settings,
            'sBasefile' => $settings->get('BaseFile'),
            'theme' => $this->container->get('theme_inheritance')->buildConfig($theme, $shop, false),
            'sMailing' => $campaign + ['template' => $template],
            'sStart' => ($shop->getSecure() ? 'https://' : 'http://') . $shop->getHost() . $shop->getBaseUrl(),
            'sUserGroup' => $fields['customerGroup'],
            'sUserGroupData' => $group,
            'sMainCategories' => $this->container->get('modules')->Categories()->sGetMainCategories(),
        ]);

        $mail = clone $this->container->get('mail');
        \assert($mail instanceof Enlight_Components_Mail);
        // Not chosen yet: the address of the shop
        $sender = $fields['senderMail'] !== '' ? $engine->fetch('string:' . $fields['senderMail']) : $settings->get('mail');
        $mail->setFrom($sender, $engine->fetch('string:' . $fields['senderName']));
        $mail->setSubject($engine->fetch('string:' . $fields['subject']));
        if (!$fields['plainText']) {
            $mail->setBodyHtml(NewsletterTracking::withoutPixel((string) $engine->fetch('newsletter/index/' . $template)));
        }
        $mail->setBodyText($controller->altFilter((string) $engine->fetch('newsletter/alt/' . $template)));

        return $mail;
    }

    /**
     * The newsletter as the templates get it: the stored contents with the text and the elements of the form.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function campaign(Shopware_Controllers_Backend_Newsletter $controller, array $fields, ?int $id, Shop $shop): array
    {
        $campaign = $id !== null ? $controller->getMailingDetails($id) : [];
        $stored = [];
        foreach ($campaign['containers'] ?? [] as $container) {
            $stored[(int) $container['id']] = $container;
        }
        $containers = [];
        foreach ($fields['elements'] as $element) {
            $container = $element['id'] !== null ? $stored[$element['id']] ?? [] : [];
            $containers[] = match ($element['type']) {
                NewsletterElements::TEXT => self::text((string) $fields['headline'], (string) $fields['content'], $container),
                NewsletterElements::VOUCHER => ['value' => (string) $element['voucherId']] + self::text($element['headline'], $element['content'], $container),
                NewsletterElements::ARTICLES => [
                    'type' => Container::TYPE_PRODUCTS,
                    'description' => NewsletterHeadline::html($element['headline']),
                    'data' => $this->products($element['articles'], $shop),
                ] + $container,
                default => $container,
            };
        }

        return [
            'id' => $id ?? 0,
            'subject' => $fields['subject'],
            'sendermail' => $fields['senderMail'],
            'sendername' => $fields['senderName'],
            'plaintext' => $fields['plainText'] ? 1 : 0,
            'languageID' => $fields['shopId'],
            'customergroup' => $fields['customerGroup'],
            'containers' => $controller->visibleContainers(array_values(array_filter($containers))),
        ] + $campaign;
    }

    /**
     * As sMarketing::sMailCampaignsGetDetail() makes it of the stored text.
     *
     * @param array<string, mixed> $container the stored one with its picture, empty for a new one
     *
     * @return array<string, mixed>
     */
    private static function text(string $headline, string $html, array $container): array
    {
        $data = \is_array($container['data'] ?? null) ? $container['data'] : ['image' => '', 'link' => '', 'alignment' => 'left'];

        return [
            'type' => Container::TYPE_TEXT,
            'description' => htmlspecialchars($headline, ENT_COMPAT),
            'data' => ['headline' => $headline, 'html' => $html] + $data,
        ] + $container;
    }

    /**
     * @param list<array{mode: string, number: string}> $articles
     *
     * @return list<array<string, mixed>>
     */
    private function products(array $articles, Shop $shop): array
    {
        $category = $shop->getCategory()?->getId() ?? 0;
        $products = [];
        foreach ($articles as $article) {
            $products[] = $this->container->get('modules')->Articles()->sGetPromotionById($article['mode'], $category, $article['number']);
        }

        return array_values(array_filter($products, is_array(...)));
    }

    /**
     * Variables of a recipient, see Shopware_Controllers_Backend_Newsletter::getMailingUserByEmail().
     *
     * @return array<string, mixed>
     */
    private static function recipient(): array
    {
        return [
            'email' => MailSampleData::RECIPIENT, 'newsletter' => MailSampleData::RECIPIENT, 'group' => 'Newsletter-Empfänger',
            'salutation' => 'mr', 'title' => '', 'firstname' => 'Max', 'lastname' => 'Mustermann',
            'street' => 'Musterstraße 1', 'zipcode' => '12345', 'city' => 'Musterstadt',
            'customer' => 0, 'lastmailing' => 0, 'lastread' => 0, 'mailaddressID' => 0, 'userID' => null,
        ];
    }

    private function engine(): Enlight_Template_Manager
    {
        $engine = $this->container->get('template');
        \assert($engine instanceof Enlight_Template_Manager);

        return $engine;
    }
}
