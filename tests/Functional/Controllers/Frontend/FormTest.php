<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-19; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Enlight_Components_Test_Plugin_TestCase;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware_Components_Translation;
use Throwable;

class FormTest extends Enlight_Components_Test_Plugin_TestCase
{
    use ContainerTrait;

    private const ENGLISH_SHOP_ID = 2;
    private const PARTNER_FORM_ID = 8;
    private const FORM_ATTRIBUTE_TABLE_NAME = 's_cms_support_attributes';
    private const FORM_ATTRIBUTE_NAME = 'test';
    private const FORM_ATTRIBUTE_PERSISTER_NAME = '__attribute_' . self::FORM_ATTRIBUTE_NAME;

    private const GERMAN_NAME = 'Partnerformular';
    private const ENGLISH_NAME = 'Partner Form';

    /**
     * Request form page
     */
    public function testRequestPartnerForm(): void
    {
        $attributeCrudService = $this->getContainer()->get(CrudServiceInterface::class);
        $attributeCrudService->update(self::FORM_ATTRIBUTE_TABLE_NAME, self::FORM_ATTRIBUTE_NAME, TypeMappingInterface::TYPE_STRING);
        $dataPersister = $this->getContainer()->get(DataPersisterInterface::class);
        $dataPersister->persist([self::FORM_ATTRIBUTE_PERSISTER_NAME => 'Hello World'], self::FORM_ATTRIBUTE_TABLE_NAME, self::PARTNER_FORM_ID);

        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();

        try {
            $this->dispatch('/partnerformular');
        } catch (Throwable $e) {
            static::fail('Exception thrown. This should not occur.');
        }

        static::assertNotTrue($this->Response()->isRedirect());
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertStringContainsString(self::GERMAN_NAME, $body);

        $connection->rollBack();
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    /**
     * Request translated form page
     */
    public function testRequestPartnerFormEnglish(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();

        $this->Request()->setCookie('shop', self::ENGLISH_SHOP_ID);

        $this->getContainer()->get(Shopware_Components_Translation::class)->write(self::ENGLISH_SHOP_ID, 'forms', self::PARTNER_FORM_ID, [
            'name' => self::ENGLISH_NAME,
        ]);

        try {
            $this->dispatch('/partnerformular');
        } catch (Throwable $e) {
            static::fail('Exception thrown. This should not occur.');
        }

        static::assertNotTrue($this->Response()->isRedirect());
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertStringContainsString(self::ENGLISH_NAME, $body);

        $shop = $this->getContainer()->get(ModelManager::class)->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerResources($shop);

        $this->Request()->clearCookies();

        $connection->rollBack();
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    public function testValidOrderNumberIsResolved(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();

        $this->dispatch('/anfrage-formular?sInquiry=detail&sOrdernumber=sw10010');

        $body = $this->Response()->getBody();
        static::assertIsString($body);

        static::assertStringContainsString(
            '<input type="hidden" class="normal " value="Aperitif-Glas Demi Sec (sw10010)" id="sordernumber" name="sordernumber"/>',
            $body
        );

        $connection->rollBack();
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    public function testInvalidOrderNumberIsRemoved(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();

        $this->dispatch('/anfrage-formular?sInquiry=detail&sOrdernumber="this" [is] #not a {valid} <order> $number');

        $body = $this->Response()->getBody();
        static::assertIsString($body);

        static::assertStringContainsString(
            '<input type="hidden" class="normal " value="" id="sordernumber" name="sordernumber"/>',
            $body
        );

        $connection->rollBack();
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    /**
     * The shop showed only the label of a date field, and looked for the entered date under the id of the field.
     */
    public function testDateField(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $connection->insert('s_cms_support_fields', [
                'supportID' => self::PARTNER_FORM_ID, 'name' => 'n5date', 'label' => 'Wunschtermin', 'typ' => 'date', 'class' => 'normal', 'value' => '2026-01-02',
                'note' => '', 'error_msg' => 'Kein Datum', 'required' => 1, 'position' => 99, 'added' => '2026-01-01', 'ticket_task' => '',
            ]);
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertMatchesRegularExpression('/<input type="date" class="normal is--required required" [^>]*value="2026-01-02" id="n5date"/', $body);

            // Without "Submit" the shop checks the input and shows the form again, but sends nothing
            foreach (['2026-03-05' => false, '5.3.2026' => false, 'tomorrow' => true, '2026-02-30' => true] as $date => $error) {
                $this->reset();
                $this->Request()->setMethod('POST');
                $this->Request()->setPost(['n5date' => $date]);
                $this->dispatch('/partnerformular');
                $body = $this->Response()->getBody();
                static::assertIsString($body);
                static::assertStringContainsString('id="n5date"', $body);
                static::assertSame($error, str_contains($body, 'Kein Datum'));
                static::assertSame(!$error, str_contains($body, 'value="2026-03-05"'));
            }
        } finally {
            $connection->rollBack();
            $this->getContainer()->get(ModelManager::class)->clear();
        }
    }

    /**
     * A field for text without web addresses shows its preset and keeps the input like a text field.
     */
    public function testFieldWithoutWebAddresses(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $connection->insert('s_cms_support_fields', [
                'supportID' => self::PARTNER_FORM_ID, 'name' => 'n5nourl', 'label' => 'Thema', 'typ' => 'nourl', 'class' => 'normal', 'value' => 'Vorgabe',
                'note' => '', 'error_msg' => '', 'required' => 0, 'position' => 99, 'added' => '2026-01-01', 'ticket_task' => '',
            ]);
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertMatchesRegularExpression('/<input type="text" class="normal " [^>]*value="Vorgabe" id="n5nourl"/', $body);

            $this->reset();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['n5nourl' => 'A "B" & C']);
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            static::assertStringContainsString('value="A &quot;B&quot; &amp; C" id="n5nourl"', $body);
        } finally {
            $connection->rollBack();
            $this->getContainer()->get(ModelManager::class)->clear();
        }
    }

    public function testLabelOfASelectionIsText(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $connection->insert('s_cms_support_fields', [
                'supportID' => self::PARTNER_FORM_ID, 'name' => 'n5select', 'label' => '<b>Größe</b> <5 kg &amp; "mehr"', 'typ' => 'select', 'class' => 'normal', 'value' => 'a;b',
                'note' => '', 'error_msg' => '', 'required' => 1, 'position' => 99, 'added' => '2026-01-01', 'ticket_task' => '',
            ]);
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
        } finally {
            $connection->rollBack();
            $this->getContainer()->get(ModelManager::class)->clear();
        }
        static::assertIsString($body);
        static::assertMatchesRegularExpression('~<option selected="selected" disabled="disabled" value="">Größe &lt;5 kg &amp; &quot;mehr&quot;[^<&]*</option>~', $body);
    }

    public function testAccessibleNamesAreEncodedOnce(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            foreach ([['checkbox', '<b>Gr&ouml;&szlig;e</b> &amp; "Maß" <5 kg'], ['text2', 'Stra&szlig;e;Haus&shy;nummer'], ['text2', 'Frage&Antwort;Nr&uuml;;&#8364;']] as $position => [$type, $label]) {
                $connection->insert('s_cms_support_fields', [
                    'supportID' => self::PARTNER_FORM_ID, 'name' => $type === 'text2' ? 'n5a' . $position . ';n5b' . $position : 'n5c', 'label' => $label, 'typ' => $type, 'class' => $type === 'text2' ? 'a;b' : 'a',
                    'value' => $type === 'text2' ? ';' : '1', 'note' => '', 'error_msg' => '', 'required' => 0, 'position' => 99, 'added' => '2026-01-01', 'ticket_task' => '',
                ]);
            }
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
        } finally {
            $connection->rollBack();
            $this->getContainer()->get(ModelManager::class)->clear();
        }
        static::assertIsString($body);
        static::assertStringContainsString('aria-label="Größe &amp; &quot;Maß&quot; &lt;5 kg"', $body);
        static::assertStringContainsString('aria-label="Straße"', $body);
        static::assertStringContainsString("aria-label=\"Haus\u{AD}nummer\"", $body);
        static::assertStringContainsString('Stra&szlig;e/Haus&shy;nummer', $body);
        static::assertStringContainsString('Frage&Antwort/Nr&uuml;/&#8364;', $body);
    }

    public function testFieldsKeepTheirTexts(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE s_cms_support_fields SET value = ?, class = ? WHERE supportID = ? AND typ = "text" ORDER BY id LIMIT 1',
                ['Müller & <Söhne> &amp; Co', 'a>b', self::PARTNER_FORM_ID]
            );
            $this->dispatch('/partnerformular');
            $body = $this->Response()->getBody();
        } finally {
            $connection->rollBack();
            $this->getContainer()->get(ModelManager::class)->clear();
        }

        static::assertIsString($body);
        static::assertStringContainsString('value="Müller &amp; &lt;Söhne&gt; &amp; Co"', $body);
        static::assertStringContainsString('class="a&gt;b ', $body);
    }
}
