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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Theme\Installer;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;

/**
 * Themes in the Admin API (docs/admin-api/shop-themes.md). Tests that write theme files are in
 * ShopThemeFilesTest, which uses a directory of its own.
 */
class ShopThemesApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PATH = '/v1/shop-themes';

    protected function setUp(): void
    {
        parent::setUp();
        $this->getContainer()->get(Installer::class)->synchronize();
        $this->getContainer()->get('models')->clear();
    }

    public function testEveryRouteNeedsItsPrivilege(): void
    {
        $this->assertRoutesNeedPrivileges('shop-themes');
    }

    public function testListNamesThemesAndShops(): void
    {
        $this->signInWithPrivileges(['theme' => ['read']]);

        $list = $this->requestJson(200, 'GET', self::PATH);

        $themes = array_column($list['data'], null, 'key');
        static::assertSame($themes['Bare']['name'], $themes['Responsive']['parentName']);
        foreach (['Bare', 'Responsive', 'Nuevo5'] as $key) {
            static::assertTrue($themes[$key]['bundled'], $key);
            static::assertFalse($themes[$key]['deletable'], $key);
            static::assertTrue($themes[$key]['available'], $key);
            static::assertSame('themes/Frontend/' . $key, $themes[$key]['directory']);
            static::assertStringNotContainsString('__', $themes[$key]['name']);
        }
        static::assertTrue($themes['Responsive']['configurable']);
        static::assertContains($themes['Nuevo5']['name'], $themes['Responsive']['childNames']);
        $shop = $list['shops'][0];
        static::assertTrue($shop['default']);
        $byId = array_column($list['data'], null, 'id');
        static::assertContains(['shopId' => $shop['id'], 'shopName' => $shop['name'], 'kind' => 'storefront'], $byId[$shop['themeId']]['usedBy']);
        static::assertSame([], $list['unregistered']);

        $this->requestJson(200, 'POST', self::PATH . '/refresh');
    }

    public function testRefreshKeepsThemesInUseWhoseFilesAreMissing(): void
    {
        $this->connection()->insert('s_core_templates', ['template' => 'N5Gone', 'name' => 'Gone', 'description' => '', 'esi' => 1, 'style_support' => 1, 'emotion' => 1, 'version' => 3]);
        $id = (int) $this->connection()->lastInsertId();
        $this->connection()->executeStatement('UPDATE s_core_shops SET document_template_id = ? WHERE `default` = 1', [$id]);
        $this->signIn();

        $problem = $this->requestJson(409, 'POST', self::PATH . '/refresh');

        static::assertSame('theme_missing', $problem['code']);
        static::assertSame(['N5Gone'], $problem['themes']);
        static::assertSame($id, (int) $this->connection()->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', ['N5Gone']));
        // It can neither be assigned nor configured
        $shop = $this->defaultShop();
        static::assertSame('theme_missing', $this->requestJson(409, 'PUT', self::PATH . '/assignments/' . $shop['id'], ['themeId' => $id, 'changed' => $shop['changed']])['code']);
        static::assertSame('theme_missing', $this->requestJson(409, 'GET', self::PATH . '/' . $id . '/config')['code']);
        static::assertSame($shop['themeId'], $this->defaultShop()['themeId']);
    }

    public function testImage(): void
    {
        $this->signIn();

        $response = $this->request('GET', self::PATH . '/' . $this->themeId('Responsive') . '/image');

        static::assertSame(200, $response->getStatusCode());
        static::assertSame('image/png', $response->headers->get('Content-Type'));
        static::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        static::assertStringStartsWith("\x89PNG", (string) $response->getContent());
        $this->requestJson(404, 'GET', self::PATH . '/999999/image');
    }

    public function testAssignsAThemeAndGeneratesItsDesign(): void
    {
        $this->signInWithPrivileges(['theme' => ['read', 'changeTheme']]);
        $shop = $this->defaultShop();
        $target = $this->themeId($shop['themeId'] === $this->themeId('Responsive') ? 'Nuevo5' : 'Responsive');
        $path = self::PATH . '/assignments/' . $shop['id'];

        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['themeId' => $target, 'changed' => null])['code']);
        $this->requestJson(422, 'PUT', $path, ['changed' => $shop['changed']]);
        $this->requestJson(404, 'PUT', $path, ['themeId' => 999999, 'changed' => $shop['changed']]);

        $answer = $this->requestJson(200, 'PUT', $path, ['themeId' => $target, 'changed' => $shop['changed']]);

        static::assertSame($target, $answer['themeId']);
        static::assertSame([$shop['id']], $answer['compiledShopIds']);
        static::assertTrue($answer['cachesCleared']);
        static::assertSame($target, (int) $this->connection()->fetchOne('SELECT template_id FROM s_core_shops WHERE id = ?', [$shop['id']]));
        $timestamp = $this->getContainer()->get('theme_timestamp_persistor')->getCurrentTimestamp($shop['id']);
        $this->getContainer()->get('models')->clear();
        $model = $this->getContainer()->get('models')->find(Shop::class, $shop['id']);
        static::assertInstanceOf(Shop::class, $model);
        static::assertFileExists($this->getContainer()->get('theme_path_resolver')->getCssFilePath($model, (string) $timestamp));
    }

    public function testLanguageShopKeepsTheThemeOfItsMainShop(): void
    {
        $languageShop = $this->connection()->fetchAssociative('SELECT id, main_id FROM s_core_shops WHERE main_id IS NOT NULL LIMIT 1');
        if ($languageShop === false) {
            static::markTestSkipped('No language shop in the demo data');
        }
        $this->signIn();

        $problem = $this->requestJson(409, 'PUT', self::PATH . '/assignments/' . $languageShop['id'], ['themeId' => $this->themeId('Responsive'), 'changed' => null]);

        static::assertSame('language_shop', $problem['code']);
        static::assertSame((int) $languageShop['main_id'], $problem['mainShopId']);
        static::assertSame('language_shop', $this->requestJson(409, 'GET', self::PATH . '/' . $this->themeId('Responsive') . '/config?shopId=' . $languageShop['id'])['code']);
    }

    public function testConfigIsAFormWithExplainedFields(): void
    {
        $this->signInWithPrivileges(['theme' => ['configureTheme']]);

        $config = $this->requestJson(200, 'GET', $this->configPath('Responsive'));

        static::assertGreaterThan(1, \count($config['tabs']));
        $fields = $this->fields($config);
        static::assertSame('color', $fields['brand-primary']['type']);
        static::assertSame('number', $fields['overlay-opacity']['type']);
        static::assertSame('text', $fields['font-size-base']['type']);
        static::assertSame('media', $fields['desktopLogo']['type']);
        static::assertSame('checkbox', $fields['offcanvasCart']['type']);
        static::assertSame('textarea', $fields['additionalCssData']['type']);
        static::assertSame(array_keys($fields), array_keys(array_intersect_key($config['values'], $fields)));
        foreach ($fields as $field) {
            static::assertStringNotContainsString('__', $field['label'], $field['name']);
            static::assertStringNotContainsString('<', $field['label'] . $field['support'] . $field['help'], $field['name']);
        }
        static::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $config['colors']['brand-primary']);

        $sets = $this->requestJson(200, 'GET', self::PATH . '/' . $this->themeId('Responsive') . '/config-sets')['data'];
        static::assertSame($config['hasConfigSets'], $sets !== []);
        foreach ($sets as $set) {
            static::assertNotSame([], $set['values'], (string) json_encode($set));
            static::assertNotSame([], $set['colors'], (string) json_encode($set));
            static::assertSame([], array_diff_key($set['values'], $fields));
        }
    }

    public function testSavesValuesOfAThemeNobodySees(): void
    {
        $this->signIn();
        $key = $this->defaultShop()['themeId'] === $this->themeId('Nuevo5') ? 'Responsive' : 'Nuevo5';
        $path = $this->configPath($key);
        $config = $this->requestJson(200, 'GET', $path);
        static::assertSame('none', $config['usage']);

        $saved = $this->requestJson(200, 'PUT', $path, ['values' => ['brand-primary' => '#FFEE00', 'font-size-base' => '17'], 'changed' => $config['changed']]);

        static::assertSame([], $saved['compiledShopIds']);
        static::assertSame('#FFEE00', $saved['values']['brand-primary']);
        static::assertSame('17', $saved['values']['font-size-base']);
        static::assertSame('#FFEE00', $saved['colors']['brand-primary']);
        static::assertNotSame([], $saved['contrast']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['values' => [], 'changed' => $config['changed']])['code']);

        $reset = $this->requestJson(200, 'PUT', $path, ['values' => ['brand-primary' => null, 'font-size-base' => null], 'changed' => $saved['changed']]);
        static::assertNull($reset['values']['brand-primary']);
        static::assertSame($config['changed'], $reset['changed']);
    }

    public function testSettingsOfAParentOnlyApplyWhereTheThemeHasNoneOfItsOwn(): void
    {
        $this->signIn();
        $shopId = $this->defaultShop()['id'];
        $this->connection()->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE id = ?', [$this->themeId('Nuevo5'), $shopId]);
        $this->getContainer()->get('models')->clear();
        $path = $this->configPath('Responsive') . '?shopId=' . $shopId;
        $config = $this->requestJson(200, 'GET', $path);
        static::assertSame('none', $config['usage'], 'Nuevo5 has all settings of Responsive itself');
        $saved = $this->requestJson(200, 'PUT', $path, ['values' => ['brand-primary' => '#123456'], 'changed' => $config['changed']]);
        static::assertSame([], $saved['compiledShopIds']);

        $this->connection()->executeStatement('DELETE FROM s_core_templates_config_elements WHERE template_id = ? AND name = ?', [$this->themeId('Nuevo5'), 'brand-primary']);
        $this->getContainer()->get('models')->clear();

        static::assertSame('inherited', $this->requestJson(200, 'GET', $path)['usage']);
        $saved = $this->requestJson(200, 'PUT', $path, ['values' => ['brand-primary' => '#654321'], 'changed' => $saved['changed']]);
        static::assertSame([$shopId], $saved['compiledShopIds']);
    }

    public function testInvalidValuesAreNamedPerField(): void
    {
        $this->signIn();
        $path = $this->configPath('Responsive');
        $config = $this->requestJson(200, 'GET', $path);

        $problem = $this->requestJson(422, 'PUT', $path, ['changed' => $config['changed'], 'values' => [
            'brand-primary' => 'reddish blue',
            'font-size-base' => '14; }',
            'offcanvasCart' => 'yes',
            'unknown-field' => 1,
        ]]);

        static::assertSame([
            ['field' => 'brand-primary', 'code' => 'theme_color'],
            ['field' => 'font-size-base', 'code' => 'theme_style'],
            ['field' => 'offcanvasCart', 'code' => 'type'],
            ['field' => 'unknown-field', 'code' => 'unknown'],
        ], $problem['errors']);
        static::assertSame($config['changed'], $this->requestJson(200, 'GET', $path)['changed']);

        $check = $this->requestJson(200, 'POST', self::PATH . '/' . $this->themeId('Responsive') . '/config/check', ['values' => ['text-color' => '#EEEEEE']]);
        static::assertSame('#EEEEEE', $check['colors']['text-color']);
        static::assertContains('@text-color', array_column($check['contrast'], 'foreground'));
    }

    public function testADesignThatCannotBeGeneratedIsNotSaved(): void
    {
        $this->signIn();
        $shop = $this->defaultShop();
        $path = self::PATH . '/' . $shop['themeId'] . '/config?shopId=' . $shop['id'];
        $config = $this->requestJson(200, 'GET', $path);
        static::assertSame('active', $config['usage']);
        $timestamps = $this->getContainer()->get('theme_timestamp_persistor');
        $before = (int) $timestamps->getCurrentTimestamp($shop['id']);

        $problem = $this->requestJson(422, 'PUT', $path, ['values' => ['brand-primary' => '@n5-does-not-exist'], 'changed' => $config['changed']]);

        static::assertSame('compile_failed', $problem['code']);
        static::assertSame($shop['id'], $problem['shopId']);
        static::assertStringContainsString('n5-does-not-exist', $problem['reason']);
        static::assertStringNotContainsString($this->getContainer()->getParameter('shopware.app.rootDir'), $problem['reason']);
        static::assertSame($config['changed'], $this->requestJson(200, 'GET', $path)['changed']);
        static::assertSame($before, (int) $timestamps->getCurrentTimestamp($shop['id']));

        $saved = $this->requestJson(200, 'PUT', $path, ['values' => ['brand-primary' => '#123456'], 'changed' => $config['changed']]);
        static::assertSame([$shop['id']], $saved['compiledShopIds']);
    }

    public function testPreviewIsALinkForThisUser(): void
    {
        $this->signInWithPrivileges(['theme' => ['read', 'preview']]);
        $shop = $this->defaultShop();
        $started = null;
        $this->getContainer()->get('events')->addListener('Shopware_Theme_Preview_Starts', static function ($args) use (&$started): void {
            $started = $args->get('theme');
        });

        $preview = $this->requestJson(200, 'POST', self::PATH . '/previews', ['themeId' => $this->themeId('Bare'), 'shopId' => $shop['id']]);

        static::assertInstanceOf(Template::class, $started);
        parse_str((string) parse_url($preview['url'], \PHP_URL_QUERY), $query);
        $stored = $this->connection()->fetchOne('SELECT data FROM s_core_optin WHERE hash = ?', [$query['themeHash'] ?? '']);
        static::assertIsString($stored);
        static::assertStringContainsString('sessionValue', $stored);
        static::assertSame('Bare', $this->getContainer()->get('session')->get('template'));
        static::assertSame($shop['themeId'], $this->defaultShop()['themeId']);

        $this->requestJson(204, 'DELETE', self::PATH . '/previews/' . $shop['id']);
        static::assertNull($this->getContainer()->get('session')->get('template'));
    }

    public function testSettings(): void
    {
        $this->signInWithPrivileges(['theme' => ['configureSystem']]);
        $settings = $this->requestJson(200, 'GET', self::PATH . '/settings');
        $changed = ['createSourceMap' => !$settings['createSourceMap']] + $settings;

        $saved = $this->requestJson(200, 'PUT', self::PATH . '/settings', $changed);

        static::assertSame($changed['createSourceMap'], $saved['createSourceMap']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::PATH . '/settings', $changed)['code']);
        unset($changed['compressCss']);
        $this->requestJson(422, 'PUT', self::PATH . '/settings', ['changed' => $saved['changed']] + $changed);
        $this->requestJson(200, 'PUT', self::PATH . '/settings', ['changed' => $saved['changed']] + $settings);
    }

    public function testFilesNeedTheOwnPassword(): void
    {
        $this->signInWithPrivileges(['theme' => ['read', 'createTheme', 'uploadTheme']]);
        $bare = $this->themeId('Bare');

        foreach ([['POST', self::PATH], ['POST', self::PATH . '/uploads'], ['DELETE', self::PATH . '/' . $bare]] as [$method, $path]) {
            static::assertSame('password_required', $this->requestJson(403, $method, $path, [])['code'], $path);
        }

        $this->confirmPassword();
        static::assertSame('bundled_theme', $this->requestJson(409, 'DELETE', self::PATH . '/' . $bare)['code']);
        $errors = $this->requestJson(422, 'POST', self::PATH, ['key' => 'my-theme', 'name' => "a\nb", 'parentId' => null])['errors'];
        static::assertSame(['theme_key', 'format', 'required'], array_column($errors, 'code'));
        static::assertSame([['field' => 'key', 'code' => 'theme_taken']], $this->requestJson(422, 'POST', self::PATH, ['key' => 'responsive', 'name' => 'Test', 'parentId' => $bare])['errors']);
        static::assertSame('no_zip', $this->upload('theme.txt', [])['code']);
        static::assertSame('archive_invalid', $this->upload('theme.zip', ['../evil.php' => 'x'])['code']);
        $problem = $this->upload('theme.zip', ['Responsive/Theme.php' => '<?php namespace Shopware\Themes\Responsive; class Theme extends \Shopware\Components\Theme { protected $extend = "Bare"; }'], 409);
        static::assertSame('theme_exists', $problem['code']);
        static::assertFalse($problem['replaceable']);
        static::assertSame([], glob($this->getContainer()->getParameter('shopware.app.rootDir') . 'themes/Frontend/.nuevo5-work-*'));
    }

    /**
     * @param array<string, string> $entries
     *
     * @return array<string, mixed>
     */
    private function upload(string $name, array $entries, int $status = 422): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5theme');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries + ['readme.txt' => 'x'] as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();
        $request = $this->createRequest('POST', self::PATH . '/uploads', null, true, true, ['CONTENT_TYPE' => 'multipart/form-data']);
        $request->files->set('file', new UploadedFile($path, $name, null, null, true));
        $request->request->set('replace', '1');
        $response = $this->send($request);
        @unlink($path);
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, array<string, mixed>>
     */
    private function fields(array $config): array
    {
        $fields = [];
        foreach ($config['tabs'] as $tab) {
            foreach ($tab['groups'] as $group) {
                foreach ($group['fields'] as $field) {
                    $fields[$field['name']] = $field;
                }
            }
        }

        return $fields;
    }

    private function configPath(string $theme): string
    {
        return self::PATH . '/' . $this->themeId($theme) . '/config';
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultShop(): array
    {
        $shop = $this->requestJson(200, 'GET', self::PATH)['shops'][0];
        static::assertIsArray($shop);

        return $shop;
    }

    private function themeId(string $key): int
    {
        return (int) $this->connection()->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [$key]);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
