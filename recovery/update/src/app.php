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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

use Pimple\Container as PimpleContainer;
use Shopware\Components\Theme\Installer;
use Shopware\Recovery\Common\SystemLocker;
use Shopware\Recovery\Common\Utils as CommonUtils;
use Shopware\Recovery\Update\AccessCodeFile;
use Shopware\Recovery\Update\AccessGuard;
use Shopware\Recovery\Update\DependencyInjection\Container;
use Shopware\Recovery\Update\UpdateRun;
use Shopware\Recovery\Update\Utils;
use Slim\Slim;

ini_set('display_errors', 1);
error_reporting(E_ERROR | E_WARNING | E_PARSE | E_NOTICE);

$config = require __DIR__ . '/../config/config.php';
$container = new Container(new PimpleContainer(), $config);

/** @var Slim $app */
$app = $container->get('app');

$app->hook('slim.before.dispatch', function () use ($app, $container) {
    $baseUrl = CommonUtils::getBaseUrl($app);

    $lang = null;
    $updateConfig = [];
    if (!UPDATE_IS_MANUAL) {
        if (!is_file(UPDATE_META_FILE)) {
            $shopPath = str_replace('/recovery/update', '/', $app->request()->getRootUri());
            $app->response()->redirect($shopPath);
            $app->response()->status(302);
            $app->stop();
        }

        $file = file_get_contents(UPDATE_META_FILE);
        $updateConfig = json_decode($file, true);
        $container->setParameter('update.config', $updateConfig);
        $updateConfig = \is_array($updateConfig) ? $updateConfig : [];
        $lang = substr((string) ($updateConfig['locale'] ?? ''), 0, 2);
    }

    if (Utils::needsInstallerLock(SW_PATH, UPDATE_FILES_PATH)) {
        $container->get('system.locker')->ensure();
    }

    session_set_cookie_params(7200, $baseUrl);

    // Silence errors during session start, Work around session_start(): ps_files_cleanup_dir: opendir(/var/lib/php5) failed: Permission denied (13)
    @session_start();
    if (\is_array($_SESSION ?? null)) {
        // A manual update has no name of its own, the version tells it apart from an earlier one in the same browser
        $_SESSION = UpdateRun::sessionOf(UPDATE_IS_MANUAL ? ['run' => 'manual ' . $container->get('shopware.version')] : $updateConfig, $_SESSION);
    }
    @set_time_limit(0);

    $selectedLanguage = Utils::getLanguage($app->request, $lang);
    $language = require __DIR__ . "/../data/lang/$selectedLanguage.php";

    // nuevo5: only whoever has started the update in the new backend, or can read the files of the shop
    $codeFile = new AccessCodeFile(UPDATE_IS_MANUAL ? UPDATE_ASSET_PATH : \dirname(UPDATE_META_FILE));
    $code = isset($_POST[AccessGuard::FIELD]) && \is_string($_POST[AccessGuard::FIELD]) ? trim($_POST[AccessGuard::FIELD]) : null;
    $fileCode = $codeFile->code();
    $guard = new AccessGuard($updateConfig, $fileCode);
    if ($code !== null && $guard->isAllowed($code)) {
        setcookie(AccessGuard::COOKIE, $code, [
            // Still there if the browser is closed and opened again
            'expires' => time() + 86400,
            'path' => $baseUrl,
            'secure' => $app->request()->getScheme() === 'https',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    } elseif (!$guard->isAllowed($_COOKIE[AccessGuard::COOKIE] ?? null)) {
        ob_start();
        require __DIR__ . '/../templates/access.php';
        $app->halt(403, (string) ob_get_clean());
    }

    // Reads config.php, which can show messages: not before the access code is checked
    $ipCheckEnabled = (bool) $app->config('check.ip');
    $clientIp = Utils::getRealIpAddr($ipCheckEnabled ? Utils::getTrustedProxies(SW_PATH) : []);

    $app->view()->set('version', $container->get('shopware.version'));
    $app->view()->set('app', $app);
    $app->view()->set('clientIp', $clientIp);
    $app->view()->set('baseUrl', $baseUrl);
    $app->view()->set('language', $language);
    $app->view()->set('selectedLanguage', $selectedLanguage);

    if ($ipCheckEnabled && !Utils::isAllowed($clientIp)) {
        $app->view()->setData('filePath', UPDATE_PATH . '/allowed_ip.txt');

        $app->render('noaccess.php');
        $app->response()->status(403);
        $app->stop();
    }

    // nuevo5: whatever the browser asks for, old files are only deleted and the shop only opens after all steps before
    $route = $app->router()->getCurrentRoute()->getName();
    $isBeforeCleanup = \in_array($route, ['welcome', 'checks', 'dbmigration'], true);
    if (\in_array($route, ['cleanup', 'clearCache', 'done', 'redirect'], true) && $container->get('update.progress')->openStep($_SESSION ?? []) !== null) {
        $url = $app->urlFor('dbmigration') . '?open=1';
        if ($route === 'clearCache') {
            $app->contentType('application/json');
            $app->halt(409, (string) json_encode(['redirect' => $url]));
        }
        $app->redirect($url);
    } elseif (($isBeforeCleanup || $route === 'done') && isset($_SESSION['DB_DONE']) && !isset($_SESSION['CLEANUP_DONE'])
        && $container->get('update.progress')->openStep($_SESSION) === null) {
        $app->redirect($app->urlFor('cleanup'));
    }
});

$app->error(function (Exception $e) use ($app) {
    if (!$app->request()->isAjax()) {
        throw $e;
    }

    $response = $app->response();
    $data = [
        'code' => $e->getCode(),
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ];
    $response['Content-Type'] = 'application/json';
    $response->body(json_encode($data));
});

$app->map('/noaccess', function () use ($app) {
    $app->view()->setData('filePath', UPDATE_PATH . '/allowed_ip.txt');

    $app->render('noaccess.php');
    $app->response()->status(403);
})->via('GET', 'POST')->name('noAccess');

$app->map('/', function () use ($app) {
    $app->render('welcome.php');

    if (!UPDATE_IS_MANUAL) {
        $app->redirect($app->urlFor('checks'));

        return;
    }
})->via('GET', 'POST')->name('welcome');

// Check file & directory permissions
$app->map('/checks', function () use ($container) {
    $container->get('controller.requirements')->checkRequirements();
})->via('GET', 'POST')->name('checks');

$app->map('/dbmigration', function () use ($app, $container) {
    // "open": sent back from a later page, see above
    $openStep = $app->request()->get('open') !== null ? $container->get('update.progress')->openStep($_SESSION ?? []) : null;
    $app->render('dbmigration.php', ['openStep' => $openStep]);
})->via('GET', 'POST')->name('dbmigration');

$app->map('/applyMigrations', function () use ($container) {
    $container->get('controller.batch')->applyMigrations();
})->via('GET', 'POST')->name('applyMigrations');

$app->map('/importSnippets', function () use ($container) {
    $container->get('controller.batch')->importSnippets();
})->via('GET', 'POST')->name('importSnippets');

$app->map('/unpack', function () use ($app, $container) {
    if (!$container->get('controller.batch')->checkDatabase()) {
        return;
    }
    if ((int) $app->request()->get('offset') === 0) {
        $_SESSION = UpdateRun::restarted($_SESSION ?? []);
    }

    $container->get('controller.batch')->unpack();
    $container->get('controller.batch')->updateHtaccess();
})->via('GET', 'POST')->name('unpack');

$app->map('/cleanup', function () use ($container) {
    $container->get('controller.cleanup')->cleanupOldFiles();
})->via('GET', 'POST')->name('cleanup');

$app->map('/clearCache', function () use ($container) {
    $container->get('controller.cleanup')->deleteOutdatedFolders();
})->via('GET', 'POST')->name('clearCache');

$app->map('/done', function () use ($app, $container) {
    $container->get('shopware.update.chmod')->changePermissions();

    /** @var Installer $themeService */
    $themeService = $container->get('shopware.theme_installer');
    $themeService->synchronize();

    $container->get('shopware.secrets')->setUp();

    if (is_dir(SW_PATH . '/recovery/install')) {
        /** @var SystemLocker $systemLocker */
        $systemLocker = $container->get('system.locker');
        $systemLocker();
    }

    $changedTheme = (bool) !empty($_SESSION['changedTheme']) ?: false;
    $app->view()->set('changedTheme', $changedTheme);

    if (UPDATE_IS_MANUAL) {
        $app->render('done_manual.php');
    } else {
        $app->render('done.php');
    }
})->via('GET', 'POST')->name('done');

$app->get('/redirect/:target', function ($target) use ($app, $container) {
    $updateConfig = json_decode((string) file_get_contents(UPDATE_META_FILE), true);
    $returnPath = AccessGuard::returnPath(\is_array($updateConfig) ? $updateConfig : []);
    (new AccessCodeFile(\dirname(UPDATE_META_FILE)))->delete();
    unlink(UPDATE_META_FILE);
    if (!empty($_SESSION['CLEANUP_DONE'])) {
        $container->get('update.leftovers')->delete();
    }

    $url = str_replace('/index.php', '', $app->request()->getRootUri());
    $url = str_replace('/recovery/update', '/', $url);
    if ($target === 'backend') {
        $url .= $returnPath ?? 'backend';
    }

    session_destroy();
    $app->response()->redirect($url);
})->name('redirect');

return $app;
