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
use Nuevo5\Components\Update\SignedManifest;
use Nuevo5\Components\Update\UpdateKeys;
use Nuevo5\Components\Update\UpdateManifest;
use Nuevo5\Components\Update\UpdatePackage;
use Nuevo5\Components\Update\UpdateSource;
use Psr\Http\Message\RequestInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

/**
 * A shop in a temporary directory, a package, a server in memory and keys that exist only for the test.
 */
final class UpdateWorld
{
    public const URL = 'https://updates.example/latest/update.json';

    public const PRE_RELEASE_URL = 'https://beta.example/pre/update.json';

    public readonly string $root;

    /**
     * @var non-empty-string
     */
    public readonly string $secretKey;

    public readonly string $publicKey;

    /**
     * Path on the server => content.
     *
     * @var array<string, string>
     */
    public array $server = [];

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
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->publicKey = base64_encode(sodium_crypto_sign_publickey($pair));
    }

    public function remove(): void
    {
        $this->filesystem->remove($this->root);
    }

    public function keys(): UpdateKeys
    {
        return new UpdateKeys([$this->publicKey]);
    }

    public function source(?string $url = self::URL, bool $enabled = true, ?string $preReleaseUrl = self::PRE_RELEASE_URL): UpdateSource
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
        }, ['enabled' => $enabled, 'url' => $url, 'preReleaseUrl' => $preReleaseUrl]);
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
        return json_encode($changes + [
            'format' => 1,
            'product' => 'nuevo5',
            'version' => '1.2.0',
            'package' => 'nuevo5-1.2.0.zip',
            'size' => \strlen($package),
            'sha256' => hash('sha256', $package),
            'files' => 50,
            'unpackedSize' => 100000,
            'minimumVersion' => '1.0.0',
            'minimumPhp' => '8.3.0',
            'minimumMysql' => '8.0',
            'minimumMariadb' => '10.6',
            'created' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
            'expires' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400),
            'security' => false,
            'notes' => ['de' => 'Neu', 'en' => 'New'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Puts a package and its signed description onto the server, for stable versions unless $directory says otherwise.
     *
     * @param array<string, string> $files
     * @param array<string, mixed>  $changes of the description
     */
    public function publish(array $files, array $changes = [], string $directory = 'latest'): UpdateManifest
    {
        $package = $this->zip($files);
        $manifest = self::manifest($package, $changes);
        $this->server = array_merge($this->server, [
            '/' . $directory . '/update.json' => SignedManifest::create($manifest, $this->secretKey),
            '/' . $directory . '/nuevo5-1.2.0.zip' => $package,
        ]);

        return UpdateManifest::fromJson($manifest);
    }

    private function answer(RequestInterface $request): Response
    {
        $content = $this->server[$request->getUri()->getPath()] ?? null;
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
