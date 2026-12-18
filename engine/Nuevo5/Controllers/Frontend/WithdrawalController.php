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

namespace Nuevo5\Controllers\Frontend;

use Enlight_Controller_Action;
use Enlight_Controller_Exception;
use Nuevo5\Components\Withdrawal\WithdrawalInput;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Nuevo5\Components\Withdrawal\WithdrawalThrottledException;
use Shopware\Components\CSRFWhitelistAware;
use Shopware\Models\Shop\Shop;

/**
 * Storefront pages of the electronic withdrawal function (§ 356a BGB, docs/ROADMAP.md R1), reachable without login
 * at /withdrawal:
 * - index: the form with the information of § 356a (2) BGB (name, order number and optionally the withdrawn
 *   positions or a description of the part, email address for the acknowledgement); filled in for logged-in
 *   customers, who can also pick the order and its positions
 * - confirm (POST): summary and the confirmation button "Widerruf bestätigen" (§ 356a (3) BGB)
 * - save (POST): stores the declaration and sends the acknowledgement (§ 356a (4) BGB), then redirects to finish
 * - finish: the content of the declaration with date and time of receipt
 *
 * The forms carry their own token stored in the session instead of the CSRF token of the storefront, which is only
 * added by JavaScript: the function must work without JavaScript as well.
 */
class WithdrawalController extends Enlight_Controller_Action implements CSRFWhitelistAware
{
    public const TOKEN_KEY = 'nuevo5WithdrawalToken';

    public const LAST_KEY = 'nuevo5WithdrawalLast';

    public function __construct(private readonly WithdrawalService $withdrawals)
    {
        parent::__construct();
    }

    public function preDispatch()
    {
        if (!$this->withdrawals->isActive()) {
            throw new Enlight_Controller_Exception('Withdrawal function disabled', 404);
        }
        $this->response->headers->addCacheControlDirective('no-store');
        $this->response->headers->addCacheControlDirective('no-cache');
        $this->View()->assign('sBreadcrumb', []);
    }

    /**
     * The forms are checked with their own token, see the class comment.
     *
     * @return list<string>
     */
    public function getWhitelistedCSRFActions()
    {
        return ['index', 'confirm', 'save'];
    }

    /**
     * The form; on POST ("change details" on the confirmation page) with the values sent.
     */
    public function indexAction(): void
    {
        $customerId = $this->customerId();
        $values = $this->Request()->isPost() ? $this->input() : $this->defaults($customerId);
        $this->showForm($values, [], $customerId);
    }

    public function confirmAction(): void
    {
        if (!$this->Request()->isPost()) {
            $this->redirect(['controller' => 'withdrawal', 'action' => 'index']);

            return;
        }
        $customerId = $this->customerId();
        $values = $this->input();
        if (!$this->validToken()) {
            $this->showForm($values, ['form' => 'token'], $customerId);

            return;
        }
        [$input, $errors] = $this->withdrawals->validate($values, $customerId);
        if (!$input instanceof WithdrawalInput) {
            $this->showForm($values, $errors, $customerId);

            return;
        }
        $this->View()->assign([
            'withdrawal' => $values,
            'withdrawalPositions' => $this->chosenPositions($input, $customerId),
            'withdrawalToken' => $this->token(),
        ]);
    }

    public function saveAction(): void
    {
        if (!$this->Request()->isPost()) {
            $this->redirect(['controller' => 'withdrawal', 'action' => 'index']);

            return;
        }
        $customerId = $this->customerId();
        $values = $this->input();
        if (!$this->validToken()) {
            $this->showForm($values, ['form' => 'token'], $customerId);

            return;
        }
        [$input, $errors] = $this->withdrawals->validate($values, $customerId);
        if (!$input instanceof WithdrawalInput) {
            $this->showForm($values, $errors, $customerId);

            return;
        }
        try {
            $withdrawal = $this->withdrawals->submit($input, $this->shopId(), $customerId);
        } catch (WithdrawalThrottledException) {
            $this->showForm($values, ['form' => 'throttled'], $customerId);

            return;
        }
        $session = $this->get('session');
        // a new token: sending the form again (back button) does not create a second declaration
        $session->offsetUnset(self::TOKEN_KEY);
        $session->offsetSet(self::LAST_KEY, ['id' => $withdrawal['id'], 'receiptSent' => $withdrawal['receiptSent']]);
        $this->redirect(['controller' => 'withdrawal', 'action' => 'finish']);
    }

    public function finishAction(): void
    {
        $last = $this->get('session')->offsetGet(self::LAST_KEY);
        $withdrawal = \is_array($last) && isset($last['id']) ? ($this->withdrawals->byIds([(int) $last['id']])[0] ?? null) : null;
        if ($withdrawal === null) {
            $this->redirect(['controller' => 'withdrawal', 'action' => 'index']);

            return;
        }
        $this->View()->assign([
            'withdrawal' => $withdrawal,
            'withdrawalReceiptSent' => (bool) ($last['receiptSent'] ?? false),
        ]);
    }

    /**
     * @param array<string, mixed>  $values
     * @param array<string, string> $errors
     */
    private function showForm(array $values, array $errors, ?int $customerId): void
    {
        $this->View()->loadTemplate('frontend/withdrawal/index.tpl');
        $orders = $customerId !== null ? $this->withdrawals->customerOrders($customerId) : [];
        $positions = [];
        $orderNumber = \is_string($values['orderNumber'] ?? null) ? $values['orderNumber'] : '';
        if ($customerId !== null && $orderNumber !== '') {
            $orderId = $this->withdrawals->customerOrderId($orderNumber, $customerId);
            $positions = $orderId !== null ? $this->withdrawals->positions($orderId) : [];
        }
        $this->View()->assign([
            'withdrawal' => $values,
            'withdrawalErrors' => $errors,
            'withdrawalOrders' => $orders,
            'withdrawalOrderPositions' => $positions,
            'withdrawalLoggedIn' => $customerId !== null,
            'withdrawalToken' => $this->token(),
            'withdrawalMaxScope' => WithdrawalService::MAX_SCOPE,
        ]);
    }

    /**
     * @return array{name: string, email: string, orderNumber: string, scope: string, positions: list<string>}
     */
    private function input(): array
    {
        $request = $this->Request();
        $positions = $request->getPost('positions', []);

        return [
            'name' => self::string($request->getPost('name')),
            'email' => self::string($request->getPost('email')),
            'orderNumber' => self::string($request->getPost('orderNumber')),
            'scope' => self::string($request->getPost('scope')),
            'positions' => \is_array($positions) ? array_values(array_map(self::string(...), $positions)) : ['invalid'],
        ];
    }

    /**
     * @return array{name: string, email: string, orderNumber: string, scope: string, positions: list<string>}
     */
    private function defaults(?int $customerId): array
    {
        $values = ['name' => '', 'email' => '', 'orderNumber' => self::string($this->Request()->getQuery('order')), 'scope' => '', 'positions' => []];
        if ($customerId !== null) {
            $customer = $this->get('dbal_connection')->fetchAssociative('SELECT firstname, lastname, email FROM s_user WHERE id = ?', [$customerId]);
            if (\is_array($customer)) {
                $values['name'] = trim($customer['firstname'] . ' ' . $customer['lastname']);
                $values['email'] = (string) $customer['email'];
            }
        }

        return $values;
    }

    /**
     * @return list<array{id: int, number: string, name: string, quantity: int}>
     */
    private function chosenPositions(WithdrawalInput $input, ?int $customerId): array
    {
        if ($input->positionIds === [] || $customerId === null) {
            return [];
        }
        $orderId = $this->withdrawals->customerOrderId($input->orderNumber, $customerId);
        if ($orderId === null) {
            return [];
        }

        return array_values(array_filter(
            $this->withdrawals->positions($orderId),
            static fn (array $position): bool => \in_array($position['id'], $input->positionIds, true)
        ));
    }

    private function customerId(): ?int
    {
        $id = $this->get('session')->offsetGet('sUserId');

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    private function shopId(): ?int
    {
        $shop = $this->get('shop');

        return $shop instanceof Shop ? $shop->getId() : null;
    }

    private function token(): string
    {
        $session = $this->get('session');
        $token = $session->offsetGet(self::TOKEN_KEY);
        if (!\is_string($token) || \strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->offsetSet(self::TOKEN_KEY, $token);
        }

        return $token;
    }

    private function validToken(): bool
    {
        $stored = $this->get('session')->offsetGet(self::TOKEN_KEY);
        $sent = $this->Request()->getPost('token');

        return \is_string($stored) && \is_string($sent) && $stored !== '' && hash_equals($stored, $sent);
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
