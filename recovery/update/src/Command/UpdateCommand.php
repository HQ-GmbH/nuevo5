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

namespace Shopware\Recovery\Update\Command;

use Exception;
use Nuevo5\Components\Config\Secret\SecretConversion;
use PDO;
use Shopware\Components\Migrations\Manager as MigrationManager;
use Shopware\Recovery\Common\DumpIterator;
use Shopware\Recovery\Common\IOHelper;
use Shopware\Recovery\Common\UnsupportedDatabaseVersionException;
use Shopware\Recovery\Update\AccessCodeFile;
use Shopware\Recovery\Update\Cleanup;
use Shopware\Recovery\Update\CleanupFilesFinder;
use Shopware\Recovery\Update\DependencyInjection\Container;
use Shopware\Recovery\Update\DummyPluginFinder;
use Shopware\Recovery\Update\FilesystemFactory;
use Shopware\Recovery\Update\PathBuilder;
use Shopware\Recovery\Update\Steps\ErrorResult;
use Shopware\Recovery\Update\Steps\MigrationStep;
use Shopware\Recovery\Update\Steps\SnippetStep;
use Shopware\Recovery\Update\Steps\UnpackStep;
use Shopware\Recovery\Update\Steps\ValidResult;
use Shopware\Recovery\Update\Utils;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class UpdateCommand extends Command
{
    /**
     * @var Container
     */
    private $container;

    /**
     * @var IOHelper
     */
    private $IOHelper;

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this->setName('update');
        $this->setDescription('Updates nuevo5');
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->container = $this->getApplication()->getContainer();
        $this->container->setParameter('update.config', []);

        $this->IOHelper = $ioService = new IOHelper(
            $input,
            $output,
            $this->getHelper('question')
        );

        if (!is_dir(UPDATE_FILES_PATH) && !is_dir(UPDATE_ASSET_PATH)) {
            $ioService->writeln('No update files found.');

            return 1;
        }

        // Before any file or table is changed
        try {
            $this->container->get('database.requirement')->checkConnection($this->container->get('db'));
        } catch (UnsupportedDatabaseVersionException $e) {
            $ioService->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');

            return 1;
        }

        $downgradeError = $this->container->get('downgrade.check')->getError();
        if ($downgradeError !== null) {
            $ioService->writeln('<error>' . OutputFormatter::escape($downgradeError) . '</error>');

            return 1;
        }

        if (Utils::needsInstallerLock(SW_PATH, UPDATE_FILES_PATH)) {
            $this->container->get('system.locker')->ensure();
        }

        $version = $this->container->get('shopware.version');

        if ($ioService->isInteractive()) {
            $ioService->cls();
            $ioService->printBanner();
            $ioService->writeln('<info>Welcome to the nuevo5 updater </info>');
            $ioService->writeln(sprintf('nuevo5 version %s', $version));
            $ioService->writeln('');
            $ioService->ask('Press return to start the update.');
            $ioService->cls();
        }

        $this->unpackFiles();
        $this->updateHtaccess();
        $this->migrateDatabase();
        $this->importSnippets();
        $this->cleanup();
        $this->synchronizeThemes();
        $this->encryptSecrets();
        $this->writeLockFile();

        $ioService->cls();
        $ioService->writeln('');
        $ioService->writeln('');
        $ioService->writeln('<info>The update has been finished successfully.</info>');
        if (!UPDATE_IS_MANUAL && is_file(UPDATE_META_FILE)) {
            // Same as the last page of the updater in the browser
            (new AccessCodeFile(\dirname(UPDATE_META_FILE)))->delete();
            if (@unlink(UPDATE_META_FILE)) {
                $this->container->get('update.leftovers')->delete();
                $ioService->writeln('Your shop is open again.');
            } else {
                $ioService->writeln('Your shop is currently in maintenance mode.');
                $ioService->writeln(sprintf('Please delete <question>%s</question> to finish the update.', UPDATE_META_FILE));
            }
        } else {
            $ioService->writeln('Your shop is currently in maintenance mode.');
            $ioService->writeln(sprintf('Please delete <question>%s</question> to finish the update.', UPDATE_ASSET_PATH));
        }
        $ioService->writeln('');

        return 0;
    }

    private function unpackFiles()
    {
        $this->IOHelper->writeln('Replace system files...');
        if (!is_dir(UPDATE_FILES_PATH)) {
            $this->IOHelper->writeln('skipped...');

            return;
        }

        /** @var FilesystemFactory $factory */
        $factory = $this->container->get('filesystem.factory');
        $localFilesytem = $factory->createLocalFilesystem();
        $remoteFilesystem = $factory->createLocalFilesystem();

        /** @var PathBuilder $pathBuilder */
        $pathBuilder = $this->container->get('path.builder');

        $debug = false;
        $step = new UnpackStep($localFilesytem, $remoteFilesystem, $pathBuilder, $debug);

        $offset = 0;
        $total = 0;
        do {
            $result = $step->run($offset, $total);
            if ($result instanceof ErrorResult) {
                throw new Exception($result->getMessage(), 0, $result->getException());
            }
            $offset = $result->getOffset();
            $total = $result->getTotal();
        } while ($result instanceof ValidResult);
    }

    private function updateHtaccess()
    {
        $this->container->get('shopware.update.update_htaccess')->update();
    }

    private function migrateDatabase()
    {
        $this->IOHelper->writeln('Apply database migrations...');

        if (!is_dir(UPDATE_ASSET_PATH . '/migrations/')) {
            $this->IOHelper->writeln('skipped...');

            return 1;
        }

        /** @var MigrationManager $manager */
        $manager = $this->container->get('migration.manager');

        $currentVersion = $manager->getCurrentVersion();

        $versions = $manager->getMigrationsForVersion($currentVersion);

        $progress = $this->IOHelper->createProgressBar(\count($versions));
        $progress->start();

        $step = new MigrationStep($manager);
        $offset = 0;
        do {
            $progress->setProgress($offset);
            $result = $step->run($offset);
            if ($result instanceof ErrorResult) {
                throw new Exception($result->getMessage(), 0, $result->getException());
            }

            $offset = $result->getOffset();
            $progress->setProgress($offset);
        } while ($result instanceof ValidResult);
        $progress->finish();
        $this->IOHelper->writeln('');
    }

    private function importSnippets()
    {
        $this->IOHelper->writeln('Import snippets...');

        /** @var DumpIterator $dump */
        $dump = $this->container->get('dump');

        if (!$dump) {
            $this->IOHelper->writeln('skipped...');

            return 1;
        }

        /** @var PDO $conn */
        $conn = $this->container->get('db');
        $snippetStep = new SnippetStep($conn, $dump);

        $progress = $this->IOHelper->createProgressBar($dump->count());
        $progress->start();

        $offset = 0;
        do {
            $progress->setProgress($offset);
            $result = $snippetStep->run($offset);
            if ($result instanceof ErrorResult) {
                throw new Exception($result->getMessage(), 0, $result->getException());
            }
            $offset = $result->getOffset();
            $progress->setProgress($offset);
        } while ($result instanceof ValidResult);
        $progress->finish();
        $this->IOHelper->writeln('');
    }

    private function cleanup()
    {
        $this->IOHelper->writeln('Cleanup old files, clearing caches...');

        $this->deleteDummyPlugins();
        $this->cleanupFiles();
    }

    private function deleteDummyPlugins()
    {
        /** @var DummyPluginFinder $pluginFinder */
        $pluginFinder = $this->container->get('dummy.plugin.finder');
        foreach ($pluginFinder->getDummyPlugins() as $plugin) {
            Utils::cleanPath($plugin);
        }
    }

    private function cleanupFiles()
    {
        /** @var CleanupFilesFinder $cleanupFilesFinder */
        $cleanupFilesFinder = $this->container->get('cleanup.files.finder');
        foreach ($cleanupFilesFinder->getCleanupFiles() as $path) {
            Utils::cleanPath($path);
        }

        /** @var Cleanup $cleanup */
        $cleanup = $this->container->get('shopware.update.cleanup');
        $cleanup->cleanup(false);
    }

    private function writeLockFile()
    {
        if (is_dir(SW_PATH . '/recovery/install')) {
            /** @var \Shopware\Recovery\Common\SystemLocker $systemLocker */
            $systemLocker = $this->container->get('system.locker');
            $systemLocker();
        }
    }

    /**
     * Never stops the update; the system check of the shop shows what is left to do.
     */
    private function encryptSecrets(): void
    {
        $this->IOHelper->writeln('Encrypt stored passwords...');
        $result = $this->container->get('shopware.secrets')->setUp();
        if ($result === SecretConversion::FAILED || $result === SecretConversion::KEY_LOST) {
            $this->IOHelper->writeln('Not possible now, everything stays as it was. See bin/console nuevo5:secrets:status.');
        }
    }

    private function synchronizeThemes()
    {
        /** @var \Shopware\Components\Theme\Installer $themeService */
        $themeService = $this->container->get('shopware.theme_installer');
        $themeService->synchronize();
    }
}
