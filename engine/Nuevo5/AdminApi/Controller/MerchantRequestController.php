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
use Nuevo5\AdminApi\Customer\MerchantRequests;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Shopware\Components\Validator\EmailValidatorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts or rejects the request of a customer for a merchant group ({@see MerchantRequests}). The requests are found with
 * the filter "merchantRequest" of the customer list.
 *
 * The routes need customer/read; the controller also checks widgets/swag-merchant-widget, the right of the classic widget,
 * whose name with hyphens cannot be the right of a route.
 *
 * @phpstan-import-type MailText from MerchantRequests
 */
final class MerchantRequestController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Fields of the mail with their maximum length
     */
    private const FIELDS = ['fromMail' => 254, 'fromName' => 255, 'subject' => 255, 'content' => 50000];

    public function __construct(
        private readonly MerchantRequests $requests,
        private readonly EmailValidatorInterface $emailValidator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customers/{id}/merchant-request', methods: ['GET'], name: 'customers.merchant_request', acl: 'customer:read', requirements: self::ID, query: ['decision'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        RegisteredRights::assert($context, MerchantRequests::RIGHTS);
        $decision = $request->query->all()['decision'] ?? null;
        if ($decision !== 'accept' && $decision !== 'reject') {
            throw ProblemException::badRequest('"decision" must be "accept" or "reject".');
        }
        $found = $this->requests->find((int) $request->attributes->get('id'));

        return $found + ['mail' => $this->requests->mail($found['customerId'], $found['customerGroup']['key'], $decision === 'accept')];
    }

    #[AdminRoute(path: '/customers/{id}/merchant-request/accept', methods: ['POST'], name: 'customers.merchant_request.accept', acl: 'customer:read', requirements: self::ID)]
    public function accept(Request $request, AdminApiContext $context): Response
    {
        return $this->answer($request, $context, true);
    }

    #[AdminRoute(path: '/customers/{id}/merchant-request/reject', methods: ['POST'], name: 'customers.merchant_request.reject', acl: 'customer:read', requirements: self::ID)]
    public function reject(Request $request, AdminApiContext $context): Response
    {
        return $this->answer($request, $context, false);
    }

    private function answer(Request $request, AdminApiContext $context, bool $accept): Response
    {
        RegisteredRights::assert($context, MerchantRequests::RIGHTS);
        $body = JsonBody::decode($request);
        $group = JsonBody::string($body, 'customerGroup');
        $this->requests->answer((int) $request->attributes->get('id'), $group, $accept, $this->mailText($body));

        return ResponseFactory::noContent();
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return MailText
     */
    private function mailText(array $body): array
    {
        $text = ['fromMail' => '', 'fromName' => '', 'subject' => '', 'content' => ''];
        $errors = [];
        foreach (self::FIELDS as $field => $length) {
            $value = $body[$field] ?? '';
            if (!\is_string($value)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $value = $field === 'content' ? $value : trim($value);
            $code = match (true) {
                trim($value) === '' => 'required',
                mb_strlen($value) > $length => 'too_long',
                // Line breaks in these fields would add headers to the mail
                $field !== 'content' && preg_match('/[\x00-\x1F\x7F]/', $value) === 1 => 'invalid',
                $field === 'fromMail' && !$this->emailValidator->isValid($value) => 'email',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => $field, 'code' => $code];
            }
            $text[$field] = $value;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $text;
    }
}
