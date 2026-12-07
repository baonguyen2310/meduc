<section class="mv-product-offer" data-product-offer="{$product_id|escape}"{if isset($sku)} data-offer-sku="{$sku|escape}"{/if} aria-label="Ưu đãi đang áp dụng" hidden>
    <div class="mv-offer-banner">
        <span>Giá sau ưu đãi</span>
        <span class="mv-rate" data-offer-saving></span>
        <div class="mv-offer-prices" aria-live="polite"><strong data-offer-total></strong><del data-offer-original></del></div>
        <span class="mv-offer-flash" data-offer-flash hidden><strong><span aria-hidden="true">ϟ</span> Flash Sale</strong><time data-offer-clock></time></span>
    </div>
    <div class="mv-offer-content">
        <span class="mv-offer-scope" data-offer-scope></span>
        {if !empty($unit_count)}
            <p class="mv-offer-unit"><span>Bình quân</span><span><strong data-offer-unit-count="{$unit_count|escape}"></strong> / {$unit_label|escape}</span></p>
        {/if}
        <div class="mv-offer-tags" data-offer-badges></div>
        <details class="mv-offer-details">
            <summary>Chi tiết ưu đãi</summary>
            <dl data-offer-breakdown></dl>
        </details>
    </div>
</section>
