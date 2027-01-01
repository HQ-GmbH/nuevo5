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

namespace Shopware\Recovery\Install\Command;

use Exception;
use PDO;
use PDOException;
use Pimple\Container;
use RuntimeException;
use SensitiveParameter;
use Shopware\Recovery\Common\DumpIterator;
use Shopware\Recovery\Common\IOHelper;
use Shopware\Recovery\Install\DatabaseFactory;
use Shopware\Recovery\Install\DatabaseInteractor;
use Shopware\Recovery\Install\Requirements;
use Shopware\Recovery\Install\RequirementsPath;
use Shopware\Recovery\Install\Service\AdminPassword;
use Shopware\Recovery\Install\Service\AdminService;
use Shopware\Recovery\Install\Service\ConfigPermissions;
use Shopware\Recovery\Install\Service\ConfigWriter;
use Shopware\Recovery\Install\Service\CurrencyService;
use Shopware\Recovery\Install\Service\DatabaseMigrations;
use Shopware\Recovery\Install\Service\DatabaseService;
use Shopware\Recovery\Install\Service\ExampleValues;
use Shopware\Recovery\Install\Service\LocaleSettingsService;
use Shopware\Recovery\Install\Service\RequiredFields;
use Shopware\Recovery\Install\Service\ShopService;
use Shopware\Recovery\Install\Service\ThemeService;
use Shopware\Recovery\Install\Service\WebserverCheck;
use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Install\Struct\Currency;
use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;
use Shopware\Recovery\Install\Struct\Locale;
use Shopware\Recovery\Install\Struct\Shop;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;

class InstallCommand extends Command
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
        $this->setName('install');
        $this->setDescription('Installs and does the initial configuration of nuevo5');

        $this->addDbOptions();
        $this->addShopOptions();
        $this->addAdminOptions();
        $this->addOption(
            'example-values',
            null,
            InputOption::VALUE_NONE,
            'Only for test shops: uses examples for shop name, email addresses, name and username that are not given. The password is never an example.'
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->IOHelper = new IOHelper(
            $input,
            $output,
            $this->getHelper('question')
        );

        if (!$this->IOHelper->isInteractive()) {
            // Before anything is written: without questions there is nobody to ask for what is missing
            $this->checkRequiredOptions($input);
        }

        /** @var Container $container */
        $container = $this->container = $this->getApplication()->getContainer();

        $container->offsetGet('shopware.notify')->doTrackEvent('Installer started');

        if ($this->IOHelper->isInteractive()) {
            $this->printStartMessage();
        }

        $this->checkRequirements();

        if ($input->getOption('no-skip-import')) {
            $this->IOHelper->writeln('The option --no-skip-import no longer has any effect. The installer never replaces a shop.');
        }

        $connectionInfo = new DatabaseConnectionInformation();
        $connectionInfo = $this->getConnectionInfoFromConfig(SW_PATH . '/config.php', $connectionInfo);
        $connectionInfo = $this->getConnectionInfoFromArgs($input, $connectionInfo);
        $connectionInfo = $this->getConnectionInfoFromInteractiveShell(
            $this->IOHelper,
            $connectionInfo
        );

        $shop = new Shop();
        $shop = $this->getShopInfoFromArgs($input, $shop);
        $shop = $this->getShopInfoFromInteractiveShell($shop);
        $shop->basePath = self::normalizeBasePath($shop->basePath);

        if ($this->IOHelper->isInteractive() && !$this->webserverCheck($container, $shop)) {
            $this->IOHelper->writeln('This is no problem if the web server is not set up yet or the address is not reachable from here.');
            if (!$this->IOHelper->askConfirmation('Continue? (yes/no) [yes] ')) {
                return 1;
            }
        }

        $adminUser = null;
        if (!$input->getOption('skip-admin-creation')) {
            $adminUser = $this->getAdminInfoFromArgs($input, new AdminUser());
            $adminUser = $this->getAdminInfoFromInteractiveShell($adminUser);
        }

        // Nothing is changed before all values are known and usable
        $this->validate($connectionInfo, $shop, $adminUser);

        $conn = $this->initDatabaseConnection($connectionInfo, $container);
        $databaseService = new DatabaseService($conn);

        $this->ensureNoShopExists($databaseService, (string) $connectionInfo->databaseName);

        $databaseService->createDatabase($connectionInfo->databaseName);
        $databaseService->selectDatabase($connectionInfo->databaseName);

        /** @var ConfigWriter $configWriter */
        $configWriter = $this->container->offsetGet('config.writer');
        $configWriter->writeConfig($connectionInfo);

        $this->importDatabase();
        $this->applyMigrations();
        $this->importSnippets();

        $shopService = new ShopService($conn, $container['uniqueid.generator']);
        $shopService->updateShop($shop);
        $shopService->updateConfig($shop);

        $currencyService = new CurrencyService($conn);
        $currencyService->updateCurrency($shop);

        $localeService = new LocaleSettingsService($conn, $container);
        $localeService->updateLocaleSettings($shop->locale);

        if ($adminUser !== null) {
            $adminService = new AdminService($conn);
            $adminService->createAdmin($adminUser);
            $adminService->addWidgets($adminUser);
        }

        $this->activateResponsiveTheme();
        $container->offsetGet('shopware.secrets')->setUp();

        /** @var \Shopware\Recovery\Common\SystemLocker $systemLocker */
        $systemLocker = $this->container->offsetGet('system.locker');
        $systemLocker();

        $container->offsetGet('uniqueid.persister')->store();

        $additionalInformation = [
            'method' => 'console',
        ];

        $container->offsetGet('shopware.notify')->doTrackEvent('Installer finished', $additionalInformation);

        $url = 'http://' . $shop->host . $shop->basePath;
        $this->IOHelper->writeln('<info>nuevo5 is installed.</info>');
        $this->IOHelper->writeln('Shop:            ' . $url . '/');
        $this->IOHelper->writeln('New backend:     ' . $url . '/admin/');
        $this->IOHelper->writeln('Classic backend: ' . $url . '/backend/');
        if ($this->IOHelper->isInteractive()) {
            // Not an option of the installer: the demo data need the shop itself, which starts only after the installation
            $this->IOHelper->writeln('Sample data:     "php bin/console nuevo5:demodata:install", or in the new backend under "Setup"');
        }
        foreach ((new ConfigPermissions(SW_PATH))->hint(SW_PATH . '/config.php') as $line) {
            $this->IOHelper->writeln(OutputFormatter::escape($line));
        }

        return 0;
    }

    /**
     * The same checks as in the browser: something is missing or a directory cannot be written
     *
     * @throws RuntimeException
     */
    protected function checkRequirements(): void
    {
        if (!$this->container->offsetExists('translations')) {
            $this->container->offsetSet('translations', require __DIR__ . '/../../data/lang/en.php');
        }

        /** @var Requirements $requirements */
        $requirements = $this->container->offsetGet('install.requirements');
        $missing = [];
        foreach ($requirements->toArray()['checks'] as $check) {
            if ($check['status'] === 'error') {
                $missing[] = sprintf('%s (required: %s, found: %s)', $check['name'], $check['required'], $check['version'] ?: 'nothing');
            }
        }

        /** @var RequirementsPath $paths */
        $paths = $this->container->offsetGet('install.requirementsPath');
        foreach ($paths->check()->toArray() as $path) {
            if (!$path['existsAndWriteable']) {
                $missing[] = $path['name'] . ' (must exist and be writable)';
            }
        }

        if ($missing !== []) {
            throw new RuntimeException("Your server does not meet all requirements:\n- " . implode("\n- ", $missing));
        }
    }

    /**
     * @throws RuntimeException
     */
    protected function validate(DatabaseConnectionInformation $database, Shop $shop, ?AdminUser $adminUser): void
    {
        $values = [
            'db-user' => $database->username,
            'db-name' => $database->databaseName,
            'shop-name' => $shop->name,
            'shop-email' => $shop->email,
            'shop-host' => $shop->host,
            'shop-locale' => $shop->locale,
            'shop-currency' => $shop->currency,
        ];
        if ($adminUser !== null) {
            $values += [
                'admin-username' => $adminUser->username,
                'admin-password' => $adminUser->password,
                'admin-email' => $adminUser->email,
                'admin-locale' => $adminUser->locale,
                'admin-name' => $adminUser->name,
            ];
        }

        $errors = [];
        foreach ($values as $option => $value) {
            if (trim((string) $value) === '') {
                $errors[] = sprintf('--%s is missing', $option);
            } elseif (str_ends_with($option, '-email') && !$this->isEmail($value)) {
                $errors[] = sprintf('--%s is not an e-mail address', $option);
            } elseif (str_ends_with($option, '-locale') && !\in_array($value, Locale::getValidLocales(), true)) {
                $errors[] = sprintf('--%s must be one of %s', $option, implode(', ', Locale::getValidLocales()));
            } elseif ($option === 'shop-currency' && !\in_array($value, Currency::getValidCurrencies(), true)) {
                $errors[] = sprintf('--%s must be one of %s', $option, implode(', ', Currency::getValidCurrencies()));
            }
        }

        if ($errors !== []) {
            throw new RuntimeException("Nothing was installed:\n- " . implode("\n- ", $errors));
        }
    }

    /**
     * @return bool
     */
    protected function webserverCheck(Container $container, Shop $shop)
    {
        /** @var WebserverCheck $webserverCheck */
        $webserverCheck = $container->offsetGet('webserver.check');
        $pingUrl = $webserverCheck->buildPingUrl($shop);
        try {
            $this->IOHelper->writeln('Checking ping to: ' . $pingUrl);
            $webserverCheck->checkPing($shop);
        } catch (Exception $e) {
            $this->IOHelper->writeln('Could not verify the web server: ' . $e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * @param string[] $locales
     *
     * @throws RuntimeException
     *
     * @return string
     */
    protected function askForAdminLocale($locales)
    {
        $question = new ChoiceQuestion('Please select your admin locale', $locales);
        $question->setErrorMessage('Locale %s is invalid.');

        $shopLocale = $this->IOHelper->ask($question);

        return $shopLocale;
    }

    /**
     * @param string[] $locales
     *
     * @return string
     */
    protected function askForShopShopLocale($locales, $default = null)
    {
        $question = new ChoiceQuestion('Please select your shop locale', $locales, $default);
        $question->setErrorMessage('Locale %s is invalid.');

        $shopLocale = $this->IOHelper->ask($question);

        return $shopLocale;
    }

    /**
     * @return AdminUser
     */
    protected function getAdminInfoFromArgs(InputInterface $input, AdminUser $adminUser)
    {
        $adminUser->username = $input->getOption('admin-username');
        $adminUser->email = $input->getOption('admin-email');
        $adminUser->password = $input->getOption('admin-password');
        $adminUser->locale = $input->getOption('admin-locale');
        $adminUser->name = $input->getOption('admin-name');
        if ($input->getOption('example-values')) {
            ExampleValues::fillAdmin($adminUser);
        }

        return $adminUser;
    }

    /**
     * @return AdminUser
     */
    protected function getAdminInfoFromInteractiveShell(AdminUser $adminUser)
    {
        if (!$this->IOHelper->isInteractive()) {
            return $adminUser;
        }
        $this->IOHelper->cls();
        $this->IOHelper->writeln('<info>=== Admin Information ===</info>');

        $adminUsername = $this->askRequired('Admin username', $adminUser->username);
        $adminName = $this->askRequired('Admin full name', $adminUser->name);
        $adminEmail = $this->askForEmail('Admin email', $adminUser->email);
        $adminPassword = $this->askPassword($adminUser->password);

        $adminLocale = $this->askForAdminLocale(Locale::getValidLocales());

        $adminUser->username = $adminUsername;
        $adminUser->email = $adminEmail;
        $adminUser->password = $adminPassword;
        $adminUser->locale = $adminLocale;
        $adminUser->name = $adminName;

        return $adminUser;
    }

    /**
     * @return Shop
     */
    protected function getShopInfoFromInteractiveShell(Shop $shop)
    {
        if (!$this->IOHelper->isInteractive()) {
            return $shop;
        }

        $this->IOHelper->cls();
        $this->IOHelper->writeln('<info>=== Shop Information ===</info>');

        $shop->locale = $this->askForShopShopLocale(Locale::getValidLocales(), $shop->locale);
        $shop->host = $this->IOHelper->ask(sprintf('Shop host (%s): ', $shop->host), $shop->host);
        $shop->basePath = $this->IOHelper->ask(sprintf('Shop base path (%s): ', $shop->basePath), $shop->basePath);
        $shop->name = $this->askRequired('Shop name', $shop->name);
        $shop->email = $this->askForEmail('Shop email', $shop->email);

        $question = new ChoiceQuestion(
            sprintf('Shop currency (%s): ', $shop->currency),
            Currency::getValidCurrencies(),
            $shop->currency
        );
        $question->setErrorMessage('Currency %s is invalid.');
        $shop->currency = $this->IOHelper->ask($question);

        return $shop;
    }

    /**
     * @return Shop
     */
    protected function getShopInfoFromArgs(InputInterface $input, Shop $shop)
    {
        $shop->name = $input->getOption('shop-name');
        $shop->email = $input->getOption('shop-email');
        $shop->host = $input->getOption('shop-host');
        $shop->basePath = $input->getOption('shop-path');
        $shop->locale = $input->getOption('shop-locale');
        $shop->currency = $input->getOption('shop-currency') ?: $shop->currency;
        if ($input->getOption('example-values')) {
            ExampleValues::fillShop($shop);
        }

        return $shop;
    }

    /**
     * @return PDO
     */
    protected function initDatabaseConnection(DatabaseConnectionInformation $connectionInfo, Container $container)
    {
        $databaseFactory = new DatabaseFactory();
        $conn = $databaseFactory->createPDOConnection($connectionInfo);
        $container->offsetSet('db', $conn);

        return $conn;
    }

    /**
     * The installer never replaces a shop, whatever the options or answers are.
     *
     * @throws RuntimeException
     */
    protected function ensureNoShopExists(DatabaseService $databaseService, string $databaseName): void
    {
        if ($databaseService->containsShopTables()) {
            throw new RuntimeException(sprintf('The database "%s" already contains tables of a shop. Nothing was changed. The installer never replaces a shop: please use an empty database.', $databaseName));
        }
    }

    /**
     * "/" and "" both mean that the shop is not in a subdirectory.
     */
    protected static function normalizeBasePath(?string $basePath): string
    {
        $basePath = trim((string) $basePath, ' /');

        return $basePath === '' ? '' : '/' . $basePath;
    }

    /**
     * @return DatabaseConnectionInformation
     */
    protected function getConnectionInfoFromInteractiveShell(
        IOHelper $IOHelper,
        DatabaseConnectionInformation $connectionInfo
    ) {
        if (!$IOHelper->isInteractive()) {
            return $connectionInfo;
        }

        $IOHelper->writeln('<info>=== Database configuration ===</info>');
        $databaseInteractor = new DatabaseInteractor($IOHelper);

        $databaseConnectionInformation = $databaseInteractor->askDatabaseConnectionInformation(
            $connectionInfo
        );

        $databaseFactory = new DatabaseFactory();

        do {
            $pdo = null;
            try {
                $pdo = $databaseFactory->createPDOConnection($databaseConnectionInformation);
            } catch (PDOException $e) {
                $IOHelper->writeln('');
                $IOHelper->writeln(sprintf('Got database error: %s', $e->getMessage()));
                $IOHelper->writeln('');

                $databaseConnectionInformation = $databaseInteractor->askDatabaseConnectionInformation(
                    $databaseConnectionInformation
                );
            }
        } while (!$pdo);

        $databaseService = new DatabaseService($pdo);

        $omitSchemas = ['information_schema', 'mysql', 'sys', 'performance_schema'];
        $databaseNames = $databaseService->getSchemas($omitSchemas);

        $defaultChoice = null;
        if ($connectionInfo->databaseName) {
            if (\in_array($connectionInfo->databaseName, $databaseNames)) {
                $defaultChoice = array_search($connectionInfo->databaseName, $databaseNames);
            }
        }

        $choices = $databaseNames;
        array_unshift($choices, '[create new database]');
        $question = new ChoiceQuestion('Please select your database', $choices, $defaultChoice);
        $question->setErrorMessage('Database %s is invalid.');
        $databaseName = $databaseInteractor->askQuestion($question);

        if ($databaseName === $choices[0]) {
            $databaseName = $databaseInteractor->createDatabase($pdo);
        }

        $databaseService->selectDatabase($databaseName);
        $this->ensureNoShopExists($databaseService, (string) $databaseName);

        if (!$databaseInteractor->continueWithExistingTables($databaseName, $pdo)) {
            $IOHelper->writeln('Installation aborted.');

            exit;
        }

        $databaseConnectionInformation->databaseName = $databaseName;

        return $databaseConnectionInformation;
    }

    /**
     * @param string $configPath
     *
     * @return DatabaseConnectionInformation
     */
    protected function getConnectionInfoFromConfig($configPath, DatabaseConnectionInformation $connectionInfo)
    {
        if (!$configuration = $this->loadConfiguration($configPath)) {
            return $connectionInfo;
        }

        $connectionInfo->username = $configuration['db']['username'];
        $connectionInfo->hostname = $configuration['db']['host'];
        $connectionInfo->port = $configuration['db']['port'];
        $connectionInfo->databaseName = $configuration['db']['dbname'];
        $connectionInfo->password = $configuration['db']['password'];

        return $connectionInfo;
    }

    /**
     * @return DatabaseConnectionInformation
     */
    protected function getConnectionInfoFromArgs(InputInterface $input, DatabaseConnectionInformation $connectionInfo)
    {
        $connectionInfo->username = $input->getOption('db-user');
        $connectionInfo->hostname = $input->getOption('db-host');
        $connectionInfo->port = $input->getOption('db-port');
        $connectionInfo->databaseName = $input->getOption('db-name');
        $connectionInfo->socket = $input->getOption('db-socket');
        $connectionInfo->password = $input->getOption('db-password');

        return $connectionInfo;
    }

    /**
     * Loads config.php content as an array, or false if the file doesn't exist
     *
     * @param string $configPath
     *
     * @return array|bool
     */
    protected function loadConfiguration($configPath)
    {
        if (!is_file($configPath)) {
            return false;
        }

        $content = require $configPath;

        // nuevo5: a file that is still empty is no configuration
        return \is_array($content) ? $content : false;
    }

    private function addDbOptions()
    {
        $this
            ->addOption(
                'db-host',
                null,
                InputOption::VALUE_REQUIRED,
                'Database host',
                'localhost'
            )
            ->addOption(
                'db-port',
                null,
                InputOption::VALUE_REQUIRED,
                'Database port',
                '3306'
            )
            ->addOption(
                'db-socket',
                null,
                InputOption::VALUE_REQUIRED,
                'Database socket'
            )
            ->addOption(
                'db-user',
                null,
                InputOption::VALUE_REQUIRED,
                'Database user'
            )
            ->addOption(
                'db-password',
                null,
                InputOption::VALUE_REQUIRED,
                'Database password'
            )
            ->addOption(
                'db-name',
                null,
                InputOption::VALUE_REQUIRED,
                'Database name'
            )

            ->addOption(
                'no-skip-import',
                null,
                InputOption::VALUE_NONE,
                'No longer has any effect: the installer only works with a database without a shop.'
            )
        ;
    }

    private function addShopOptions()
    {
        $this
            ->addOption(
                'shop-locale',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop locale'
            )
            ->addOption(
                'shop-host',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop host',
                'localhost'
            )
            ->addOption(
                'shop-path',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop path'
            )
            ->addOption(
                'shop-name',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop name'
            )
            ->addOption(
                'shop-email',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop email address'
            )
            ->addOption(
                'shop-currency',
                null,
                InputOption::VALUE_REQUIRED,
                'Shop currency'
            )
        ;
    }

    private function addAdminOptions()
    {
        $this
            ->addOption(
                'skip-admin-creation',
                null,
                InputOption::VALUE_NONE,
                'If provided, no admin user will be created.'
            )

            ->addOption(
                'admin-username',
                null,
                InputOption::VALUE_REQUIRED,
                'Administrator username'
            )
            ->addOption(
                'admin-password',
                null,
                InputOption::VALUE_REQUIRED,
                'Administrator password'
            )
            ->addOption(
                'admin-email',
                null,
                InputOption::VALUE_REQUIRED,
                'Administrator email address'
            )
            ->addOption(
                'admin-locale',
                null,
                InputOption::VALUE_REQUIRED,
                'Administrator locale'
            )
            ->addOption(
                'admin-name',
                null,
                InputOption::VALUE_REQUIRED,
                'Administrator name'
            )
        ;
    }

    /**
     * Asks until something is entered. Only a value of the command line is suggested, or an example with --example-values.
     */
    private function askRequired(string $label, ?string $given): string
    {
        $given = trim((string) $given) === '' ? null : $given;
        $question = new Question($given === null ? $label . ': ' : sprintf('%s (%s): ', $label, $given), $given);
        $question->setValidator(static function ($answer): string {
            if (trim((string) $answer) === '') {
                throw new RuntimeException('Please enter a value.');
            }

            return (string) $answer;
        });

        return (string) $this->IOHelper->ask($question);
    }

    /**
     * Asks until the password is long enough, without showing it. Only the password of the command line is a default.
     */
    private function askPassword(#[SensitiveParameter] ?string $given): string
    {
        $given = trim((string) $given) === '' ? null : $given;
        $question = new Question(sprintf(
            'Admin password (at least %d characters, not shown%s): ',
            AdminPassword::MIN_LENGTH,
            $given === null ? '' : '; empty: as given with --admin-password'
        ), $given);
        $question->setHidden(true);
        $question->setValidator(static fn (#[SensitiveParameter] mixed $answer): string => AdminPassword::check($answer));

        return (string) $this->IOHelper->ask($question);
    }

    private function checkRequiredOptions(InputInterface $input): void
    {
        $missing = array_map(
            static fn (string $field): string => '--shop-' . $field,
            RequiredFields::missingForShop($this->getShopInfoFromArgs($input, new Shop()))
        );
        if (!$input->getOption('skip-admin-creation')) {
            foreach (RequiredFields::missingForAdmin($this->getAdminInfoFromArgs($input, new AdminUser())) as $field) {
                $missing[] = '--admin-' . $field;
            }
        }
        if ($missing !== []) {
            throw new RuntimeException('Please provide these options: ' . implode(', ', $missing));
        }
        if (!$input->getOption('skip-admin-creation')) {
            AdminPassword::check($input->getOption('admin-password'), 'The option --admin-password needs at least %s characters.');
        }
    }

    /**
     * @return Container
     */
    private function getContainer()
    {
        return $this->container;
    }

    /**
     * Import database
     */
    private function importDatabase()
    {
        /** @var PDO $conn */
        $conn = $this->getContainer()->offsetGet('db');

        $this->IOHelper->cls();
        $this->IOHelper->writeln('<info>=== Import Database ===</info>');

        $preSql = <<<'EOT'
SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;
';
EOT;
        $conn->query($preSql);

        /** @var DumpIterator $dump */
        $dump = $this->getContainer()->offsetGet('database.dump_iterator');
        $this->dumpProgress($conn, $dump);
    }

    private function applyMigrations(): void
    {
        $this->IOHelper->writeln('<info>=== Update Database ===</info>');

        /** @var DatabaseMigrations $migrations */
        $migrations = $this->getContainer()->offsetGet('database.migrations');

        $progress = $this->IOHelper->createProgressBar($migrations->count());
        $progress->setRedrawFrequency(20);
        $progress->start();
        $migrations->run(null, static function () use ($progress): void {
            $progress->advance();
        });
        $progress->finish();
        $this->IOHelper->writeln('');
    }

    private function importSnippets()
    {
        $this->IOHelper->writeln('<info>=== Import Snippets ===</info>');

        /** @var PDO $conn */
        $conn = $this->getContainer()->offsetGet('db');

        $preSql = '
           SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";
           SET time_zone = "+00:00";
           SET FOREIGN_KEY_CHECKS = 0;
           SET @locale_de_DE = (SELECT id FROM s_core_locales WHERE locale = "de_DE");
           SET @locale_en_GB = (SELECT id FROM s_core_locales WHERE locale = "en_GB");
       ';

        $conn->query($preSql);

        /** @var DumpIterator $dump */
        $dump = $this->getContainer()->offsetGet('database.snippet_dump_iterator');
        $this->dumpProgress($conn, $dump);
    }

    private function dumpProgress(PDO $conn, DumpIterator $dump)
    {
        $totalCount = $dump->count();

        $progress = $this->IOHelper->createProgressBar($totalCount);
        $progress->setRedrawFrequency(20);
        $progress->start();

        foreach ($dump as $sql) {
            // Execute each query one by one
            // https://bugs.php.net/bug.php?id=61613
            $conn->exec($sql);
            $progress->advance();
        }
        $progress->finish();
        $this->IOHelper->writeln('');
    }

    private function askForEmail(string $label, ?string $default): string
    {
        $question = new Question($label . ($default ? ' (' . $default . ')' : '') . ': ', $default);

        return (string) $this->IOHelper->askAndValidate($question, function ($answer): string {
            $answer = trim((string) $answer);
            if (!$this->isEmail($answer)) {
                throw new RuntimeException('Please enter an e-mail address.');
            }

            return $answer;
        });
    }

    private function isEmail(string $value): bool
    {
        return preg_match('/^[^\s@]+@[^\s@]+$/D', $value) === 1;
    }

    private function printStartMessage()
    {
        $version = $this->container->offsetGet('shopware.version');

        $this->IOHelper->cls();
        $this->IOHelper->printBanner();
        $this->IOHelper->writeln(sprintf('<info>Welcome to the nuevo5 %s installer</info>', $version));
        $this->IOHelper->writeln('');
        $this->IOHelper->ask(new Question('Press return to start installation.', \PHP_EOL));
        $this->IOHelper->cls();
    }

    private function activateResponsiveTheme()
    {
        /** @var ThemeService $themeService */
        $themeService = $this->container->offsetGet('theme.service');
        $themeService->activateResponsiveTheme();
    }
}
