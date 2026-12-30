<section class="mcl meduc-inline" data-course-picks="{$placement|escape}" aria-label="Khoá ôn kiến thức gợi ý"{if $placement != 'blog'} hidden{/if}>
    <header>
        <a href="/khoa-hoc">Khoá học gợi ý</a>
        {if $placement == 'price' || $placement == 'document'}
            <div data-slide-controls hidden>
                <button type="button" data-slide-prev aria-label="Khoá trước">‹</button>
                <button type="button" data-slide-toggle aria-label="Tạm dừng tự chuyển">Ⅱ</button>
                <button type="button" data-slide-next aria-label="Khoá tiếp theo">›</button>
            </div>
        {/if}
    </header>
    <div class="meduc-inline-cards">
        {if $placement == 'blog'}
            {foreach from=$picks item=pick key=pick_index}
                {$this->element('../block/product/item_course_horizontal', ['course' => $pick, 'course_index' => $pick_index, 'entry_offer' => $pick.entry_offer, 'gifts' => []])}
            {/foreach}
        {/if}
    </div>
</section>
