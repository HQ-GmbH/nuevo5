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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Dashboard\ConditionalTile;
use Nuevo5\AdminApi\Dashboard\DashboardNote;
use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Dashboard\Tile\NoteTile;
use Nuevo5\AdminApi\Dashboard\Tile\TodoTile;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Psr\Log\LoggerInterface;
use Shopware\Models\Shop\Locale;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Start page (docs/backend/dashboard.md): which tiles the user may see, the data of each tile with a request of its own,
 * and the own note. Which tiles are shown in which order is the user setting "nuevo5.home"
 * ({@see \Nuevo5\AdminApi\Dashboard\HomeSettings}).
 *
 * The rights belong to the tile, so the routes require a signed-in user and the controller checks the right of the tile
 * before it reads anything. A tile the user may not see is answered like one that does not exist.
 */
final class DashboardController
{
    /**
     * Limit of each query of a tile. More than the news wait for the feed of the project (5 seconds).
     */
    private const TILE_MILLISECONDS = 6000;

    /**
     * The list of the tiles waits for it.
     */
    private const CONDITION_MILLISECONDS = 1000;

    public function __construct(
        private readonly DashboardRegistry $registry,
        private readonly TodoTile $todo,
        private readonly NoteTile $noteTile,
        private readonly DashboardNote $note,
        private readonly QueryTimeLimit $limit,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Tiles the user may see, in the default order. A tile that is only shown when needed is left out otherwise.
     *
     * @return array{tiles: list<array{name: string, plugin: string|null, label: string|null, hint: string|null, wide: bool, visible: bool}>}
     */
    #[AdminRoute(path: '/dashboard', methods: ['GET'], name: 'dashboard.tiles', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function tiles(Request $request, AdminApiContext $context): array
    {
        $language = self::language($context);
        $tiles = [];
        if ($this->todo->isAllowed($context)) {
            $tiles[TodoTile::NAME] = ['info' => $this->todo->info(), 'plugin' => null];
        }
        foreach ($this->registry->tiles() as $name => $tile) {
            if ($name === TodoTile::NAME || !RegisteredRights::isAllowed($context, $tile->rights())) {
                continue;
            }
            try {
                if ($tile instanceof ConditionalTile && !$this->limit->run(self::CONDITION_MILLISECONDS, static fn (): bool => $tile->isNeeded($context))) {
                    continue;
                }
                $tiles[$name] = ['info' => $tile->info($language), 'plugin' => DashboardRegistry::plugin($tile)];
            } catch (Throwable $exception) {
                $this->logger->error('Start page: the tile "' . $name . '" is left out.', ['exception' => $exception]);
            }
        }
        uasort($tiles, static fn (array $a, array $b): int => $a['info']->position <=> $b['info']->position);

        $list = [];
        foreach ($tiles as $name => ['info' => $info, 'plugin' => $plugin]) {
            $list[] = [
                'name' => $name,
                'plugin' => $plugin,
                // A plugin that forgets its heading is shown by its name
                'label' => $info->label ?? ($plugin !== null ? $name : null),
                'hint' => $info->hint,
                'wide' => $info->wide,
                'visible' => $info->visible,
            ];
        }

        return ['tiles' => $list];
    }

    /**
     * @return array{name: string, data: object}
     */
    #[AdminRoute(path: '/dashboard/tiles/{name}', methods: ['GET'], name: 'dashboard.tile', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['name' => '[a-z][a-z0-9-]{0,63}'])]
    public function tile(Request $request, AdminApiContext $context): array
    {
        $name = (string) $request->attributes->get('name');
        $language = self::language($context);
        if ($name === TodoTile::NAME) {
            if (!$this->todo->isAllowed($context)) {
                throw self::unknownTile();
            }

            // Has a limit for each task
            return ['name' => $name, 'data' => (object) $this->todo->load($context, $language)];
        }

        $tile = $this->registry->tiles()[$name] ?? null;
        if ($tile === null || !RegisteredRights::isAllowed($context, $tile->rights())) {
            throw self::unknownTile();
        }
        if ($name === $this->noteTile->name()) {
            self::userId($context);
        }
        try {
            return ['name' => $name, 'data' => (object) $this->limit->run(self::TILE_MILLISECONDS, static fn (): array => $tile->load($context, $language))];
        } catch (QueryTooSlowException $exception) {
            $this->logger->warning('Start page: the tile "' . $name . '" took too long.');
            throw new ProblemException(503, 'Service Unavailable', 'The tile took too long. The rest of the start page is not affected.', 'about:blank', [], $exception, ['code' => 'too_slow']);
        }
    }

    /**
     * Saves the own note, which the widget of the classic backend also shows.
     *
     * @return array{text: string, changed: string}
     */
    #[AdminRoute(path: '/dashboard/note', methods: ['PUT'], name: 'dashboard.note', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function saveNote(Request $request, AdminApiContext $context): array
    {
        RegisteredRights::assert($context, $this->noteTile->rights());
        $userId = self::userId($context);
        $body = JsonBody::decode($request);
        $text = $body['text'] ?? null;
        if (!\is_string($text)) {
            throw ProblemException::invalidFields([['field' => 'text', 'code' => 'type']]);
        }
        if (\strlen($text) > DashboardNote::MAX_BYTES) {
            throw ProblemException::invalidFields([['field' => 'text', 'code' => 'too_long']]);
        }
        // The table has three bytes per character: MySQL would refuse the text or cut it off there
        if (!TranslationStore::isStorable($text)) {
            throw ProblemException::invalidFields([['field' => 'text', 'code' => 'characters']]);
        }

        return $this->note->write($userId, $text, static fn (string $stored): array => ChangeGuard::check($stored, $body, 'The note was changed in the meantime.'));
    }

    /**
     * "de" for German users, otherwise "en".
     */
    public static function language(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;

        return $locale instanceof Locale && str_starts_with($locale->getLocale(), 'de') ? 'de' : 'en';
    }

    /**
     * The note belongs to a person, an access token has none.
     */
    private static function userId(AdminApiContext $context): int
    {
        $id = (int) ($context->getIdentity()->id ?? 0);
        if ($context->getIntegrationTokenId() !== null || $id <= 0) {
            throw new ProblemException(403, 'Forbidden', 'Only for signed-in users, not with an access token.', 'about:blank', [], null, ['code' => 'session_required']);
        }

        return $id;
    }

    private static function unknownTile(): ProblemException
    {
        return ProblemException::notFound('Unknown tile, or the role has no right for it.');
    }
}
