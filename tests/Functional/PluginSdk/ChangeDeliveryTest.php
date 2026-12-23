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

namespace Shopware\Tests\Functional\PluginSdk;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeRecorder;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\CancelledOrders;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\Internal\ChangeDispatcher;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Components\Console\Application;
use Shopware\Tests\Unit\PluginSdk\NotingListener;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the listeners of plugins run: after the answer and at the end of a command.
 */
class ChangeDeliveryTest extends TestCase
{
    use ChangeListenerTrait;

    public function testAfterTheAnswer(): void
    {
        $listener = $this->listener();
        $this->record(7);
        static::assertSame([], $listener->heard);
        $kernel = Shopware()->Container()->get('kernel');
        $kernel->terminate(Request::create('/'), new Response());
        static::assertSame(['article updated 7 name'], $listener->heard);
        $kernel->terminate(Request::create('/'), new Response());
        static::assertCount(1, $listener->heard);
    }

    public function testAfterACommandAlsoIfItFails(): void
    {
        $listener = $this->listener();
        $application = new Application(Shopware()->Container()->get('kernel'));
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $command = new class('n5:changes') extends Command {
            public bool $fails = false;

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                Shopware()->Container()->get(ChangeRecorder::class)->record(ChangedEntity::Article, ChangeType::Updated, [8], ['name']);
                if ($this->fails) {
                    throw new RuntimeException('Failed.');
                }

                return self::SUCCESS;
            }
        };
        $application->add($command);
        static::assertSame(0, $application->run(new ArrayInput(['command' => 'n5:changes']), new NullOutput()));
        static::assertSame(['article updated 8 name'], $listener->heard);

        $command->fails = true;
        try {
            $application->run(new ArrayInput(['command' => 'n5:changes']), new NullOutput());
            static::fail('The exception has to get through.');
        } catch (RuntimeException) {
        }
        static::assertCount(2, $listener->heard);
    }

    #[After]
    protected function removeListener(): void
    {
        Shopware()->Container()->reset(ChangeDispatcher::class);
    }

    private function record(int $id): void
    {
        Shopware()->Container()->get(ChangeRecorder::class)->record(ChangedEntity::Article, ChangeType::Updated, [$id], ['name']);
    }

    private function listener(): NotingListener
    {
        $this->listen();
        $container = Shopware()->Container();
        $listener = new NotingListener();
        $connection = $container->get(Connection::class);
        $classes = new ServiceClasses(['acme.listener' => 'AcmeNotes\Listener']);
        $container->set(ChangeDispatcher::class, new ChangeDispatcher(
            $container->get(ChangeCollector::class),
            new PluginServices(
                new ServiceLocator(['acme.listener' => static fn (): NotingListener => $listener]),
                $classes,
                $container->get(ExtensionRegistry::class),
                new NullLogger()
            ),
            $classes,
            $container->get(OriginStack::class),
            new CancelledOrders($connection),
            $connection,
            new NullLogger(),
            $container
        ));

        return $listener;
    }
}
