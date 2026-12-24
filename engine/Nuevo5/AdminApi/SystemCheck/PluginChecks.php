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

namespace Nuevo5\AdminApi\SystemCheck;

use Doctrine\DBAL\Connection;
use IteratorAggregate;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\PluginSdk\Check\PluginCheck;
use Nuevo5\PluginSdk\Check\PluginCheckFinding;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\PluginNames;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Throwable;
use Traversable;
use UnexpectedValueException;

/**
 * Turns the checks of plugins (docs/plugins/systempruefung.md) into those of the page, with a time limit. The public
 * contract is narrower than SystemCheck, so that SystemCheck can go on changing.
 *
 * @phpstan-type PluginTexts array{name: string, label: string, title: string, description: string, advice: string, findings: object, link: array{route: string|null, controller: string|null, action: string|null, params: object, query: object}|null}
 *
 * @implements IteratorAggregate<int, PluginCheck>
 */
final class PluginChecks implements IteratorAggregate
{
    private const MILLISECONDS = 5000;

    /**
     * @var array<string, array{label: string|null, translations: string|null}>|null
     */
    private ?array $labels = null;

    /**
     * @param iterable<PluginCheck> $services
     */
    public function __construct(
        public readonly iterable $services,
        private readonly Acknowledgements $acknowledgements,
        private readonly QueryTimeLimit $limit,
        private readonly ExtensionRegistry $extensions,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Asks every check for its texts as well, for the trial start and the check command (PluginProbe).
     *
     * @return Traversable<int, PluginCheck>
     */
    public function getIterator(): Traversable
    {
        foreach ($this->services as $check) {
            try {
                $check->info('de');
                $check->info('en');
            } catch (Throwable $exception) {
                $this->report($check, $exception);
            }
            yield $check;
        }
    }

    public function translate(PluginCheck $check): PluginSystemCheck
    {
        $key = $check->key();
        PluginNames::assertOwn($this->extensions, $check, $key);
        $find = function () use ($check): iterable {
            foreach ($this->limit->run(self::MILLISECONDS, static fn (): array => $check->run()) as $finding) {
                if (!$finding instanceof PluginCheckFinding) {
                    throw new UnexpectedValueException('run() must return a list of PluginCheckFinding.');
                }
                yield CheckFinding::of($finding->code, $finding->severity, [], $finding->count);
            }
        };

        return new PluginSystemCheck(
            $check,
            (string) ServiceClasses::pluginOf($check::class),
            new ListCheck($key, SystemCheck::GROUP_PLUGINS, $check->rights(), $this->acknowledgements, $find)
        );
    }

    /**
     * Texts for the page. The key stands in for a title the plugin cannot name.
     *
     * @param string $language "de" or "en"
     *
     * @return PluginTexts
     */
    public function describe(PluginSystemCheck $check, string $language): array
    {
        $info = null;
        try {
            $info = $check->source->info($language);
        } catch (Throwable $exception) {
            $this->report($check->source, $exception);
        }

        return [
            'name' => $check->plugin,
            'label' => $this->label($check->plugin, $language),
            'title' => $info->title ?? $check->key,
            'description' => $info->description ?? '',
            'advice' => $info->advice ?? '',
            'findings' => (object) ($info->findings ?? []),
            'link' => $info?->link?->toArray(),
        ];
    }

    private function label(string $plugin, string $language): string
    {
        if ($this->labels === null) {
            /** @var array<string, array{label: string|null, translations: string|null}> $labels */
            $labels = $this->connection->fetchAllAssociativeIndexed("SELECT name, label, translations FROM s_core_plugins WHERE namespace IN ('ShopwarePlugins', 'ProjectPlugins')");
            $this->labels = $labels;
        }
        $row = $this->labels[$plugin] ?? ['label' => null, 'translations' => null];
        $label = PluginConfigService::pluginLabel((string) $row['label'], $row['translations'], $language);

        return $label !== '' ? $label : $plugin;
    }

    private function report(PluginCheck $check, Throwable $exception): void
    {
        $plugin = ServiceClasses::pluginOf($check::class);
        $this->logger->error(sprintf('Plugin %s: %s has no texts. %s', $plugin, $check::class, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
    }
}
