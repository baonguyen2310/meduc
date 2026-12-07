{$pack = $checkout_package.package}
{$board_url = "/bang-bao-gia/{$pack.list_slug}"}
<form class="mco-layout" data-package-checkout data-list-id="{$pack.price_list_id}">
  <div class="mco-main">
    <section class="mco-panel mco-package">
      <div class="mco-panel-heading"><h2>Gói đã chọn</h2><a href="{$board_url|escape}">Đổi gói</a></div>
      <div class="mco-package-ticket">
        <div class="mco-package-ticket-name"><span>{$pack.list_name|escape}</span><strong>{$pack.name|escape}</strong></div>
        {if $pack.duration_months > 0}<span class="mv-badge">{$pack.duration_months} tháng</span>{/if}
        {if $pack.credit_count > 0}<span class="mv-badge">{$pack.credit_count} lượt tải</span>{/if}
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
      {if $package_gifts}
        <div class="mco-package-gifts"><strong>Quà theo môn</strong><span>{$package_gifts[0].download_credits} lượt tải tài liệu và {$package_gifts[0].quiz_months} tháng Đề thi cùng môn.</span></div>
      {/if}
    </section>
    <section class="mco-panel mco-voucher-area">
      <details class="mco-voucher-controls" data-package-vouchers>
        <summary><span>Mã ưu đãi</span><span class="mco-voucher-disclosure"><span data-package-voucher-count hidden></span><span aria-hidden="true">+</span></span></summary>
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
