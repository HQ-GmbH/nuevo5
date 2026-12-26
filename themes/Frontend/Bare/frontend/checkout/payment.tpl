{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{extends file="frontend/checkout/confirm.tpl"}

{block name='frontend_index_content_left'}
    {if !$theme.checkoutHeader}
        {$smarty.block.parent}
    {/if}
{/block}

{* Javascript *}
{block name="frontend_index_header_javascript"}
    {$smarty.block.parent}
    <script>
        (function () {
            var frame = document.getElementById('payment_frame'),
                loader = document.getElementById('payment_loader');

            if (!frame || !loader) {
                return;
            }

            loader.style.display = 'block';

            var observer = null,
                steps = 0,
                last = 0;

            // Pages of other hosts do not tell their height, the frame keeps the one it has
            function getBody() {
                try {
                    return frame.contentDocument ? frame.contentDocument.body : null;
                } catch (e) {
                    return null;
                }
            }

            function stop() {
                if (observer) {
                    observer.disconnect();
                    observer = null;
                }
            }

            // Returns whether the page keeps its height; one that grows with its frame would never come to an end
            function fit() {
                var body = getBody(),
                    height = body ? body.offsetHeight : 0;

                frame.style.height = height > 400 ? height + 'px' : '';

                return height <= 400 || body.offsetHeight <= height;
            }

            // The content has changed, e.g. a field was opened
            function onResize() {
                var now = Date.now();

                // The same for a page that follows its frame by script: it changes again and again without a pause
                steps = now - last < 250 ? steps + 1 : 0;
                last = now;
                if (steps > 200 || !fit()) {
                    stop();
                }
            }

            // Runs again for every page the frame shows, e.g. the steps of a payment
            function onLoad() {
                var body = getBody();

                loader.style.display = 'none';
                stop();
                if (!body) {
                    return;
                }
                frame.style.height = '';
                if (fit() && window.ResizeObserver) {
                    steps = 0;
                    observer = new window.ResizeObserver(onResize);
                    observer.observe(body);
                }
            }

            frame.addEventListener('load', onLoad);
            // The frame may have been loaded before this script
            window.addEventListener('load', onLoad);
        })();
    </script>
{/block}

{* Main content *}
{block name="frontend_index_content"}
<div id="payment" class="grid_20" style="margin:10px 0 10px 20px;width:959px;">

    <h2 class="headingbox_dark largesize" role="heading" aria-level="1">{s name="PaymentHeader"}{/s}</h2>
    <iframe id="payment_frame" width="100%" frameborder="0" border="0" src="{$sEmbedded}"></iframe>
    <div id="payment_loader" class="ajaxSlider" style="height:100px;border:0 none;display:none">
        <div class="loader" style="width:80px;margin-left:-50px;">{s name="PaymentInfoWait"}{/s}</div>
    </div>

</div>
<div class="doublespace">&nbsp;</div>
{/block}
