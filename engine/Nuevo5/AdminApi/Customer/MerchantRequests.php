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

namespace Nuevo5\AdminApi\Customer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Nuevo5\AdminApi\Http\ProblemException;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Customer\Group;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_StringCompiler;
use Shopware_Components_Translation;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;
use Zend_Mail_Transport_Abstract;

/**
 * Requests of customers for a merchant group (s_user.validation holds the requested group), as the widget
 * "Händler-Freischaltung" of the classic backend (Shopware_Controllers_Backend_Widgets): the customer gets a mail from the
 * template sCUSTOMERGROUP<group>ACCEPTED or …REJECTED, which the user may change before, and only if it could be sent the
 * request is answered.
 *
 * @phpstan-type MailText array{fromMail: string, fromName: string, subject: string, content: string}
 * @phpstan-type MerchantRequest array{customerId: int, name: string, company: string|null, email: string, customerGroup: array{key: string, name: string|null}}
 */
class MerchantRequests
{
    /**
     * Right of the widget; the routes also require customer/read.
     */
    public const RIGHTS = [['widgets', 'swag-merchant-widget']];

    /**
     * Condition for an open request, with the alias "u" of s_user. The column was "0" by default in Shopware 5.
     */
    public const OPEN = "u.validation <> '' AND u.validation <> '0'";

    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Translation $translation,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return MerchantRequest
     */
    public function find(int $customerId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.id, u.firstname, u.lastname, u.email, u.validation, a.company, g.description AS customer_group
             FROM s_user u
             LEFT JOIN s_user_addresses a ON a.id = u.default_billing_address_id
             LEFT JOIN s_core_customergroups g ON g.groupkey = u.validation
             WHERE u.id = ? AND ' . self::OPEN,
            [$customerId]
        );
        if ($row === false) {
            throw self::noRequest();
        }

        return [
            'customerId' => (int) $row['id'],
            'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            'company' => trim((string) $row['company']) !== '' ? trim((string) $row['company']) : null,
            'email' => (string) $row['email'],
            'customerGroup' => ['key' => (string) $row['validation'], 'name' => $row['customer_group'] !== null ? (string) $row['customer_group'] : null],
        ];
    }

    /**
     * Text of the mail in the language of the customer; subject and content are empty without a template.
     *
     * @return MailText
     */
    public function mail(int $customerId, string $group, bool $accept): array
    {
        $languageId = (int) $this->connection->fetchOne('SELECT language FROM s_user WHERE id = ?', [$customerId]);
        $template = $this->models->getRepository(Mail::class)->findOneBy(['name' => 'sCUSTOMERGROUP' . $group . ($accept ? 'ACCEPTED' : 'REJECTED')]);
        $repository = $this->models->getRepository(Shop::class);
        $shop = $languageId > 0 ? $repository->getById($languageId) : null;
        $shop ??= $repository->getActiveDefault();

        try {
            $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
            $values = ['fromMail' => '{config name=mail}', 'fromName' => '{config name=shopName}', 'subject' => '', 'content' => ''];
            if ($template instanceof Mail) {
                $stored = array_filter([
                    'fromMail' => (string) $template->getFromMail(),
                    'fromName' => (string) $template->getFromName(),
                    'subject' => (string) $template->getSubject(),
                    'content' => (string) $template->getContent(),
                ], static fn (string $text): bool => $text !== '');
                // A field without a translation keeps the text of the template
                $translated = array_filter(
                    array_intersect_key($this->translation->read($shop->getId(), 'config_mails', (int) $template->getId()), $values),
                    static fn (mixed $text): bool => \is_string($text) && $text !== ''
                );
                $values = $translated + $stored + $values;
            }

            $config = $this->container->get('config');
            \assert($config instanceof Shopware_Components_Config);
            $compiler = new Shopware_Components_StringCompiler($this->container->get('template'));
            $compiler->setContext(['sConfig' => $config, 'sShop' => $config->get('shopName')]);
            $render = static fn (string $text): string => $text !== '' ? (string) $compiler->compileString($text) : '';

            return [
                'fromMail' => $render((string) $values['fromMail']),
                'fromName' => $render((string) $values['fromName']),
                'subject' => $render((string) $values['subject']),
                'content' => $render((string) $values['content']),
            ];
        } catch (Throwable $exception) {
            // A mistake in the template: the user writes the mail
            $this->logger->error('The mail template for a merchant request could not be processed: ' . $exception->getMessage(), ['template' => $template?->getName()]);

            return ['fromMail' => '', 'fromName' => '', 'subject' => '', 'content' => ''];
        } finally {
            // Texts of the backend do not depend on a shop
            $this->container->get('snippets')->resetShop();
        }
    }

    /**
     * Sends the mail and answers the request: the customer gets the group or keeps the present one.
     *
     * @param string   $group the requested group the user saw; another one in the meantime is a conflict
     * @param MailText $text  finished text, not processed again
     */
    public function answer(int $customerId, string $group, bool $accept, array $text): void
    {
        $this->connection->beginTransaction();
        try {
            $customer = $this->models->find(Customer::class, $customerId, LockMode::PESSIMISTIC_WRITE);
            $requested = $customer instanceof Customer ? (string) $customer->getValidation() : '';
            if (!$customer instanceof Customer || $requested === '' || $requested === '0') {
                throw self::noRequest();
            }
            if ($requested !== $group) {
                throw new ProblemException(409, 'Conflict', 'The customer asks for another customer group in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $requested]);
            }
            if ($accept) {
                $target = $this->models->getRepository(Group::class)->findOneBy(['key' => $requested]);
                if (!$target instanceof Group) {
                    throw new ProblemException(409, 'Conflict', 'The requested customer group does not exist any more.', 'about:blank', [], null, ['code' => 'group_missing']);
                }
                $customer->setGroup($target);
            }
            $customer->setValidation('');
            $this->models->flush();
            // Only to the address of the customer. If this fails, the request stays open.
            $this->send((string) $customer->getEmail(), $text);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * @param MailText $text
     */
    private function send(string $recipient, array $text): void
    {
        $mail = clone $this->container->get('mail');
        $mail->IsHTML(false);
        $mail->clearFrom();
        $mail->setFrom($text['fromMail'], $text['fromName']);
        $mail->clearSubject();
        $mail->setSubject($text['subject']);
        $mail->setBodyText($text['content']);
        $mail->clearRecipients();
        $mail->addTo($recipient);
        try {
            $mail->send($this->transport);
        } catch (Throwable $exception) {
            // The reason may contain names and answers of the mail server
            $this->logger->error('Sending the mail for a merchant request failed: ' . $exception->getMessage());
            throw new ProblemException(502, 'Bad Gateway', 'The mail server did not accept the mail. The request stays open; the log of the shop has the reason.', 'about:blank', [], $exception, ['code' => 'send_failed']);
        }
    }

    private static function noRequest(): ProblemException
    {
        return new ProblemException(404, 'Not Found', 'This customer has no open request.', 'about:blank', [], null, ['code' => 'no_request']);
    }
}
