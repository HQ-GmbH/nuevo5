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

namespace Shopware\Tests\Unit\Components\Template;

use Enlight_Template_Manager;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Components\Template\Security;
use Smarty_Security;
use SmartyException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The check of template files remembers the trusted directories. Its result has to be the same as in Smarty.
 */
class SecurityTest extends TestCase
{
    private string $directory;

    private Enlight_Template_Manager $smarty;

    /**
     * Check of Smarty that is asked for the same files in the same order
     */
    private Smarty_Security $reference;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()) . '/nuevo5-security-' . bin2hex(random_bytes(6));
        foreach (['theme', 'theme/sub', 'theme2', 'plugin', 'secret', 'config'] as $directory) {
            mkdir($this->directory . '/' . $directory, 0777, true);
            file_put_contents($this->directory . '/' . $directory . '/page.tpl', 'x');
        }
        symlink($this->directory . '/secret/page.tpl', $this->directory . '/theme/link.tpl');
        symlink($this->directory . '/secret', $this->directory . '/theme/linked');
        symlink($this->directory . '/theme', $this->directory . '/current');

        $this->smarty = new Enlight_Template_Manager();
        $this->smarty->setTemplateDir($this->directory . '/theme');
        $this->smarty->setConfigDir($this->directory . '/config');
        $this->reference = new Smarty_Security($this->smarty);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testSameResultAsSmarty(): void
    {
        $security = new Security($this->smarty);
        // The second round uses the remembered directories
        for ($round = 1; $round <= 2; ++$round) {
            foreach ([
                'theme/page.tpl' => true,
                'theme/sub/page.tpl' => true,
                'current/sub/page.tpl' => true,
                'theme/sub/../page.tpl' => true,
                'config/page.tpl' => true,
                'theme/missing.tpl' => true,
                'theme2/page.tpl' => false,
                'secret/page.tpl' => false,
                'secret/missing.tpl' => false,
                'theme/link.tpl' => false,
                'theme/linked/page.tpl' => false,
                'theme/../secret/page.tpl' => false,
                'theme/sub/../../secret/page.tpl' => false,
            ] as $file => $trusted) {
                $this->assertTrusted($trusted, $security, $file);
            }
        }
        static::assertFalse($this->isTrusted($security, '/etc/passwd'));
        static::assertFalse($this->isTrusted($security, ''));
    }

    public function testChangedDirectoriesAreUsedAtOnce(): void
    {
        $security = new Security($this->smarty);
        $this->assertTrusted(true, $security, 'theme/page.tpl');
        $this->assertTrusted(false, $security, 'plugin/page.tpl');

        $this->smarty->addTemplateDir($this->directory . '/plugin');
        $this->assertTrusted(true, $security, 'plugin/page.tpl');
        $this->assertTrusted(true, $security, 'theme/page.tpl');

        $this->smarty->setTemplateDir($this->directory . '/theme2');
        $this->assertTrusted(true, $security, 'theme2/page.tpl');
        // Whether a directory that was removed stays trusted is up to Smarty
        foreach (['plugin/page.tpl', 'theme/page.tpl', 'theme/sub/page.tpl', 'config/page.tpl'] as $file) {
            $this->assertTrusted(null, $security, $file);
        }
        $this->assertTrusted(false, $security, 'secret/page.tpl');

        $security->secure_dir = [$this->directory . '/secret'];
        $this->reference->secure_dir = [$this->directory . '/secret'];
        $this->assertTrusted(true, $security, 'secret/page.tpl');
    }

    public function testClonedEngineHasItsOwnDirectories(): void
    {
        $this->smarty->enableSecurity(new Security($this->smarty));
        $security = $this->smarty->security_policy;
        static::assertInstanceOf(Security::class, $security);
        $this->assertTrusted(true, $security, 'theme/page.tpl');

        $clone = clone $this->smarty;
        $clone->setTemplateDir($this->directory . '/plugin');
        $clone->enableSecurity(new Security($clone));
        static::assertInstanceOf(Security::class, $clone->security_policy);
        static::assertTrue($this->isTrusted($clone->security_policy, $this->directory . '/plugin/page.tpl'));
        static::assertFalse($this->isTrusted($clone->security_policy, $this->directory . '/theme/page.tpl'));
        static::assertFalse($this->isTrusted($security, $this->directory . '/plugin/page.tpl'));
    }

    public function testLinksAreResolvedForEveryFileAndDirectoriesAgainLater(): void
    {
        $this->smarty->setTemplateDir($this->directory . '/current');
        $security = new Security($this->smarty);
        $this->assertTrusted(true, $security, 'theme/page.tpl');

        // The file becomes a link to a file outside
        unlink($this->directory . '/theme/page.tpl');
        symlink($this->directory . '/secret/page.tpl', $this->directory . '/theme/page.tpl');
        clearstatcache(true);
        $this->assertTrusted(false, $security, 'theme/page.tpl');

        // The trusted directory points to another one: a new file is accepted, the remembered list expires
        $this->assertTrusted(true, $security, 'theme/sub/page.tpl');
        $this->assertTrusted(false, $security, 'theme2/page.tpl');
        unlink($this->directory . '/current');
        symlink($this->directory . '/theme2', $this->directory . '/current');
        clearstatcache(true);
        $this->assertTrusted(true, $security, 'theme2/page.tpl');

        $until = new ReflectionProperty(Security::class, 'knownUntil');
        static::assertGreaterThan(time() - 1, $until->getValue($security));
        static::assertLessThanOrEqual(time() + 2, $until->getValue($security));
    }

    /**
     * @param bool|null $trusted null: the same as in Smarty
     */
    private function assertTrusted(?bool $trusted, Security $security, string $file): void
    {
        $path = $this->directory . '/' . $file;
        $expected = $this->isTrusted($this->reference, $path);
        if ($trusted !== null) {
            static::assertSame($trusted, $expected, 'Smarty: ' . $file);
        }
        static::assertSame($expected, $this->isTrusted($security, $path), $file);
    }

    private function isTrusted(Smarty_Security $security, string $path): bool
    {
        try {
            return $security->isTrustedResourceDir($path);
        } catch (SmartyException) {
            return false;
        }
    }
}
