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

namespace Nuevo5\AdminApi\Newsletter;

use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterVouchers;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Newsletter\Container;
use Shopware\Models\Newsletter\ContainerType\Text;
use Shopware\Models\Newsletter\Newsletter;
use Throwable;

/**
 * Saves, copies, releases and deletes newsletters. Released ones have to be withdrawn before they can be changed, so
 * all recipients of a batch get the same text.
 *
 * @phpstan-import-type Values from NewsletterInput
 */
class NewsletterWriter
{
    private const DRAFT = 0;

    private const RELEASED = 1;

    private const FINISHED = 2;

    /**
     * Fields of a finished newsletter that can still be changed
     */
    private const LATER = ['published'];

    /**
     * Tables with the contents of the containers and their columns
     */
    private const CONTENTS = [
        's_campaigns_articles' => 'articleordernumber, name, type, position',
        's_campaigns_banner' => 'image, link, linkTarget, description',
        's_campaigns_html' => 'headline, html, image, link, alignment',
        's_campaigns_links' => 'description, link, target, position',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly NewsletterDetails $details,
        private readonly NewsletterPreview $preview,
        private readonly NewsletterRecipients $recipients,
        private readonly NewsletterDeliveries $deliveries,
        private readonly NewsletterRuns $runs,
        private readonly NewsletterElements $elements,
        private readonly NewsletterVouchers $vouchers,
    ) {
    }

    /**
     * @param int|null             $id   null for a new newsletter
     * @param array<string, mixed> $body
     *
     * @return int id of the newsletter
     */
    public function save(?int $id, array $body): int
    {
        $ignoreErrors = $body['ignoreTemplateErrors'] ?? false;
        if (!\is_bool($ignoreErrors)) {
            throw ProblemException::badRequest('"ignoreTemplateErrors" must be true or false.');
        }
        unset($body['ignoreTemplateErrors']);

        return $this->transactional(function () use ($id, $body, $ignoreErrors): int {
            $stored = null;
            $row = null;
            if ($id !== null) {
                $row = $this->lock($id);
                $body = ChangeGuard::check($this->details->fingerprint($row), $body, 'The newsletter was changed in the meantime.');
                $stored = $this->details->fields($row);
            }
            ['values' => $values, 'errors' => $errors] = NewsletterInput::check($body, $id === null);
            if ($row !== null) {
                $this->assertEditable((int) $row['status'], array_keys($body));
            }
            $values += $id === null ? $this->details->defaults() : [];
            $errors = [
                ...$errors,
                ...$this->missingRecords($values, $stored),
                ...(isset($values['elements']) && $errors === [] ? $this->elements->errors($values['elements'], $stored['elements'] ?? NewsletterElements::NONE) : []),
            ];
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            if (!$ignoreErrors) {
                $this->assertSyntax($values);
            }

            return $this->persist($id, $values);
        });
    }

    /**
     * New draft with the same contents and recipients. Numbers, date and term start again. As every new newsletter it only
     * goes to confirmed addresses, until somebody changes that.
     */
    public function duplicate(int $id): int
    {
        return $this->transactional(function () use ($id): int {
            $row = $this->lock($id);
            $fields = $this->details->fields($row);
            $copy = new Newsletter();
            $this->fill($copy, ['scheduledAt' => null] + $fields);
            self::fillNew($copy);
            $this->models->persist($copy);
            $this->models->flush();
            $newId = (int) $copy->getId();
            $this->storeConfirmedOnly($newId, true);
            $this->models->detach($copy);
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_campaigns_containers WHERE promotionID = ? ORDER BY position, id', [$id]) as $containerId) {
                $this->connection->executeStatement(
                    'INSERT INTO s_campaigns_containers (promotionID, value, type, description, position) SELECT ?, value, type, description, position FROM s_campaigns_containers WHERE id = ?',
                    [$newId, $containerId]
                );
                $newContainer = (int) $this->connection->lastInsertId();
                foreach (self::CONTENTS as $table => $columns) {
                    $this->connection->executeStatement('INSERT INTO ' . $table . ' (parentID, ' . $columns . ') SELECT ?, ' . $columns . ' FROM ' . $table . ' WHERE parentID = ?', [$newContainer, $containerId]);
                }
            }

            return $newId;
        });
    }

    /**
     * Releases a draft: from now on, or from its term, the background worker and the cron address send it.
     *
     * @param array<string, mixed> $body
     */
    public function release(int $id, array $body): void
    {
        // Outside the transaction: makes the mail once with the stored texts
        $rendered = $this->preview->render($this->details->fields($this->row($id)), $id);
        if ($rendered->error !== null) {
            throw self::templateProblem([$rendered->error]);
        }
        $this->transactional(function () use ($id, $body): int {
            $row = $this->lock($id);
            $status = (int) $row['status'];
            if ($status === self::FINISHED) {
                throw self::conflict('sent', 'The newsletter was sent already.');
            }
            if ($this->deliveries->summedAt($id) !== null) {
                throw self::conflict('deliveries_summed', 'The deliveries were replaced by sums, so the newsletter cannot be sent again. Duplicate it.');
            }
            $body = ChangeGuard::check($this->details->fingerprint($row), $body, 'The newsletter was changed in the meantime.');
            if ($body !== []) {
                throw ProblemException::invalidFields(array_map(static fn (string $field): array => ['field' => $field, 'code' => 'unknown'], array_keys($body)));
            }
            $fields = $this->details->fields($row);
            $errors = [];
            if (trim(strip_tags($fields['content'], ['img'])) === '' && $this->connection->fetchOne('SELECT 1 FROM s_campaigns_containers WHERE promotionID = ? AND type <> ? LIMIT 1', [$id, Container::TYPE_TEXT]) === false) {
                $errors[] = ['field' => 'content', 'code' => 'required'];
            }
            if ($this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND active = 1', [$fields['shopId']]) === false) {
                $errors[] = ['field' => 'shopId', 'code' => 'inactive'];
            }
            $count = $this->recipients->count(['customerGroups' => $fields['customerGroups'], 'recipientGroups' => $fields['recipientGroups'], 'customerStreams' => $fields['customerStreams']], $fields['shopId'], $fields['confirmedOnly'])['total'];
            if ($count === 0) {
                $errors[] = ['field' => 'recipients', 'code' => 'no_recipients'];
            }
            // Those who had it before a stop have their code
            $voucherId = NewsletterElements::voucherId($fields['elements']);
            $voucher = $voucherId !== null ? $this->vouchers->problem($voucherId, $fields['shopId'], $fields['scheduledAt'], $count - array_sum($this->deliveries->counts($id))) : null;
            if ($voucher !== null) {
                $errors[] = ['field' => 'voucher', 'code' => $voucher];
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            $this->connection->update('s_campaigns_mailings', ['status' => self::RELEASED, 'recipients' => $count, 'locked' => null], ['id' => $id]);
            $this->runs->create($id, $count);

            return $id;
        });
    }

    /**
     * Takes the release back. A mail being sent at this moment is finished, no further one is sent.
     */
    public function withdraw(int $id): void
    {
        $this->transactional(function () use ($id): int {
            $status = (int) $this->lock($id)['status'];
            if ($status === self::FINISHED) {
                throw self::conflict('sent', 'The newsletter was sent already.');
            }
            if ($status === self::RELEASED) {
                $this->connection->update('s_campaigns_mailings', ['status' => self::DRAFT], ['id' => $id]);
            }
            $this->runs->cancel($id);

            return $id;
        });
    }

    /**
     * False if there is no such newsletter; 409 while it is released.
     */
    public function delete(int $id): bool
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_campaigns_mailings WHERE id = ? AND status >= 0', [$id]) === false) {
            return false;
        }
        $this->transactional(function () use ($id): int {
            if ((int) $this->lock($id)['status'] === self::RELEASED) {
                throw self::conflict('released', 'The newsletter is released. Withdraw it first.');
            }
            $newsletter = $this->models->find(Newsletter::class, $id);
            if (!$newsletter instanceof Newsletter) {
                throw ProblemException::notFound('Unknown newsletter.');
            }
            $this->models->remove($newsletter);
            $this->models->flush();
            $this->deliveries->forget($id);
            $this->runs->forget($id);

            return $id;
        });

        return true;
    }

    /**
     * @param list<MailTemplateError> $errors
     */
    public static function templateProblem(array $errors): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The shop could not send the newsletter with these texts.', extensions: [
            'code' => 'template_error',
            'templateErrors' => array_map(static fn (MailTemplateError $error): array => $error->toArray(), $errors),
        ]);
    }

    /**
     * @param callable(): int $call
     */
    private function transactional(callable $call): int
    {
        $this->connection->beginTransaction();
        try {
            $id = $call();
            $this->connection->commit();

            return $id;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, string $lock = ''): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_campaigns_mailings WHERE id = ? AND status >= 0' . $lock, [$id])
            ?: throw ProblemException::notFound('Unknown newsletter.');
    }

    /**
     * @return array<string, mixed>
     */
    private function lock(int $id): array
    {
        return $this->row($id, ' FOR UPDATE');
    }

    /**
     * @param list<string> $fields
     */
    private function assertEditable(int $status, array $fields): void
    {
        if ($status === self::RELEASED) {
            throw self::conflict('released', 'The newsletter is released. Withdraw it first.');
        }
        if ($status === self::FINISHED && array_diff($fields, self::LATER) !== []) {
            throw self::conflict('sent', 'The newsletter was sent already.');
        }
    }

    /**
     * @param Values $values
     */
    private function assertSyntax(array $values): void
    {
        $texts = array_filter(array_intersect_key($values, array_flip(NewsletterInput::TEMPLATES)), is_string(...));
        $errors = $this->preview->check($texts + NewsletterElements::texts($values['elements'] ?? []));
        if ($errors !== []) {
            throw self::templateProblem($errors);
        }
    }

    /**
     * @param Values $values
     */
    private function persist(?int $id, array $values): int
    {
        $newsletter = $id !== null ? $this->models->find(Newsletter::class, $id) : new Newsletter();
        if (!$newsletter instanceof Newsletter) {
            throw ProblemException::notFound('Unknown newsletter.');
        }
        if ($id !== null) {
            $this->models->refresh($newsletter);
        } else {
            self::fillNew($newsletter);
        }
        $stored = $id !== null ? $this->details->fields($this->row($id)) : null;
        $selection = [];
        foreach (['customerGroups', 'recipientGroups', 'customerStreams'] as $part) {
            $selection[$part] = $values[$part] ?? $stored[$part] ?? [];
        }
        $this->fill($newsletter, $selection + $values);
        $this->models->persist($newsletter);
        if (isset($values['headline']) || isset($values['content'])) {
            $text = $this->textOf($newsletter, $id);
            if (isset($values['headline'])) {
                $text->setHeadline($values['headline']);
            }
            if (isset($values['content'])) {
                $text->setContent($values['content']);
            }
        }
        $this->models->flush();

        $newsletterId = (int) $newsletter->getId();
        if (isset($values['confirmedOnly'])) {
            $this->storeConfirmedOnly($newsletterId, $values['confirmedOnly']);
        }
        if (isset($values['elements'])) {
            $this->elements->store($newsletterId, $values['elements'], $this->details->fields($this->row($newsletterId))['elements']);
            // The models do not know the rows written past them
            $this->models->clear();
        }

        return $newsletterId;
    }

    /**
     * Not a field of the model, so that the Ext JS backend, which saves the whole model, cannot overwrite it.
     */
    private function storeConfirmedOnly(int $id, bool $confirmedOnly): void
    {
        $this->connection->update('s_campaigns_mailings', [NewsletterRecipients::CONFIRMED_ONLY => (int) $confirmedOnly], ['id' => $id]);
    }

    /**
     * Text of the newsletter, a new one if there is none.
     */
    private function textOf(Newsletter $newsletter, ?int $id): Text
    {
        $containerId = $id !== null ? $this->details->text($id)['id'] ?? null : null;
        $container = $containerId !== null ? $this->models->find(Container::class, $containerId) : null;
        $text = $container?->getText();
        if ($text instanceof Text) {
            $this->models->refresh($text);

            return $text;
        }
        $text = new Text();
        $text->setHeadline('');
        $text->setContent('');
        $text->setImage('');
        $text->setLink('');
        $text->setAlignment('left');
        $container = new Container();
        $container->setValue('');
        $container->setDescription('');
        $container->setPosition(1);
        $container->setNewsletter($newsletter);
        $container->setText($text);
        $this->models->persist($container);

        return $text;
    }

    private static function fillNew(Newsletter $newsletter): void
    {
        $newsletter->setDate(new DateTime());
        $newsletter->setStatus(self::DRAFT);
        $newsletter->setRecipients(0);
        $newsletter->setRead(0);
        $newsletter->setClicked(0);
        $newsletter->setLocked(null);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function fill(Newsletter $newsletter, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'subject' => $newsletter->setSubject($value),
                'senderMail' => $newsletter->setSenderMail($value),
                'senderName' => $newsletter->setSenderName($value),
                'plainText' => $newsletter->setPlaintext($value),
                'published' => $newsletter->setPublish($value),
                'templateId' => $newsletter->setTemplateId($value),
                'shopId' => $newsletter->setLanguageId($value),
                'customerGroup' => $newsletter->setCustomerGroup($value),
                'scheduledAt' => $newsletter->setTimedDelivery($value !== null ? new DateTime($value) : null),
                default => null,
            };
        }
        $newsletter->setGroups(NewsletterRecipients::encode([
            'customerGroups' => $values['customerGroups'],
            'recipientGroups' => $values['recipientGroups'],
            'customerStreams' => $values['customerStreams'],
        ]));
    }

    /**
     * Records that do not exist. Those the newsletter has already stay valid.
     *
     * @param Values                    $values
     * @param array<string, mixed>|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function missingRecords(array $values, ?array $stored): array
    {
        $errors = [];
        foreach ([
            'templateId' => 'SELECT COUNT(*) FROM s_campaigns_templates WHERE id IN (?)',
            'shopId' => 'SELECT COUNT(*) FROM s_core_shops WHERE id IN (?)',
            'customerGroup' => 'SELECT COUNT(DISTINCT groupkey) FROM s_core_customergroups WHERE groupkey IN (?)',
            'customerGroups' => 'SELECT COUNT(DISTINCT groupkey) FROM s_core_customergroups WHERE groupkey IN (?)',
            'recipientGroups' => 'SELECT COUNT(*) FROM s_campaigns_groups WHERE id IN (?)',
            'customerStreams' => 'SELECT COUNT(*) FROM s_customer_streams WHERE id IN (?)',
        ] as $field => $sql) {
            $new = array_values(array_diff((array) ($values[$field] ?? []), (array) ($stored[$field] ?? [])));
            $type = str_starts_with($field, 'customerGroup') ? ArrayParameterType::STRING : ArrayParameterType::INTEGER;
            if ($new !== [] && (int) $this->connection->fetchOne($sql, [$new], [$type]) < \count($new)) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }

        return $errors;
    }

    private static function conflict(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
