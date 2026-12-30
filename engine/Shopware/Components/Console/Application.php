<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Console;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Tools\Console\ConsoleRunner as DoctrineConsoleRunner;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\SingleManagerProvider;
use Error;
use ErrorException;
use Exception;
use Monolog\Handler\RotatingFileHandler;
use Nuevo5\Commands\PluginRescueCommand;
use Nuevo5\Components\Console\EntityManagerHelper;
use Nuevo5\Components\Plugin\PluginNotLoadableError;
use Nuevo5\Components\Plugin\PluginOfError;
use Nuevo5\Components\Update\Nuevo5Version;
use Shopware\Components\DependencyInjection\ContainerAwareInterface;
use Shopware\Components\Logger;
use Shopware\Components\Model\ModelManager;
use Shopware\Kernel;
use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class Application extends BaseApplication
{
    private const IMPORTANT_COMMANDS = ['sw:migration:migrate', 'sw:cache:clear', 'nuevo5:cron:check'];

    private Kernel $kernel;

    private bool $commandsRegistered = false;

    private bool $skipDatabase = false;

    private bool $commandRuns = false;

    public function __construct(Kernel $kernel)
    {
        $this->kernel = $kernel;

        // nuevo5: its own version, a development version shows the placeholder of the kernel
        parent::__construct('nuevo5', (Nuevo5Version::installed() ?? $kernel->getRelease()['version']) . ' - /' . $kernel->getEnvironment() . ($kernel->isDebug() ? '/debug' : ''));

        $this->getDefinition()->addOption(new InputOption('--process-isolation', null, InputOption::VALUE_NONE, 'Launch commands from shell as a separate process.'));
        $this->getDefinition()->addOption(new InputOption('--env', '-e', InputOption::VALUE_REQUIRED, 'The Environment name.', $kernel->getEnvironment()));
    }

    /**
     * Gets the Kernel associated with this Console.
     *
     * @return Kernel
     */
    public function getKernel()
    {
        return $this->kernel;
    }

    /**
     * nuevo5: for bin/console. Errors of PHP, e.g. a syntax error in a plugin, are shown like exceptions; without this
     * the console ends with the code 255 and without a word, as the shop does not let PHP show errors.
     */
    public function reportErrors(): void
    {
        $this->setCatchErrors(true);
        // Released when the process ends, so that there is a message after the memory ran out, too
        $reserve = str_repeat('-', 262144);
        register_shutdown_function(function () use (&$reserve): void {
            $reserve = null;
            $error = error_get_last();
            // Nobody can catch these, e.g. a method of a plugin that does not fit the one of its base class
            if ($error !== null && ($error['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) !== 0) {
                $this->renderThrowable(
                    new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']),
                    (new ConsoleOutput())->getErrorOutput()
                );
            }
        });
    }

    /**
     * nuevo5: errors of PHP are also written to the log, and the plugin they come from is named.
     */
    public function renderThrowable(Throwable $e, OutputInterface $output): void
    {
        parent::renderThrowable($e, $output);
        if (!$e instanceof Error && !$e instanceof ErrorException) {
            return;
        }

        $plugin = $this->findPlugin($e);
        $this->log(sprintf('Console: %s%s in %s:%d', $plugin !== null ? sprintf('error in the plugin "%s": ', $plugin) : '', $e->getMessage(), $e->getFile(), $e->getLine()));
        if ($plugin === null) {
            return;
        }
        $name = OutputFormatter::escape($plugin);
        // The message about missing files names the plugin already, and there is nothing to move away
        $hasFiles = !$e instanceof PluginNotLoadableError;
        $output->writeln([
            ...($hasFiles ? [sprintf('<error>The error comes from the plugin "%s" (%s:%d).</error>', $name, OutputFormatter::escape($e->getFile()), $e->getLine())] : []),
            'To switch the plugin off without running its code:',
            sprintf('  php bin/console %s %s', PluginRescueCommand::NAME, $name),
            ...($hasFiles ? [
                'If that is not enough, this also puts its former files back or moves its files away:',
                sprintf('  php bin/console %s %s --withdraw', PluginRescueCommand::NAME, $name),
            ] : []),
            '',
        ], OutputInterface::VERBOSITY_QUIET);
    }

    /**
     * Runs the current application.
     *
     * @param InputInterface  $input  An Input instance
     * @param OutputInterface $output An Output instance
     *
     * @return int 0 if everything went fine, or an error code
     */
    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        try {
            try {
                $this->kernel->boot();
            } catch (Exception $e) {
                $this->kernel->boot(true);
                $formatter = $this->getHelperSet()->get('formatter');
                $output->writeln($formatter->formatBlock('WARNING! ' . $e->getMessage() . ' in ' . $e->getFile(), 'error'));
                $this->skipDatabase = true;
            }
        } catch (Throwable $e) {
            // nuevo5: e.g. broken new files of an active plugin; then no command starts, not even sw:plugin:update
            if ($e instanceof Error && $this->findPlugin($e) !== null) {
                // renderThrowable() names it
                throw $e;
            }
            ($output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output)->writeln([
                '<error>The shop does not start. If a plugin is the reason, e.g. after its files were replaced:</error>',
                sprintf('  php bin/console %s                    lists the plugins, the last changed first', PluginRescueCommand::NAME),
                sprintf('  php bin/console %s \\<Name> --withdraw  switches one off and puts its former files back, or moves its files away', PluginRescueCommand::NAME),
            ]);
            throw $e;
        }

        if (!$this->commandsRegistered) {
            $this->setCommandLoader($this->kernel->getContainer()->get('console.command_loader'));

            if (!\in_array($input->getFirstArgument(), self::IMPORTANT_COMMANDS, true)) {
                $this->registerCommands($output);
            }

            $this->commandsRegistered = true;
        }
        $this->commandRuns = true;

        return parent::doRun($input, $output);
    }

    /**
     * Bridge for plugins: Symfony 7.4 deprecates Application::add() and removes it in 8.0. Plugins call
     * $application->add() in registerCommands(); this override forwards to addCommand() without a deprecation.
     */
    public function add(Command $command): ?Command
    {
        return $this->addCommand($command);
    }

    /**
     * {@inheritdoc}
     */
    protected function doRunCommand(Command $command, InputInterface $input, OutputInterface $output): int
    {
        $eventManager = $this->kernel->getContainer()->get('events');

        $event = $eventManager->notifyUntil('Shopware_Command_Before_Run', [
            'command' => $command,
            'input' => $input,
            'output' => $output,
        ]);

        if ($event) {
            return (int) $event->getReturn();
        }

        try {
            $exitCode = parent::doRunCommand($command, $input, $output);

            $eventManager->notify('Shopware_Command_After_Run', [
                'exitCode' => $exitCode,
                'command' => $command,
                'input' => $input,
                'output' => $output,
            ]);
        } finally {
            // nuevo5: change listeners of plugins (plugin SDK); a command that fails can have saved something before
            $this->kernel->deliverChanges();
        }

        return $exitCode;
    }

    protected function registerCommands(OutputInterface $output)
    {
        $this->registerTaggedServiceIds();

        if (!$this->skipDatabase) {
            // Wrap database related logic in a try-catch
            // so that non-db commands can still execute
            try {
                $em = $this->kernel->getContainer()->get(ModelManager::class);

                // Setup doctrine commands. The helper "db" (ConnectionHelper) no longer exists in DBAL 3; ORM 3 removed
                // EntityManagerHelper, the helper "em" of nuevo5 keeps getEntityManager() for plugin commands. The
                // Doctrine commands get the entity manager from the provider.
                $this->getHelperSet()->set(new EntityManagerHelper($em), 'em');

                DoctrineConsoleRunner::addCommands($this, new SingleManagerProvider($em));

                $this->registerEventCommands();

                foreach ($this->kernel->getPlugins() as $plugin) {
                    if ($plugin->isActive()) {
                        $plugin->registerCommands($this);
                    }
                }
            } catch (Exception $e) {
                $formatter = $this->getHelperSet()->get('formatter');
                $output->writeln($formatter->formatBlock('WARNING! ' . $e->getMessage() . ' in ' . $e->getFile(), 'error'));
            }
        }
    }

    protected function registerEventCommands()
    {
        $this->kernel->getContainer()->load('plugins');

        $eventManager = $this->kernel->getContainer()->get('events');

        $collection = new ArrayCollection();
        $collection = $eventManager->collect('Shopware_Console_Add_Command', $collection, ['subject' => $this]);

        foreach ($collection as $command) {
            if ($command instanceof Command) {
                $this->addCommand($command);
            }

            if ($command instanceof ContainerAwareInterface) {
                $command->setContainer($this->getKernel()->getContainer());
            }
        }
    }

    /**
     * Register tagged commands in Symfony style
     *
     * @see AddConsoleCommandPass
     */
    protected function registerTaggedServiceIds()
    {
        if ($this->kernel->getContainer()->hasParameter('console.command.ids')) {
            foreach ($this->kernel->getContainer()->getParameter('console.command.ids') as $id) {
                $command = $this->kernel->getContainer()->get($id);
                if ($command instanceof Command) {
                    $this->addCommand($command);
                }
            }
        }
    }

    /**
     * As long as no command runs, code of the shop only fails because of what a plugin does with it.
     */
    private function findPlugin(Throwable $error): ?string
    {
        $directories = $this->kernel->getConfig()['plugin_directories'] ?? [];

        return \is_array($directories) ? (new PluginOfError($directories))->find($error, !$this->commandRuns) : null;
    }

    /**
     * Into the log of the shop, without its container: that may be what does not start.
     */
    private function log(string $message): void
    {
        $directory = $this->kernel->getLogDir();
        if (!is_dir($directory) || !is_writable($directory)) {
            return;
        }
        try {
            $logger = new Logger('core');
            $logger->pushHandler(new RotatingFileHandler($directory . '/core_' . $this->kernel->getEnvironment() . '.log', 14));
            $logger->critical($message);
        } catch (Throwable $exception) {
            // The message is on the screen already
        }
    }
}
