{strip}
<article class="mbl-card" data-blog-card data-topics="{$article.topic_ids}" data-created="{$article.created}" {if !empty($active_topic) && !in_array($active_topic,$article.topics)}hidden{/if}>
    <a class="mbl-card-image" href="{$this->Utilities->checkInternalUrl($article.url)|escape}" aria-label="Đọc {$article.name|escape}">
        {if $article.image}<img src="{CDN_URL}{$article.image|escape}" alt="{$article.name|escape}" loading="lazy" decoding="async">{else}<span class="mbl-image-placeholder" aria-hidden="true">MEDUC<span>JOURNAL / {$article.topic_name|escape}</span></span>{/if}
    </a>
    <div class="mbl-card-copy"><p class="mbl-category">{$article.topic_name|escape}</p><h3><a href="{$this->Utilities->checkInternalUrl($article.url)|escape}">{$article.name|escape}</a></h3><p class="mbl-summary">{$article.summary|escape}</p><div class="mbl-card-bottom">{if $article.date}<time datetime="{$article.datetime}">{$article.date}</time>{/if}<a class="mbl-read" href="{$this->Utilities->checkInternalUrl($article.url)|escape}">Đọc tiếp <span aria-hidden="true">↗</span></a></div></div>
</article>
{/strip}
