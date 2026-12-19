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

namespace Nuevo5\AdminApi\Article;

use Closure;
use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * Saving of the article tabs that have their own endpoints (steps C3c7 to C3c9, docs/BACKEND-ARCHITEKTUR.md):
 * properties, cross-selling, links, downloads and legal information.
 *
 * As the master data (C3c2), every save is refused if the article was changed in the meantime ("changed" of the
 * last read, 409 with code "changed" unless "force"), goes through the article resource of the REST API and sets the
 * time of the change, so that the other parts of the article page notice it.
 */
final class ArticleTabWriter
{
    /**
     * @param Closure(): ArticleResource $articles
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
    ) {
    }

    /**
     * Checks "changed" and "force" of a request body against the stored article and removes both.
     *
     * @param array<string, mixed> $body
     *
     * @return array{body: array<string, mixed>, variantId: int}
     */
    public function guard(int $id, array $body): array
    {
        $current = $this->connection->fetchAssociative('SELECT changetime, main_detail_id FROM s_articles WHERE id = ?', [$id]);
        if ($current === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($current['changetime']);
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The article was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);
        $variantId = (int) $current['main_detail_id'];
        if ($variantId === 0) {
            throw new ProblemException(409, 'Conflict', 'The article has no main variant.', 'about:blank', [], null, ['code' => 'main_variant_missing']);
        }

        return ['body' => $body, 'variantId' => $variantId];
    }

    /**
     * Runs $work in a transaction. $work gets the article resource; its checks become 422 answers.
     *
     * @template T
     *
     * @param Closure(ArticleResource): T $work
     *
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        $resource = ($this->articles)();
        $this->connection->beginTransaction();
        try {
            $result = $work($resource);
            $this->connection->commit();

            return $result;
        } catch (NotFoundException) {
            $this->rollBack($resource);
            throw ProblemException::notFound('Unknown article.');
        } catch (ValidationException $exception) {
            $this->rollBack($resource);
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = ['field' => $violation->getPropertyPath(), 'code' => 'invalid'];
            }
            throw ProblemException::invalidFields($errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]);
        } catch (CustomValidationException $exception) {
            $this->rollBack($resource);
            throw new ProblemException(422, 'Unprocessable Content', 'The article cannot be saved: ' . $exception->getMessage());
        } catch (Throwable $exception) {
            $this->rollBack($resource);
            throw $exception;
        }
    }

    /**
     * Changes the article through the resource; also sets the time of the change.
     *
     * @param array<string, mixed> $params
     */
    public static function update(ArticleResource $resource, int $id, array $params): void
    {
        $params['changed'] = new DateTime();
        // The resource reads "mainDetail" without checking for it
        $params['mainDetail'] ??= [];
        $resource->update($id, $params);
    }

    public static function manager(ArticleResource $resource): ModelManager
    {
        return $resource->getManager();
    }

    /**
     * Time of the last change as stored ("YYYY-MM-DD HH:MM:SS"), as "changed" of GET /articles/{id}.
     */
    public function changed(int $id): ?string
    {
        return self::dateTime($this->connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$id]));
    }

    public static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }

    private function rollBack(ArticleResource $resource): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $resource->getManager()->clear();
    }
}
