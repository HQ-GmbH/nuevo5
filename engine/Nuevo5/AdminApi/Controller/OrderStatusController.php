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

namespace Nuevo5\AdminApi\Controller;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Enlight_Components_Mail;
use Enlight_Event_EventManager;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Status;
use Shopware_Components_Modules;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Zend_Mime;
use Zend_Mime_Part;

/**
 * Order and payment status with the status mail (step C3b3, docs/BACKEND-ARCHITEKTUR.md), as the status fields and
 * the mail window of the Ext JS backend (Shopware_Controllers_Backend_Order: save, createMail, sendMail).
 *
 * Changing the status goes through Doctrine, so the status history records the backend user
 * (OrderHistorySubscriber). The answer carries the draft of the status mail of the new status, if the shop has a
 * template for it; sending is a second request, so the user can edit or skip the mail.
 *
 * Mails use the core services of the Ext JS backend: sOrder::createStatusMail (events
 * Shopware_Controllers_Backend_OrderState_Notify and _Filter), the filter Shopware_Controllers_Order_SendMail_Prepare
 * and sOrder::sendStatusMail (event _Send_BeforeSend, blind copy to the address of the setting orderstatemailack).
 * Unlike there, the recipient and the sender always come from the template (the customer of the order and the
 * sender of the shop), only status, document and default templates can be used, and attachments are documents of
 * this order, chosen by id. The templates are those of the Ext JS backend (see {@see self::MAIL_TYPES}), including
 * templates created by the operator or by plugins with these types.
 *
 * Privileges of the resource "order": "update" for changing the status and for drafting and sending mails, "read"
 * for the list of templates.
 */
final class OrderStatusController
{
    public const DEFAULT_TEMPLATE = 'sORDERDOCUMENTS';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Mail types that can be chosen: document mails (Mail::MAILTYPE_DOCUMENT, the default template, the document
     * types and templates of plugins with this type; the Ext JS mail window filters for exactly this type), the
     * templates of the order and payment states (Mail::MAILTYPE_STATE, used there when the status changes) and,
     * unlike the Ext JS backend, the templates the operator creates in the mail module (Mail::MAILTYPE_USER); they
     * are rendered with the order context. System templates (registration, newsletter, ...) are not offered.
     */
    private const MAIL_TYPES = [Mail::MAILTYPE_STATE, Mail::MAILTYPE_DOCUMENT, Mail::MAILTYPE_USER];

    private const MAX_BODY = 1048576;

    private const MAX_ATTACHMENTS = 20;

    /**
     * @param Closure(): Shopware_Components_Modules $modules needs the mail settings of the shop, which may be broken
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $modules,
        private readonly Enlight_Event_EventManager $events,
        private readonly FilesystemOperator $privateFiles,
        private readonly Shopware_Components_Translation $translation,
        private readonly OrderLabels $labels,
    ) {
    }

    /**
     * Templates for the mail window: all templates of the mail types document (default template, document types and
     * further templates of the shop) and order/payment state, whatever their name.
     *
     * @return array{items: list<array{name: string, label: string}>}
     */
    #[AdminRoute(path: '/orders/mail-templates', methods: ['GET'], name: 'orders.mail_templates', acl: 'order:read')]
    public function mailTemplates(Request $request, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $states = $labels->states();
        $documents = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, `key`, name FROM s_core_documents') as $row) {
            $documents['document_' . $row['key']] = $labels->name('documents', (int) $row['id'], (string) $row['name']);
        }

        $items = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT name, stateId FROM s_core_config_mails WHERE mailtype IN (?) ORDER BY name',
            [self::MAIL_TYPES],
            [ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            if ($name === self::DEFAULT_TEMPLATE) {
                $label = $labels->defaultMailTemplate();
            } elseif (isset($documents[$name])) {
                $label = $documents[$name];
            } elseif ($row['stateId'] !== null) {
                $id = (int) $row['stateId'];
                $label = $states['state'][$id] ?? $states['payment'][$id] ?? $name;
            } else {
                // template of the operator or of a plugin: the name, as in the Ext JS backend
                $label = $name;
            }
            $items[] = ['name' => $name, 'label' => $label];
        }
        usort($items, static fn (array $a, array $b): int => [$a['name'] !== self::DEFAULT_TEMPLATE, $a['label']] <=> [$b['name'] !== self::DEFAULT_TEMPLATE, $b['label']]);

        return ['items' => $items];
    }

    /**
     * Changes order and/or payment status. "changed" as in PUT /orders/{id}. The answer has the new state of the
     * order and the draft of the status mail: for the new order status if that changed, else for the new payment
     * status, as in the Ext JS backend; null if the shop has no template for it or nothing changed.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/status', methods: ['PUT'], name: 'orders.status', acl: 'order:update', requirements: self::ID)]
    public function status(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $body = JsonBody::decode($request);
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($this->connection->fetchOne('SELECT changed FROM s_order WHERE id = ?', [$id]));
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The order was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['orderStatusId', 'paymentStatusId'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $statuses = [];
        foreach (['orderStatusId' => Status::GROUP_STATE, 'paymentStatusId' => Status::GROUP_PAYMENT] as $name => $group) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $value = $body[$name];
            // -1 ("cancelled") belongs to the module for cancelled orders, as the Ext JS backend filtered it out
            $status = \is_int($value) && !($group === Status::GROUP_STATE && $value === -1) ? $this->models->find(Status::class, $value) : null;
            if (!$status instanceof Status || $status->getGroup() !== $group) {
                $errors[] = ['field' => $name, 'code' => 'option'];
                continue;
            }
            $statuses[$name] = $status;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $order = $this->models->find(Order::class, $id);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $before = [$order->getOrderStatus()->getId(), $order->getPaymentStatus()->getId()];
        if (isset($statuses['orderStatusId'])) {
            $order->setOrderStatus($statuses['orderStatusId']);
        }
        if (isset($statuses['paymentStatusId'])) {
            $order->setPaymentStatus($statuses['paymentStatusId']);
        }
        $after = [$order->getOrderStatus()->getId(), $order->getPaymentStatus()->getId()];
        $this->models->flush();
        $this->models->clear();

        $template = null;
        if ($after[0] !== $before[0]) {
            $template = 'sORDERSTATEMAIL' . $after[0];
        } elseif ($after[1] !== $before[1]) {
            $template = 'sORDERSTATEMAIL' . $after[1];
        }
        $draft = null;
        $mailError = false;
        if ($template !== null) {
            try {
                $draft = $this->draft($id, $template);
            } catch (Throwable) {
                // as the Ext JS backend: the status is saved, only the mail could not be prepared
                $mailError = true;
            }
        }

        $states = $this->labels->forUser($context)->states();

        return [
            'changed' => self::dateTime($this->connection->fetchOne('SELECT changed FROM s_order WHERE id = ?', [$id])),
            'orderStatus' => OrderLabels::state($states['state'], $after[0]),
            'paymentStatus' => OrderLabels::state($states['payment'], $after[1]),
            'mail' => $draft,
            'mailError' => $mailError,
        ];
    }

    /**
     * Draft of a mail for the order from a template (query parameter "template", default sORDERDOCUMENTS), as the
     * mail window of the Ext JS backend fills it. 404 if the template does not exist.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}/mail', methods: ['GET'], name: 'orders.mail_draft', acl: 'order:update', requirements: self::ID, query: ['template'])]
    public function mailDraft(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $template = $this->template($request->query->get('template', self::DEFAULT_TEMPLATE));
        $draft = $this->draft($id, $template);
        if ($draft === null) {
            throw ProblemException::notFound('No mail can be created from this template for the order.');
        }

        return $draft;
    }

    /**
     * Sends a mail for the order: template, subject, text and/or HTML body as edited in the mail window, and
     * documents of the order as attachments ("attachments": document ids).
     */
    #[AdminRoute(path: '/orders/{id}/mail', methods: ['POST'], name: 'orders.mail_send', acl: 'order:update', requirements: self::ID)]
    public function sendMail(Request $request, AdminApiContext $context): Response
    {
        $this->dispatch($this->prepareMail($this->order($request), JsonBody::decode($request)));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Checks a message (the body of POST /orders/{id}/mail) and builds its mail with all events, without sending it;
     * {@see self::dispatch()} sends it. Also used by the background runs of the batch
     * ({@see \Nuevo5\AdminApi\Order\CoreOrderBatchActions}), which note down between the two that the mail is being sent.
     *
     * @param array<string, mixed> $body
     */
    public function prepareMail(int $id, array $body): Enlight_Components_Mail
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['template', 'subject', 'isHtml', 'bodyText', 'bodyHtml', 'attachments'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $template = $body['template'] ?? self::DEFAULT_TEMPLATE;
        if (!\is_string($template) || !$this->selectable($template)) {
            $errors[] = ['field' => 'template', 'code' => 'option'];
        }
        $subject = $body['subject'] ?? null;
        if (!\is_string($subject) || trim($subject) === '') {
            $errors[] = ['field' => 'subject', 'code' => 'required'];
        } elseif (mb_strlen($subject) > 255 || preg_match('/[\r\n]/', $subject) === 1) {
            $errors[] = ['field' => 'subject', 'code' => 'length'];
        }
        $isHtml = $body['isHtml'] ?? false;
        if (!\is_bool($isHtml)) {
            $errors[] = ['field' => 'isHtml', 'code' => 'type'];
        }
        $texts = [];
        foreach (['bodyText', 'bodyHtml'] as $name) {
            $value = $body[$name] ?? '';
            if (!\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            } elseif (\strlen($value) > self::MAX_BODY) {
                $errors[] = ['field' => $name, 'code' => 'length'];
            } else {
                $texts[$name] = $value;
            }
        }
        if ($isHtml === true && trim($texts['bodyHtml'] ?? '') === '') {
            $errors[] = ['field' => 'bodyHtml', 'code' => 'required'];
        } elseif ($isHtml === false && trim($texts['bodyText'] ?? '') === '') {
            $errors[] = ['field' => 'bodyText', 'code' => 'required'];
        }
        $documentIds = $body['attachments'] ?? [];
        $documents = [];
        if (!\is_array($documentIds) || !array_is_list($documentIds) || \count($documentIds) > self::MAX_ATTACHMENTS || array_filter($documentIds, static fn (mixed $value): bool => !\is_int($value)) !== []) {
            $errors[] = ['field' => 'attachments', 'code' => 'type'];
        } elseif ($documentIds !== []) {
            $documents = $this->connection->fetchAllAssociative(
                'SELECT id, type, hash FROM s_order_documents WHERE orderID = ? AND id IN (?) ORDER BY id',
                [$id, array_values(array_unique($documentIds))],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            if (\count($documents) !== \count(array_unique($documentIds))) {
                // only documents of this order
                $errors[] = ['field' => 'attachments', 'code' => 'option'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        \assert(\is_string($template) && \is_string($subject) && \is_bool($isHtml));

        $mail = ($this->modules)()->Order()->createStatusMail($id, 0, $template);
        if (!$mail instanceof Enlight_Components_Mail) {
            throw ProblemException::notFound('No mail can be created from this template for the order.');
        }
        $to = $mail->getTo();
        $fromMail = $mail->getFrom();
        $fromName = $mail->getFromName();
        $mail->clearRecipients();
        $mail->clearSubject();
        $mail->clearFrom();
        $mail->clearBody();

        $mailData = $this->events->filter('Shopware_Controllers_Order_SendMail_Prepare', [
            'attachments' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'hash' => (string) $row['hash'], 'type' => [['id' => (int) $row['type']]]], $documents),
            'subject' => $subject,
            'fromMail' => $fromMail,
            'fromName' => $fromName,
            'to' => $to,
            'isHtml' => $isHtml,
            'bodyHtml' => $texts['bodyHtml'] ?? '',
            'bodyText' => $texts['bodyText'] ?? '',
        ], ['subject' => $this, 'orderId' => $id, 'mail' => $mail]);

        $mail->setSubject((string) $mailData['subject']);
        $mail->setFrom((string) $mailData['fromMail'], (string) $mailData['fromName']);
        $mail->addTo($mailData['to']);
        if ($mailData['isHtml']) {
            $mail->setBodyHtml((string) $mailData['bodyHtml']);
            // plain text alternative if one was sent; the Ext JS backend sent HTML only
            if (trim((string) $mailData['bodyText']) !== '') {
                $mail->setBodyText((string) $mailData['bodyText']);
            }
        } else {
            $mail->setBodyText((string) $mailData['bodyText']);
        }
        foreach ($documents as $document) {
            $file = sprintf('documents/%s.pdf', basename((string) $document['hash']));
            if ((string) $document['hash'] === '' || !$this->privateFiles->fileExists($file)) {
                continue;
            }
            $part = new Zend_Mime_Part($this->privateFiles->read($file));
            $part->type = 'application/pdf';
            $part->disposition = Zend_Mime::DISPOSITION_ATTACHMENT;
            $part->encoding = Zend_Mime::ENCODING_BASE64;
            $part->filename = $this->attachmentName($id, (int) $document['type']);
            $mail->addAttachment($part);
        }
        $mail->setAssociation(LogEntryBuilder::ORDER_ID_ASSOCIATION, $id);

        return $mail;
    }

    /**
     * Hands a prepared mail to the mail server through the core (event Shopware_Controllers_Backend_OrderState_Send_BeforeSend,
     * blind copy of the setting orderstatemailack).
     */
    public function dispatch(Enlight_Components_Mail $mail): void
    {
        ($this->modules)()->Order()->sendStatusMail($mail);
    }

    /**
     * Draft of a mail for the order from a template, null if the shop has no such template; also used by the batch
     * ({@see OrderBatchController}).
     *
     * @return array<string, mixed>|null
     */
    public function draft(int $orderId, string $template): ?array
    {
        $mail = ($this->modules)()->Order()->createStatusMail($orderId, 0, $template);
        if (!$mail instanceof Enlight_Components_Mail) {
            return null;
        }
        $html = (string) $mail->getPlainBody();

        return [
            'template' => $template,
            'to' => implode(', ', $mail->getTo()),
            'from' => trim(sprintf('%s <%s>', (string) $mail->getFromName(), (string) $mail->getFrom())),
            'subject' => (string) $mail->getPlainSubject(),
            'bodyText' => (string) $mail->getPlainBodyText(),
            'bodyHtml' => $html,
            'isHtml' => $html !== '',
        ];
    }

    private function template(mixed $value): string
    {
        if (!\is_string($value) || !$this->selectable($value)) {
            throw ProblemException::badRequest('Unknown mail template.');
        }

        return $value;
    }

    /**
     * Whether the template exists and is of a type offered in the mail window ({@see self::MAIL_TYPES}); other
     * templates (registration, newsletter and so on) need other variables and are not mails about an order.
     */
    private function selectable(string $name): bool
    {
        if ($name === '' || \strlen($name) > 255) {
            return false;
        }

        return $this->connection->fetchOne(
            'SELECT id FROM s_core_config_mails WHERE name = ? AND mailtype IN (?)',
            [$name, self::MAIL_TYPES],
            [ParameterType::STRING, ArrayParameterType::INTEGER]
        ) !== false;
    }

    /**
     * File name of a document in the mail, as the Ext JS backend: name of the document type in the language of the
     * order.
     */
    private function attachmentName(int $orderId, int $typeId): string
    {
        $language = (int) $this->connection->fetchOne('SELECT language FROM s_order WHERE id = ?', [$orderId]);
        $translated = $this->translation->read($language, 'documents', $typeId, true);
        $name = \is_array($translated) && \is_string($translated['name'] ?? null) && $translated['name'] !== '' ? $translated['name']
            : (string) $this->connection->fetchOne('SELECT name FROM s_core_documents WHERE id = ?', [$typeId]);

        return ($name !== '' ? $name : 'document') . '.pdf';
    }

    /**
     * Id of an order of the list (with number, not cancelled), else 404, as in {@see OrderController}.
     */
    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }

    private static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }
}
