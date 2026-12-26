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

namespace Nuevo5\AdminApi\Webhook;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Config\Secret\SecretStorage;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\PluginSdk\Internal\WebhookSignature;

/**
 * Receivers of webhooks (table s_nuevo5_webhook). The secret leaves this class only for signing, and once for the
 * person who made it.
 */
final class Webhooks
{
    public const GONE = 'gone';

    public const FAILING = 'failing';

    /**
     * Every change is noted once for each of them.
     */
    public const MAX = 50;

    /**
     * The old secret stays valid this long after a renewal, in seconds.
     */
    public const OVERLAP = 86400;

    private const FIELDS = ['name', 'url', 'events', 'ignoreTokenId', 'active'];

    private const FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly Connection $connection,
        private readonly WebhookTarget $target,
        private readonly WebhookDeliveries $deliveries,
        private readonly WebhookOutbox $outbox,
        private readonly SettingSecrets $secrets,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function events(mixed $stored): array
    {
        $events = json_decode((string) $stored, true);

        return \is_array($events) ? array_values(array_filter($events, \is_string(...))) : [];
    }

    /**
     * Rows of the list; without the address, only its host.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    public function entries(array $rows): array
    {
        $open = $rows === [] ? [] : $this->connection->fetchAllKeyValue(
            'SELECT webhook_id, COUNT(*) FROM s_nuevo5_webhook_delivery WHERE webhook_id IN (?) AND status = ? GROUP BY webhook_id',
            [array_map(static fn (array $row): int => (int) $row['id'], $rows), WebhookDeliveries::OPEN],
            [ArrayParameterType::INTEGER]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'host' => WebhookTarget::label((string) $row['url']),
            'events' => self::events($row['events']),
            'ignoreTokenId' => $row['ignore_token_id'] !== null ? (int) $row['ignore_token_id'] : null,
            'active' => (int) $row['active'] === 1,
            'disabledReason' => $row['disabled_reason'] !== null ? (string) $row['disabled_reason'] : null,
            'failures' => (int) $row['failures'],
            'failingSince' => self::time($row['failing_since']),
            'pausedUntil' => self::time($row['paused_until']),
            'open' => (int) ($open[$row['id']] ?? 0),
            'createdAt' => self::time($row['created_at']),
            'changedAt' => self::time($row['changed_at']),
        ], $rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        $row = $this->row($id);
        $until = self::time($row['previous_until']);

        return $this->entries([$row])[0] + [
            'url' => (string) $row['url'],
            'previousSecretUntil' => $row['previous_until'] !== null && new DateTimeImmutable((string) $row['previous_until']) > new DateTimeImmutable() ? $until : null,
            'changed' => self::fingerprint($row),
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @param callable(): void     $confirm called once the fields are valid
     *
     * @return array{id: int, secret: string}
     */
    public function create(array $body, callable $confirm): array
    {
        $values = $this->values($body);
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_webhook') >= self::MAX) {
            throw new ProblemException(409, 'Conflict', \sprintf('A shop can have at most %d webhooks.', self::MAX), extensions: ['code' => 'limit']);
        }
        $confirm();
        $secret = WebhookSignature::newSecret();
        $now = date(self::FORMAT);
        $this->connection->insert('s_nuevo5_webhook', $values + ['secret' => $this->secrets->seal(SecretStorage::CONTEXT_WEBHOOK, $secret), 'created_at' => $now, 'changed_at' => $now]);
        $id = (int) $this->connection->lastInsertId();
        $this->outbox->reset();

        return ['id' => $id, 'secret' => $secret];
    }

    /**
     * @param array<string, mixed> $body
     * @param callable(): void     $confirm called before the address changes
     */
    public function update(int $id, array $body, callable $confirm): void
    {
        $values = $this->values(array_diff_key($body, ['changed' => true, 'force' => true]), (string) $this->row($id)['url']);
        $this->connection->transactional(function () use ($id, $body, $values, $confirm): void {
            $row = $this->row($id, true);
            ChangeGuard::check(self::fingerprint($row), $body);
            $newAddress = $values['url'] !== $row['url'];
            if ($newAddress) {
                $confirm();
            }
            if ($newAddress || ($values['active'] === 1 && (int) $row['active'] === 0)) {
                // A new start
                $values += ['disabled_reason' => null, 'failures' => 0, 'failing_since' => null, 'paused_until' => null];
            }
            $this->connection->update('s_nuevo5_webhook', $values + ['changed_at' => date(self::FORMAT)], ['id' => $id]);
        });
        $this->outbox->reset();
    }

    public function delete(int $id): void
    {
        $this->row($id);
        // What a sender or a change writes for it in this moment is left to the daily clean-up
        $this->connection->delete('s_nuevo5_webhook', ['id' => $id]);
        $this->connection->delete('s_nuevo5_webhook_delivery', ['webhook_id' => $id]);
        $this->outbox->reset();
    }

    /**
     * @return array{secret: string, previousSecretUntil: string|null}
     */
    public function renewSecret(int $id): array
    {
        $secret = WebhookSignature::newSecret();
        $until = $this->connection->transactional(function () use ($id, $secret): ?string {
            // A secret that cannot be decrypted signs nothing any more
            $previous = (string) $this->row($id, true)['secret'];
            $isReadable = $this->secrets->open(SecretStorage::CONTEXT_WEBHOOK, $previous) !== null;
            $until = $isReadable ? (new DateTimeImmutable())->modify('+' . self::OVERLAP . ' seconds')->format(self::FORMAT) : null;
            $this->connection->update('s_nuevo5_webhook', [
                'previous_secret' => $isReadable ? $previous : null,
                'previous_until' => $until,
                'secret' => $this->secrets->seal(SecretStorage::CONTEXT_WEBHOOK, $secret),
            ], ['id' => $id]);

            return $until;
        });

        return ['secret' => $secret, 'previousSecretUntil' => self::time($until)];
    }

    /**
     * What is needed to send, null if the webhook is off, pauses or is gone, or if its secret cannot be decrypted: then its
     * messages wait.
     *
     * @param bool $test also if it is off or pauses
     *
     * @return array{url: string, secrets: non-empty-list<string>}|null
     */
    public function forSending(int $id, DateTimeImmutable $now, bool $test = false): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT url, secret, previous_secret, previous_until, active, paused_until FROM s_nuevo5_webhook WHERE id = ?', [$id]);
        $time = $now->format(self::FORMAT);
        if ($row === false || (!$test && ((int) $row['active'] !== 1 || ($row['paused_until'] !== null && $row['paused_until'] > $time)))) {
            return null;
        }
        $secret = $this->secrets->open(SecretStorage::CONTEXT_WEBHOOK, (string) $row['secret']);
        if ($secret === null) {
            return null;
        }
        $secrets = [$secret];
        if ($row['previous_secret'] !== null && $row['previous_until'] > $time) {
            $previous = $this->secrets->open(SecretStorage::CONTEXT_WEBHOOK, (string) $row['previous_secret']);
            if ($previous !== null) {
                $secrets[] = $previous;
            }
        }

        return ['url' => (string) $row['url'], 'secrets' => $secrets];
    }

    public function exists(int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_nuevo5_webhook WHERE id = ?', [$id]) !== false;
    }

    public function succeeded(int $id): void
    {
        $this->connection->executeStatement('UPDATE s_nuevo5_webhook SET failures = 0, failing_since = NULL, paused_until = NULL WHERE id = ? AND failures > 0', [$id]);
    }

    /**
     * @return string|null why the webhook was switched off, null if it goes on
     */
    public function failed(int $id, WebhookResult $result, DateTimeImmutable $now): ?string
    {
        $time = $now->format(self::FORMAT);
        $this->connection->executeStatement('UPDATE s_nuevo5_webhook SET failures = failures + 1, failing_since = COALESCE(failing_since, ?) WHERE id = ?', [$time, $id]);
        $row = $this->connection->fetchAssociative('SELECT failures, failing_since FROM s_nuevo5_webhook WHERE id = ?', [$id]);
        if ($row === false) {
            return null;
        }
        $failures = (int) $row['failures'];
        $reason = match (true) {
            $result->isGone() => self::GONE,
            $failures >= WebhookSchedule::DISABLE_FAILURES && $row['failing_since'] <= $now->modify('-' . WebhookSchedule::DISABLE_SECONDS . ' seconds')->format(self::FORMAT) => self::FAILING,
            default => null,
        };
        if ($reason !== null) {
            if ($this->connection->executeStatement('UPDATE s_nuevo5_webhook SET active = 0, disabled_reason = ?, paused_until = NULL WHERE id = ? AND active = 1', [$reason, $id]) === 0) {
                return null;
            }
            $this->deliveries->giveUp($id, $now);
            $this->outbox->reset();
        } elseif ($result->isAway()) {
            $this->pause($id, WebhookSchedule::pause($failures), $now);
        }

        return $reason;
    }

    public function pause(int $id, int $seconds, DateTimeImmutable $now): void
    {
        $this->connection->update('s_nuevo5_webhook', ['paused_until' => $now->modify('+' . $seconds . ' seconds')->format(self::FORMAT)], ['id' => $id]);
    }

    /**
     * Webhooks the shop has switched off itself.
     *
     * @return list<array{id: int, name: string, reason: string, since: string|null}>
     */
    public function disabled(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'reason' => (string) $row['disabled_reason'],
            'since' => self::time($row['failing_since']),
        ], $this->connection->fetchAllAssociative('SELECT id, name, disabled_reason, failing_since FROM s_nuevo5_webhook WHERE active = 0 AND disabled_reason IS NOT NULL ORDER BY id'));
    }

    public static function time(mixed $value): ?string
    {
        return \is_string($value) ? (new DateTimeImmutable($value))->format(\DATE_ATOM) : null;
    }

    /**
     * @param array<string, mixed> $body
     * @param string|null          $address the present address, which is not checked again: every other change must be
     *                                      possible while its name cannot be resolved
     *
     * @return array{name: string, url: string, events: string, ignore_token_id: int|null, active: int}
     */
    private function values(array $body, ?string $address = null): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $name = $fields->text('name', 100);
        $url = $fields->text('url', WebhookTarget::MAX_LENGTH);
        $active = $fields->flag('active');
        $token = $fields->id('ignoreTokenId');
        $events = $body['events'] ?? null;
        $known = \is_array($events) ? array_values(array_intersect(WebhookTypes::names(), array_filter($events, \is_string(...)))) : [];
        if (!\is_array($events) || $events === []) {
            $fields->error('events', 'required');
        } elseif (\count($known) !== \count($events)) {
            $fields->error('events', 'invalid');
        }
        if ($token !== null && $this->connection->fetchOne('SELECT 1 FROM s_nuevo5_admin_api_token WHERE id = ?', [$token]) === false) {
            $fields->error('ignoreTokenId', 'invalid');
        }
        if ($url !== '' && $url !== $address) {
            $target = $this->target->check($url);
            if (\is_string($target)) {
                $fields->error('url', $target);
            }
        }
        $fields->assertValid();

        return ['name' => $name, 'url' => $url, 'events' => json_encode($known, \JSON_THROW_ON_ERROR), 'ignore_token_id' => $token, 'active' => $active ? 1 : 0];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_nuevo5_webhook WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: throw self::notFound();
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint([(string) $row['name'], (string) $row['url'], self::events($row['events']), $row['ignore_token_id'] !== null ? (int) $row['ignore_token_id'] : null, (int) $row['active']]);
    }

    private static function notFound(): ProblemException
    {
        return ProblemException::notFound('No webhook with this id.');
    }
}
