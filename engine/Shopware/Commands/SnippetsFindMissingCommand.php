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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Commands;

use Enlight_Components_Snippet_Namespace;
use Enlight_Config_Adapter_File;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Stecman\Component\Symfony\Console\BashCompletion\Completion\CompletionAwareInterface;
use Stecman\Component\Symfony\Console\BashCompletion\CompletionContext;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SnippetsFindMissingCommand extends ShopwareCommand implements CompletionAwareInterface
{
    /**
     * {@inheritdoc}
     */
    public function completeOptionValues($optionName, CompletionContext $context)
    {
        if ($optionName === 'target') {
            return $this->completeDirectoriesInDirectory();
        } elseif ($optionName === 'fallback') {
            $localeRepository = $this->getContainer()->get(ModelManager::class)->getRepository(Locale::class);
            $queryBuilder = $localeRepository->createQueryBuilder('locale');

            if ($context->getCurrentWord() !== '') {
                $queryBuilder->andWhere($queryBuilder->expr()->like('locale.locale', ':search'))
                    ->setParameter('search', addcslashes($context->getCurrentWord(), '_%') . '%');
            }

            $result = $queryBuilder->select(['locale.locale'])
                ->getQuery()
                ->getArrayResult();

            return array_diff(array_column($result, 'locale'), [$context->getWordAtIndex(2)]);
        }

        return [];
    }

    /**
     * {@inheritdoc}
     */
    public function completeArgumentValues($argumentName, CompletionContext $context)
    {
        if ($argumentName === 'locale') {
            return $this->completeInstalledLocaleKeys($context->getCurrentWord());
        }

        return [];
    }

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->setName('sw:snippets:find:missing')
            ->setDescription('Find missing snippets in the database and dumps them into .ini files')
            ->addArgument(
                'locale',
                InputArgument::REQUIRED,
                'Locale to be exported.'
            )
            ->addOption(
                'target',
                null,
                InputOption::VALUE_REQUIRED,
                'The folder where the exported files should be placed. Defaults to snippetsExport',
                'snippetsExport'
            )
            ->addOption(
                'fallback',
                null,
                InputOption::VALUE_REQUIRED,
                'If a locale is provided, it will be used to fill in the values for the snippets. Ideal to export missing snippets directly for translation. Defaults to null, which exports empty snippets',
                null
            )
        ;
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $locale = $this->container->get(ModelManager::class)->getRepository(Locale::class)->findOneByLocale($input->getArgument('locale'));
        if (!$locale) {
            $output->writeln('<error>Provided locale not found</error>');

            return 1;
        }

        $filteredQueryBuilder = $this->container->get(ModelManager::class)->getDBALQueryBuilder();

        $statement = $filteredQueryBuilder
            ->select('DISTINCT CONCAT(s.namespace, s.name) as hash, s.namespace', 's.name')
            ->from('s_core_snippets', 's')
            ->where('NOT EXISTS (SELECT 1 FROM s_core_snippets translated WHERE translated.localeID = :locale AND translated.namespace = s.namespace AND translated.name = s.name)')
            ->setParameter('locale', $locale->getId())
        ;

        if ($input->getOption('fallback')) {
            $targetLocale = $this->container->get(ModelManager::class)->getRepository(Locale::class)->findOneByLocale($input->getOption('fallback'));
            if (!$targetLocale) {
                $output->writeln('<error>Provided fallback locale not found</error>');

                return 1;
            }

            $statement
                ->addSelect('fallback_values.value AS value')
                ->leftJoin(
                    's',
                    's_core_snippets',
                    'fallback_values',
                    '(s.name = fallback_values.name AND s.namespace = fallback_values.namespace AND fallback_values.localeID = :targetLocale)'
                )
                ->setParameter('targetLocale', $targetLocale->getId())
            ;
        }

        $snippets = $statement->executeQuery()->fetchAllAssociative();

        $output->writeln('<info></info>');
        $output->writeln('<info>' . \count($snippets) . ' missing snippets detected</info>');

        $outputAdapter = new Enlight_Config_Adapter_File([
            'configDir' => $input->getOption('target') . '/',
            'logger' => fn (): LoggerInterface => $this->container->get('corelogger'),
        ]);

        $data = [];

        foreach ($snippets as $snippet) {
            if (!\array_key_exists($snippet['namespace'], $data)) {
                $data[$snippet['namespace']] = new Enlight_Components_Snippet_Namespace([
                    'name' => $snippet['namespace'],
                    'section' => [
                        $locale->getLocale(),
                    ],
                ]);
            }
            $content = $data[$snippet['namespace']];

            $content->set($snippet['name'], isset($snippet['value']) ? $snippet['value'] : '');
        }

        $written = 0;
        foreach ($data as $namespace) {
            $name = (string) $namespace->getName();
            if (!Enlight_Config_Adapter_File::isWritableName($name)) {
                // A namespace that cannot be a file does not stop the others
                $output->writeln('<error>Skipped the namespace ' . OutputFormatter::escape((string) json_encode($name, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) . ', it is not a valid file name</error>');
                continue;
            }
            $outputAdapter->write($namespace, true);
            // With the extension, as the adapter does: the name may be empty or end with a slash
            if (!\in_array(\dirname($input->getOption('target') . '/' . $name . '.ini'), $outputAdapter->getSkippedDirectories(), true)) {
                ++$written;
            }
        }
        foreach ($outputAdapter->getSkippedDirectories() as $directory) {
            $output->writeln('<error>The directory ' . OutputFormatter::escape($directory) . ' is not writable, its files were not written</error>');
        }
        $output->writeln('<info>' . $written . ' namespaces written</info>');

        return $outputAdapter->getSkippedDirectories() === [] ? 0 : 1;
    }
}
