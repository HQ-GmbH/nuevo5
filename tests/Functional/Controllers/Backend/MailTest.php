<?php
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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;

class MailTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;

    /**
     * @var array
     */
    public $testData = [
        'name' => 'Testmail123',
        'fromMail' => 'Shopware Demoshop',
        'fromName' => 'info@example.com',
        'subject' => 'Test Email Subject',
        'content' => 'Plaintext Content Example',
        'contentHtml' => 'HTML Context Example',
        'isHtml' => true,
    ];

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();

        // Disable auth and acl
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    public function testCreateMail()
    {
        $this->testData['name'] .= uniqid((string) rand());

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($this->testData);
        $response = $this->dispatch('/backend/mail/createMail');
        $jsonBody = json_decode($response->getBody(), true);

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);

        $result = $jsonBody['data'];

        static::assertEquals($this->testData['name'], $result['name']);
        static::assertEquals($this->testData['fromMail'], $result['fromMail']);
        static::assertEquals($this->testData['fromName'], $result['fromName']);
        static::assertEquals($this->testData['subject'], $result['subject']);
        static::assertEquals($this->testData['contentHtml'], $result['contentHtml']);
        static::assertEquals($this->testData['isHtml'], $result['isHtml']);

        static::assertArrayHasKey('id', $result);

        return $result['id'];
    }

    #[Depends('testCreateMail')]
    public function testGetSingleMail($id)
    {
        $this->Request()->setMethod('GET');

        $response = $this->dispatch('/backend/mail/getMails?&node=NaN&id=' . $id);
        $body = $response->getBody();
        $jsonBody = json_decode($body, true);

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);

        $result = $jsonBody['data'];

        static::assertEquals($this->testData['fromMail'], $result['fromMail']);
        static::assertEquals($this->testData['fromName'], $result['fromName']);
        static::assertEquals($this->testData['subject'], $result['subject']);
        static::assertEquals($this->testData['contentHtml'], $result['contentHtml']);
        static::assertEquals($this->testData['isHtml'], $result['isHtml']);

        static::assertArrayHasKey('id', $result);

        return $result['id'];
    }

    #[Depends('testGetSingleMail')]
    public function testUpdateMail($id)
    {
        $updateTestData = [
            'subject' => 'foobar',
        ];

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($updateTestData);
        $response = $this->dispatch('/backend/mail/updateMail?id=' . $id);
        $jsonBody = json_decode($response->getBody(), true);

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);

        $result = $jsonBody['data'];

        static::assertEquals($updateTestData['subject'], $result['subject']);

        static::assertArrayHasKey('id', $result);

        return $result['id'];
    }

    #[Depends('testUpdateMail')]
    public function testRemoveMail($id)
    {
        $response = $this->dispatch('/backend/mail/removeMail?id=' . $id);
        $jsonBody = json_decode($response->getBody(), true);

        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);
    }

    public function testGetAttachmentsShouldBeSuccessful()
    {
        $this->Request()->setMethod('GET');

        $response = $this->dispatch('/backend/mail/getAttachments');
        $jsonBody = json_decode($response->getBody(), true);

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);
    }

    public function testGetMailsShouldBeSuccessful()
    {
        $this->Request()->setMethod('GET');

        $response = $this->dispatch('/backend/mail/getMails?&node=NaN');
        $jsonBody = json_decode($response->getBody(), true);

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);
    }

    /**
     * The text is not saved yet, so the rules are those of the preview in the new backend.
     */
    public function testPreviewUsesTheRulesForMails(): void
    {
        $config = Shopware()->Config();
        $id = Shopware()->Db()->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'sREGISTERCONFIRMATION'");

        static::assertStringContainsString($config->get('shopName') . ' 2', $this->verify((int) $id, '{config name=shopName} {strlen("ab")}'));
        static::assertStringContainsString('[esdKey]', $this->verify((int) $id, '{config name=esdKey}'));
        $message = $this->verify((int) $id, 'Line {array_map("strrev", ["a"])|count}', false);
        static::assertStringContainsString('array_map', $message);
        static::assertStringNotContainsString('Syntax Error', $message);
    }

    public function testShowsTheNamesOfTheVariablesOnly(): void
    {
        $connection = Shopware()->Container()->get('dbal_connection');
        $id = (int) $connection->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'sREGISTERCONFIRMATION'");
        $before = $connection->fetchOne('SELECT context FROM s_core_config_mails WHERE id = ?', [$id]);
        static::assertNotFalse($before);
        $context = serialize(['n5name' => 'Erika N5hidden', 'n5rows' => [['city' => 'N5hidden'], ['city' => 'N5hidden']]]);
        try {
            $connection->update('s_core_config_mails', ['context' => $context], ['id' => $id]);
            Shopware()->Models()->clear();

            $mail = $this->mailData('GET', 'getMails?node=NaN&id=' . $id);
            static::assertSame('[n5name]', $mail['contextPath']['n5name']);
            static::assertSame('[city]', $mail['contextPath']['n5rows.1.city']);
            static::assertSame(Shopware()->Config()->get('shopName'), $mail['contextPath']['sShop']);

            $variables = array_column($this->mailData('GET', 'getMailVariables?prefix=$n5&smartyCode=&mailId=' . $id), 'value', 'word');
            static::assertSame('[n5name]', $variables['$n5name']);

            // Saving returns the template as well and keeps what the module did not receive
            $this->mailData('POST', 'updateMail', ['id' => $id, 'context' => '', 'subject' => $mail['subject']]);
            static::assertSame($context, $connection->fetchOne('SELECT context FROM s_core_config_mails WHERE id = ?', [$id]));
        } finally {
            $connection->update('s_core_config_mails', ['context' => $before], ['id' => $id]);
            Shopware()->Models()->clear();
        }
    }

    public function testAttachments(): void
    {
        $db = Shopware()->Db();
        $db->insert('s_core_config_mails_attachments', ['mailID' => 1, 'mediaID' => $db->fetchOne('SELECT MIN(id) FROM s_media'), 'shopID' => 1]);
        $id = $db->lastInsertId();

        try {
            static::assertFalse($this->callBackend('mail/removeAttachment')['success']);
            static::assertFalse($this->callBackend('mail/updateAttachment', ['id' => $id])['success']);
            static::assertTrue($this->callBackend('mail/updateAttachment', ['id' => $id, 'destinationShopId' => 0])['success']);
            static::assertNull($db->fetchRow('SELECT shopID FROM s_core_config_mails_attachments WHERE id = ?', [$id])['shopID']);
            static::assertTrue($this->callBackend('mail/removeAttachment', ['id' => $id])['success']);
        } finally {
            $db->query('DELETE FROM s_core_config_mails_attachments WHERE id = ?', [$id]);
        }
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<array-key, mixed>
     */
    private function mailData(string $method, string $action, array $post = []): array
    {
        $this->reset();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->Request()->setMethod($method);
        $this->Request()->setPost($post);
        $body = $this->dispatch('/backend/mail/' . $action)->getBody();
        static::assertIsString($body);
        static::assertStringNotContainsString('N5hidden', $body, $action);
        $answer = json_decode($body, true);
        static::assertTrue($answer['success'], $action);

        return $answer['data'];
    }

    private function verify(int $id, string $value, bool $success = true): string
    {
        $this->resetRequest()->resetResponse();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $id, 'value' => $value]);
        $this->dispatch('/backend/mail/verifySmarty');
        static::assertSame($success, $this->View()->getAssign('success'), (string) $this->View()->getAssign('message'));

        return (string) $this->View()->getAssign('message');
    }
}
