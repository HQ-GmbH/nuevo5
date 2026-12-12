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
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Commands;

use Exception;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Struct\AccessTokenStruct;
use Shopware\Components\HttpClient\HttpClientInterface;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * @deprecated nuevo5: the sw:store:* commands use the store of shopware AG, which is disabled in nuevo5
 *             (config "store.enabled"). They are kept for compatibility and will be removed in a future major version.
 */
abstract class StoreCommand extends ShopwareCommand
{
    public const DEPRECATION_NOTE = '[Deprecated, store disabled in nuevo5]';

    /**
     * @var OutputInterface
     */
    protected $output;

    /**
     * @var InputInterface
     */
    protected $input;

    /**
     * nuevo5: refuse to run with a clear message and a non-zero exit code while the store is disabled,
     * instead of failing later with an exception of the store client.
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        if ($this->isStoreEnabled()) {
            return parent::run($input, $output);
        }

        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln(sprintf(
            '<error>%s is not available in nuevo5: the store is disabled (config "store.enabled").</error>',
            (string) $this->getName()
        ));
        $errorOutput->writeln('The sw:store:* commands are deprecated and will be removed in a future major version.');
        $errorOutput->writeln('Install plugins as ZIP file in the backend ("Upload plugin") or copy them to custom/plugins and run sw:plugin:refresh.');

        return 1;
    }

    public function getDescription(): string
    {
        return self::DEPRECATION_NOTE . ' ' . parent::getDescription();
    }

    protected function isStoreEnabled(): bool
    {
        return $this->container !== null && (bool) $this->container->getParameter('shopware.store.enabled');
    }

    protected function addConfigureAuth()
    {
        $this
            ->addOption(
                'username',
                null,
                InputOption::VALUE_OPTIONAL
            )
            ->addOption(
                'password',
                null,
                InputOption::VALUE_OPTIONAL
            )
        ;
    }

    protected function addConfigureHostname()
    {
        $this->addOption(
            'hostname',
            null,
            InputOption::VALUE_OPTIONAL,
            'Override default shop domain.'
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function addConfigureShopwareVersion()
    {
        $this->addOption(
            'shopware-version',
            null,
            InputOption::VALUE_OPTIONAL,
            'Override numeric shopware version eg. 4130.'
        );
    }

    /**
     * @throws Exception
     */
    protected function handleError(array $input)
    {
        if ($this->output->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $this->output->writeln(print_r($input, true));
        }

        throw new Exception($input['message']);
    }

    /**
     * @return string
     */
    protected function setupShopwareVersion(InputInterface $input)
    {
        $version = $input->getOption('shopware-version');
        if (empty($version)) {
            $version = $this->getInstalledShopwareVersion();
        }

        return $version;
    }

    /**
     * @throws Exception
     *
     * @return AccessTokenStruct
     */
    protected function setupAuth(InputInterface $input, OutputInterface $output)
    {
        $this->output = $output;
        $this->input = $input;

        $username = $input->getOption('username');
        $password = $input->getOption('password');

        if ($input->isInteractive()) {
            /** @var QuestionHelper $questionHelper */
            $questionHelper = $this->getHelper('question');

            if (empty($username)) {
                $username = $questionHelper->ask(
                    $input,
                    $output,
                    new Question('Please enter the username')
                );
            }

            if (empty($password)) {
                $passwordQuestion = new Question('Please enter the password');
                $passwordQuestion->setHidden(true);
                $passwordQuestion->setHiddenFallback(false);
                $password = $questionHelper->ask(
                    $input,
                    $output,
                    $passwordQuestion
                );
            }
        }

        if (empty($username) || empty($password)) {
            throw new Exception('Username and password are required');
        }

        $output->writeln(sprintf('Connect to Store with username: %s...', $username));

        return $this->container->get(\Shopware\Bundle\PluginInstallerBundle\StoreClient::class)->getAccessToken(
            $username,
            $password
        );
    }

    /**
     * @throws Exception
     *
     * @return string
     */
    protected function setupDomain(InputInterface $input, OutputInterface $output)
    {
        $this->output = $output;
        $this->input = $input;

        $hostname = $input->getOption('hostname');
        if (empty($hostname)) {
            $hostname = $this->container->get('shopware_plugininstaller.account_manager_service')->getDomain();
        }

        if (empty($hostname)) {
            throw new Exception('Hostname is required');
        }

        return $hostname;
    }

    /**
     * @param string $input
     *
     * @return string[]
     */
    protected function completeLicensedDomain($input)
    {
        try {
            $accountManagerService = $this->container->get('shopware_plugininstaller.account_manager_service');
        } catch (Exception $e) {
            return [];
        }

        // TODO is it useful to query for other shop hosts?
        return [
            $accountManagerService->getDomain(),
        ];
    }

    /**
     * @param string $input
     *
     * @return string[]
     */
    protected function completeShopwareVersions($input)
    {
        // nuevo5: the store connection is configurable and disabled by default (config "store").
        if (!$this->container->getParameter('shopware.store.enabled')) {
            return [];
        }

        try {
            /** @var HttpClientInterface $guzzle */
            $guzzle = $this->container->get('http_client');
            $response = $guzzle->get($this->container->getParameter('shopware.store.apiEndpoint') . '/pluginstatics/softwareVersions');
        } catch (Exception $e) {
            return [];
        }

        $data = json_decode($response->getBody(), true);

        return array_column(array_filter($data, function (array $softwareVersion) {
            return $softwareVersion['selectable'];
        }), 'name');
    }

    protected function getInstalledShopwareVersion(): string
    {
        $shopwareVersion = $this->container->getParameter('shopware.release.version');

        if (!\is_string($shopwareVersion)) {
            throw new RuntimeException('Parameter shopware.release.version has to be an string');
        }

        return $shopwareVersion;
    }
}
