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

namespace Shopware\Tests\Functional\Components\Captcha;

use Enlight_Controller_Request_RequestTestCase;
use Enlight_Template_Manager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Captcha\LegacyCaptcha;
use Shopware_Components_Config;

/**
 * The solution is complete, belongs to the session and can be used once.
 */
class LegacyCaptchaTest extends TestCase
{
    private LegacyCaptcha $captcha;

    protected function setUp(): void
    {
        Shopware()->Session()->clear();
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturn('51,51,51');
        $this->captcha = new LegacyCaptcha($config, Shopware()->Container()->get(Enlight_Template_Manager::class), Shopware()->Container());
    }

    protected function tearDown(): void
    {
        Shopware()->Session()->clear();
    }

    public function testSolutionCanBeUsedOnce(): void
    {
        [$rand, $solution] = $this->open();
        static::assertMatchesRegularExpression('/^[0-9a-f]{5}$/D', $solution);

        static::assertTrue($this->validate($rand, $solution));
        static::assertFalse($this->validate($rand, $solution));
    }

    public function testSpacesAndUpperCaseAreAccepted(): void
    {
        [$rand, $solution] = $this->open();

        static::assertTrue($this->validate($rand, implode(' ', str_split(strtoupper($solution)))));
    }

    public function testIncompleteOrOtherValuesAreRejected(): void
    {
        [$rand, $solution] = $this->open();
        [$otherRand] = $this->open();

        foreach (['', ' ', null, [$solution], substr($solution, 0, 4), $solution . '0', 'zzzzz'] as $value) {
            static::assertFalse($this->validate($rand, $value));
        }
        static::assertFalse($this->validate('unknown', $solution));
        static::assertFalse($this->validate(null, $solution));
        static::assertNotSame($rand, $otherRand);

        // A wrong answer does not use up the captcha
        static::assertTrue($this->validate($rand, $solution));
    }

    public function testWrongAnswersAreLimitedForEachImage(): void
    {
        [$rand, $solution] = $this->open();
        [$otherRand, $otherSolution] = $this->open();

        for ($i = 0; $i < 4; ++$i) {
            static::assertFalse($this->validate($rand, 'zzzzz'));
            // An empty field is no attempt
            static::assertFalse($this->validate($otherRand, ''));
            static::assertFalse($this->validate($otherRand, ' '));
        }
        static::assertArrayHasKey($rand, Shopware()->Session()->get(LegacyCaptcha::SESSION_KEY));
        static::assertFalse($this->validate($rand, 'zzzzz'));
        static::assertArrayNotHasKey($rand, Shopware()->Session()->get(LegacyCaptcha::SESSION_KEY));

        static::assertFalse($this->validate($rand, $solution));
        static::assertTrue($this->validate($otherRand, $otherSolution));

        [$newRand, $newSolution] = $this->open();
        static::assertFalse($this->validate($newRand, 'zzzzz'));
        static::assertTrue($this->validate($newRand, $newSolution));
    }

    public function testNumberOfOpenCaptchasIsLimited(): void
    {
        [$first] = $this->open();
        for ($i = 0; $i < 51; ++$i) {
            [$last] = $this->open();
        }
        $solutions = Shopware()->Session()->get(LegacyCaptcha::SESSION_KEY);

        static::assertCount(51, $solutions);
        static::assertArrayNotHasKey($first, $solutions);
        static::assertArrayHasKey($last, $solutions);
    }

    public function testServiceHasTheSession(): void
    {
        $data = Shopware()->Container()->get('shopware.captcha.legacy_captcha')->getTemplateData();

        static::assertArrayHasKey($data['sRand'], Shopware()->Session()->get(LegacyCaptcha::SESSION_KEY));
    }

    /**
     * @return array{string, string} name and solution
     */
    private function open(): array
    {
        $data = $this->captcha->getTemplateData();
        static::assertNotEmpty($data['img']);

        return [$data['sRand'], Shopware()->Session()->get(LegacyCaptcha::SESSION_KEY)[$data['sRand']]];
    }

    private function validate(mixed $rand, mixed $solution): bool
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParams(['sRand' => $rand, 'sCaptcha' => $solution]);

        return $this->captcha->validate($request);
    }
}
