<section class="mv-product-offer"{if isset($package_id)} data-package-offer="{$package_id|escape}" data-offer-description="{$description|escape}"{else} data-product-offer="{$product_id|escape}"{if isset($sku)} data-offer-sku="{$sku|escape}"{/if}{/if} aria-label="Ưu đãi đang áp dụng" hidden>
    <div class="mv-offer-flash" data-offer-flash hidden>
        <strong>Flash Sale</strong>
        <span>Kết thúc sau <time data-offer-clock></time></span>
    </div>
    <div class="mv-offer-content">
        <div class="mv-offer-heading">
            <span>Giá sau ưu đãi</span>
            <span class="mv-offer-saving" data-offer-saving></span>
        </div>
        <div class="mv-offer-prices" aria-live="polite">
            <strong data-offer-total></strong>
            <del data-offer-original></del>
        </div>
        <span class="mv-offer-scope" data-offer-scope></span>
        {if !empty($unit_count)}
            <p class="mv-offer-unit"><span>Bình quân</span><span><strong data-offer-unit-count="{$unit_count|escape}"></strong> / {$unit_label|escape}</span></p>
        {/if}
        <p class="mv-offer-badge" data-offer-badge hidden></p>
        <details class="mv-offer-details">
            <summary>Chi tiết ưu đãi <span data-offer-voucher-count hidden></span></summary>
            <dl data-offer-breakdown></dl>
        </details>
    </div>
</section>
