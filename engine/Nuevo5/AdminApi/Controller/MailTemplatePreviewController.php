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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\MailTemplate\MailTemplateRenderer;
use Nuevo5\AdminApi\MailTemplate\MailTestSender;
use Nuevo5\AdminApi\MailTemplate\MailVariables;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Mail;
use Symfony\Component\HttpFoundation\Request;

/**
 * Preview, test mail and variables of a mail template, always with invented data (docs/backend/mail-templates.md).
 */
final class MailTemplatePreviewController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ModelManager $models,
        private readonly MailTemplateRenderer $renderer,
        private readonly MailTestSender $sender,
    ) {
    }

    /**
     * The template as it is stored.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/preview', methods: ['GET'], name: 'mail_templates.preview', acl: 'mail:read', requirements: self::ID, query: ['shopId'])]
    public function preview(Request $request, AdminApiContext $context): array
    {
        return $this->renderer->render($this->mail($request), [], QueryValue::int($request, 'shopId', 0, 0, 2147483647) ?: null, false)->toArray();
    }

    /**
     * With texts that are not saved. It runs texts of the request, therefore the privilege to change templates.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/preview', methods: ['POST'], name: 'mail_templates.preview_draft', acl: 'mail:update', requirements: self::ID)]
    public function previewDraft(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $this->assertKnown($body, ['shopId', 'values']);

        return $this->renderer->render($this->mail($request), self::values($body), self::shopId($body), false)->toArray();
    }

    /**
     * Sends the mail to exactly one address.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/test-mail', methods: ['POST'], name: 'mail_templates.test_mail', acl: 'mail:update', requirements: self::ID)]
    public function testMail(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $this->assertKnown($body, ['recipient', 'shopId', 'values']);
        $recipient = $body['recipient'] ?? null;
        if (!\is_string($recipient) || !MailTemplateInput::isAddress(trim($recipient))) {
            throw ProblemException::invalidFields([['field' => 'recipient', 'code' => $recipient === null || $recipient === '' ? 'required' : 'invalid']]);
        }
        $recipient = trim($recipient);
        $mail = $this->mail($request);
        $rendered = $this->renderer->render($mail, self::values($body), self::shopId($body), true);
        if ($rendered->error !== null) {
            throw new ProblemException(409, 'Conflict', 'The mail could not be created.', 'about:blank', [], null, [
                'code' => 'template_error',
                'templateErrors' => [$rendered->error->toArray()],
            ]);
        }
        $remaining = $this->sender->reserve((string) $mail->getName(), $context, $request);
        $this->sender->send($rendered, $recipient);

        return ['recipient' => $recipient, 'remaining' => $remaining];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/variables', methods: ['GET'], name: 'mail_templates.variables', acl: 'mail:read', requirements: self::ID)]
    public function variables(Request $request, AdminApiContext $context): array
    {
        return ['data' => MailVariables::describe($this->renderer->context($this->mail($request)), $this->renderer->settings())];
    }

    private function mail(Request $request): Mail
    {
        $mail = $this->models->find(Mail::class, (int) $request->attributes->get('id'));
        if (!$mail instanceof Mail) {
            throw ProblemException::notFound('Unknown mail template.');
        }

        return $mail;
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     */
    private function assertKnown(array $body, array $known): void
    {
        $errors = [];
        foreach (array_diff(array_keys($body), $known) as $field) {
            $errors[] = ['field' => $field, 'code' => 'unknown'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, string|bool>
     */
    private static function values(array $body): array
    {
        $values = $body['values'] ?? [];
        if (!\is_array($values) || ($values !== [] && array_is_list($values))) {
            throw ProblemException::invalidFields([['field' => 'values', 'code' => 'type']]);
        }
        $checked = MailTemplateInput::check($values, [], false);
        $errors = $checked['errors'];
        if (\array_key_exists('attributes', $values)) {
            $errors[] = ['field' => 'attributes', 'code' => 'unknown'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields(array_map(
                static fn (array $error): array => ['field' => 'values.' . $error['field'], 'code' => $error['code']],
                $errors
            ));
        }

        return $checked['values'];
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function shopId(array $body): ?int
    {
        $shopId = $body['shopId'] ?? null;
        if ($shopId !== null && (!\is_int($shopId) || $shopId < 1)) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'type']]);
        }

        return $shopId;
    }
}
