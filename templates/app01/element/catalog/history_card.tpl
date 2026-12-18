{strip}
{if $kind == 'document'}
    {$category_view = $this->loadHelper('Category')}
    {$document_view = $this->loadHelper('Document')}
    {$categories = $category_view->getCategories({ARTICLE}, {LANGUAGE}, [{FILTER} => ['parent_id' => 48]])}
    {$catalog = $document_view->getCatalog($categories, 48, {LANGUAGE}, $article_id)}
    {if !empty($catalog.documents[0])}
        {$this->element('../block/article/item_document_catalog', ['document' => $catalog.documents[0]])}
    {/if}
{elseif $kind == 'blog'}
    {$blog_view = $this->loadHelper('Blog')}
    {$journal = $blog_view->catalogue(0, {LANGUAGE}, $article_id)}
    {if !empty($journal.items[0])}
        {$this->element('../block/article/item_blog_catalog', ['article' => $journal.items[0], 'active_topic' => 0])}
    {/if}
{else}
    {$product_view = $this->loadHelper('Product')}
    {$course_kinds = ['course' => 'knowledge', 'solution' => 'exam_solution', 'exam_course' => 'quiz']}
    {$course_kind = $course_kinds[$kind]}
    {$course = $product_view->getPublicCourseCatalogCard($article_id, $course_kind, {LANGUAGE})}
    {if $course}
        {$offer = $product_view->startingCourseOffer($article_id)}
        {$gifts = $product_view->courseOfferGifts($course_kind)}
        {$this->element('../block/product/item_course_horizontal', ['course' => $course, 'course_index' => 0, 'entry_offer' => $offer, 'gifts' => $gifts])}
    {/if}
{/if}
{/strip}
