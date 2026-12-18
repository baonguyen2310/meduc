{if !empty($rows)}
    <aside class="meduc-related-learning" id="meduc-related-learning" aria-label="Nội dung học tập liên quan">
        {foreach from=$rows item=row}
            <section class="meduc-course-picks meduc-course-picks--related" data-related-kind="{$row.kind|escape}" aria-labelledby="meduc-related-{$row.kind|escape}-title">
                <header class="meduc-course-picks-heading">
                    <h2 id="meduc-related-{$row.kind|escape}-title">{$row.title|escape}</h2>
                    <a href="{$row.url|escape}" aria-label="Xem tất cả {$row.label|escape}">Xem tất cả <span aria-hidden="true">→</span></a>
                </header>
                <ul class="meduc-course-picks-grid">
                    {foreach from=$row.cards item=card}
                        <li>
                            <a class="meduc-course-pick" href="{$card.url|escape}">
                                {$cover = ''}
                                {if $card.image}{$cover = $this->Utilities->getThumbs($card.image, 500)}{/if}
                                {if $cover}
                                    <img src="{CDN_URL}{$cover|escape}" loading="lazy" decoding="async" alt="">
                                {else}
                                    <span class="meduc-course-pick-art" aria-hidden="true"></span>
                                {/if}
                                <span class="meduc-course-pick-label">
                                    <span class="meduc-course-pick-text">{$card.name|escape}</span>
                                    <span class="meduc-course-pick-action">{$row.action|escape} <span aria-hidden="true">→</span></span>
                                </span>
                            </a>
                        </li>
                    {/foreach}
                </ul>
            </section>
        {/foreach}
    </aside>
{/if}
