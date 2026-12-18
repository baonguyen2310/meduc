{strip}
{* Bottom shortcuts shown after scrolling. The text on the left comes from Admin > Settings > Website information. *}
{assign var = website_info value = $this->Setting->getWebsiteInfo()}
{$shortcuts = [
    ['url' => '/khoa-hoc', 'label' => 'Khoá học', 'icon' => 'users'],
    ['url' => '/trac-nghiem', 'label' => 'Trắc nghiệm', 'icon' => 'journal'],
    ['url' => '/sach-y-khoa', 'label' => 'Sách hay', 'icon' => 'book']
]}

<div class="mhb" id="meduc-action-bar">
    <div class="mhb-shell">
        <div class="mhb-info">
            {if !empty($website_info.website_name)}
                <p class="mhb-title">{$website_info.website_name|escape}</p>
            {/if}
            {if !empty($website_info.hotline)}
                <a class="mhb-hotline" href="tel:{$website_info.hotline|escape}">Hotline {$website_info.hotline|escape}</a>
            {/if}
        </div>
        <nav class="mhb-actions" data-mhb-shortcuts aria-label="Lối tắt MedUC">
            {foreach from = $shortcuts item = shortcut}
                <a class="mhb-button mhb-button--primary" href="{$shortcut.url|escape}">
                    <svg class="mhb-icon" aria-hidden="true"><use href="#mhi-icon-{$shortcut.icon|escape}" /></svg>
                    <span>{$shortcut.label|escape}</span>
                </a>
            {/foreach}
        </nav>
        <div class="mhb-actions mhb-actions--purchase" data-mhb-purchase-actions hidden>
            <button type="button" class="mhb-button mhb-button--primary" data-mhb-purchase>
                <svg class="mhb-icon" aria-hidden="true"><use /></svg>
                <span></span>
            </button>
        </div>
    </div>
</div>
{/strip}
