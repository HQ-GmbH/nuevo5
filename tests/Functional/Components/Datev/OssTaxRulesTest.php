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

namespace Shopware\Tests\Functional\Components\Datev;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\OssTaxRules;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Suggested OSS tax rules: created inactive by migration 3192, own rules never changed, switching on and off.
 */
class OssTaxRulesTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private OssTaxRules $rules;

    private int $standardGroup;

    private int $austria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->rules = new OssTaxRules($this->connection, new DatevSettingsStore($this->connection));
        $this->standardGroup = (int) $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE tax = 19.00 ORDER BY id LIMIT 1');
        $this->austria = (int) $this->connection->fetchOne("SELECT MIN(id) FROM s_core_countries WHERE countryiso = 'AT'");
        static::assertGreaterThan(0, $this->standardGroup);
    }

    public function testMigrationCreatedInactiveSuggestions(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.tax, r.active FROM s_core_tax_rules r JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id WHERE r.countryID = ? AND r.groupID = ?',
            [$this->austria, $this->standardGroup]
        );
        static::assertNotSame([], $rows, 'Migration 3192 creates the suggestions');
        foreach ($rows as $row) {
            static::assertSame('20.00', (string) $row['tax']);
            static::assertSame(0, (int) $row['active'], 'Inactive: the tax calculation does not change');
        }
        static::assertSame(0, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_core_tax_rules r JOIN s_core_countries c ON c.id = r.countryID JOIN ' . OssTaxRules::TABLE . " o ON o.rule_id = r.id WHERE c.countryiso = 'DE'"
        ), 'No rule for the seller country');
        static::assertFalse($this->rules->applied());
    }

    public function testOwnRulesStayAndSuggestionsAreSwitched(): void
    {
        // Start without suggestions for Austria and with an own rule for the first customer group
        $this->connection->executeStatement('DELETE r FROM s_core_tax_rules r JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id WHERE r.countryID = ?', [$this->austria]);
        $customerGroups = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_core_customergroups ORDER BY id'));
        $this->connection->insert('s_core_tax_rules', ['areaID' => null, 'countryID' => $this->austria, 'stateID' => null, 'groupID' => $this->standardGroup, 'customer_groupID' => $customerGroups[0], 'tax' => '19.00', 'name' => 'Eigene Regel', 'active' => 1]);
        $own = (int) $this->connection->lastInsertId();

        $austria = $this->austria($this->rules->overview('DE'));
        static::assertSame('different', $austria['status']);
        static::assertSame(20.0, $austria['expected']);

        $result = $this->rules->apply('DE', 'AT', $this->standardGroup, 20.0, 'Test');
        static::assertSame(['created' => \count($customerGroups) - 1, 'updated' => 0, 'own' => 1], $result);
        static::assertSame('19.00', (string) $this->connection->fetchOne('SELECT tax FROM s_core_tax_rules WHERE id = ?', [$own]), 'Own rule unchanged');

        $this->rules->setApplied('DE', true, 'Test');
        static::assertTrue($this->rules->applied());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_tax_rules r JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id WHERE r.active = 0'));
        $this->rules->setApplied('DE', false, 'Test');
        static::assertFalse($this->rules->applied());
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT active FROM s_core_tax_rules WHERE id = ?', [$own]), 'Own rule stays active');

        // A changed suggestion is taken over again
        $this->connection->executeStatement('UPDATE s_core_tax_rules r JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id SET r.tax = 18 WHERE r.countryID = ?', [$this->austria]);
        static::assertTrue($this->austria($this->rules->overview('DE'))['canApply']);
        static::assertSame(\count($customerGroups) - 1, $this->rules->apply('DE', 'AT', $this->standardGroup, 20.0, 'Test')['updated']);
    }

    public function testChecks(): void
    {
        $this->expectRefused('rate', fn () => $this->rules->apply('DE', 'AT', $this->standardGroup, 13.0, 'Test'));
        $this->expectRefused('country', fn () => $this->rules->apply('DE', 'DE', $this->standardGroup, 19.0, 'Test'));
        $this->expectRefused('country', fn () => $this->rules->apply('DE', 'CH', $this->standardGroup, 8.1, 'Test'));
        $this->expectRefused('tax_group', fn () => $this->rules->apply('DE', 'AT', 999999, 20.0, 'Test'));

        $reduced = (int) $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE tax = 7.00 ORDER BY id LIMIT 1');
        if ($reduced > 0) {
            $entry = $this->austria($this->rules->overview('DE'), $reduced);
            static::assertSame('reduced', $entry['kind']);
            static::assertSame([13.0, 10.0], $entry['suggestions'], 'Reduced group: only suggestions');
            $result = $this->rules->apply('DE', 'AT', $reduced, 10.0, 'Test');
            static::assertSame(\count($this->connection->fetchFirstColumn('SELECT id FROM s_core_customergroups')), $result['created'] + $result['own']);
        }
    }

    /**
     * @param array<string, mixed> $overview
     *
     * @return array<string, mixed>
     */
    private function austria(array $overview, ?int $group = null): array
    {
        foreach ($overview['countries'] as $country) {
            if ($country['country'] === 'AT') {
                foreach ($country['groups'] as $entry) {
                    if ($entry['taxGroupId'] === ($group ?? $this->standardGroup)) {
                        return $entry;
                    }
                }
            }
        }
        static::fail('Austria not in the overview');
    }

    private function expectRefused(string $reason, callable $action): void
    {
        try {
            $action();
            static::fail('Expected refusal ' . $reason);
        } catch (DatevException $exception) {
            static::assertSame($reason, $exception->reason);
        }
    }
}
