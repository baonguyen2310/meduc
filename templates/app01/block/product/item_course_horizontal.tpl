{strip}
{$course_url = $this->Utilities->checkInternalUrl($course.url)}
{$preview_label = "Học thử miễn phí"}
{if $course.catalog_meta.exam_prep}{$preview_label = "Làm thử đề"}{/if}
{$current_price = $course.price|default:0}
{if !empty($course.apply_special) && !empty($course.price_special)}{$current_price = $course.price_special}{/if}
{$regular_price = 0}{$price_saving = 0}
{if $entry_offer}
    {$current_price = $entry_offer.amount}{$regular_price = $entry_offer.price}{$price_saving = $entry_offer.saving}
{elseif !empty($course.items[0].price)}
    {$legacy_item = $course.items[0]}{$regular_price = $legacy_item.price}{$current_price = $regular_price}
    {if !empty($legacy_item.apply_special) && !empty($legacy_item.price_special)}
        {$current_price = $legacy_item.price_special}
        {if $regular_price > $current_price}{$price_saving = round(100 * (1 - $current_price / $regular_price))}{/if}
    {/if}
{/if}
{$show_price = $entry_offer || $regular_price > 0}
<article class="mcl-card" data-course-card data-course-id="{$course.id}" data-course-name="{$course.name|escape}" data-course-price="{$current_price}" data-course-order="{$course_index}"{if $entry_offer} data-catalog-offer="{$course.id}" data-price-base="{$entry_offer.amount}" data-price-original="{$entry_offer.price}"{/if} nh-product="{$course.id}" nh-product-item-id="{$course.items[0].id|default:''}">
    <div class="mcl-card-media">
    <a class="mcl-cover" href="{$course_url|escape}" aria-label="{if $course.catalog_meta.exam_prep}Xem đề thi{else}Xem khóa học{/if} {$course.name|escape}">
        {if !empty($course.all_images[0])}<img src="{CDN_URL}{$this->Utilities->getThumbs($course.all_images[0], 720)}" alt="Ảnh bìa {$course.name|escape}" loading="lazy" decoding="async" />{elseif $course.catalog_meta.exam_prep}<span class="mcl-cover-placeholder mcl-cover-placeholder--quiz"><span>ĐỀ THI</span><strong>{$course.name|escape}</strong></span>{else}<span class="mcl-cover-placeholder">MEDUC<span>HỌC Y CÙNG NHAU.</span></span>{/if}
        {if $show_price}<span class="mcl-offer-sticker mv-rate" data-price-saving{if !$price_saving} hidden{/if}>−{$price_saving}%</span>{/if}
    </a>
    {if $entry_offer && !empty($gifts)}
        {include file='../../element/course_price/benefit_badges.tpl'}
    {elseif $course.catalog_meta.exam_prep && !empty($entry_offer.duration_months)}
        <div class="mv-benefit-strip"><span class="mv-badge mv-badge--exam">Gói {$entry_offer.duration_months} tháng</span></div>
    {/if}
    </div>
    <div class="mcl-card-copy">
        <h3><a href="{$course_url|escape}">{if $course.catalog_meta.exam_prep}Đề thi {/if}{$course.name|escape}</a></h3>
        <div class="mcl-card-meta">{if $course.catalog_meta.chapters > 0}<span>{$course.catalog_meta.chapters} chương</span>{/if}{if $course.catalog_meta.lessons > 0}<span>{$course.catalog_meta.lessons} bài học</span>{/if}</div>
        {if !empty($course.catalog_meta.summary)}<p class="mcl-card-description">{$course.catalog_meta.summary|escape}</p>{/if}
        {if $show_price}
            <div class="mcl-offer">
                {if $entry_offer}
                <div class="mcl-offer-tags" data-price-promo hidden>
                    <span class="mv-badge mv-badge--flash" data-price-flash hidden><span class="mv-badge-mark" aria-hidden="true">ϟ</span>Flash Sale <time data-price-clock></time></span>
                    <span class="mv-offer-tags" data-price-badges></span>
                </div>
                {/if}
                <div class="mcl-offer-amount">
                    {if !empty($entry_offer.duration_months) && $course.catalog_meta.exam_prep}<span class="mcl-offer-from">Từ</span>{/if}
                    <strong><span data-price-total>{$current_price|number_format:0:',':'.'}</span>đ</strong>
                    <del data-price-list{if $regular_price <= $current_price} hidden{/if}>{$regular_price|number_format:0:',':'.'}đ</del>
                </div>
            </div>
        {/if}
        <a class="mcl-register" data-course-preview href="{$course_url|escape}" aria-label="{$preview_label}: {$course.name|escape}">{$preview_label} <span aria-hidden="true">→</span></a>
    </div>
</article>
{/strip}
