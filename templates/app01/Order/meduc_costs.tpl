<div class="mco-costs" data-payment-costs{if empty($show_package_vouchers)} aria-live="polite"{/if}>
  <dl class="mco-cost-lines" data-cost-lines{if empty($prices.discounts)} hidden{/if}>
    <div><dt>Giá gốc</dt><dd>{$prices.original|number_format:0:',':'.'}đ</dd></div>
    {foreach $prices.discounts as $line}
      <div class="mco-cost-discount">
        <dt>{if !empty($line.kind)}<span class="mv-badge mv-badge--{$line.kind|escape}">{$line.label|escape}</span>{else}{$line.label|escape}{/if}
          {if !empty($line.name) && $line.name != $line.label}<small>{$line.name|escape}</small>
          {elseif ($line.kind|default:'') != 'flash' && !empty($line.code)}<small>{$line.code|escape}</small>{/if}
        </dt>
        <dd>−{$line.amount|number_format:0:',':'.'}đ</dd>
      </div>
    {/foreach}
    {if !empty($prices.shipping)}<div><dt>Phí vận chuyển</dt><dd>{$prices.shipping|number_format:0:',':'.'}đ</dd></div>{/if}
    {if !empty($prices.tax)}<div><dt>Thuế</dt><dd>{$prices.tax|number_format:0:',':'.'}đ</dd></div>{/if}
  </dl>
  {if !empty($show_package_vouchers)}
    <details class="mco-voucher-controls" data-package-vouchers>
      <summary>
        <span class="mco-voucher-label"><span class="mco-voucher-icon" aria-hidden="true">%</span>Mã ưu đãi</span>
        <span class="mco-voucher-disclosure">
          <span class="mv-badge mv-badge--common" data-package-voucher-value hidden></span>
          <span class="mco-voucher-chevron" aria-hidden="true"></span>
        </span>
      </summary>
      <div data-package-voucher-panel></div>
      <p class="mco-code-tip">Có thể kết hợp nhiều loại mã ưu đãi. Mỗi đơn dùng tối đa một mã mỗi loại.</p>
    </details>
  {/if}
  <div class="mco-cost-total"{if !empty($show_package_vouchers)} aria-live="polite" aria-atomic="true"{/if}>
    <span>Tổng thanh toán</span>
    <div><strong data-cost-total>{$prices.amount|number_format:0:',':'.'}đ</strong>
      <span class="mv-rate" data-cost-saving{if empty($prices.savings)} hidden{/if}>Tiết kiệm {($prices.savings|default:0)|number_format:0:',':'.'}đ</span>
      {if empty($prices.discounts) && $prices.original > $prices.amount}<del>{$prices.original|number_format:0:',':'.'}đ</del>{/if}
    </div>
  </div>
</div>
