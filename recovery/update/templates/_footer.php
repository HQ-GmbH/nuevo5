</section>
</div>
</div>
<!-- Include jQuery -->
<script src="<?= $baseUrl; ?>../common/assets/javascript/jquery-1.10.1.min.js"></script>
<script type="text/javascript" src="<?= $baseUrl; ?>assets/javascript/jquery.installer.js?<?= $version; ?>"></script>
<script type="text/javascript" src="<?= $baseUrl; ?>assets/javascript/jquery.clear_cache.js?<?= $version; ?>"></script>
<script>
    // Without the scripts above the buttons do nothing
    if (!window.jQuery || !jQuery.updateMenu || !jQuery.clearCacheProcess) {
        var hint = document.getElementById('needs-scripts'), actions = hint ? document.querySelectorAll('.actions') : [];
        if (hint) {
            hint.style.display = 'block';
        }
        for (var i = 0; i < actions.length; i++) {
            actions[i].style.display = 'none';
        }
    }
</script>
</body>
</html>
