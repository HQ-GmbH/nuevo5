<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use Nuevo5\PluginSdk\Webhook\IncomingWebhook;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Another system, e.g. of the manufacturer, sends its size tables.
 */
final class HooksController
{
    public function __construct(private readonly SizeTables $tables, private readonly IncomingSecrets $secrets, private readonly PasswordConfirmation $passwordConfirmation)
    {
    }

    /**
     * One table as the page saves it. A table with the same name is replaced, so the order of messages does not matter
     * and a repeated one does no harm. The shop has checked signature, time, repetition and size already.
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/hooks/tables', methods: ['POST'], name: 'plugin.acme_size_advisor.hook_tables', acl: AdminRoute::ACL_PUBLIC)]
    #[IncomingWebhook(secret: 'acme-size-advisor', maxBytes: 65536)]
    public function hook(Request $request, AdminApiContext $context): Response
    {
        $this->tables->saveByName(SizeTables::read(JsonBody::decode($request)));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, string>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/secret', methods: ['POST'], name: 'plugin.acme_size_advisor.secret', acl: 'acme_size_advisor:update')]
    public function secret(Request $request, AdminApiContext $context): array
    {
        $this->passwordConfirmation->require($context);

        return ['secret' => $this->secrets->get('acme-size-advisor')];
    }
}
