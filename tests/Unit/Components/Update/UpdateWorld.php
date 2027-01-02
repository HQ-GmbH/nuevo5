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

namespace Shopware\Tests\Unit\Components\Update;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Nuevo5\Components\Update\UpdateManifest;
use Nuevo5\Components\Update\UpdatePackage;
use Nuevo5\Components\Update\UpdateSource;
use Psr\Http\Message\RequestInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

/**
 * A shop in a temporary directory, a package, and GitHub in memory.
 */
final class UpdateWorld
{
    public const REPOSITORY = '/HQ-GmbH/nuevo5';

    public readonly string $root;

    /**
     * List of the releases, as GitHub sends it.
     *
     * @var list<mixed>
     */
    public array $releases = [];

    /**
     * Releases on one page of the list
     */
    public int $pageSize = 100;

    /**
     * Path on the server => content.
     *
     * @var array<string, string>
     */
    public array $server = [];

    /**
     * Path on the server => answer instead of the content.
     *
     * @var array<string, Response>
     */
    public array $answers = [];

    /**
     * @var list<RequestInterface>
     */
    public array $requests = [];

    /**
     * Options of the last request.
     *
     * @var array<string, mixed>
     */
    public array $options = [];

    public bool $supportsRanges = true;

    private readonly Filesystem $filesystem;

    public function __construct()
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/nuevo5_update_' . bin2hex(random_bytes(6));
        $this->filesystem->mkdir([$this->root . '/files', $this->root . '/engine', $this->root . '/recovery/update']);
        $this->filesystem->dumpFile($this->root . '/recovery/update/index.php', 'old');
    }

    public function remove(): void
    {
        $this->filesystem->remove($this->root);
    }

    /**
     * Path of a file of a release.
     */
    public static function path(string $file = 'update.json', string $version = '1.2.0'): string
    {
        return self::REPOSITORY . '/releases/download/' . $version . '/' . $file;
    }

    public function source(bool $enabled = true, ?string $repository = null): UpdateSource
    {
        $handler = function (RequestInterface $request, array $options): \GuzzleHttp\Promise\PromiseInterface {
            $this->requests[] = $request;
            $this->options = $options;

            return \GuzzleHttp\Promise\Create::promiseFor($this->answer($request));
        };

        return new UpdateSource(new class($handler) extends GuzzleFactory {
            /**
             * @param callable(RequestInterface, array<string, mixed>): \GuzzleHttp\Promise\PromiseInterface $handler
             */
            public function __construct(private $handler)
            {
            }

            /**
             * @param array<string, mixed> $guzzleConfig
             */
            public function createClient(array $guzzleConfig = []): ClientInterface
            {
                return new Client($guzzleConfig + ['handler' => HandlerStack::create($this->handler)]);
            }
        }, ['enabled' => $enabled, 'repository' => $repository]);
    }

    public function package(?UpdateSource $source = null): UpdatePackage
    {
        return new UpdatePackage($this->root, $this->root . '/var/updates', $source ?? $this->source());
    }

    /**
     * @param array<string, string> $more
     *
     * @return array<string, string>
     */
    public static function files(string $version = '1.2.0', array $more = []): array
    {
        return $more + [
            'shopware.php' => '<?php // new',
            'recovery/update/index.php' => 'new',
            'vendor/autoload.php' => '<?php',
            'update-assets/version' => $version,
            'update-assets/migrations/9001-test.php' => '<?php',
            'update-assets/cleanup.txt' => "engine/Old.php\nengine/Library/Old\n",
            'engine/Nuevo5/Components/Update/Nuevo5Version.php' => "<?php class Nuevo5Version { public const VERSION = '" . $version . "'; }",
        ];
    }

    /**
     * @param array<string, string> $files
     */
    public function zip(array $files): string
    {
        $file = $this->root . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($file);
        unlink($file);

        return $content;
    }

    /**
     * Description of a package, as the tool of the release writes it.
     *
     * @param array<string, mixed> $changes
     */
    public static function manifest(string $package = 'package', array $changes = []): string
    {
        $version = $changes['version'] ?? '1.2.0';

        return json_encode($changes + [
            'format' => 1,
            'product' => 'nuevo5',
            'version' => $version,
            'package' => 'nuevo5-' . $version . '.zip',
            'size' => \strlen($package),
            'sha256' => hash('sha256', $package),
            'files' => 50,
            'unpackedSize' => 100000,
            'minimumVersion' => '1.0.0',
            'minimumPhp' => '8.3.0',
            'minimumMysql' => '8.0',
            'minimumMariadb' => '10.6',
            'released' => '2027-01-15T10:00:00Z',
            'security' => false,
            'notes' => ['de' => 'Neu', 'en' => 'New'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Puts a release with a package and its description onto the server.
     *
     * @param array<string, string> $files
     * @param array<string, mixed>  $changes of the description
     * @param array<string, mixed>  $release what GitHub says differently about the release
     */
    public function publish(array $files, array $changes = [], array $release = []): UpdateManifest
    {
        $package = $this->zip($files);
        $json = self::manifest($package, $changes);
        $manifest = UpdateManifest::fromJson($json);
        $this->server[self::path('update.json', $manifest->version)] = $json;
        $this->server[self::path($manifest->package, $manifest->version)] = $package;
        $this->releases = array_values(array_filter($this->releases, static fn (mixed $other): bool => !\is_array($other) || $other['tag_name'] !== $manifest->version));
        $this->releases[] = $release + [
            'tag_name' => $manifest->version,
            'draft' => false,
            'prerelease' => str_contains($manifest->version, '-'),
            'assets' => [
                ['name' => 'update.json', 'size' => \strlen($json)],
                ['name' => $manifest->package, 'size' => \strlen($package)],
            ],
        ];

        return $manifest;
    }

    private function answer(RequestInterface $request): Response
    {
        $path = $request->getUri()->getPath();
        if (isset($this->answers[$path])) {
            return $this->answers[$path];
        }
        if ($request->getUri()->getHost() === 'api.github.com' && $path === '/repos' . self::REPOSITORY . '/releases') {
            parse_str($request->getUri()->getQuery(), $query);
            $page = (int) ($query['page'] ?? 1);
            $isLast = $page * $this->pageSize >= \count($this->releases);

            return new Response(
                200,
                $isLast ? [] : ['Link' => sprintf('<https://api.github.com/repositories/1/releases?page=%d>; rel="next"', $page + 1)],
                json_encode(\array_slice($this->releases, ($page - 1) * $this->pageSize, $this->pageSize), JSON_THROW_ON_ERROR)
            );
        }
        $content = $this->server[$path] ?? null;
        if ($content === null) {
            return new Response(404);
        }
        if ($this->supportsRanges && preg_match('/^bytes=(\d+)-(\d+)$/', $request->getHeaderLine('Range'), $range) === 1) {
            $part = substr($content, (int) $range[1], (int) $range[2] - (int) $range[1] + 1);

            return new Response(206, ['Content-Range' => sprintf('bytes %d-%d/%d', $range[1], (int) $range[1] + \strlen($part) - 1, \strlen($content))], $part);
        }

        return new Response(200, [], $content);
    }
}
