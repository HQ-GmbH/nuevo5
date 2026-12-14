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

namespace Nuevo5\Components\Filesystem;

use ArrayIterator;
use Countable;
use Generator;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\StorageAttributes;
use Nuevo5\Components\BridgeDeprecation;
use Traversable;

/**
 * Result of listContents() of the filesystems of the core: a DirectoryListing of Flysystem 3 that can also be counted
 * like the array of Flysystem 1 (count() reports the deprecation "flysystem-listcontents-count") and whose entries
 * provide the array keys of Flysystem 1 ({@see LegacyAttributeKeys}). Like in Flysystem 3 the entries are read
 * lazily; count() reads them all once.
 *
 * @extends DirectoryListing<StorageAttributes>
 */
class LegacyDirectoryListing extends DirectoryListing implements Countable
{
    /**
     * Keys of the entries of listContents() in Flysystem 1 that Flysystem 3 does not provide.
     */
    public const LEGACY_KEYS = ['basename', 'dirname', 'filename', 'extension', 'timestamp', 'size', 'mimetype'];

    /**
     * @var iterable<StorageAttributes>
     */
    private iterable $entries;

    /**
     * @param iterable<mixed> $listing
     */
    public function __construct(iterable $listing)
    {
        parent::__construct([]);
        $this->entries = (static function (iterable $listing): Generator {
            foreach ($listing as $item) {
                yield LegacyDirectoryListing::convert($item);
            }
        })($listing);
    }

    /**
     * @template T
     *
     * @param T $item
     *
     * @return T|LegacyFileAttributes|LegacyDirectoryAttributes
     */
    public static function convert(mixed $item): mixed
    {
        if ($item instanceof FileAttributes && !$item instanceof LegacyFileAttributes) {
            return LegacyFileAttributes::fromAttributes($item);
        }
        if ($item instanceof DirectoryAttributes && !$item instanceof LegacyDirectoryAttributes) {
            return LegacyDirectoryAttributes::fromAttributes($item);
        }

        return $item;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3): listContents() returns a DirectoryListing, use iterator_count() or toArray()
     */
    public function count(): int
    {
        BridgeDeprecation::trigger(
            'flysystem-listcontents-count',
            'listContents() returns an array only in Flysystem 1; nuevo5 allows count() for plugins. Use \count($listing->toArray()) or iterator_count().'
        );

        return \count($this->materialize());
    }

    /**
     * @param callable(StorageAttributes): bool $filter
     *
     * @return LegacyDirectoryListing
     */
    public function filter(callable $filter): DirectoryListing
    {
        $entries = $this->getIterator();

        return new self((static function () use ($entries, $filter): Generator {
            foreach ($entries as $item) {
                if ($filter($item)) {
                    yield $item;
                }
            }
        })());
    }

    /**
     * @template R
     *
     * @param callable(StorageAttributes): R $mapper
     *
     * @return LegacyDirectoryListing
     */
    public function map(callable $mapper): DirectoryListing
    {
        $entries = $this->getIterator();
        $mapped = (static function () use ($entries, $mapper): Generator {
            foreach ($entries as $item) {
                yield $mapper($item);
            }
        })();

        return new self($mapped);
    }

    /**
     * @return LegacyDirectoryListing
     */
    public function sortByPath(): DirectoryListing
    {
        $listing = $this->toArray();
        usort($listing, static fn (StorageAttributes $a, StorageAttributes $b): int => $a->path() <=> $b->path());

        return new self($listing);
    }

    /**
     * @return Traversable<StorageAttributes>
     */
    public function getIterator(): Traversable
    {
        return \is_array($this->entries) ? new ArrayIterator($this->entries) : $this->entries;
    }

    /**
     * @return list<StorageAttributes>
     */
    public function toArray(): array
    {
        return $this->materialize();
    }

    /**
     * @return list<StorageAttributes>
     */
    private function materialize(): array
    {
        if (!\is_array($this->entries)) {
            $this->entries = iterator_to_array($this->entries, false);
        }

        return array_values($this->entries);
    }
}
