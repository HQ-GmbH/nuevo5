<?php
/*
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 * Shows the local license.txt instead of the terms and conditions of shopware AG.
 */
?>
<?php $app->render('_header.php'); ?>

<h2><?= $t->t('license_agreement_header'); ?></h2>

<p>
    <?= $t->t('license_agreement_info'); ?>
</p>

<form action="<?= $menuHelper->getCurrentUrl(); ?>" method="post">
    <pre id="license--agreement" class="license--agreement license--text"><?= htmlspecialchars($licenseText, ENT_QUOTES, 'UTF-8'); ?></pre>

    <div class="actions clearfix">
        <a href="<?= $menuHelper->getPreviousUrl(); ?>" class="btn btn-default btn-arrow-left"><?= $t->t('back'); ?></a>
        <button type="submit" class="btn btn-primary btn-arrow-right is--right"><?= $t->t('forward'); ?></button>
    </div>
</form>

<?php $app->render('_footer.php'); ?>
