<?php $app->render('_header.php', ['tab' => 'dbmigration']); ?>

<h2><?= $language['migration_header']; ?></h2>

<?php if ($openStep !== null): ?>
    <div class="alert alert-warning" role="alert">
        <?= sprintf($language['step_open'], $language['step_open_' . $openStep]); ?>
    </div>
<?php endif; ?>

<div style="display: none;" class="alert alert-error">
    &nbsp;
</div>

<div class="progress-container">
    <div class="progress">
        <div class="progress-bar"></div>
    </div>

    <div class="counter-text is--hidden">
        <strong class="counter-numbers">&nbsp;</strong>
        <p class="counter-content">
            &nbsp;
        </p>
    </div>

    <div class="progress-text is--hidden">
        <?= $language['migration_progress_text']; ?>
    </div>

    <div class="progress-actions actions clearfix">
        <input type="submit" id="start-ajax" class="btn btn-primary btn-arrow-right is--right" value="<?= $language['start']; ?>" />
    </div>
</div>

<!-- Only for the script, which sends it after the last step -->
<form action="<?= $app->urlFor('cleanup'); ?>" method="get" style="display: none;">
    <div class="actions clearfix">
        <input type="submit" class="btn btn-primary btn-arrow-right is--right is--hidden" id="forward-button" value="<?= $language['forward']; ?>" />
    </div>
</form>

<?php $app->render('_footer.php'); ?>
