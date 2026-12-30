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
use Nuevo5\Components\Template\RejectedResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Template\Security;
use Smarty_Resource_Custom;
use SmartyException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Templates come from files, texts and registered resources, never from a PHP stream wrapper.
 */
class RejectedResourceTest extends TestCase
{
    private const WRAPPER = 'nuevo5test';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()) . '/nuevo5-resource-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/theme', 0777, true);
        mkdir($this->directory . '/compile');
        file_put_contents($this->directory . '/theme/part.tpl', '[{$name}]');
        file_put_contents($this->directory . '/theme/base.tpl', '<{block name=a}base{/block}>');
        file_put_contents($this->directory . '/theme/child.tpl', '{extends file="base.tpl"}{block name=a}child{/block}');
        // Without methods: opening an address fails, and the message differs from the expected one
        stream_wrapper_register(self::WRAPPER, self::class);
    }

    protected function tearDown(): void
    {
        stream_wrapper_unregister(self::WRAPPER);
        (new Filesystem())->remove($this->directory);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function rejected(): iterable
    {
        foreach ([RejectedResource::STREAM, self::WRAPPER] as $type) {
            foreach ([true, false] as $hasPolicy) {
                $suffix = \sprintf(', %s, %s policy', $type, $hasPolicy ? 'with' : 'without');
                yield 'template' . $suffix => [$type, $type . ':name', $hasPolicy];
                yield 'include' . $suffix => [$type, 'string:{include file="' . $type . ':name"}', $hasPolicy];
                yield 'include with variable' . $suffix => [$type, 'string:{include file=$type|cat:":name"}', $hasPolicy];
                yield 'include in eval' . $suffix => [$type, 'eval:{include file="' . $type . ':name"}', $hasPolicy];
                yield 'extends tag' . $suffix => [$type, 'string:{extends file="' . $type . ':name"}', $hasPolicy];
                yield 'extends resource' . $suffix => [$type, 'extends:base.tpl|' . $type . ':name', $hasPolicy];
            }
        }
    }

    #[DataProvider('rejected')]
    public function testStreamsAreRejected(string $type, string $template, bool $hasPolicy): void
    {
        $engine = $this->engine($hasPolicy);
        $engine->assign('type', $type);

        $this->expectException(SmartyException::class);
        $this->expectExceptionMessage('is not allowed');
        $engine->fetch($template);
    }

    public function testCloneRejectsStreams(): void
    {
        $engine = clone $this->engine(true);

        $this->expectException(SmartyException::class);
        $this->expectExceptionMessage('Template resource type "stream" is not allowed');
        $engine->fetch('stream:name');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function templates(): iterable
    {
        yield 'file' => ['part.tpl', '[Erika]'];
        yield 'file with type' => ['file:part.tpl', '[Erika]'];
        yield 'string' => ['string:Hallo {$name}', 'Hallo Erika'];
        yield 'eval' => ['eval:Hallo {$name}', 'Hallo Erika'];
        yield 'include' => ['string:{include file="part.tpl"}', '[Erika]'];
        yield 'include of a text' => ['string:{include file="string:x{$name}"}', 'xErika'];
        yield 'extends tag' => ['child.tpl', '<child>'];
        yield 'extends resource' => ['extends:base.tpl|child.tpl', '<child>'];
    }

    #[DataProvider('templates')]
    public function testOtherTemplatesAreRendered(string $template, string $expected): void
    {
        foreach ([true, false] as $hasPolicy) {
            static::assertSame($expected, $this->engine($hasPolicy)->fetch($template));
        }
    }

    public function testRegisteredResourceMayHaveTheNameOfAWrapper(): void
    {
        $engine = $this->engine(true);
        $engine->registerResource(self::WRAPPER, new class() extends Smarty_Resource_Custom {
            /**
             * @param string      $name
             * @param string|null $source
             * @param int|null    $mtime
             *
             * @param-out string $source
             * @param-out int    $mtime
             */
            protected function fetch($name, &$source, &$mtime): void
            {
                $source = $name . ' {$name}';
                $mtime = 1;
            }
        });

        static::assertSame('Hallo Erika', $engine->fetch(self::WRAPPER . ':Hallo'));
    }

    public function testUnknownTypeKeepsItsMessage(): void
    {
        $this->expectException(SmartyException::class);
        $this->expectExceptionMessage("Unknown resource type 'nuevo5unknown'");
        $this->engine(true)->fetch('nuevo5unknown:name');
    }

    private function engine(bool $hasPolicy): Enlight_Template_Manager
    {
        $engine = new Enlight_Template_Manager();
        $engine->setCompileDir($this->directory . '/compile');
        $engine->setTemplateDir($this->directory . '/theme');
        if ($hasPolicy) {
            $engine->enableSecurity(new Security($engine));
        }
        $engine->assign('name', 'Erika');

        return $engine;
    }
}
