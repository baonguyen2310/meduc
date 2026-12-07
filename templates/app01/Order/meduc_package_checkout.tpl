{$pack = $checkout_package.package}
{$board_url = "/bang-bao-gia/{$pack.list_slug}"}
<form class="mco-layout" data-package-checkout data-list-id="{$pack.price_list_id}">
  <div class="mco-main">
    <section class="mco-panel mco-package">
      <div class="mco-panel-heading"><h2>Gói đã chọn</h2><a href="{$board_url|escape}">Đổi gói</a></div>
      <div class="mco-package-ticket">
        <div class="mco-package-ticket-name"><span>{$pack.list_name|escape}</span><strong>{$pack.name|escape}</strong></div>
        <div class="mco-package-ticket-cost"><strong data-package-total>{$package_prices.amount|number_format:0:',':'.'}đ</strong><del data-package-original{if $package_prices.original <= $package_prices.amount} hidden{/if}>{$package_prices.original|number_format:0:',':'.'}đ</del></div>
      </div>
      {if $checkout_package.courses}
        <ul class="mco-package-subjects">
          {foreach $checkout_package.courses as $course}
            <li>
              {if !empty($package_images[$course.item_id])}<img src="{$package_images[$course.item_id]|escape}" alt="" decoding="async">{/if}
              <span>{$course.name|escape}</span><input type="hidden" name="course_ids[]" value="{$course.id}">
            </li>
          {/foreach}
        </ul>
      {/if}
      <div class="mco-package-tags">
        {if $pack.duration_months > 0}<span class="mv-badge mv-badge--study">Quyền học {$pack.duration_months} tháng</span>{/if}
        {if $pack.credit_count > 0}<span class="mv-badge mv-badge--download">{$pack.credit_count} lượt tải</span>{/if}
        {if $package_gifts}{include file='../element/course_price/benefit_badges.tpl' gifts=['downloads'=>$package_gifts[0].download_credits*count($package_gifts),'quiz_months'=>$package_gifts[0].quiz_months,'per_subject'=>count($package_gifts)>1]}{/if}
      </div>
    </section>
    <section class="mco-panel mco-voucher-area">
      <details class="mco-voucher-controls" data-package-vouchers>
        <summary><span class="mco-voucher-label"><span class="mco-voucher-icon" aria-hidden="true">%</span>Mã ưu đãi</span><span class="mco-voucher-disclosure"><span class="mv-badge mv-badge--common" data-package-voucher-value hidden></span><span aria-hidden="true">+</span></span></summary>
        <div data-package-voucher-panel></div>
      </details>
    </section>
  </div>
  <aside class="mco-sidebar">
    <section class="mco-panel mco-payment mco-package-summary">
      <div class="mco-panel-heading"><h2>Tóm tắt đơn hàng</h2></div>
      {include file='./meduc_costs.tpl' prices=$package_prices}
      <p class="mco-error" role="alert" data-package-error hidden></p>
      <button type="submit" class="mco-button mco-button--primary mco-complete" disabled>Hiện mã QR chuyển khoản</button>
    </section>
  </aside>
  <input type="hidden" name="package_id" value="{$pack.id}">
  <input type="hidden" name="token" value="{$checkout_token|escape}">
</form>
