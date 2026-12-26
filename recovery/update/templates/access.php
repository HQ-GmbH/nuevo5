<?php
/**
 * Asks for the access code. Complete page without files of its own; it says nothing about the shop or its version.
 *
 * @var Slim\Slim             $app
 * @var string                $baseUrl
 * @var array<string, string> $language
 * @var string                $selectedLanguage
 * @var string|null           $code             what was entered
 * @var string|null           $fileCode         null if there is no usable file
 */
$file = (UPDATE_IS_MANUAL ? 'update-assets' : 'files/update') . '/' . Shopware\Recovery\Update\AccessCodeFile::NAME;
$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $selectedLanguage; ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $language['access_title']; ?></title>
    <style>
        :root { color-scheme: light dark; }
        body { max-width: 40rem; margin: 10vh auto; padding: 0 1rem; font: 1rem/1.5 system-ui, sans-serif; }
        code { overflow-wrap: anywhere; }
        label { display: block; font-weight: 600; }
        input, button { box-sizing: border-box; min-height: 2.75rem; padding: .5rem .75rem; font: inherit; }
        input { width: 100%; max-width: 24rem; margin: .25rem 0 .75rem; font-family: ui-monospace, monospace; }
        button { cursor: pointer; }
        .error { padding: .75rem; border: 2px solid #c62828; }
    </style>
</head>
<body>
    <main>
        <h1><?= $language['access_title']; ?></h1>
        <?php if ($fileCode !== null): ?>
            <p><?= sprintf($language['access_info'], '<code>' . $file . '</code>'); ?></p>
        <?php else: ?>
            <p><?= sprintf($language['access_create'], '<code>' . $file . '</code>', (string) Shopware\Recovery\Update\AccessCodeFile::MIN_LENGTH); ?></p>
            <pre><code><?= $escape(Shopware\Recovery\Update\AccessCodeFile::content($language['access_example'])); ?></code></pre>
        <?php endif; ?>
        <form action="<?= $escape($app->urlFor('welcome')); ?>" method="post">
            <?php if ($code !== null): ?>
                <p class="error" role="alert" id="access-error"><?= $language['access_wrong']; ?></p>
            <?php endif; ?>
            <label for="access-code"><?= $language['access_label']; ?></label>
            <input id="access-code" name="<?= Shopware\Recovery\Update\AccessGuard::FIELD; ?>" type="text" required autocomplete="off" autocapitalize="characters" spellcheck="false"<?= $code !== null ? ' aria-invalid="true" aria-describedby="access-error"' : ''; ?>>
            <input type="hidden" name="language" value="<?= $selectedLanguage; ?>">
            <button type="submit"><?= $language['access_submit']; ?></button>
        </form>
        <p><?= $language['access_console']; ?></p>
        <p><code>php recovery/update/index.php</code></p>
        <?php foreach (['de' => 'Deutsch', 'en' => 'English'] as $other => $name): ?>
            <?php if ($other !== $selectedLanguage && UPDATE_IS_MANUAL): ?>
                <form action="<?= $escape($app->urlFor('welcome')); ?>" method="post">
                    <button type="submit" name="language" value="<?= $other; ?>" lang="<?= $other; ?>"><?= $name; ?></button>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </main>
</body>
</html>
