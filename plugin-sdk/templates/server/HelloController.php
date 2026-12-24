<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeExample;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

final class HelloController
{
    /**
     * @return array<string, string>
     */
    #[AdminRoute(path: '/plugins/acme-example/hello', methods: ['GET'], name: 'plugin.acme_example.hello', acl: 'acme_example:read')]
    public function hello(Request $request, AdminApiContext $context): array
    {
        return ['text' => 'Hallo'];
    }
}
