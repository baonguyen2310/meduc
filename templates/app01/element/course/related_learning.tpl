{if !empty($rows)}
    <aside class="meduc-related-learning" id="meduc-related-learning" aria-label="Nội dung học tập liên quan">
        {foreach from=$rows item=row}
            {$library_row = $row.kind == 'document'}
            <section class="meduc-related-row {if $library_row}mdc{else}mcl{/if}" data-related-kind="{$row.kind|escape}"{if $row.kind == 'knowledge'} data-matched-courses="{$row.match_count|default:0}"{/if}{if !$library_row} data-course-kind="{$row.kind|escape}"{/if} aria-labelledby="meduc-related-{$row.kind|escape}-title">
                <div class="{if $library_row}mdc-shell{else}mcl-shell{/if}">
                    <header class="meduc-course-picks-heading">
                        <h2 id="meduc-related-{$row.kind|escape}-title">{$row.title|escape}</h2>
                        <a href="{$row.url|escape}" aria-label="Xem tất cả {$row.label|escape}">Xem tất cả <span aria-hidden="true">→</span></a>
                    </header>
                    {if $library_row}
                        {$this->element('catalog/document_symbols')}
                        <div class="mdc-grid">
                            {foreach from=$row.cards item=document}
                                {$this->element('../block/article/item_document_catalog', ['document' => $document])}
                            {/foreach}
                        </div>
                    {else}
                        <div class="mcl-group" data-course-layout="grid">
                            <div class="mcl-course-list">
                                {foreach from=$row.cards item=course key=course_index}
                                    {$this->element('../block/product/item_course_horizontal', ['course' => $course, 'course_index' => $course_index, 'entry_offer' => $course.entry_offer, 'gifts' => $row.gifts])}
                                {/foreach}
                            </div>
                        </div>
                    {/if}
                </div>
            </section>
        {/foreach}
    </aside>
{/if}
