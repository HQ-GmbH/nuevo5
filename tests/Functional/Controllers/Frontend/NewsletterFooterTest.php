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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Smarty;

/**
 * Signing up for the newsletter in the footer: one step with the invisible protection, two with the others.
 */
class NewsletterFooterTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const EMAIL = 'n5-footer@example.org';

    /**
     * As the form of the footer sends it
     */
    private const FORM = ['subscribeToNewsletter' => '1', 'newsletter' => self::EMAIL, 'redirect' => '', 'first_name_confirmation' => ''];

    private Connection $connection;

    public function setUp(): void
    {
        parent::setUp();
        // Compiled templates of an earlier test run may be out of date
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_ON);
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->setting('newsletterCaptcha', 'honeypot');
        $this->setting('optinnewsletter', false);
        $this->setting('ACTDPRCHECK', false);
    }

    public function tearDown(): void
    {
        $this->getContainer()->get('template')->setCompileCheck(Smarty::COMPILECHECK_OFF);
        $this->Template()->clearAllAssign();
        $this->reset();
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        parent::tearDown();
    }

    public function testInvisibleFieldNeedsOneStep(): void
    {
        $this->submit(self::FORM);
        static::assertSame(['success', true], [$this->answer(), $this->isSubscribed()]);
    }

    public function testFilledInvisibleFieldIsRefused(): void
    {
        $this->submit(['first_name_confirmation' => 'Max'] + self::FORM);
        static::assertSame(['error', false], [$this->answer(), $this->isSubscribed()]);
    }

    /**
     * A theme with its own field or its own privacy statement sends what it sent before.
     */
    public function testFormOfAnOlderThemeLeadsToTheNewsletterPage(): void
    {
        $body = $this->submit(array_diff_key(self::FORM, ['first_name_confirmation' => 1]));
        static::assertSame([null, false], [$this->answer(), $this->isSubscribed()]);
        static::assertStringContainsString('value="' . self::EMAIL . '"', $body);

        $this->setting('ACTDPRCHECK', true);
        $this->submit(self::FORM);
        static::assertSame([null, false], [$this->answer(), $this->isSubscribed()]);

        $this->submit(self::FORM + ['privacy-checkbox' => '1']);
        static::assertSame(['success', true], [$this->answer(), $this->isSubscribed()]);
    }

    #[TestWith(['default'])]
    #[TestWith(['legacy'])]
    public function testOtherProtectionsNeedTheNewsletterPage(string $captcha): void
    {
        $this->setting('newsletterCaptcha', $captcha);
        $body = $this->submit(self::FORM);

        static::assertSame([null, false], [$this->answer(), $this->isSubscribed()]);
        static::assertStringContainsString('value="' . self::EMAIL . '"', $body);
    }

    public function testLinkInTheMailConfirms(): void
    {
        $this->connection->insert('s_core_optin', ['datum' => date('Y-m-d H:i:s'), 'hash' => 'n5footer', 'data' => serialize(self::FORM), 'type' => 'swNewsletter']);
        $this->setting('optinnewsletter', true);
        $this->reset();
        $this->dispatch('/newsletter/index/sConfirmation/n5footer');

        static::assertSame(['success', true], [$this->answer(), $this->isSubscribed()]);
    }

    public function testFooterHasTheInvisibleFieldAndTheCheckbox(): void
    {
        $this->dispatch('/newsletter');
        $this->setting('ACTDPRCHECK', true);
        $form = $this->footerForm();
        static::assertMatchesRegularExpression('#<div hidden>.*name="first_name_confirmation".*</div>#s', $form);
        static::assertStringContainsString('name="redirect"', $form);
        static::assertMatchesRegularExpression('#name="privacy-checkbox"[^>]+id="newsletter--footer-privacy"#', $form);
        static::assertStringContainsString('<label for="newsletter--footer-privacy">', $form);

        $this->setting('newsletterCaptcha', 'default');
        $form = $this->footerForm();
        static::assertStringNotContainsString('first_name_confirmation', $form);
        static::assertStringNotContainsString('privacy-checkbox', $form);
        static::assertStringContainsString('name="redirect"', $form);

        $this->setting('newsletterCaptcha', 'nocaptcha');
        $form = $this->footerForm();
        static::assertStringNotContainsString('name="redirect"', $form);
        static::assertStringContainsString('privacy-checkbox', $form);
    }

    private function footerForm(): string
    {
        // {config} is a constant of the compiled template, so every setting needs its own
        $compileId = 'n5_footer_' . bin2hex(random_bytes(4));
        $engine = clone $this->getContainer()->get('template');
        $engine->setCompileId($compileId);
        try {
            $html = $engine->createTemplate('frontend/index/footer-navigation.tpl', null, $compileId)->fetch();
        } finally {
            $engine->clearCompiledTemplate(null, $compileId);
        }
        static::assertSame(1, preg_match('#<form class="newsletter--form".*?</form>#s', $html, $match));

        return $match[0];
    }

    /**
     * @param array<string, string> $post
     */
    private function submit(array $post): string
    {
        $this->Template()->clearAllAssign();
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($post);
        $this->dispatch('/newsletter');

        return $this->body();
    }

    /**
     * What the visitor sees: null without a message, as after the first of two steps.
     */
    private function answer(): ?string
    {
        return preg_match('#class="alert is--(success|error)#', $this->body(), $match) === 1 ? $match[1] : null;
    }

    private function isSubscribed(): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_campaigns_mailaddresses WHERE email = ?', [self::EMAIL]) !== false;
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    private function setting(string $name, bool|string $value): void
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
        static::assertNotFalse($id, $name);
        $this->connection->delete('s_core_config_values', ['element_id' => (int) $id]);
        $this->connection->insert('s_core_config_values', ['element_id' => (int) $id, 'shop_id' => 1, 'value' => serialize($value)]);
        $this->getContainer()->get('cache')->clean('matchingTag', ['Shopware_Config']);
        $this->getContainer()->get('config')->setShop($this->getContainer()->get('shop'));
    }
}
